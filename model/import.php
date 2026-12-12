<?php
// model/import.php
// US-12 : import des publications (fichier BibTeX ou interrogation de HAL) et des données d'enseignement
// de l'établissement (fichier CSV).
//
// Le cycle est le même pour les deux imports :
// 1. prévisualisation : le fichier est lu, chaque ligne est contrôlée et rangée dans import_ligne avec son
//    rapport d'anomalies (format, personnel inexistant, doublon, période gelée). Aucune activité n'est créée ;
// 2. validation : seules les lignes sans erreur bloquante deviennent des activités du bon personnel, en brouillon
//    pour qu'il puisse les contrôler, les compléter puis les soumettre. Une donnée déjà importée (même clé dans
//    activite.cle_import) est mise à jour : un ré-import ne crée jamais de doublon ;
// 3. annulation : les activités créées sont supprimées et celles mises à jour retrouvent leurs anciennes valeurs,
//    sauf si la période d'une campagne close est concernée (gel, US-14).
//
// La lecture des fichiers (BibTeX, CSV) et des identifiants est dans model/lecture_import.php : elle ne touche
// pas à la base. Ici, on contrôle et on enregistre en base.

require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/gel.php';
require_once __DIR__ . '/lecture_import.php';

const NATURES_IMPORT = ['PUBLICATION' => 'Publications', 'ENSEIGNEMENT' => 'Enseignement'];
const STATUTS_IMPORT = ['PREVISUALISE' => 'À valider', 'VALIDE' => 'Validé', 'ANNULE' => 'Annulé'];

// ---------- Identifiants de chercheur (ORCID, IdHAL, IdRef) ----------

function identifiantsChercheur(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare('SELECT orcid, idhal, idref FROM personnel WHERE id = :id');
    $requete->execute(['id' => $personnelId]);
    return $requete->fetch() ?: ['orcid' => null, 'idhal' => null, 'idref' => null];
}

/**
 * Contrôle les identifiants saisis. Renvoie ['valeurs' => identifiants écrits au bon format (null si vide),
 * 'erreurs' => messages par champ]. Un identifiant ne peut appartenir qu'à un seul profil.
 */
function validerIdentifiantsChercheur(PDO $pdo, array $saisis, int $personnelId): array
{
    $valeurs = [];
    $erreurs = [];
    foreach (IDENTIFIANTS_CHERCHEUR as $nom => $libelle) {
        $saisi = trim($saisis[$nom] ?? '');
        $valeurs[$nom] = null;
        if ($saisi === '') {
            continue;
        }
        $valeur = normaliserIdentifiant($nom, $saisi);
        if ($valeur === null) {
            $exemples = ['orcid' => '0000-0002-1825-0097', 'idhal' => 'jean-dupont', 'idref' => '03181589X'];
            $erreurs[$nom] = t('import.erreur_identifiant_invalide', ['%libelle%' => $libelle, '%saisi%' => $saisi, '%exemple%' => $exemples[$nom]]);
            continue;
        }
        // $nom vient de la liste IDENTIFIANTS_CHERCHEUR : on peut l'écrire dans la requête.
        $requete = $pdo->prepare("SELECT prenom, nom, nom_usage FROM personnel WHERE $nom = :valeur AND id <> :id");
        $requete->execute(['valeur' => $valeur, 'id' => $personnelId]);
        $autre = $requete->fetch();
        if ($autre) {
            $erreurs[$nom] = t('import.erreur_identifiant_pris', ['%libelle%' => $libelle, '%valeur%' => $valeur, '%profil%' => nomComplet($autre)]);
            continue;
        }
        $valeurs[$nom] = $valeur;
    }
    return ['valeurs' => $valeurs, 'erreurs' => $erreurs];
}

function enregistrerIdentifiantsChercheur(PDO $pdo, int $personnelId, array $valeurs): void
{
    $avant = ligneJournal($pdo, 'personnel', ['id' => $personnelId]);
    $requete = $pdo->prepare(
        'UPDATE personnel SET orcid = :orcid, idhal = :idhal, idref = :idref, mis_a_jour_le = NOW() WHERE id = :id'
    );
    $requete->execute([
        'orcid' => $valeurs['orcid'], 'idhal' => $valeurs['idhal'], 'idref' => $valeurs['idref'], 'id' => $personnelId,
    ]);
    journaliserChangement($pdo, 'personnel', ['id' => $personnelId], $avant);
}

/**
 * Personnel désigné par un identifiant : ORCID, IdRef, IdHAL ou identifiant du laboratoire
 * (colonne identifiant_scientifique). Renvoie null si aucun profil ne le porte.
 */
function personnelParIdentifiant(PDO $pdo, string $valeur): ?array
{
    $colonnes = 'SELECT id, prenom, nom, nom_usage, est_actif FROM personnel WHERE ';
    $orcid = normaliserOrcid($valeur);
    $idref = normaliserIdRef($valeur);
    if ($orcid !== null) {
        $requete = $pdo->prepare($colonnes . 'orcid = :valeur');
        $requete->execute(['valeur' => $orcid]);
    } elseif ($idref !== null) {
        $requete = $pdo->prepare($colonnes . 'idref = :valeur');
        $requete->execute(['valeur' => $idref]);
    } else {
        $requete = $pdo->prepare(
            $colonnes . 'LOWER(idhal) = LOWER(:valeur1) OR LOWER(identifiant_scientifique) = LOWER(:valeur2) ORDER BY id'
        );
        $requete->execute(['valeur1' => trim($valeur), 'valeur2' => trim($valeur)]);
    }
    $personnel = $requete->fetch();
    $requete->closeCursor();
    return $personnel ?: null;
}

// ---------- Prévisualisation : contrôles en base et rapport d'anomalies ----------

function idTypeActivite(PDO $pdo, string $code): ?int
{
    $requete = $pdo->prepare('SELECT id FROM type_activite WHERE code = :code');
    $requete->execute(['code' => $code]);
    $id = $requete->fetchColumn();
    $requete->closeCursor();
    return $id === false ? null : (int) $id;
}

function creerImport(PDO $pdo, string $nature, string $nomFichier, int $importePar, ?int $pourPersonnel): int
{
    $requete = $pdo->prepare(
        'INSERT INTO import_fichier (nature, nom_fichier, importe_par, pour_personnel_id)
         VALUES (:nature, :nom, :par, :pour) RETURNING id'
    );
    $requete->execute([
        'nature' => $nature, 'nom' => mb_substr($nomFichier, 0, 255, 'UTF-8'), 'par' => $importePar, 'pour' => $pourPersonnel,
    ]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'import_fichier', ['id' => $id], null);
    return $id;
}

/** Activité déjà créée par un import précédent pour cette personne et cette clé, ou null. */
function activiteDejaImportee(PDO $pdo, int $personnelId, string $cle): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, titre, description, date_activite, type_activite_id FROM activite
         WHERE personnel_id = :personnel AND cle_import = :cle'
    );
    $requete->execute(['personnel' => $personnelId, 'cle' => $cle]);
    $activite = $requete->fetch();
    $requete->closeCursor();
    return $activite ?: null;
}

function memesValeurs(array $activite, array $ligne, ?int $typeId): bool
{
    return $activite['titre'] === $ligne['titre']
        && (string) $activite['description'] === (string) $ligne['description']
        && $activite['date_activite'] === $ligne['date_activite']
        && (int) $activite['type_activite_id'] === (int) $typeId;
}

/**
 * Publications déjà présentes dans le dossier de la personne (saisies à la main ou importées),
 * rangées par titre comparable : sert à repérer les doublons.
 */
function publicationsDuDossier(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        "SELECT a.id, a.titre, a.cle_import FROM activite a
         JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.personnel_id = :personnel AND t.categorie = 'Publications'"
    );
    $requete->execute(['personnel' => $personnelId]);
    $publications = [];
    foreach ($requete->fetchAll() as $publication) {
        $publications[texteComparable($publication['titre'])] = $publication;
    }
    return $publications;
}

/**
 * Contrôles qui demandent la base (période gelée, donnée déjà importée), puis enregistrement de la ligne
 * dans import_ligne avec ce qui est prévu : CREATION, MISE_A_JOUR ou IDENTIQUE. Aucune activité n'est touchée.
 */
function enregistrerLigneImport(PDO $pdo, int $importId, array $ligne): void
{
    $typeId = $ligne['type_code'] !== null ? idTypeActivite($pdo, $ligne['type_code']) : null;
    $action = null;
    if (!$ligne['bloquante'] && $ligne['cle'] === null) {
        $ligne = signalerAnomalie($ligne, 'Impossible de reconnaître cette donnée : titre ou date manquant.', true);
    }
    if (!$ligne['bloquante']) {
        $existante = activiteDejaImportee($pdo, $ligne['personnel_id'], $ligne['cle']);
        // La période d'une campagne close est gelée (US-14) : rien ne peut y être ajouté ni modifié.
        $campagne = campagneGelantLaPeriode($pdo, $ligne['date_activite'], $ligne['personnel_id']);
        if ($campagne === null && $existante !== null) {
            $campagne = campagneGelantLaPeriode($pdo, $existante['date_activite'], $ligne['personnel_id']);
        }
        if ($campagne !== null) {
            $ligne = signalerAnomalie($ligne, messagePeriodeGelee($campagne), true);
        } elseif ($existante === null) {
            $action = 'CREATION';
        } elseif (memesValeurs($existante, $ligne, $typeId)) {
            $action = 'IDENTIQUE';
        } else {
            $action = 'MISE_A_JOUR';
        }
    }

    $requete = $pdo->prepare(
        'INSERT INTO import_ligne (import_id, numero, identifiant, personnel_id, type_activite_id, cle, titre,
                                   description, date_activite, anomalie, bloquante, action)
         VALUES (:import, :numero, :identifiant, :personnel, :type, :cle, :titre,
                 :description, :date, :anomalie, :bloquante, :action)'
    );
    $requete->execute([
        'import' => $importId,
        'numero' => $ligne['numero'],
        'identifiant' => $ligne['identifiant'],
        'personnel' => $ligne['personnel_id'],
        'type' => $typeId,
        'cle' => $ligne['cle'],
        'titre' => $ligne['titre'] !== '' ? $ligne['titre'] : null,
        'description' => $ligne['description'],
        'date' => $ligne['date_activite'],
        'anomalie' => $ligne['anomalies'] ? implode("\n", $ligne['anomalies']) : null,
        'bloquante' => $ligne['bloquante'] ? 'true' : 'false',
        'action' => $action,
    ]);
}

/** Signale une ligne au-delà du nombre maximal de lignes lues : le reste du fichier n'est pas importé. */
function signalerFichierTropLong(PDO $pdo, int $importId, int $numero, int $total): void
{
    $ligne = signalerAnomalie(nouvelleLigneImport($numero),
        'Fichier trop long : seules les ' . LIGNES_MAX_IMPORT . " premières lignes sont lues ($total au total). "
        . 'Découpez le fichier et importez la suite séparément.', true);
    enregistrerLigneImport($pdo, $importId, $ligne);
}

/**
 * Prévisualisation d'un import de publications pour une personne : chaque référence BibTeX est contrôlée et
 * rangée dans import_ligne avec ses anomalies. Rien n'est ajouté au dossier. Renvoie l'identifiant de l'import.
 */
function previsualiserPublications(PDO $pdo, string $texte, string $nomFichier, int $importePar, int $pourPersonnel): int
{
    $references = lireBibtex($texte);
    $publications = publicationsDuDossier($pdo, $pourPersonnel);
    $vues = [];

    $pdo->beginTransaction();
    $importId = creerImport($pdo, 'PUBLICATION', $nomFichier, $importePar, $pourPersonnel);
    foreach (array_slice($references, 0, LIGNES_MAX_IMPORT) as $reference) {
        $ligne = ligneDepuisReference($reference);
        $ligne['personnel_id'] = $pourPersonnel;

        // Si la référence porte un identifiant de chercheur, il doit être celui de la personne.
        if ($ligne['identifiant'] !== null) {
            $personnel = personnelParIdentifiant($pdo, $ligne['identifiant']);
            if ($personnel === null) {
                $ligne = signalerAnomalie($ligne, 'Personnel inexistant : aucun profil ne porte l\'identifiant « '
                    . $ligne['identifiant'] . ' ».', true);
                $ligne['personnel_id'] = null;
            } elseif ((int) $personnel['id'] !== $pourPersonnel) {
                $ligne = signalerAnomalie($ligne, 'Cette référence porte l\'identifiant de ' . nomComplet($personnel)
                    . ' : on ne peut importer que ses propres publications.', true);
                $ligne['personnel_id'] = (int) $personnel['id'];
            }
        }

        // Doublons : deux fois la même publication dans le fichier, ou une publication déjà dans le dossier
        // (saisie à la main, ou importée avec une autre clé) qui porte le même titre.
        if ($ligne['cle'] !== null && isset($vues[$ligne['cle']])) {
            $ligne = signalerAnomalie($ligne, 'Doublon : même publication que la référence n° ' . $vues[$ligne['cle']] . ' du fichier.', true);
        } elseif ($ligne['cle'] !== null) {
            $vues[$ligne['cle']] = $ligne['numero'];
        }
        $deja = $publications[texteComparable($ligne['titre'])] ?? null;
        if (!$ligne['bloquante'] && $deja !== null && $deja['cle_import'] !== $ligne['cle']) {
            $ligne = signalerAnomalie($ligne, 'Doublon : cette publication est déjà dans votre dossier (activité n° '
                . $deja['id'] . ').', true);
        }
        enregistrerLigneImport($pdo, $importId, $ligne);
    }
    if (count($references) > LIGNES_MAX_IMPORT) {
        signalerFichierTropLong($pdo, $importId, LIGNES_MAX_IMPORT + 1, count($references));
    }
    $pdo->commit();
    return $importId;
}

/**
 * Prévisualisation d'un import des données d'enseignement de l'établissement : chaque ligne est rattachée
 * au personnel désigné par son identifiant. Une ligne d'un personnel inexistant est signalée et sera ignorée.
 */
function previsualiserEnseignement(PDO $pdo, string $texte, string $nomFichier, int $importePar): int
{
    $lignes = lireCsv($texte);
    $entetes = entetesEnseignement($lignes[0]['valeurs']);
    $donnees = array_slice($lignes, 1);
    $vues = [];

    $pdo->beginTransaction();
    $importId = creerImport($pdo, 'ENSEIGNEMENT', $nomFichier, $importePar, null);
    foreach (array_slice($donnees, 0, LIGNES_MAX_IMPORT) as $lue) {
        $ligne = ligneDepuisEnseignement($lue['numero'], $entetes, $lue['valeurs']);
        if ($ligne['identifiant'] !== null) {
            $personnel = personnelParIdentifiant($pdo, $ligne['identifiant']);
            if ($personnel === null) {
                $ligne = signalerAnomalie($ligne, 'Personnel inexistant : aucun profil ne porte l\'identifiant « '
                    . $ligne['identifiant'] . ' ». La ligne sera ignorée.', true);
            } else {
                $ligne['personnel_id'] = (int) $personnel['id'];
                if (!$personnel['est_actif']) {
                    $ligne = signalerAnomalie($ligne, 'Le profil de ' . nomComplet($personnel) . ' est désactivé.', true);
                }
            }
        }
        if ($ligne['personnel_id'] !== null && $ligne['cle'] !== null) {
            $cle = $ligne['personnel_id'] . ' ' . $ligne['cle'];
            if (isset($vues[$cle])) {
                $ligne = signalerAnomalie($ligne, 'Doublon : même enseignement que la ligne ' . $vues[$cle] . ' du fichier.', true);
            } else {
                $vues[$cle] = $ligne['numero'];
            }
        }
        enregistrerLigneImport($pdo, $importId, $ligne);
    }
    if (count($donnees) > LIGNES_MAX_IMPORT) {
        signalerFichierTropLong($pdo, $importId, $donnees[LIGNES_MAX_IMPORT]['numero'], count($donnees));
    }
    $pdo->commit();
    return $importId;
}

// ---------- HAL ----------

/** Texte BibTeX renvoyé par HAL, ou null si HAL n'a pas répondu (serveur sans accès à Internet, HAL en panne...). */
function telechargerDepuisHal(string $adresse): ?string
{
    $contexte = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => false]]);
    // Le @ évite un avertissement PHP affiché dans la page : l'échec est signalé à l'utilisateur par le contrôleur.
    $texte = @file_get_contents($adresse, false, $contexte);
    return $texte === false ? null : texteEnUtf8($texte);
}

// ---------- Validation et annulation ----------

/** Une ligne qui ne peut plus être enregistrée au moment de la validation : son anomalie est ajoutée au rapport. */
function marquerLigneBloquee(PDO $pdo, array $ligne, string $message): void
{
    $anomalie = $ligne['anomalie'] !== null ? $ligne['anomalie'] . "\n" . $message : $message;
    $requete = $pdo->prepare('UPDATE import_ligne SET bloquante = TRUE, action = NULL, anomalie = :anomalie WHERE id = :id');
    $requete->execute(['anomalie' => $anomalie, 'id' => $ligne['id']]);
}

/**
 * Enregistre une ligne validée : crée l'activité (en brouillon) ou met à jour celle d'un import précédent.
 * Renvoie ce qui a été fait (CREATION, MISE_A_JOUR, IDENTIQUE), ou null si la période est gelée entre-temps.
 */
function enregistrerActiviteImportee(PDO $pdo, array $ligne): ?string
{
    $personnelId = (int) $ligne['personnel_id'];
    $existante = activiteDejaImportee($pdo, $personnelId, $ligne['cle']);
    $campagne = campagneGelantLaPeriode($pdo, $ligne['date_activite'], $personnelId);
    if ($campagne === null && $existante !== null) {
        $campagne = campagneGelantLaPeriode($pdo, $existante['date_activite'], $personnelId);
    }
    if ($campagne !== null) {
        marquerLigneBloquee($pdo, $ligne, 'Non enregistrée : ' . messagePeriodeGelee($campagne));
        return null;
    }

    if ($existante === null) {
        $requete = $pdo->prepare(
            "INSERT INTO activite (personnel_id, titre, description, date_activite, est_collective, statut,
                                   type_activite_id, structure_id, cle_import)
             VALUES (:personnel1, :titre, :description, :date, FALSE, 'brouillon', :type,
                     (SELECT structure_id FROM personnel WHERE id = :personnel2), :cle)
             RETURNING id"
        );
        $requete->execute([
            'personnel1' => $personnelId, 'personnel2' => $personnelId, 'titre' => $ligne['titre'],
            'description' => $ligne['description'], 'date' => $ligne['date_activite'],
            'type' => $ligne['type_activite_id'], 'cle' => $ligne['cle'],
        ]);
        $activiteId = (int) $requete->fetchColumn();
        $requete->closeCursor();
        journaliserChangement($pdo, 'activite', ['id' => $activiteId], null);
        $action = 'CREATION';
    } elseif (memesValeurs($existante, $ligne, $ligne['type_activite_id'] !== null ? (int) $ligne['type_activite_id'] : null)) {
        $activiteId = (int) $existante['id'];
        $action = 'IDENTIQUE';
    } else {
        $activiteId = (int) $existante['id'];
        $avant = ligneJournal($pdo, 'activite', ['id' => $activiteId]);
        $requete = $pdo->prepare(
            'UPDATE activite SET titre = :titre, description = :description, date_activite = :date,
                                 type_activite_id = :type, mis_a_jour_le = NOW()
             WHERE id = :id'
        );
        $requete->execute([
            'titre' => $ligne['titre'], 'description' => $ligne['description'], 'date' => $ligne['date_activite'],
            'type' => $ligne['type_activite_id'], 'id' => $activiteId,
        ]);
        journaliserChangement($pdo, 'activite', ['id' => $activiteId], $avant);
        $action = 'MISE_A_JOUR';
    }

    // Les anciennes valeurs ne sont gardées que pour une mise à jour : l'annulation les remettra.
    $requete = $pdo->prepare(
        'UPDATE import_ligne SET action = :action, activite_id = :activite,
                ancien_titre = :titre, ancienne_description = :description, ancienne_date = :date,
                ancien_type_activite_id = :type
         WHERE id = :id'
    );
    $miseAJour = $action === 'MISE_A_JOUR';
    $requete->execute([
        'action' => $action,
        'activite' => $activiteId,
        'titre' => $miseAJour ? $existante['titre'] : null,
        'description' => $miseAJour ? $existante['description'] : null,
        'date' => $miseAJour ? $existante['date_activite'] : null,
        'type' => $miseAJour ? $existante['type_activite_id'] : null,
        'id' => $ligne['id'],
    ]);
    return $action;
}

/** Alerte chaque personnel dont le dossier a reçu des enseignements importés, pour qu'il les contrôle. */
function prevenirPersonnelsConcernes(PDO $pdo, array $nombreParPersonnel, string $nomFichier): void
{
    $requete = $pdo->prepare(
        "INSERT INTO notification (personnel_id, titre, message, type_notification)
         VALUES (:personnel, 'Enseignements importés dans votre dossier', :message, 'IMPORT')"
    );
    foreach ($nombreParPersonnel as $personnelId => $nombre) {
        $requete->execute([
            'personnel' => $personnelId,
            'message' => ($nombre === 1 ? '1 enseignement a été ajouté ou mis à jour' : $nombre . ' enseignements ont été ajoutés ou mis à jour')
                . " dans votre dossier par l'import « $nomFichier ». Contrôlez-les dans « Mes imports », "
                . 'complétez-les si besoin, puis soumettez-les depuis « Mon dossier ».',
        ]);
    }
}

/**
 * Valide un import prévisualisé : les lignes sans erreur bloquante sont enregistrées, tout ou rien.
 * Renvoie le compte rendu ['CREATION' => n, 'MISE_A_JOUR' => n, 'IDENTIQUE' => n, 'ignorees' => n],
 * ou null si l'import n'est pas (ou plus) en attente de validation.
 */
function validerImport(PDO $pdo, int $importId): ?array
{
    $pdo->beginTransaction();
    $avant = ligneJournal($pdo, 'import_fichier', ['id' => $importId]);
    // La condition sur le statut empêche de valider deux fois le même import (double clic, deux onglets).
    $requete = $pdo->prepare(
        "UPDATE import_fichier SET statut = 'VALIDE', valide_le = NOW() WHERE id = :id AND statut = 'PREVISUALISE'"
    );
    $requete->execute(['id' => $importId]);
    if ($requete->rowCount() === 0) {
        $pdo->rollBack();
        return null;
    }

    $compteRendu = ['CREATION' => 0, 'MISE_A_JOUR' => 0, 'IDENTIQUE' => 0, 'ignorees' => 0];
    $nombreParPersonnel = [];
    $requete = $pdo->prepare('SELECT * FROM import_ligne WHERE import_id = :id ORDER BY numero');
    $requete->execute(['id' => $importId]);
    foreach ($requete->fetchAll() as $ligne) {
        $action = $ligne['bloquante'] ? null : enregistrerActiviteImportee($pdo, $ligne);
        if ($action === null) {
            $compteRendu['ignorees']++;
            continue;
        }
        $compteRendu[$action]++;
        if ($action !== 'IDENTIQUE') {
            $personnelId = (int) $ligne['personnel_id'];
            $nombreParPersonnel[$personnelId] = ($nombreParPersonnel[$personnelId] ?? 0) + 1;
        }
    }

    $import = ligneJournal($pdo, 'import_fichier', ['id' => $importId]);
    if ($import['nature'] === 'ENSEIGNEMENT') {
        prevenirPersonnelsConcernes($pdo, $nombreParPersonnel, $import['nom_fichier']);
    }
    journaliserChangement($pdo, 'import_fichier', ['id' => $importId], $avant);
    $pdo->commit();
    return $compteRendu;
}

/** Lignes d'un import validé qui ont créé ou modifié une activité encore présente. */
function lignesAAnnuler(PDO $pdo, int $importId): array
{
    $requete = $pdo->prepare(
        "SELECT l.*, a.date_activite AS date_actuelle, a.personnel_id AS personnel_actuel
         FROM import_ligne l
         JOIN activite a ON a.id = l.activite_id
         WHERE l.import_id = :id AND l.action IN ('CREATION', 'MISE_A_JOUR')
         ORDER BY l.numero"
    );
    $requete->execute(['id' => $importId]);
    return $requete->fetchAll();
}

/** Import validé plus tard et toujours en place qui a mis à jour (ou retrouvé) une activité de cet import, ou null. */
function importPlusRecentSurLesMemesDonnees(PDO $pdo, int $importId): ?array
{
    $requete = $pdo->prepare(
        "SELECT i.id, i.nom_fichier, i.valide_le
         FROM import_ligne l
         JOIN import_ligne autre ON autre.activite_id = l.activite_id AND autre.import_id <> l.import_id
         JOIN import_fichier i ON i.id = autre.import_id
         WHERE l.import_id = :id1 AND l.action IN ('CREATION', 'MISE_A_JOUR') AND i.statut = 'VALIDE'
           AND i.valide_le > (SELECT valide_le FROM import_fichier WHERE id = :id2)
         ORDER BY i.valide_le DESC
         LIMIT 1"
    );
    $requete->execute(['id1' => $importId, 'id2' => $importId]);
    $import = $requete->fetch();
    $requete->closeCursor();
    return $import ?: null;
}

/**
 * Annule un import validé : les activités qu'il a créées sont supprimées, celles qu'il a mises à jour
 * retrouvent leurs anciennes valeurs. Refusé en entier si l'une de ces données est dans la période d'une
 * campagne close (gelée). Renvoie un message d'erreur, ou null si l'annulation est faite.
 */
function annulerImport(PDO $pdo, int $importId): ?string
{
    $avant = ligneJournal($pdo, 'import_fichier', ['id' => $importId]);
    if ($avant === null || $avant['statut'] !== 'VALIDE') {
        return t('import.annulation_import_non_valide');
    }
    $lignes = lignesAAnnuler($pdo, $importId);

    // On vérifie tout avant de toucher à quoi que ce soit : l'annulation se fait en entier, ou pas du tout.
    // Les imports s'annulent du plus récent au plus ancien : si un import validé après celui-ci a repris les
    // mêmes activités, il faut l'annuler d'abord (sinon son compte rendu parlerait d'activités disparues).
    $plusRecent = importPlusRecentSurLesMemesDonnees($pdo, $importId);
    if ($plusRecent !== null) {
        return t('import.annulation_import_plus_recent', [
            '%fichier%' => $plusRecent['nom_fichier'],
            '%date%' => dateHeureFr($plusRecent['valide_le']),
        ]);
    }
    foreach ($lignes as $ligne) {
        $dates = [$ligne['date_actuelle']];
        if ($ligne['action'] === 'MISE_A_JOUR' && $ligne['ancienne_date'] !== null) {
            $dates[] = $ligne['ancienne_date'];
        }
        foreach ($dates as $date) {
            $campagne = campagneGelantLaPeriode($pdo, $date, (int) $ligne['personnel_actuel']);
            if ($campagne !== null) {
                return t('import.annulation_periode_close', [
                    '%campagne%' => $campagne['titre'],
                    '%debut%' => dateFr($campagne['date_debut']),
                    '%fin%' => dateFr($campagne['date_fin']),
                    '%ligne%' => $ligne['numero'],
                ]);
            }
        }
    }

    $pdo->beginTransaction();
    // La condition sur le statut empêche d'annuler deux fois le même import.
    $requete = $pdo->prepare(
        "UPDATE import_fichier SET statut = 'ANNULE', annule_le = NOW() WHERE id = :id AND statut = 'VALIDE'"
    );
    $requete->execute(['id' => $importId]);
    if ($requete->rowCount() === 0) {
        $pdo->rollBack();
        return t('import.annulation_deja_annule');
    }
    foreach ($lignes as $ligne) {
        $activiteId = (int) $ligne['activite_id'];
        $avantActivite = ligneJournal($pdo, 'activite', ['id' => $activiteId]);
        if ($ligne['action'] === 'CREATION') {
            $requete = $pdo->prepare('DELETE FROM activite WHERE id = :id');
            $requete->execute(['id' => $activiteId]);
        } else {
            $requete = $pdo->prepare(
                'UPDATE activite SET titre = :titre, description = :description, date_activite = :date,
                                     type_activite_id = :type, mis_a_jour_le = NOW()
                 WHERE id = :id'
            );
            $requete->execute([
                'titre' => $ligne['ancien_titre'], 'description' => $ligne['ancienne_description'],
                'date' => $ligne['ancienne_date'], 'type' => $ligne['ancien_type_activite_id'], 'id' => $activiteId,
            ]);
        }
        journaliserChangement($pdo, 'activite', ['id' => $activiteId], $avantActivite);
    }
    journaliserChangement($pdo, 'import_fichier', ['id' => $importId], $avant);
    $pdo->commit();
    return null;
}

/** Abandonne un import encore en prévisualisation : il est supprimé avec son rapport (rien n'avait été enregistré). */
function abandonnerImport(PDO $pdo, int $importId): bool
{
    $avant = ligneJournal($pdo, 'import_fichier', ['id' => $importId]);
    $requete = $pdo->prepare("DELETE FROM import_fichier WHERE id = :id AND statut = 'PREVISUALISE'");
    $requete->execute(['id' => $importId]);
    if ($requete->rowCount() === 0) {
        return false;
    }
    journaliserChangement($pdo, 'import_fichier', ['id' => $importId], $avant);
    return true;
}

// ---------- Consultation ----------

/** Un import, avec le nom de la personne qui l'a fait et de celle dont il concerne les publications. */
function trouverImport(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT i.*, p.prenom, p.nom, p.nom_usage,
                c.prenom AS pour_prenom, c.nom AS pour_nom, c.nom_usage AS pour_nom_usage
         FROM import_fichier i
         JOIN personnel p ON p.id = i.importe_par
         LEFT JOIN personnel c ON c.id = i.pour_personnel_id
         WHERE i.id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

function lignesImport(PDO $pdo, int $importId): array
{
    $requete = $pdo->prepare(
        'SELECT l.*, p.prenom, p.nom, p.nom_usage, t.libelle AS type_libelle
         FROM import_ligne l
         LEFT JOIN personnel p ON p.id = l.personnel_id
         LEFT JOIN type_activite t ON t.id = l.type_activite_id
         WHERE l.import_id = :id
         ORDER BY l.numero'
    );
    $requete->execute(['id' => $importId]);
    return $requete->fetchAll();
}

/** Nombre de lignes par résultat, pour l'en-tête du rapport. */
function resumeImport(array $lignes): array
{
    $resume = ['total' => count($lignes), 'bloquantes' => 0, 'avertissements' => 0,
               'CREATION' => 0, 'MISE_A_JOUR' => 0, 'IDENTIQUE' => 0];
    foreach ($lignes as $ligne) {
        if ($ligne['bloquante']) {
            $resume['bloquantes']++;
            continue;
        }
        if ($ligne['anomalie'] !== null) {
            $resume['avertissements']++;
        }
        if ($ligne['action'] !== null) {
            $resume[$ligne['action']]++;
        }
    }
    return $resume;
}

/** Colonnes communes des listes d'imports : nombre de lignes et de lignes en erreur. */
const COLONNES_LISTE_IMPORTS = 'i.id, i.nature, i.nom_fichier, i.statut, i.cree_le, i.valide_le, i.annule_le,
        p.prenom, p.nom, p.nom_usage,
        (SELECT COUNT(*) FROM import_ligne l WHERE l.import_id = i.id) AS nb_lignes,
        (SELECT COUNT(*) FROM import_ligne l WHERE l.import_id = i.id AND l.bloquante) AS nb_erreurs';

/** Imports des publications d'une personne, du plus récent au plus ancien. */
function importsPublicationsDe(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT ' . COLONNES_LISTE_IMPORTS . "
         FROM import_fichier i JOIN personnel p ON p.id = i.importe_par
         WHERE i.nature = 'PUBLICATION' AND i.pour_personnel_id = :personnel
         ORDER BY i.cree_le DESC, i.id DESC"
    );
    $requete->execute(['personnel' => $personnelId]);
    return $requete->fetchAll();
}

function importsEnseignement(PDO $pdo): array
{
    return $pdo->query(
        'SELECT ' . COLONNES_LISTE_IMPORTS . "
         FROM import_fichier i JOIN personnel p ON p.id = i.importe_par
         WHERE i.nature = 'ENSEIGNEMENT'
         ORDER BY i.cree_le DESC, i.id DESC"
    )->fetchAll();
}

/** Activités du dossier de la personne créées par un import (publications et enseignements). */
function activitesImportees(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT a.id, a.titre, a.date_activite, a.statut, t.libelle AS type_libelle
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.personnel_id = :personnel AND a.cle_import IS NOT NULL
         ORDER BY a.date_activite DESC, a.id DESC'
    );
    $requete->execute(['personnel' => $personnelId]);
    return $requete->fetchAll();
}

// ---------- Contrôle et complément par la personne ----------

/** Activité importée que la personne peut encore compléter : la sienne, et toujours en brouillon. */
function activiteImporteeACompleter(PDO $pdo, int $activiteId, int $personnelId): ?array
{
    $requete = $pdo->prepare(
        "SELECT a.*, t.libelle AS type_libelle FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.id = :id AND a.personnel_id = :personnel AND a.cle_import IS NOT NULL AND a.statut = 'brouillon'"
    );
    $requete->execute(['id' => $activiteId, 'personnel' => $personnelId]);
    return $requete->fetch() ?: null;
}

/** Enregistre les corrections de la personne sur une activité importée (refusé si la période est gelée). */
function completerActiviteImportee(PDO $pdo, array $activite, string $titre, string $date, ?string $description): void
{
    $personnelId = (int) $activite['personnel_id'];
    verifierPeriodeModifiable($pdo, $activite['date_activite'], $personnelId);
    verifierPeriodeModifiable($pdo, $date, $personnelId);
    $avant = ligneJournal($pdo, 'activite', ['id' => (int) $activite['id']]);
    $requete = $pdo->prepare(
        'UPDATE activite SET titre = :titre, date_activite = :date, description = :description, mis_a_jour_le = NOW()
         WHERE id = :id'
    );
    $requete->execute(['titre' => $titre, 'date' => $date, 'description' => $description, 'id' => (int) $activite['id']]);
    journaliserChangement($pdo, 'activite', ['id' => (int) $activite['id']], $avant);
}

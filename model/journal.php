<?php
// model/journal.php
// Journal de traçabilité (US-01, §5.11 du sujet).
//
// Le journal est rempli par le code PHP :
// - chaque fonction du modèle qui crée, modifie ou supprime une ligne appelle journaliserChangement() ;
// - ouvrir le dossier d'une autre personne appelle journaliserConsultation().
// Une entrée contient l'auteur, la date, et la ligne avant et après la modification, écrites au format JSON.

/** Durée de conservation du journal, en jours (un an), annoncée sur la page « Données personnelles ». */
const DUREE_CONSERVATION_JOURNAL_JOURS = 365;

/** Nombre maximal de lignes affichées sur la page du journal. */
const LIMITE_AFFICHAGE_JOURNAL = 200;

const ACTIONS_JOURNAL = [
    'CREATION'     => 'Création',
    'MODIFICATION' => 'Modification',
    'SUPPRESSION'  => 'Suppression',
    'CONSULTATION' => 'Consultation',
];

/** Libellé lisible de chaque élément suivi (nom de la table, ou type de dossier consulté). */
const OBJETS_JOURNAL = [
    'personnel'                   => 'Profil',
    'personnel_role'              => "Rôle d'un profil",
    'personnel_statut_historique' => 'Historique de statut',
    'personnel_nom_usage_historique' => "Historique de nom d'usage",
    'personnel_quotite_historique' => 'Historique de quotité',
    'role'                        => 'Rôle',
    'permission'                  => 'Permission',
    'role_permission'             => 'Grille des droits',
    'delegation_droit'            => 'Délégation',
    'activite'                    => 'Activité',
    'activite_participant'        => 'Participation',
    'fusion_activite'             => "Fusion d'une activité en double",
    'campagne'                    => 'Campagne',
    'campagne_reouverture'        => 'Réouverture de campagne',
    'entite'                      => 'Entité du laboratoire',
    'personnel_rattachement'      => 'Rattachement à un groupe',
    'responsabilite'              => "Responsabilité sur une entité",
    'structure'                   => 'Structure',
    'type_activite'               => "Type d'activité",
    'gabarit'                     => 'Gabarit',
    'import_fichier'              => 'Import de données',
    'reglage_relance'             => 'Réglages des relances',
    'appel_projets'               => "Appel à projets",
    'categorie_activite'          => "Catégorie du catalogue d'activités",
    'type_activite_champ'         => "Champ d'un type d'activité",
    'gabarit_version'             => 'Version de gabarit',
];

/**
 * Retient qui agit pendant cette requête : cette personne sera l'auteur des entrées du journal.
 * null = action automatique (par exemple, la révocation d'une délégation arrivée à échéance).
 */
function definirAuteurJournal(?int $personnelId): void
{
    $GLOBALS['auteur_journal'] = $personnelId;
}

/** Auteur des entrées du journal pour la requête en cours (null = action automatique). */
function auteurJournal(): ?int
{
    return $GLOBALS['auteur_journal'] ?? null;
}

/**
 * Ligne actuelle d'une table, retrouvée par sa clé : ['id' => 3], ou ['role_id' => 1, 'permission_id' => 2].
 * Renvoie null si la ligne n'existe pas. Le hachage du mot de passe n'est jamais gardé.
 */
function ligneJournal(PDO $pdo, string $table, array $cle): ?array
{
    // Un nom de table ou de colonne ne peut pas être un paramètre de requête préparée :
    // on n'accepte donc que les tables suivies par le journal, et des noms de colonnes simples.
    if (!isset(OBJETS_JOURNAL[$table])) {
        throw new InvalidArgumentException("Table non suivie par le journal : $table");
    }
    $conditions = [];
    foreach (array_keys($cle) as $colonne) {
        if (!preg_match('/^[a-z_]+$/', $colonne)) {
            throw new InvalidArgumentException("Nom de colonne invalide : $colonne");
        }
        $conditions[] = "$colonne = :$colonne";
    }

    $requete = $pdo->prepare("SELECT * FROM $table WHERE " . implode(' AND ', $conditions));
    $requete->execute($cle);
    $ligne = $requete->fetch();
    $requete->closeCursor();
    if (!$ligne) {
        return null;
    }
    unset($ligne['password_hash']);
    return $ligne;
}

/**
 * Enregistre ce qui est arrivé à une ligne. $avant est la ligne lue avec ligneJournal() juste avant
 * la requête (null pour une création) ; la ligne d'après est relue ici :
 * - pas de ligne avant, une ligne après : CREATION ;
 * - une ligne avant et une ligne après, différentes : MODIFICATION (rien n'est écrit si rien n'a changé) ;
 * - une ligne avant, plus rien après : SUPPRESSION.
 */
function journaliserChangement(PDO $pdo, string $table, array $cle, ?array $avant): void
{
    $apres = ligneJournal($pdo, $table, $cle);
    if ($avant === null && $apres === null) {
        return;
    }
    if ($avant !== null && $apres !== null && $avant == $apres) {
        return;
    }

    if ($avant === null) {
        $action = 'CREATION';
    } elseif ($apres === null) {
        $action = 'SUPPRESSION';
    } else {
        $action = 'MODIFICATION';
    }
    ajouterAuJournal($pdo, $action, $table, isset($cle['id']) ? (int) $cle['id'] : null, $avant, $apres, auteurJournal());
}

/** Trace la consultation du dossier d'une personne (profil, activité). */
function journaliserConsultation(PDO $pdo, int $auteurId, string $objet, int $objetId): void
{
    ajouterAuJournal($pdo, 'CONSULTATION', $objet, $objetId, null, null, $auteurId);
}

/** Ajoute une entrée au journal. Les lignes avant et après sont écrites au format JSON (json_encode). */
function ajouterAuJournal(PDO $pdo, string $action, string $objet, ?int $objetId, ?array $avant, ?array $apres, ?int $auteurId): void
{
    $requete = $pdo->prepare(
        'INSERT INTO journal (auteur_id, action, objet, objet_id, valeur_precedente, valeur_nouvelle)
         VALUES (:auteur, :action, :objet, :objet_id, :avant, :apres)'
    );
    $requete->execute([
        'auteur' => $auteurId,
        'action' => $action,
        'objet' => $objet,
        'objet_id' => $objetId,
        'avant' => $avant === null ? null : json_encode($avant, JSON_UNESCAPED_UNICODE),
        'apres' => $apres === null ? null : json_encode($apres, JSON_UNESCAPED_UNICODE),
    ]);
}

/** Supprime les entrées plus anciennes que la durée de conservation (appelée à chaque requête). */
function purgerJournal(PDO $pdo): void
{
    // La date limite est calculée en PHP : la requête reste un simple DELETE avec un paramètre.
    $limite = date('Y-m-d', strtotime('-' . DUREE_CONSERVATION_JOURNAL_JOURS . ' days'));
    $requete = $pdo->prepare('DELETE FROM journal WHERE date_action < :limite');
    $requete->execute(['limite' => $limite]);
}

/**
 * Dernières entrées du journal, les plus récentes d'abord.
 * $filtres : ['action' => code de ACTIONS_JOURNAL ou '', 'objet' => clé de OBJETS_JOURNAL ou ''].
 * Les valeurs JSON sont décodées en tableaux PHP.
 */
function lireJournal(PDO $pdo, array $filtres, int $limite = LIMITE_AFFICHAGE_JOURNAL): array
{
    $conditions = [];
    $parametres = [];
    if (isset(ACTIONS_JOURNAL[$filtres['action'] ?? ''])) {
        $conditions[] = 'j.action = :action';
        $parametres['action'] = $filtres['action'];
    }
    if (isset(OBJETS_JOURNAL[$filtres['objet'] ?? ''])) {
        $conditions[] = 'j.objet = :objet';
        $parametres['objet'] = $filtres['objet'];
    }

    $requete = $pdo->prepare(
        'SELECT j.id, j.date_action, j.auteur_id, j.action, j.objet, j.objet_id,
                j.valeur_precedente, j.valeur_nouvelle,
                p.prenom, p.nom, p.nom_usage, p.identifiant_scientifique
         FROM journal j
         LEFT JOIN personnel p ON p.id = j.auteur_id'
        . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '')
        . ' ORDER BY j.date_action DESC, j.id DESC LIMIT ' . max(1, $limite)
    );
    $requete->execute($parametres);

    $lignes = $requete->fetchAll();
    foreach ($lignes as &$ligne) {
        $ligne['valeur_precedente'] = decoderValeurJournal($ligne['valeur_precedente']);
        $ligne['valeur_nouvelle'] = decoderValeurJournal($ligne['valeur_nouvelle']);
    }
    return $lignes;
}

/** Une valeur JSON du journal devient un tableau PHP (null si absente ou illisible). */
function decoderValeurJournal($json): ?array
{
    if (!is_string($json) || $json === '') {
        return null;
    }
    $valeur = json_decode($json, true);
    return is_array($valeur) ? $valeur : null;
}

/**
 * Champs techniques qui changent à chaque modification : ils restent enregistrés dans le journal,
 * mais ne sont pas affichés dans la liste des changements, pour qu'elle reste lisible.
 */
const CHAMPS_TECHNIQUES_JOURNAL = ['mis_a_jour_le'];

/**
 * Ce qui a changé entre la valeur précédente et la nouvelle, champ par champ :
 * ['champ' => ['avant' => ..., 'apres' => ...]].
 * - Création : tous les champs, avec 'avant' à null.
 * - Suppression : tous les champs, avec 'apres' à null.
 * - Modification : seulement les champs dont la valeur a changé (hors champs techniques).
 */
function differencesJournal(?array $avant, ?array $apres): array
{
    $differences = [];
    $champs = array_unique(array_merge(array_keys($avant ?? []), array_keys($apres ?? [])));
    foreach ($champs as $champ) {
        $ancienne = $avant[$champ] ?? null;
        $nouvelle = $apres[$champ] ?? null;
        if ($avant !== null && $apres !== null
            && ($ancienne === $nouvelle || in_array($champ, CHAMPS_TECHNIQUES_JOURNAL, true))) {
            continue;
        }
        $differences[$champ] = ['avant' => $ancienne, 'apres' => $nouvelle];
    }
    return $differences;
}

/** Valeur d'un champ du journal prête à afficher (texte court, une seule ligne). */
function texteValeurJournal($valeur, int $longueurMax = 80): string
{
    if ($valeur === null) {
        return t('journal.valeur_vide');
    }
    if (is_bool($valeur)) {
        return $valeur ? t('journal.oui') : t('journal.non');
    }
    if (is_array($valeur)) {
        $valeur = json_encode($valeur, JSON_UNESCAPED_UNICODE);
    }
    $texte = preg_replace('/\s+/u', ' ', (string) $valeur);
    return mb_strimwidth($texte, 0, $longueurMax, '…', 'UTF-8');
}

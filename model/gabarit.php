<?php
// model/gabarit.php
// US-23 : gabarits documentaires versionnés.
//
// - un fichier de gabarit (JSON) se charge depuis l'application : il reste en BROUILLON tant qu'il n'est pas activé ;
// - avant l'activation, le gabarit est vérifié (JSON valide, titre, objet, rubriques, types d'activité qui existent) :
//   un gabarit invalide ou corrompu n'est jamais activé et l'erreur est expliquée ;
// - activer une version archive l'ancienne : elle reste consultable et sert aux bilans rétroactifs
//   (une période terminée avant l'activation est générée avec la version qui était active à ce moment-là) ;
// - la correspondance entre types d'activité et rubriques se modifie depuis l'application : elle crée une nouvelle version.
// Tant qu'un gabarit n'a aucune version, c'est sa mise en page d'origine (ANNEXES_CARRIERE dans model/rapport.php) qui sert.

require_once __DIR__ . '/rapport.php';
require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/catalogue.php';

/** Taille maximale d'un fichier de gabarit, en octets. */
const TAILLE_MAX_GABARIT = 200 * 1024;

const STATUTS_VERSION_GABARIT = [
    'BROUILLON' => 'Brouillon (pas encore activé)',
    'ACTIF'     => 'Version active',
    'ARCHIVE'   => 'Archivée',
];

// ---------- Lecture ----------

/** Tous les gabarits, avec le numéro de leur version active et leur nombre de versions. */
function gabaritsPourAdmin(PDO $pdo): array
{
    $gabarits = $pdo->query(
        'SELECT g.id, g.code, g.libelle, g.statut_requis, g.description, g.annexe,
                (SELECT COUNT(*) FROM gabarit_version v WHERE v.gabarit_id = g.id) AS nb_versions,
                (SELECT v.numero FROM gabarit_version v WHERE v.gabarit_id = g.id AND v.statut = \'ACTIF\') AS version_active,
                (SELECT COUNT(*) FROM gabarit_version v WHERE v.gabarit_id = g.id AND v.statut = \'BROUILLON\') AS nb_brouillons
         FROM gabarit g
         ORDER BY g.libelle, g.code'
    )->fetchAll();
    return $gabarits;
}

function gabaritParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare('SELECT id, code, libelle, statut_requis, description, annexe FROM gabarit WHERE id = :id');
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

/** Versions d'un gabarit, de la plus récente à la plus ancienne (le contenu du fichier n'est pas renvoyé). */
function versionsGabarit(PDO $pdo, int $gabaritId): array
{
    $requete = $pdo->prepare(
        'SELECT v.id, v.gabarit_id, v.numero, v.nom_fichier, v.titre, v.statut, v.cree_le, v.actif_depuis, v.archive_le,
                p.nom AS auteur_nom, p.prenom AS auteur_prenom
         FROM gabarit_version v
         LEFT JOIN personnel p ON p.id = v.cree_par
         WHERE v.gabarit_id = :gabarit
         ORDER BY v.numero DESC'
    );
    $requete->execute(['gabarit' => $gabaritId]);
    return $requete->fetchAll();
}

function versionGabaritParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, gabarit_id, numero, nom_fichier, contenu, titre, objet, statut, cree_le, cree_par, actif_depuis, archive_le
         FROM gabarit_version WHERE id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

/** Codes des types d'activité qui existent : code => id. */
function typesParCodeActivite(PDO $pdo): array
{
    $types = [];
    foreach ($pdo->query('SELECT id, code FROM type_activite') as $ligne) {
        $types[$ligne['code']] = (int) $ligne['id'];
    }
    return $types;
}

// ---------- Création et chargement ----------

/** Contrôle les valeurs saisies pour un nouveau gabarit. Renvoie les erreurs, une par champ du formulaire. */
function erreursNouveauGabarit(PDO $pdo, array $v): array
{
    $erreurs = [];
    if (preg_match('/^[A-Z][A-Z0-9_]{1,49}$/', $v['code']) !== 1) {
        $erreurs['code'] = 'Le code doit commencer par une lettre majuscule et ne contenir que des majuscules, '
            . 'des chiffres et des tirets bas (2 à 50 caractères).';
    } else {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM gabarit WHERE code = :code');
        $requete->execute(['code' => $v['code']]);
        if ((int) $requete->fetchColumn() > 0) {
            $erreurs['code'] = 'Ce code est déjà utilisé par un autre gabarit.';
        }
    }
    if ($v['libelle'] === '') {
        $erreurs['libelle'] = 'Le nom du gabarit est obligatoire.';
    } elseif (tropLong($v['libelle'], 255)) {
        $erreurs['libelle'] = 'Le nom du gabarit ne doit pas dépasser 255 caractères.';
    }
    if ($v['statut_requis'] === '') {
        $erreurs['statut_requis'] = 'Le statut concerné est obligatoire.';
    } elseif (tropLong($v['statut_requis'], 100)) {
        $erreurs['statut_requis'] = 'Le statut ne doit pas dépasser 100 caractères.';
    }
    if (tropLong($v['description'], 1000)) {
        $erreurs['description'] = 'La description ne doit pas dépasser 1000 caractères.';
    }
    return $erreurs;
}

/** Crée un gabarit (sans version : il n'a pas encore de mise en page). Renvoie son id. */
function creerGabarit(PDO $pdo, array $v): int
{
    return dansTransaction($pdo, function () use ($pdo, $v): int {
        $requete = $pdo->prepare(
            'INSERT INTO gabarit (code, libelle, statut_requis, description)
             VALUES (:code, :libelle, :statut, :description) RETURNING id'
        );
        $requete->execute([
            'code' => $v['code'], 'libelle' => $v['libelle'], 'statut' => $v['statut_requis'],
            'description' => $v['description'] !== '' ? $v['description'] : null,
        ]);
        $id = (int) $requete->fetchColumn();
        $requete->closeCursor();
        journaliserChangement($pdo, 'gabarit', ['id' => $id], null);
        return $id;
    });
}

/**
 * Charge un fichier de gabarit : il est gardé en BROUILLON, sans être activé.
 * Le fichier n'est vérifié qu'à l'activation, mais un fichier vide, trop gros ou qui n'est pas du texte UTF-8
 * est refusé tout de suite (il ne pourrait pas être gardé en base).
 * Renvoie ['erreur' => ?string, 'version_id' => ?int].
 */
function chargerVersionGabarit(PDO $pdo, int $gabaritId, string $nomFichier, string $contenu, ?string $maintenant = null): array
{
    if (gabaritParId($pdo, $gabaritId) === null) {
        return ['erreur' => "Ce gabarit n'existe pas.", 'version_id' => null];
    }
    if ($contenu === '' || trim($contenu) === '') {
        return ['erreur' => 'Le fichier est vide.', 'version_id' => null];
    }
    if (strlen($contenu) > TAILLE_MAX_GABARIT) {
        return ['erreur' => 'Le fichier est trop gros (' . (TAILLE_MAX_GABARIT / 1024) . ' Ko au maximum).', 'version_id' => null];
    }
    if (!mb_check_encoding($contenu, 'UTF-8')) {
        return ['erreur' => "Le fichier est corrompu ou n'est pas encodé en UTF-8 : il ne peut pas être chargé.", 'version_id' => null];
    }
    if (str_contains($contenu, "\0")) {
        return ['erreur' => 'Le fichier est corrompu (il contient des octets nuls).', 'version_id' => null];
    }
    $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu) ?? $contenu;
    $nomFichier = mb_substr(preg_replace('/[^\p{L}\p{N}. _-]/u', '_', basename($nomFichier)) ?? '', 0, 200);

    $definition = lireDefinitionGabarit($contenu);
    $titre = is_array($definition) && isset($definition['titre']) && is_string($definition['titre'])
        ? mb_substr($definition['titre'], 0, 255) : null;
    $objet = is_array($definition) && isset($definition['objet']) && is_string($definition['objet'])
        ? $definition['objet'] : null;

    $versionId = dansTransaction($pdo, function () use ($pdo, $gabaritId, $nomFichier, $contenu, $titre, $objet, $maintenant): int {
        return creerLigneVersionGabarit($pdo, $gabaritId, $nomFichier, $contenu, $titre, $objet, 'BROUILLON', $maintenant);
    });
    return ['erreur' => null, 'version_id' => $versionId];
}

/** Insère une version de gabarit avec le numéro suivant. Renvoie son id. */
function creerLigneVersionGabarit(
    PDO $pdo,
    int $gabaritId,
    ?string $nomFichier,
    string $contenu,
    ?string $titre,
    ?string $objet,
    string $statut,
    ?string $maintenant
): int {
    $requete = $pdo->prepare('SELECT COALESCE(MAX(numero), 0) + 1 FROM gabarit_version WHERE gabarit_id = :gabarit');
    $requete->execute(['gabarit' => $gabaritId]);
    $numero = (int) $requete->fetchColumn();

    $requete = $pdo->prepare(
        'INSERT INTO gabarit_version (gabarit_id, numero, nom_fichier, contenu, titre, objet, statut, cree_le, cree_par)
         VALUES (:gabarit, :numero, :fichier, :contenu, :titre, :objet, :statut, :date, :auteur)
         RETURNING id'
    );
    $requete->execute([
        'gabarit' => $gabaritId, 'numero' => $numero, 'fichier' => $nomFichier, 'contenu' => $contenu,
        'titre' => $titre, 'objet' => $objet, 'statut' => $statut, 'date' => horodatage($maintenant),
        'auteur' => auteurJournal(),
    ]);
    $id = (int) $requete->fetchColumn();
    $requete->closeCursor();
    journaliserChangement($pdo, 'gabarit_version', ['id' => $id], null);
    return $id;
}

// ---------- Vérification ----------

/** Décode le contenu d'un fichier de gabarit. Renvoie le tableau décodé, ou null si ce n'est pas du JSON valide. */
function lireDefinitionGabarit(string $contenu): ?array
{
    try {
        $donnees = json_decode($contenu, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return null;
    }
    return is_array($donnees) ? $donnees : null;
}

/**
 * Vérifie le contenu d'un gabarit avant son activation.
 *
 * Format attendu : {"titre": "...", "objet": "...", "rubriques": [{"libelle": "...", "types": ["CODE", ...]}, ...]}
 * Règles : JSON valide ; titre et objet non vides ; au moins une rubrique ; libellés de rubriques non vides et
 * différents ; chaque code est celui d'un type d'activité qui existe ; un type n'est rangé que dans une rubrique.
 *
 * Renvoie ['erreurs' => string[], 'definition' => ?array]. « definition » (titre, objet, rubriques => [libellé => codes])
 * n'est renseignée que si le gabarit est valide.
 */
function verifierContenuGabarit(PDO $pdo, string $contenu): array
{
    $erreurs = [];
    if (strlen($contenu) > TAILLE_MAX_GABARIT) {
        return ['erreurs' => ['Le fichier est trop gros (' . (TAILLE_MAX_GABARIT / 1024) . ' Ko au maximum).'], 'definition' => null];
    }
    if (!mb_check_encoding($contenu, 'UTF-8')) {
        return ['erreurs' => ["Le fichier n'est pas encodé en UTF-8 : il est corrompu."], 'definition' => null];
    }
    $donnees = lireDefinitionGabarit($contenu);
    if ($donnees === null) {
        return [
            'erreurs' => ["Le fichier n'est pas un JSON valide (il est corrompu ou incomplet) : "
                . 'il faut un objet avec les clés « titre », « objet » et « rubriques ».'],
            'definition' => null,
        ];
    }
    if (array_is_list($donnees) && $donnees !== []) {
        return ['erreurs' => ["Le fichier doit contenir un objet JSON (avec « titre », « objet » et « rubriques »), pas une liste."], 'definition' => null];
    }

    $titre = $donnees['titre'] ?? null;
    if (!is_string($titre) || trim($titre) === '') {
        $erreurs[] = 'Le titre est manquant ou vide (clé « titre »).';
    } elseif (tropLong($titre, 255)) {
        $erreurs[] = 'Le titre ne doit pas dépasser 255 caractères.';
    }
    $objet = $donnees['objet'] ?? null;
    if (!is_string($objet) || trim($objet) === '') {
        $erreurs[] = "L'objet est manquant ou vide (clé « objet »).";
    } elseif (tropLong($objet, 2000)) {
        $erreurs[] = "L'objet ne doit pas dépasser 2000 caractères.";
    }

    $rubriquesBrutes = $donnees['rubriques'] ?? null;
    $rubriques = [];
    if (!is_array($rubriquesBrutes) || $rubriquesBrutes === [] || !array_is_list($rubriquesBrutes)) {
        $erreurs[] = 'Il faut au moins une rubrique (clé « rubriques », une liste).';
    } elseif (count($rubriquesBrutes) > 30) {
        $erreurs[] = 'Un gabarit ne peut pas avoir plus de 30 rubriques.';
    } else {
        $typesConnus = typesParCodeActivite($pdo);
        $codesVus = [];
        foreach ($rubriquesBrutes as $i => $rubrique) {
            $numero = $i + 1;
            $libelle = is_array($rubrique) ? ($rubrique['libelle'] ?? null) : null;
            $codes = is_array($rubrique) ? ($rubrique['types'] ?? null) : null;
            if (!is_string($libelle) || trim($libelle) === '') {
                $erreurs[] = "Rubrique $numero : le libellé est manquant ou vide.";
                continue;
            }
            $libelle = trim($libelle);
            if (tropLong($libelle, 255)) {
                $erreurs[] = "Rubrique $numero : le libellé ne doit pas dépasser 255 caractères.";
                continue;
            }
            if (mb_strtolower($libelle, 'UTF-8') === mb_strtolower(RUBRIQUE_AUTRES, 'UTF-8')) {
                $erreurs[] = "Rubrique $numero : « " . RUBRIQUE_AUTRES . ' » est réservée (elle reçoit automatiquement les types non rangés).';
                continue;
            }
            if (isset($rubriques[$libelle])) {
                $erreurs[] = "Rubrique $numero : le libellé « $libelle » est déjà utilisé par une autre rubrique.";
                continue;
            }
            if (!is_array($codes) || !array_is_list($codes)) {
                $erreurs[] = "Rubrique « $libelle » : la liste « types » est manquante.";
                continue;
            }
            $rubriques[$libelle] = [];
            foreach ($codes as $code) {
                if (!is_string($code) || !isset($typesConnus[$code])) {
                    $erreurs[] = "Rubrique « $libelle » : le type d'activité « " . (is_string($code) ? $code : json_encode($code))
                        . " » n'existe pas dans le catalogue.";
                    continue;
                }
                if (isset($codesVus[$code])) {
                    $erreurs[] = "Le type « $code » est rangé dans deux rubriques (« " . $codesVus[$code] . " » et « $libelle »).";
                    continue;
                }
                $codesVus[$code] = $libelle;
                $rubriques[$libelle][] = $code;
            }
        }
    }

    if ($erreurs !== []) {
        return ['erreurs' => $erreurs, 'definition' => null];
    }
    return [
        'erreurs' => [],
        'definition' => ['titre' => trim($titre), 'objet' => trim($objet), 'rubriques' => $rubriques],
    ];
}

// ---------- Activation, archivage ----------

/**
 * Active une version en brouillon après l'avoir vérifiée. L'ancienne version active est archivée.
 * Renvoie les erreurs (liste vide si la version est activée).
 */
function activerVersionGabarit(PDO $pdo, int $versionId, ?string $maintenant = null): array
{
    $version = versionGabaritParId($pdo, $versionId);
    if ($version === null) {
        return ["Cette version n'existe pas."];
    }
    if ($version['statut'] !== 'BROUILLON') {
        return ['Seule une version en brouillon peut être activée. Pour revenir à une ancienne mise en page, chargez à nouveau son fichier.'];
    }
    $verification = verifierContenuGabarit($pdo, (string) $version['contenu']);
    if ($verification['definition'] === null) {
        return $verification['erreurs'];
    }

    dansTransaction($pdo, function () use ($pdo, $version, $verification, $maintenant): void {
        $heure = horodatage($maintenant);
        $gabaritId = (int) $version['gabarit_id'];

        // L'ancienne version active passe en archive : elle reste consultable et sert aux bilans rétroactifs.
        $requete = $pdo->prepare("SELECT id FROM gabarit_version WHERE gabarit_id = :gabarit AND statut = 'ACTIF'");
        $requete->execute(['gabarit' => $gabaritId]);
        foreach ($requete->fetchAll() as $ancienne) {
            $avant = ligneJournal($pdo, 'gabarit_version', ['id' => (int) $ancienne['id']]);
            $archive = $pdo->prepare("UPDATE gabarit_version SET statut = 'ARCHIVE', archive_le = :date WHERE id = :id");
            $archive->execute(['date' => $heure, 'id' => (int) $ancienne['id']]);
            journaliserChangement($pdo, 'gabarit_version', ['id' => (int) $ancienne['id']], $avant);
        }

        $avant = ligneJournal($pdo, 'gabarit_version', ['id' => (int) $version['id']]);
        $definition = $verification['definition'];
        $active = $pdo->prepare(
            "UPDATE gabarit_version SET statut = 'ACTIF', actif_depuis = :date, titre = :titre, objet = :objet WHERE id = :id"
        );
        $active->execute([
            'date' => $heure, 'titre' => $definition['titre'], 'objet' => $definition['objet'], 'id' => (int) $version['id'],
        ]);
        journaliserChangement($pdo, 'gabarit_version', ['id' => (int) $version['id']], $avant);
        enregistrerRubriquesVersion($pdo, (int) $version['id'], $definition['rubriques']);
    });
    return [];
}

/** Écrit les rubriques d'une version et la correspondance avec les types d'activité (codes déjà vérifiés). */
function enregistrerRubriquesVersion(PDO $pdo, int $versionId, array $rubriques): void
{
    $typesConnus = typesParCodeActivite($pdo);
    $supprime = $pdo->prepare('DELETE FROM gabarit_rubrique WHERE gabarit_version_id = :version');
    $supprime->execute(['version' => $versionId]);

    $ordre = 0;
    foreach ($rubriques as $libelle => $codes) {
        $ordre++;
        $requete = $pdo->prepare(
            'INSERT INTO gabarit_rubrique (gabarit_version_id, ordre, libelle) VALUES (:version, :ordre, :libelle) RETURNING id'
        );
        $requete->execute(['version' => $versionId, 'ordre' => $ordre, 'libelle' => (string) $libelle]);
        $rubriqueId = (int) $requete->fetchColumn();
        $requete->closeCursor();
        foreach ($codes as $code) {
            $lien = $pdo->prepare(
                'INSERT INTO gabarit_rubrique_type (rubrique_id, gabarit_version_id, type_activite_id)
                 VALUES (:rubrique, :version, :type)'
            );
            $lien->execute(['rubrique' => $rubriqueId, 'version' => $versionId, 'type' => $typesConnus[$code]]);
        }
    }
}

/** Abandonne une version en brouillon (elle est supprimée). Une version active ou archivée est gardée. */
function abandonnerVersionGabarit(PDO $pdo, int $versionId): ?string
{
    $version = versionGabaritParId($pdo, $versionId);
    if ($version === null) {
        return "Cette version n'existe pas.";
    }
    if ($version['statut'] !== 'BROUILLON') {
        return "Seule une version en brouillon peut être abandonnée : une version active ou archivée est conservée pour les bilans rétroactifs.";
    }
    $avant = ligneJournal($pdo, 'gabarit_version', ['id' => $versionId]);
    dansTransaction($pdo, function () use ($pdo, $versionId, $avant): void {
        $requete = $pdo->prepare('DELETE FROM gabarit_version WHERE id = :id');
        $requete->execute(['id' => $versionId]);
        journaliserChangement($pdo, 'gabarit_version', ['id' => $versionId], $avant);
    });
    return null;
}

// ---------- Définition utilisée pour un rapport ----------

/** Nom de fichier d'un export à partir du code du gabarit et du numéro de version. */
function nomFichierGabarit(string $code, int $numero): string
{
    return strtolower(preg_replace('/[^A-Za-z0-9_]/', '_', $code) ?? 'gabarit') . '_v' . $numero;
}

/**
 * Définition d'une version (titre, objet, fichier, rubriques => codes de types), relue depuis les tables
 * gabarit_rubrique et gabarit_rubrique_type.
 */
function definitionVersion(PDO $pdo, array $version, string $codeGabarit): array
{
    $requete = $pdo->prepare(
        'SELECT r.id, r.libelle, t.code
         FROM gabarit_rubrique r
         LEFT JOIN gabarit_rubrique_type l ON l.rubrique_id = r.id
         LEFT JOIN type_activite t ON t.id = l.type_activite_id
         WHERE r.gabarit_version_id = :version
         ORDER BY r.ordre, t.code'
    );
    $requete->execute(['version' => (int) $version['id']]);
    $rubriques = [];
    foreach ($requete as $ligne) {
        $rubriques[$ligne['libelle']] ??= [];
        if ($ligne['code'] !== null) {
            $rubriques[$ligne['libelle']][] = $ligne['code'];
        }
    }
    return [
        'titre' => (string) $version['titre'],
        'objet' => (string) $version['objet'],
        'fichier' => nomFichierGabarit($codeGabarit, (int) $version['numero']),
        'rubriques' => $rubriques,
        'version' => (int) $version['numero'],
    ];
}

/** Version active d'un gabarit, ou null s'il n'en a pas. */
function versionActiveGabarit(PDO $pdo, int $gabaritId): ?array
{
    $requete = $pdo->prepare("SELECT id, numero, titre, objet, statut FROM gabarit_version WHERE gabarit_id = :gabarit AND statut = 'ACTIF'");
    $requete->execute(['gabarit' => $gabaritId]);
    return $requete->fetch() ?: null;
}

/**
 * Définition à utiliser pour un rapport qui se termine à la date donnée : la version qui était active ce jour-là.
 * Un bilan rétroactif utilise donc l'ancienne version, même si une nouvelle a été activée depuis.
 * Renvoie null s'il n'y avait aucune version active à cette date : c'est alors la mise en page d'origine du code qui sert.
 */
function definitionGabaritPourDate(PDO $pdo, array $gabarit, string $date): ?array
{
    $fin = $date . ' 23:59:59';
    $requete = $pdo->prepare(
        "SELECT id, numero, titre, objet, statut
         FROM gabarit_version
         WHERE gabarit_id = :gabarit AND statut IN ('ACTIF', 'ARCHIVE')
           AND actif_depuis <= :fin AND (archive_le IS NULL OR archive_le > :fin2)
         ORDER BY numero DESC"
    );
    $requete->execute(['gabarit' => (int) $gabarit['id'], 'fin' => $fin, 'fin2' => $fin]);
    $version = $requete->fetch();
    $requete->closeCursor();
    return $version ? definitionVersion($pdo, $version, (string) $gabarit['code']) : null;
}

/**
 * Ajoute au gabarit la mise en page de la version qui était active à la fin de la période
 * (clés « annexe_definition » et « version_gabarit »). Sans version, le gabarit est renvoyé tel quel.
 */
function appliquerVersionGabarit(PDO $pdo, ?array $gabarit, string $dateFin): ?array
{
    if ($gabarit === null || !isset($gabarit['id']) || !dateValide($dateFin)) {
        return $gabarit;
    }
    $definition = definitionGabaritPourDate($pdo, $gabarit, $dateFin);
    if ($definition !== null) {
        $gabarit['annexe_definition'] = $definition;
        $gabarit['version_gabarit'] = $definition['version'];
    }
    return $gabarit;
}

/**
 * Mise en page actuelle d'un gabarit : sa version active, sinon la mise en page d'origine du code (ANNEXES_CARRIERE),
 * sinon null (gabarit de rapport simple, sans rubriques).
 * Forme : ['titre', 'objet', 'rubriques' => [libellé => codes], 'version' => int|null].
 */
function definitionCourante(PDO $pdo, array $gabarit): ?array
{
    $active = versionActiveGabarit($pdo, (int) $gabarit['id']);
    if ($active !== null) {
        return definitionVersion($pdo, $active, (string) $gabarit['code']);
    }
    $origine = ANNEXES_CARRIERE[$gabarit['annexe'] ?? ''] ?? null;
    if ($origine === null) {
        return null;
    }
    return [
        'titre' => $origine['titre'],
        'objet' => $origine['objet'],
        'fichier' => $origine['fichier'],
        'rubriques' => $origine['rubriques'],
        'version' => null,
    ];
}

// ---------- Correspondance types d'activité / rubriques ----------

/** Rubrique de chaque type d'une définition : code du type => libellé de la rubrique. */
function rubriqueParCode(array $definition): array
{
    $parCode = [];
    foreach ($definition['rubriques'] as $libelle => $codes) {
        foreach ($codes as $code) {
            $parCode[$code] ??= (string) $libelle;
        }
    }
    return $parCode;
}

/**
 * Enregistre une nouvelle correspondance : $affectations = id du type => libellé de la rubrique ('' = aucune rubrique,
 * le type tombe dans « Autres activités »). Elle crée une nouvelle version, activée tout de suite ;
 * l'ancienne est archivée. Renvoie les erreurs (liste vide si c'est fait).
 */
function enregistrerCorrespondance(PDO $pdo, int $gabaritId, array $affectations, ?string $maintenant = null): array
{
    $gabarit = gabaritParId($pdo, $gabaritId);
    if ($gabarit === null) {
        return ["Ce gabarit n'existe pas."];
    }
    $courante = definitionCourante($pdo, $gabarit);
    if ($courante === null) {
        return ["Ce gabarit n'a pas encore de rubriques : chargez d'abord un fichier de gabarit."];
    }

    $codeParId = array_flip(typesParCodeActivite($pdo));
    $nouvelles = array_fill_keys(array_keys($courante['rubriques']), []);
    $erreurs = [];
    foreach ($affectations as $typeId => $libelle) {
        $typeId = (int) $typeId;
        if (!isset($codeParId[$typeId])) {
            $erreurs[] = "Un des types d'activité n'existe pas.";
            continue;
        }
        if ($libelle === '') {
            continue;
        }
        if (!array_key_exists($libelle, $nouvelles)) {
            $erreurs[] = "La rubrique « $libelle » n'existe pas dans ce gabarit.";
            continue;
        }
        $nouvelles[$libelle][] = $codeParId[$typeId];
    }
    if ($erreurs !== []) {
        return $erreurs;
    }
    foreach ($nouvelles as $libelle => $codes) {
        sort($codes);
        $nouvelles[$libelle] = $codes;
    }

    $contenu = json_encode(
        [
            'titre' => $courante['titre'],
            'objet' => $courante['objet'],
            'rubriques' => array_map(
                fn (string $libelle): array => ['libelle' => $libelle, 'types' => $nouvelles[$libelle]],
                array_keys($nouvelles)
            ),
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    $erreursActivation = [];
    dansTransaction($pdo, function () use ($pdo, $gabaritId, $contenu, $courante, $maintenant, &$erreursActivation): void {
        $versionId = creerLigneVersionGabarit(
            $pdo, $gabaritId, 'correspondance modifiée dans l\'application', $contenu,
            $courante['titre'], $courante['objet'], 'BROUILLON', $maintenant
        );
        $erreursActivation = activerVersionGabarit($pdo, $versionId, $maintenant);
    });
    return $erreursActivation;
}

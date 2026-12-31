<?php
// model/gabarit.php
// gabarits de documents avec leurs versions
// un fichier chargé reste en brouillon tant qu'on ne l'active pas
// on le vérifie avant l'activation
// activer une version archive l'ancienne qui sert encore aux bilans passés
// sans version on prend la mise en page d'origine du code

require_once __DIR__ . '/rapport.php';
require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/catalogue.php';

// taille max d'un fichier en octets
const TAILLE_MAX_GABARIT = 200 * 1024;

// statuts d'une version
const STATUTS_VERSION_GABARIT = [
    'BROUILLON' => 'Brouillon (pas encore activé)',
    'ACTIF'     => 'Version active',
    'ARCHIVE'   => 'Archivée',
];

// lecture

// tous les gabarits avec leur version active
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

// un gabarit par son id ou null
function gabaritParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare('SELECT id, code, libelle, statut_requis, description, annexe FROM gabarit WHERE id = :id');
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

// versions d'un gabarit sans le contenu du fichier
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

// une version avec son contenu ou null
function versionGabaritParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, gabarit_id, numero, nom_fichier, contenu, titre, objet, statut, cree_le, cree_par, actif_depuis, archive_le
         FROM gabarit_version WHERE id = :id'
    );
    $requete->execute(['id' => $id]);
    return $requete->fetch() ?: null;
}

// types d'activité sous la forme code vers id
function typesParCodeActivite(PDO $pdo): array
{
    $types = [];
    foreach ($pdo->query('SELECT id, code FROM type_activite') as $ligne) {
        $types[$ligne['code']] = (int) $ligne['id'];
    }
    return $types;
}

// création et chargement

// vérifie un nouveau gabarit
function erreursNouveauGabarit(PDO $pdo, array $v): array
{
    $erreurs = [];
    if (preg_match('/^[A-Z][A-Z0-9_]{1,49}$/', $v['code']) !== 1) {
        $erreurs['code'] = t('gabarit.erreur.code_format');
    } else {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM gabarit WHERE code = :code');
        $requete->execute(['code' => $v['code']]);
        if ((int) $requete->fetchColumn() > 0) {
            $erreurs['code'] = t('gabarit.erreur.code_pris');
        }
    }
    if ($v['libelle'] === '') {
        $erreurs['libelle'] = t('gabarit.erreur.libelle_obligatoire');
    } elseif (tropLong($v['libelle'], 255)) {
        $erreurs['libelle'] = t('gabarit.erreur.libelle_trop_long');
    }
    if ($v['statut_requis'] === '') {
        $erreurs['statut_requis'] = t('gabarit.erreur.statut_obligatoire');
    } elseif (tropLong($v['statut_requis'], 100)) {
        $erreurs['statut_requis'] = t('gabarit.erreur.statut_trop_long');
    }
    if (tropLong($v['description'], 1000)) {
        $erreurs['description'] = t('gabarit.erreur.description_trop_longue');
    }
    return $erreurs;
}

// crée un gabarit sans version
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

// charge un fichier en brouillon sans l'activer
function chargerVersionGabarit(PDO $pdo, int $gabaritId, string $nomFichier, string $contenu, ?string $maintenant = null): array
{
    // on refuse tout de suite un fichier vide trop gros ou pas en UTF-8
    if (gabaritParId($pdo, $gabaritId) === null) {
        return ['erreur' => t('gabarit.erreur.inexistant'), 'version_id' => null];
    }
    if ($contenu === '' || trim($contenu) === '') {
        return ['erreur' => t('gabarit.erreur.fichier_vide'), 'version_id' => null];
    }
    if (strlen($contenu) > TAILLE_MAX_GABARIT) {
        return ['erreur' => t('gabarit.erreur.fichier_trop_gros', ['%taille%' => TAILLE_MAX_GABARIT / 1024]), 'version_id' => null];
    }
    if (!mb_check_encoding($contenu, 'UTF-8')) {
        return ['erreur' => t('gabarit.erreur.fichier_encodage'), 'version_id' => null];
    }
    if (str_contains($contenu, "\0")) {
        return ['erreur' => t('gabarit.erreur.fichier_octets_nuls'), 'version_id' => null];
    }
    // on enlève le BOM et on nettoie le nom du fichier
    $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu) ?? $contenu;
    $nomFichier = mb_substr(preg_replace('/[^\p{L}\p{N}. _-]/u', '_', basename($nomFichier)) ?? '', 0, 200);

    // si le JSON se lit on garde son titre pour la liste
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

// insère une version avec le numéro suivant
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

// vérification

// décode le JSON ou null
function lireDefinitionGabarit(string $contenu): ?array
{
    try {
        $donnees = json_decode($contenu, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return null;
    }
    return is_array($donnees) ? $donnees : null;
}

// vérifie le contenu d'un gabarit avant de l'activer
// il faut un titre un objet et des rubriques avec des codes qui existent
// un type ne peut être que dans une rubrique
function verifierContenuGabarit(PDO $pdo, string $contenu): array
{
    // si on ne peut pas lire le fichier on s'arrête
    $erreurs = [];
    if (strlen($contenu) > TAILLE_MAX_GABARIT) {
        return ['erreurs' => [t('gabarit.erreur.fichier_trop_gros', ['%taille%' => TAILLE_MAX_GABARIT / 1024])], 'definition' => null];
    }
    if (!mb_check_encoding($contenu, 'UTF-8')) {
        return ['erreurs' => [t('gabarit.erreur.non_utf8')], 'definition' => null];
    }
    $donnees = lireDefinitionGabarit($contenu);
    if ($donnees === null) {
        return [
            'erreurs' => [t('gabarit.erreur.json_invalide')],
            'definition' => null,
        ];
    }
    if (array_is_list($donnees) && $donnees !== []) {
        return ['erreurs' => [t('gabarit.erreur.json_liste')], 'definition' => null];
    }

    $titre = $donnees['titre'] ?? null;
    if (!is_string($titre) || trim($titre) === '') {
        $erreurs[] = t('gabarit.erreur.titre_manquant');
    } elseif (tropLong($titre, 255)) {
        $erreurs[] = t('gabarit.erreur.titre_trop_long');
    }
    $objet = $donnees['objet'] ?? null;
    if (!is_string($objet) || trim($objet) === '') {
        $erreurs[] = t('gabarit.erreur.objet_manquant');
    } elseif (tropLong($objet, 2000)) {
        $erreurs[] = t('gabarit.erreur.objet_trop_long');
    }

    // entre 1 et 30 rubriques
    $rubriquesBrutes = $donnees['rubriques'] ?? null;
    $rubriques = [];
    if (!is_array($rubriquesBrutes) || $rubriquesBrutes === [] || !array_is_list($rubriquesBrutes)) {
        $erreurs[] = t('gabarit.erreur.rubrique_aucune');
    } elseif (count($rubriquesBrutes) > 30) {
        $erreurs[] = t('gabarit.erreur.rubriques_trop');
    } else {
        $typesConnus = typesParCodeActivite($pdo);
        $codesVus = [];
        foreach ($rubriquesBrutes as $i => $rubrique) {
            $numero = $i + 1;
            $libelle = is_array($rubrique) ? ($rubrique['libelle'] ?? null) : null;
            $codes = is_array($rubrique) ? ($rubrique['types'] ?? null) : null;
            if (!is_string($libelle) || trim($libelle) === '') {
                $erreurs[] = t('gabarit.erreur.rubrique_libelle_manquant', ['%n%' => $numero]);
                continue;
            }
            $libelle = trim($libelle);
            if (tropLong($libelle, 255)) {
                $erreurs[] = t('gabarit.erreur.rubrique_libelle_trop_long', ['%n%' => $numero]);
                continue;
            }
            if (mb_strtolower($libelle, 'UTF-8') === mb_strtolower(RUBRIQUE_AUTRES, 'UTF-8')) {
                $erreurs[] = t('gabarit.erreur.rubrique_reservee', ['%n%' => $numero, '%autres%' => RUBRIQUE_AUTRES]);
                continue;
            }
            if (isset($rubriques[$libelle])) {
                $erreurs[] = t('gabarit.erreur.rubrique_doublon', ['%n%' => $numero, '%libelle%' => $libelle]);
                continue;
            }
            if (!is_array($codes) || !array_is_list($codes)) {
                $erreurs[] = t('gabarit.erreur.rubrique_sans_types', ['%libelle%' => $libelle]);
                continue;
            }
            // chaque code doit exister et être dans une seule rubrique
            $rubriques[$libelle] = [];
            foreach ($codes as $code) {
                if (!is_string($code) || !isset($typesConnus[$code])) {
                    $codeLu = is_string($code) ? $code : json_encode($code);
                    $erreurs[] = t('gabarit.erreur.rubrique_type_inconnu', ['%libelle%' => $libelle, '%code%' => $codeLu]);
                    continue;
                }
                if (isset($codesVus[$code])) {
                    $erreurs[] = t('gabarit.erreur.type_deux_rubriques', ['%code%' => $code, '%premiere%' => $codesVus[$code], '%libelle%' => $libelle]);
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

// activation et archivage

// active un brouillon vérifié et archive l'ancienne version
function activerVersionGabarit(PDO $pdo, int $versionId, ?string $maintenant = null): array
{
    $version = versionGabaritParId($pdo, $versionId);
    if ($version === null) {
        return [t('gabarit.erreur.version_inexistante')];
    }
    if ($version['statut'] !== 'BROUILLON') {
        return [t('gabarit.erreur.activation_brouillon')];
    }
    $verification = verifierContenuGabarit($pdo, (string) $version['contenu']);
    if ($verification['definition'] === null) {
        return $verification['erreurs'];
    }

    dansTransaction($pdo, function () use ($pdo, $version, $verification, $maintenant): void {
        $heure = horodatage($maintenant);
        $gabaritId = (int) $version['gabarit_id'];

        // l'ancienne version passe en archive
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

// enregistre les rubriques d'une version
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

// abandonne un brouillon
function abandonnerVersionGabarit(PDO $pdo, int $versionId): ?string
{
    $version = versionGabaritParId($pdo, $versionId);
    if ($version === null) {
        return t('gabarit.erreur.version_inexistante');
    }
    if ($version['statut'] !== 'BROUILLON') {
        return t('gabarit.erreur.abandon_brouillon');
    }
    $avant = ligneJournal($pdo, 'gabarit_version', ['id' => $versionId]);
    dansTransaction($pdo, function () use ($pdo, $versionId, $avant): void {
        $requete = $pdo->prepare('DELETE FROM gabarit_version WHERE id = :id');
        $requete->execute(['id' => $versionId]);
        journaliserChangement($pdo, 'gabarit_version', ['id' => $versionId], $avant);
    });
    return null;
}

// définition pour un rapport

// nom du fichier d'un export
function nomFichierGabarit(string $code, int $numero): string
{
    return strtolower(preg_replace('/[^A-Za-z0-9_]/', '_', $code) ?? 'gabarit') . '_v' . $numero;
}

// définition d'une version relue depuis les tables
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

// version active ou null
function versionActiveGabarit(PDO $pdo, int $gabaritId): ?array
{
    $requete = $pdo->prepare("SELECT id, numero, titre, objet, statut FROM gabarit_version WHERE gabarit_id = :gabarit AND statut = 'ACTIF'");
    $requete->execute(['gabarit' => $gabaritId]);
    return $requete->fetch() ?: null;
}

// la version qui était active à la fin de la période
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

// ajoute au gabarit la mise en page de l'époque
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

// mise en page actuelle d'un gabarit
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

// correspondance types et rubriques

// rubrique de chaque type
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

// enregistre une nouvelle correspondance et crée une nouvelle version
function enregistrerCorrespondance(PDO $pdo, int $gabaritId, array $affectations, ?string $maintenant = null): array
{
    $gabarit = gabaritParId($pdo, $gabaritId);
    if ($gabarit === null) {
        return [t('gabarit.erreur.inexistant')];
    }
    $courante = definitionCourante($pdo, $gabarit);
    if ($courante === null) {
        return [t('gabarit.erreur.sans_rubriques')];
    }

    $codeParId = array_flip(typesParCodeActivite($pdo));
    $nouvelles = array_fill_keys(array_keys($courante['rubriques']), []);
    $erreurs = [];
    foreach ($affectations as $typeId => $libelle) {
        $typeId = (int) $typeId;
        if (!isset($codeParId[$typeId])) {
            $erreurs[] = t('gabarit.erreur.type_inexistant');
            continue;
        }
        if ($libelle === '') {
            continue;
        }
        if (!array_key_exists($libelle, $nouvelles)) {
            $erreurs[] = t('gabarit.erreur.rubrique_inexistante', ['%libelle%' => $libelle]);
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

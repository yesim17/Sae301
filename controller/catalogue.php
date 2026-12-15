<?php
// controller/catalogue.php
// US-23 : catalogue d'activités. Réservé à l'administrateur fonctionnel (permission CATALOGUE_ADMIN, vérifiée
// dans index.php). Les règles sont dans model/catalogue.php.

require_once __DIR__ . '/../model/catalogue.php';

/** Page d'ensemble : catégories (ajout, renommage, activation) et types regroupés par catégorie. */
function pageCatalogue(PDO $pdo): void
{
    $categories = categoriesCatalogue($pdo);
    $types = typesCatalogue($pdo);

    $parCategorie = [];
    foreach ($categories as $categorie) {
        $parCategorie[$categorie['libelle']] = [];
    }
    foreach ($types as $type) {
        $parCategorie[$type['categorie']][] = $type;
    }

    afficher('catalogue/index', [
        'categories' => $categories,
        'parCategorie' => $parCategorie,
    ]);
}

/** Ajoute une catégorie, ou renomme / active / désactive une catégorie existante. */
function enregistrerCategorieCatalogue(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    $erreur = enregistrerCategorie($pdo, $id, post('libelle'), post('est_active') === '1' || $id === 0);
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', $id === 0 ? 'Catégorie ajoutée.' : 'Catégorie enregistrée.');
    }
    rediriger('catalogue');
}

function lireFormulaireType(bool $creation): array
{
    return [
        'code' => $creation ? strtoupper(post('code')) : '',
        'libelle' => post('libelle'),
        'description' => post('description'),
        'categorie' => post('categorie'),
        'est_collectif' => post('est_collectif') === '1',
        'motif' => post('motif'),
    ];
}

function lireFormulaireChamp(): array
{
    $ordre = post('ordre');
    return [
        'nom' => post('nom'),
        'libelle' => post('libelle'),
        'format' => post('format'),
        'obligatoire' => post('obligatoire') === '1',
        'ordre' => $ordre === '' ? 0 : (ctype_digit($ordre) && strlen($ordre) <= 4 ? (int) $ordre : -1),
        'date_effet' => post('date_effet') !== '' ? post('date_effet') : date('Y-m-d'),
    ];
}

/** Création d'un type (sans id) ou page d'un type : ses informations, ses champs et son historique de versions. */
function pageTypeActivite(PDO $pdo): void
{
    $id = idDepuis(get('id'));
    $type = $id > 0 ? typeParId($pdo, $id) : null;
    if ($id > 0 && $type === null) {
        erreur(404, "Ce type d'activité n'existe pas.");
    }

    $categories = categoriesCatalogue($pdo);
    $erreurs = [];
    $valeurs = $type !== null
        ? [
            'code' => $type['code'], 'libelle' => $type['libelle'], 'description' => (string) $type['description'],
            'categorie' => $type['categorie'], 'est_collectif' => versBooleen($type['est_collectif']), 'motif' => '',
        ]
        : ['code' => '', 'libelle' => '', 'description' => '', 'categorie' => $categories[0]['libelle'] ?? '', 'est_collectif' => false, 'motif' => ''];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = lireFormulaireType($type === null);
        if ($type !== null) {
            $valeurs['code'] = $type['code'];
        }
        $erreurs = erreursType($pdo, $valeurs, $type);
        if (!$erreurs) {
            if ($type === null) {
                $nouvelId = creerTypeActivite($pdo, $valeurs);
                flash('succes', "Type d'activité créé (version 1).");
                rediriger('type-activite', ['id' => $nouvelId]);
            }
            $numero = modifierTypeActivite($pdo, (int) $type['id'], $valeurs, $valeurs['motif']);
            flash('succes', $numero === null ? "Rien n'a changé : aucune nouvelle version." : "Type enregistré : version $numero créée.");
            rediriger('type-activite', ['id' => $type['id']]);
        }
    }

    $variables = ['type' => $type, 'categories' => $categories, 'valeurs' => $valeurs, 'erreurs' => $erreurs];
    if ($type !== null) {
        $variables['champsDeBase'] = CHAMPS_PAR_TYPE[$type['code']] ?? [];
        $variables['champs'] = champsAjoutesDuType($pdo, (int) $type['id']);
        $variables['versions'] = versionsType($pdo, (int) $type['id']);
        $variables['usages'] = usagesTypeActivite($pdo, (int) $type['id']);
    }
    afficher('catalogue/type', $variables);
}

/** Active ou désactive un type. */
function changerEtatType(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    $actif = post('actif') === '1';
    $erreur = changerEtatTypeActivite($pdo, $id, $actif);
    if ($erreur !== null) {
        erreur(404, $erreur);
    }
    flash('succes', $actif ? 'Type réactivé : il réapparaît dans le formulaire de déclaration.' : 'Type désactivé : il ne sera plus proposé, les déclarations existantes le gardent.');
    rediriger(post('retour') === 'type' ? 'type-activite' : 'catalogue', post('retour') === 'type' ? ['id' => $id] : []);
}

/** Supprime un type qui n'a jamais servi. Un type déjà utilisé est refusé : il faut le désactiver. */
function supprimerType(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    $erreur = supprimerTypeActivite($pdo, $id);
    if ($erreur !== null) {
        flash('erreur', $erreur);
        rediriger('type-activite', ['id' => $id]);
    }
    flash('succes', "Type d'activité supprimé.");
    rediriger('catalogue');
}

/** Ajoute un champ à un type (champ_id = 0) ou modifie un champ ajouté. */
function enregistrerChamp(PDO $pdo): void
{
    exigerPost();
    $typeId = idDepuis(post('type_id'));
    $type = typeParId($pdo, $typeId);
    if ($type === null) {
        erreur(404, "Ce type d'activité n'existe pas.");
    }
    $champId = idDepuis(post('champ_id'));
    $champ = $champId > 0 ? champParId($pdo, $champId) : null;
    if ($champId > 0 && ($champ === null || (int) $champ['type_activite_id'] !== $typeId)) {
        erreur(404, "Ce champ n'existe pas.");
    }

    $valeurs = lireFormulaireChamp();
    if ($champ !== null) {
        $valeurs['nom'] = $champ['nom'];
    }
    $erreurs = erreursChamp($pdo, $type, $valeurs, $champ);
    if ($erreurs) {
        foreach ($erreurs as $texte) {
            flash('erreur', $texte);
        }
        rediriger('type-activite', ['id' => $typeId]);
    }

    if ($champ === null) {
        ajouterChampType($pdo, $typeId, $valeurs);
        flash('succes', 'Champ ajouté : nouvelle version du type. ' . ($valeurs['obligatoire']
            ? "Il n'est exigé que pour les déclarations créées à partir du " . dateFr($valeurs['date_effet']) . '.' : ''));
    } else {
        modifierChampType($pdo, $champId, $valeurs);
        flash('succes', 'Champ modifié : nouvelle version du type.');
    }
    rediriger('type-activite', ['id' => $typeId]);
}

/** Désactive ou réactive un champ ajouté. */
function changerEtatChamp(PDO $pdo): void
{
    exigerPost();
    $champ = champParId($pdo, idDepuis(post('champ_id')));
    if ($champ === null) {
        erreur(404, "Ce champ n'existe pas.");
    }
    $actif = post('actif') === '1';
    changerEtatChampType($pdo, (int) $champ['id'], $actif);
    flash('succes', $actif ? 'Champ réactivé.' : 'Champ désactivé : il n\'est plus demandé, les déclarations existantes le gardent.');
    rediriger('type-activite', ['id' => $champ['type_activite_id']]);
}

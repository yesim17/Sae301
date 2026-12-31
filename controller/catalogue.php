<?php
// controller/catalogue.php
// catalogue des types d'activités pour l'admin fonctionnel

require_once __DIR__ . '/../model/catalogue.php';

// page du catalogue
function pageCatalogue(PDO $pdo): void
{
    $categories = categoriesCatalogue($pdo);
    $types = typesCatalogue($pdo);

    // on range les types par catégorie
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

// ajoute ou modifie une catégorie
function enregistrerCategorieCatalogue(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    $erreur = enregistrerCategorie($pdo, $id, post('libelle'), post('est_active') === '1' || $id === 0);
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', t($id === 0 ? 'catalogue.message.categorie_ajoutee' : 'catalogue.message.categorie_enregistree'));
    }
    rediriger('catalogue');
}

// lit le formulaire d'un type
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

// lit le formulaire d'un champ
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

// sans id on crée un type sinon on affiche sa page
function pageTypeActivite(PDO $pdo): void
{
    $id = idDepuis(get('id'));
    $type = $id > 0 ? typeParId($pdo, $id) : null;
    if ($id > 0 && $type === null) {
        erreur(404, t('catalogue.erreur.type_inexistant'));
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
        // le code d'un type ne change jamais
        $valeurs = lireFormulaireType($type === null);
        if ($type !== null) {
            $valeurs['code'] = $type['code'];
        }
        $erreurs = erreursType($pdo, $valeurs, $type);
        if (!$erreurs) {
            if ($type === null) {
                $nouvelId = creerTypeActivite($pdo, $valeurs);
                flash('succes', t('catalogue.message.type_cree'));
                rediriger('type-activite', ['id' => $nouvelId]);
            }
            // nouvelle version seulement si quelque chose a changé
            $numero = modifierTypeActivite($pdo, (int) $type['id'], $valeurs, $valeurs['motif']);
            flash('succes', $numero === null
                ? t('catalogue.message.rien_change')
                : t('catalogue.message.type_enregistre', ['%numero%' => $numero]));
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

// active ou désactive un type
function changerEtatType(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    $actif = post('actif') === '1';
    $erreur = changerEtatTypeActivite($pdo, $id, $actif);
    if ($erreur !== null) {
        erreur(404, $erreur);
    }
    flash('succes', t($actif ? 'catalogue.message.type_reactive' : 'catalogue.message.type_desactive'));
    rediriger(post('retour') === 'type' ? 'type-activite' : 'catalogue', post('retour') === 'type' ? ['id' => $id] : []);
}

// supprime un type qui n'a jamais servi
function supprimerType(PDO $pdo): void
{
    exigerPost();
    $id = idDepuis(post('id'));
    $erreur = supprimerTypeActivite($pdo, $id);
    if ($erreur !== null) {
        flash('erreur', $erreur);
        rediriger('type-activite', ['id' => $id]);
    }
    flash('succes', t('catalogue.message.type_supprime'));
    rediriger('catalogue');
}

// ajoute ou modifie un champ
function enregistrerChamp(PDO $pdo): void
{
    exigerPost();
    // le champ doit bien appartenir au type
    $typeId = idDepuis(post('type_id'));
    $type = typeParId($pdo, $typeId);
    if ($type === null) {
        erreur(404, t('catalogue.erreur.type_inexistant'));
    }
    $champId = idDepuis(post('champ_id'));
    $champ = $champId > 0 ? champParId($pdo, $champId) : null;
    if ($champId > 0 && ($champ === null || (int) $champ['type_activite_id'] !== $typeId)) {
        erreur(404, t('catalogue.erreur.champ_inexistant'));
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

    // chaque changement crée une nouvelle version du type
    if ($champ === null) {
        ajouterChampType($pdo, $typeId, $valeurs);
        $message = t('catalogue.message.champ_ajoute');
        if ($valeurs['obligatoire']) {
            $message .= ' ' . t('catalogue.message.champ_ajoute_obligatoire', ['%date%' => dateFr($valeurs['date_effet'])]);
        }
        flash('succes', $message);
    } else {
        modifierChampType($pdo, $champId, $valeurs);
        flash('succes', t('catalogue.message.champ_modifie'));
    }
    rediriger('type-activite', ['id' => $typeId]);
}

// active ou désactive un champ
function changerEtatChamp(PDO $pdo): void
{
    exigerPost();
    $champ = champParId($pdo, idDepuis(post('champ_id')));
    if ($champ === null) {
        erreur(404, t('catalogue.erreur.champ_inexistant'));
    }
    $actif = post('actif') === '1';
    changerEtatChampType($pdo, (int) $champ['id'], $actif);
    flash('succes', t($actif ? 'catalogue.message.champ_reactive' : 'catalogue.message.champ_desactive'));
    rediriger('type-activite', ['id' => $champ['type_activite_id']]);
}

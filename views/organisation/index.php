<?php
// US-04 : organisation du laboratoire, affichée en arbre (laboratoire > départements > groupes).
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
// Affiche un niveau de l'arbre, puis ses enfants en dessous (fonction qui s'appelle elle-même).
$afficherNiveau = function (array $entites) use (&$afficherNiveau): void {
    if (!$entites) {
        return;
    }
    echo '<ul class="arbre">';
    foreach ($entites as $entite) {
        echo '<li><strong>' . e(TYPES_ENTITE[$entite['type_entite']]) . '</strong> : ' . e($entite['nom']);
        if (!$entite['est_actif']) {
            echo ' <em>(inactif)</em>';
        }
        $afficherNiveau($entite['enfants']);
        echo '</li>';
    }
    echo '</ul>';
};
?>
<div class="titre-page">
    <h1>Organisation du laboratoire</h1>
</div>

<section class="carte" aria-labelledby="titre-arbre">
    <h2 id="titre-arbre">Laboratoire, départements et groupes</h2>
    <?php if (!$arbre): ?>
        <p class="aide">L'organisation n'est pas encore créée : commencez par le laboratoire.</p>
    <?php else: ?>
        <?php $afficherNiveau($arbre); ?>
    <?php endif; ?>
    <p class="aide">Les personnels sont rattachés aux groupes depuis leur fiche (page « Profils »).</p>
</section>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e(lien('organisation')) ?>" novalidate>
    <?= champCsrf() ?>
    <h2>Ajouter une entité</h2>
    <div class="champ">
        <label for="nom">Nom <span class="requis">*</span></label>
        <input type="text" id="nom" name="nom" maxlength="150" value="<?= e($valeurs['nom']) ?>">
        <?= $erreurChamp('nom') ?>
    </div>
    <div class="champ">
        <label for="type_entite">Type <span class="requis">*</span></label>
        <select id="type_entite" name="type_entite">
            <?php foreach (TYPES_ENTITE as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $valeurs['type_entite'] === $code ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('type_entite') ?>
    </div>
    <div class="champ">
        <label for="parent_id">Rattachée à</label>
        <select id="parent_id" name="parent_id">
            <option value="0">Aucune (pour le laboratoire)</option>
            <?php foreach ($parents as $parent): ?>
                <option value="<?= (int) $parent['id'] ?>"<?= $valeurs['parent_id'] === (int) $parent['id'] ? ' selected' : '' ?>>
                    <?= e(TYPES_ENTITE[$parent['type_entite']] . ' : ' . $parent['nom']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="aide">Un département se place sous le laboratoire, un groupe sous un département.</p>
        <?= $erreurChamp('parent_id') ?>
    </div>
    <div class="actions-formulaire">
        <button type="submit" class="bouton">Ajouter</button>
    </div>
</form>

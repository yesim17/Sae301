<?php
// views/import/completer.php
// compléter une activité importée encore en brouillon

// message d'erreur d'un champ
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
?>
<div class="titre-page">
    <h1><?= e(t('import.completer.titre')) ?></h1>
    <a href="<?= e(lien('mes-imports')) ?>"><?= e(t('import.completer.retour')) ?></a>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>" novalidate>
    <?= champCsrf() ?>
    <p class="aide"><?= e(t('import.completer.aide', ['%type%' => $activite['type_libelle']])) ?></p>
    <div class="champ">
        <label for="titre"><?= e(t('activite.colonne.titre')) ?> <span class="requis">*</span></label>
        <input type="text" id="titre" name="titre" maxlength="255" value="<?= e($valeurs['titre']) ?>">
        <?= $erreurChamp('titre') ?>
    </div>
    <div class="champ">
        <label for="date_activite">Date <span class="requis">*</span></label>
        <input type="date" id="date_activite" name="date_activite" value="<?= e($valeurs['date_activite']) ?>">
        <?= $erreurChamp('date_activite') ?>
    </div>
    <div class="champ champ-large">
        <label for="description">Description</label>
        <textarea id="description" name="description" rows="8"><?= e($valeurs['description']) ?></textarea>
        <?= $erreurChamp('description') ?>
    </div>
    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= e(t('import.completer.enregistrer')) ?></button>
        <a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>"><?= e(t('import.completer.voir_activite')) ?></a>
    </div>
</form>

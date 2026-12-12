<div class="titre-page">
    <h1><?= e(t('import.completer_titre')) ?></h1>
</div>
<p class="aide"><?= e(t('import.completer_aide')) ?></p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<section class="carte">
    <p class="aide">
        <?= e(($activite['type_libelle'] ?? '') . ' · ' . t('import.completer_origine')) ?>
    </p>
    <form method="post" action="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>">
        <?= champCsrf() ?>
        <div class="champ">
            <label for="titre"><?= e(t('import.colonne_titre')) ?> <span class="requis">*</span></label>
            <input type="text" id="titre" name="titre" maxlength="255" required value="<?= e($valeurs['titre']) ?>">
        </div>
        <div class="champ">
            <label for="date_activite"><?= e(t('import.colonne_date')) ?> <span class="requis">*</span></label>
            <input type="date" id="date_activite" name="date_activite" required value="<?= e($valeurs['date_activite']) ?>">
        </div>
        <div class="champ champ-large">
            <label for="description"><?= e(t('import.completer_description')) ?></label>
            <textarea id="description" name="description" rows="6"><?= e($valeurs['description']) ?></textarea>
        </div>
        <button type="submit" class="bouton"><?= e(t('import.completer_bouton')) ?></button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('mes-imports')) ?>"><?= e(t('import.completer_annuler')) ?></a>
    </form>
</section>

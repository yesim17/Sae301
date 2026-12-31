<?php
// views/import/enseignement.php
// import des données d'enseignement
?>
<div class="titre-page">
    <h1><?= e(t('import.enseignement.titre')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php // explication du fichier attendu ?>
<section class="carte" aria-labelledby="titre-format">
    <h2 id="titre-format"><?= e(t('import.enseignement.format_titre')) ?></h2>
    <p><?= e(t('import.enseignement.format_aide', ['%taille%' => TAILLE_MAX_IMPORT / 1024 / 1024])) ?></p>
    <div class="tableau-defilant">
        <table>
            <thead>
            <tr>
                <th scope="col"><?= e(t('import.enseignement.colonne')) ?></th>
                <th scope="col"><?= e(t('import.enseignement.contenu')) ?></th>
                <th scope="col"><?= e(t('import.enseignement.exemple')) ?></th>
            </tr>
            </thead>
            <tbody>
            <tr><td><code>identifiant</code> <span class="requis">*</span></td><td><?= e(t('import.enseignement.col_identifiant')) ?></td><td>0000-0002-1825-0097</td></tr>
            <tr><td><code>date</code> <span class="requis">*</span></td><td><?= e(t('import.enseignement.col_date')) ?></td><td>15/01/2026</td></tr>
            <tr><td><code>enseignement</code> <span class="requis">*</span></td><td><?= e(t('import.enseignement.col_enseignement')) ?></td><td><?= e(t('import.enseignement.exemple_enseignement')) ?></td></tr>
            <tr><td><code>heures</code> <span class="requis">*</span></td><td><?= e(t('import.enseignement.col_heures')) ?></td><td>24,5</td></tr>
            <tr><td><code>type</code></td><td><?= e(t('import.enseignement.col_type')) ?></td><td>TD</td></tr>
            <tr><td><code>formation</code></td><td><?= e(t('import.enseignement.col_formation')) ?></td><td><?= e(t('import.enseignement.exemple_formation')) ?></td></tr>
            </tbody>
        </table>
    </div>
    <p class="aide"><?= e(t('import.enseignement.aide')) ?></p>
</section>

<?php // data-progression sert à app.js pour la barre de progression ?>
<section class="carte" aria-labelledby="titre-envoi">
    <h2 id="titre-envoi"><?= e(t('import.enseignement.envoi_titre')) ?></h2>
    <form method="post" action="<?= e(lien('import-enseignement')) ?>" enctype="multipart/form-data" data-progression novalidate>
        <?= champCsrf() ?>
        <div class="champ">
            <label for="fichier"><?= e(t('import.enseignement.fichier_csv')) ?> <span class="requis">*</span></label>
            <input type="file" id="fichier" name="fichier" accept=".csv,.txt" required
                   <?= isset($erreurs['fichier']) ? 'aria-invalid="true"' : '' ?>>
        </div>
        <progress class="progression-import" max="100" value="0" hidden></progress>
        <p class="aide" data-etat aria-live="polite"
           data-envoi="<?= e(t('import.progression.envoi')) ?>"
           data-recu="<?= e(t('import.progression.recu')) ?>"
           data-echec="<?= e(t('import.progression.echec')) ?>"></p>
        <button type="submit" class="bouton"><?= e(t('import.previsualiser')) ?></button>
    </form>
</section>

<section class="carte" aria-labelledby="titre-historique">
    <h2 id="titre-historique"><?= e(t('import.enseignement.historique_titre')) ?></h2>
    <?php if (!$imports): ?>
        <p><?= e(t('import.aucun_import')) ?></p>
    <?php else: ?>
        <?php require __DIR__ . '/_historique.php'; ?>
    <?php endif; ?>
</section>

<?php
// views/import/mes-imports.php
// page mes imports

// message d'erreur d'un champ
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
// exemples dans les champs vides
$exemples = ['orcid' => '0000-0002-1825-0097', 'idhal' => 'jean-dupont', 'idref' => '03181589X'];
// un bouton HAL par identifiant enregistré
$identifiantsHal = [];
foreach ($enregistres as $nom => $valeur) {
    if ($valeur !== null) {
        $identifiantsHal[$nom] = $valeur;
    }
}
?>
<div class="titre-page">
    <h1><?= e(t('import.mes.titre')) ?></h1>
</div>
<p class="aide"><?= e(t('import.mes.intro')) ?></p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php // mes identifiants de chercheur ?>
<section class="carte" aria-labelledby="titre-identifiants">
    <h2 id="titre-identifiants"><?= e(t('import.mes.identifiants_titre')) ?></h2>
    <p class="aide"><?= e(t('import.mes.identifiants_aide')) ?></p>
    <form method="post" action="<?= e(lien('identifiants-enregistrer')) ?>" novalidate>
        <?= champCsrf() ?>
        <div class="grille-champs">
            <?php foreach (IDENTIFIANTS_CHERCHEUR as $nom => $libelle): ?>
                <div class="champ">
                    <label for="<?= e($nom) ?>"><?= e($libelle) ?></label>
                    <input type="text" id="<?= e($nom) ?>" name="<?= e($nom) ?>" maxlength="100"
                           value="<?= e($identifiants[$nom] ?? '') ?>" placeholder="<?= e($exemples[$nom]) ?>"
                           <?= isset($erreurs[$nom]) ? 'aria-invalid="true"' : '' ?>>
                    <?= $erreurChamp($nom) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="submit" class="bouton"><?= e(t('import.mes.identifiants_enregistrer')) ?></button>
    </form>
</section>

<section class="carte" aria-labelledby="titre-importer">
    <h2 id="titre-importer"><?= e(t('import.mes.importer_titre')) ?></h2>

    <h3><?= e(t('import.mes.fichier_titre')) ?></h3>
    <p class="aide"><?= e(t('import.mes.fichier_aide', [
        '%taille%' => TAILLE_MAX_IMPORT / 1024 / 1024,
        '%types%' => '@' . implode(', @', array_keys(TYPES_BIBTEX)),
    ])) ?></p>
    <?php // import d'un fichier BibTeX avec la barre de progression ?>
    <form method="post" action="<?= e(lien('import-publications')) ?>" enctype="multipart/form-data" data-progression>
        <?= champCsrf() ?>
        <div class="champ">
            <label for="fichier"><?= e(t('import.mes.fichier_bibtex')) ?> <span class="requis">*</span></label>
            <input type="file" id="fichier" name="fichier" accept=".bib" required>
        </div>
        <progress class="progression-import" max="100" value="0" hidden></progress>
        <p class="aide" data-etat aria-live="polite"
           data-envoi="<?= e(t('import.progression.envoi')) ?>"
           data-recu="<?= e(t('import.progression.recu')) ?>"
           data-echec="<?= e(t('import.progression.echec')) ?>"></p>
        <button type="submit" class="bouton"><?= e(t('import.previsualiser')) ?></button>
    </form>

    <h3><?= e(t('import.mes.hal_titre')) ?></h3>
    <?php if (!$identifiantsHal): ?>
        <p class="aide"><?= e(t('import.mes.hal_sans_identifiant')) ?></p>
    <?php else: ?>
        <form method="post" action="<?= e(lien('import-hal')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <?php foreach ($identifiantsHal as $nom => $valeur): ?>
                <button type="submit" class="bouton bouton-secondaire" name="identifiant" value="<?= e($nom) ?>">
                    <?= e(t('import.mes.hal_bouton', ['%libelle%' => IDENTIFIANTS_CHERCHEUR[$nom], '%valeur%' => $valeur])) ?>
                </button>
            <?php endforeach; ?>
        </form>
        <p class="aide"><?= e(t('import.mes.hal_aide')) ?></p>
    <?php endif; ?>
</section>

<?php // activités importées avec le lien pour les compléter ?>
<section class="carte" aria-labelledby="titre-importees">
    <h2 id="titre-importees"><?= e(t('import.mes.importees_titre')) ?></h2>
    <p class="aide"><?= e(t('import.mes.importees_aide')) ?></p>
    <?php if (!$activites): ?>
        <p><?= e(t('import.mes.aucune_importee')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('activite.colonne.titre')) ?></th>
                    <th scope="col">Type</th>
                    <th scope="col">Date</th>
                    <th scope="col"><?= e(t('activite.colonne.statut')) ?></th>
                    <th scope="col"><span class="visuellement-cache">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($activites as $activite): ?>
                    <tr>
                        <td><a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>"><?= e($activite['titre']) ?></a></td>
                        <td><?= e($activite['type_libelle']) ?></td>
                        <td><?= e(dateFr($activite['date_activite'])) ?></td>
                        <td><span class="badge badge-<?= e($activite['statut']) ?>"><?= e(t('activite.statut.' . $activite['statut'])) ?></span></td>
                        <td>
                            <?php if ($activite['statut'] === 'brouillon'): ?>
                                <a href="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>"><?= e(t('import.mes.completer')) ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="carte" aria-labelledby="titre-historique">
    <h2 id="titre-historique"><?= e(t('import.mes.historique_titre')) ?></h2>
    <?php if (!$imports): ?>
        <p><?= e(t('import.aucun_import')) ?></p>
    <?php else: ?>
        <?php require __DIR__ . '/_historique.php'; ?>
    <?php endif; ?>
</section>

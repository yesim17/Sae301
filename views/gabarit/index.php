<?php
// views/gabarit/index.php
// liste des gabarits et ajout d'un gabarit

// message d'erreur d'un champ
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
?>
<div class="titre-page">
    <h1><?= e(t('gabarit.index.titre')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<p class="aide"><?= e(t('gabarit.index.aide')) ?></p>

<section class="carte" aria-labelledby="titre-liste">
    <h2 id="titre-liste"><?= e(t('gabarit.index.liste_titre')) ?></h2>
    <div class="tableau-defilant">
        <table>
            <thead>
                <tr>
                    <th scope="col"><?= e(t('gabarit.index.gabarit')) ?></th>
                    <th scope="col">Code</th>
                    <th scope="col"><?= e(t('gabarit.index.statut')) ?></th>
                    <th scope="col"><?= e(t('gabarit.index.version_active')) ?></th>
                    <th scope="col">Versions</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($gabarits as $gabarit): ?>
                <tr>
                    <td><a href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>"><?= e($gabarit['libelle']) ?></a></td>
                    <td><code><?= e($gabarit['code']) ?></code></td>
                    <td><?= e($gabarit['statut_requis']) ?></td>
                    <td>
                        <?php // numéro de la version active sinon la mise en page d'origine ?>
                        <?php if ($gabarit['version_active'] !== null): ?>
                            v<?= (int) $gabarit['version_active'] ?>
                        <?php elseif (!empty($gabarit['annexe'])): ?>
                            <?= e(t('gabarit.index.origine')) ?>
                        <?php else: ?>
                            <?= e(t('gabarit.index.rapport_simple')) ?>
                        <?php endif; ?>
                    </td>
                    <td><?= (int) $gabarit['nb_versions'] ?><?= (int) $gabarit['nb_brouillons'] > 0 ? ' ' . e(t('gabarit.index.en_brouillon', ['%n%' => (int) $gabarit['nb_brouillons']])) : '' ?></td>
                    <td>
                        <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>">Versions</a>
                        <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit-correspondance', ['id' => $gabarit['id']])) ?>"><?= e(t('gabarit.index.correspondance')) ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php // ajout d'un gabarit avec les statuts déjà utilisés proposés ?>
<section class="carte" aria-labelledby="titre-creation">
    <h2 id="titre-creation"><?= e(t('gabarit.index.creation_titre')) ?></h2>
    <form method="post" action="<?= e(lien('gabarits')) ?>" novalidate>
        <?= champCsrf() ?>
        <div class="grille-champs">
            <div class="champ">
                <label for="code">Code <span class="requis">*</span></label>
                <input type="text" id="code" name="code" maxlength="50" value="<?= e($valeurs['code']) ?>">
                <?= $erreurChamp('code') ?>
            </div>
            <div class="champ">
                <label for="libelle"><?= e(t('gabarit.index.nom')) ?> <span class="requis">*</span></label>
                <input type="text" id="libelle" name="libelle" maxlength="255" value="<?= e($valeurs['libelle']) ?>">
                <?= $erreurChamp('libelle') ?>
            </div>
            <div class="champ">
                <label for="statut_requis"><?= e(t('gabarit.index.statut')) ?> <span class="requis">*</span></label>
                <input type="text" id="statut_requis" name="statut_requis" maxlength="100" list="statuts" value="<?= e($valeurs['statut_requis']) ?>">
                <datalist id="statuts">
                    <?php foreach ($statuts as $statut): ?>
                        <option value="<?= e($statut) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <?= $erreurChamp('statut_requis') ?>
            </div>
        </div>
        <div class="champ">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="2" maxlength="1000"><?= e($valeurs['description']) ?></textarea>
            <?= $erreurChamp('description') ?>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton"><?= e(t('gabarit.index.creer')) ?></button>
        </div>
    </form>
</section>

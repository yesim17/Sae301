<?php
// views/gabarit/correspondance.php
// rubrique de chaque type pour un gabarit
?>
<div class="titre-page">
    <h1><?= e(t('gabarit.correspondance.titre')) ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>"><?= e(t('gabarit.correspondance.retour')) ?></a>
</div>

<p class="aide">
    <?= e(t('gabarit.correspondance.gabarit')) ?> <strong><?= e($gabarit['libelle']) ?></strong> (<?= e($gabarit['code']) ?>).
    <?= e(t('gabarit.correspondance.aide', ['%autres%' => t('rapport.rubrique.' . RUBRIQUE_AUTRES)])) ?>
    <?= e(t('gabarit.correspondance.aide_version')) ?>
</p>

<?php // il faut d'abord charger un fichier ?>
<?php if ($definition === null): ?>
    <section class="carte">
        <p><?= e(t('gabarit.correspondance.sans_rubriques')) ?></p>
    </section>
<?php else: ?>
    <form class="carte" method="post" action="<?= e(lien('gabarit-correspondance', ['id' => $gabarit['id']])) ?>">
        <?= champCsrf() ?>
        <p>
            <?= e(t('gabarit.correspondance.version_actuelle')) ?>
            <?= $definition['version'] !== null ? 'v' . (int) $definition['version'] : e(t('gabarit.correspondance.origine')) ?>
            (<?= e($definition['titre']) ?>)
        </p>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('gabarit.correspondance.type')) ?></th>
                        <th scope="col"><?= e(t('gabarit.correspondance.rubrique')) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($types as $type): ?>
                    <?php $actuelle = $rubriqueParCode[$type['code']] ?? ''; ?>
                    <tr>
                        <td>
                            <label for="rubrique-<?= (int) $type['id'] ?>"><?= e($type['libelle']) ?></label>
                            <code><?= e($type['code']) ?></code>
                        </td>
                        <td>
                            <select id="rubrique-<?= (int) $type['id'] ?>" name="rubrique[<?= (int) $type['id'] ?>]">
                                <option value=""<?= $actuelle === '' ? ' selected' : '' ?>><?= e(t('gabarit.correspondance.aucune_rubrique', ['%autres%' => t('rapport.rubrique.' . RUBRIQUE_AUTRES)])) ?></option>
                                <?php foreach (array_keys($definition['rubriques']) as $libelle): ?>
                                    <option value="<?= e($libelle) ?>"<?= $actuelle === $libelle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton"><?= e(t('catalogue.enregistrer_version')) ?></button>
        </div>
    </form>
<?php endif; ?>

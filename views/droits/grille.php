<div class="titre-page">
    <h1><?= e(t('droits.grille.titre')) ?></h1>
</div>
<p class="aide"><?= e(t('droits.grille.aide_permissions')) ?></p>
<p class="aide"><?= e(t('droits.grille.aide_verrouillees')) ?></p>

<form method="post" action="<?= e(lien('grille')) ?>">
    <?= champCsrf() ?>
    <div class="tableau-defilant carte">
        <table>
            <thead>
                <tr>
                    <th scope="col"><?= e(t('droits.grille.permission')) ?></th>
                    <?php foreach ($roles as $role): ?>
                        <th scope="col" class="colonne-centree"><?= e($role['libelle']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($permissions as $permission): ?>
                    <tr>
                        <th scope="row"><?= e($permission['libelle']) ?></th>
                        <?php foreach ($roles as $role): ?>
                            <?php $cle = $role['id'] . '-' . $permission['id']; ?>
                            <td class="colonne-centree">
                                <?php if (caseInterdite($role['code'], $permission['code'])): ?>
                                    <input type="checkbox" disabled
                                           aria-label="<?= e(t('droits.grille.aria_interdit', ['%permission%' => $permission['libelle'], '%role%' => $role['libelle']])) ?>">
                                    <span class="case-verrouillee"><?= e(t('droits.grille.interdit')) ?></span>
                                <?php else: ?>
                                    <input type="checkbox" name="cases[<?= e($cle) ?>]" value="1"
                                           aria-label="<?= e(t('droits.grille.aria_case', ['%permission%' => $permission['libelle'], '%role%' => $role['libelle']])) ?>"
                                           <?= isset($cases[$cle]) ? 'checked' : '' ?>>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= e(t('droits.grille.enregistrer')) ?></button>
    </div>
</form>

<div class="titre-page">
    <h1><?= e(t('personnel.liste.titre')) ?></h1>
    <a class="bouton" href="<?= e(lien('personnel-form')) ?>"><?= e(t('personnel.liste.creer')) ?></a>
</div>

<div class="tableau-defilant carte">
    <table>
        <thead>
            <tr>
                <th scope="col"><?= e(t('personnel.liste.colonne_nom')) ?></th>
                <th scope="col"><?= e(t('personnel.liste.colonne_statut')) ?></th>
                <th scope="col"><?= e(t('personnel.liste.colonne_identifiant')) ?></th>
                <th scope="col"><?= e(t('personnel.liste.colonne_structure')) ?></th>
                <th scope="col"><?= e(t('personnel.liste.colonne_roles')) ?></th>
                <th scope="col"><?= e(t('personnel.liste.colonne_etat')) ?></th>
                <th scope="col"><span class="visuellement-cache"><?= e(t('personnel.liste.colonne_actions')) ?></span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($personnels as $personnel): ?>
                <tr class="<?= $personnel['est_actif'] ? '' : 'ligne-inactive' ?>">
                    <td>
                        <?= e($personnel['nom']) ?> <?= e($personnel['prenom']) ?>
                        <?php if ($personnel['nom_usage']): ?>
                            <br><span class="aide"><?= e(t('personnel.liste.nom_usage', ['%nom%' => $personnel['nom_usage']])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($personnel['statut']) ?></td>
                    <td><?= e($personnel['identifiant_scientifique']) ?></td>
                    <td><?= e($personnel['structure_nom']) ?></td>
                    <td><?= e($personnel['roles']) ?></td>
                    <td><span class="badge <?= $personnel['est_actif'] ? 'badge-CONFIRME' : 'badge-REFUSE' ?>"><?= $personnel['est_actif'] ? e(t('personnel.liste.actif')) : e(t('personnel.liste.desactive')) ?></span></td>
                    <td>
                        <div class="actions-ligne">
                            <a class="bouton bouton-secondaire" href="<?= e(lien('personnel-form', ['id' => $personnel['id']])) ?>"><?= e(t('personnel.liste.modifier')) ?></a>
                            <?php if (!$personnel['est_actif'] || (int) $personnel['id'] !== (int) moi()['id']): ?>
                                <form method="post" action="<?= e(lien('personnel-activation')) ?>">
                                    <?= champCsrf() ?>
                                    <input type="hidden" name="id" value="<?= (int) $personnel['id'] ?>">
                                    <input type="hidden" name="action" value="<?= $personnel['est_actif'] ? 'desactiver' : 'reactiver' ?>">
                                    <button type="submit" class="bouton bouton-secondaire"><?= $personnel['est_actif'] ? e(t('personnel.liste.desactiver')) : e(t('personnel.liste.reactiver')) ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php
// views/catalogue/index.php
// page du catalogue
?>
<div class="titre-page">
    <h1><?= e(t('catalogue.index.titre')) ?></h1>
    <a class="bouton" href="<?= e(lien('type-activite')) ?>"><?= e(t('catalogue.index.ajouter_type')) ?></a>
</div>

<p class="aide"><?= e(t('catalogue.index.aide')) ?></p>

<?php // un petit formulaire par catégorie puis un pour en ajouter ?>
<section class="carte" aria-labelledby="titre-categories">
    <h2 id="titre-categories"><?= e(t('catalogue.index.categories')) ?></h2>
    <?php foreach ($categories as $categorie): ?>
        <form method="post" action="<?= e(lien('categorie-enregistrer')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $categorie['id'] ?>">
            <label class="aide" for="categorie-<?= (int) $categorie['id'] ?>"><?= e(t('catalogue.index.nom_categorie')) ?></label>
            <input type="text" id="categorie-<?= (int) $categorie['id'] ?>" name="libelle" maxlength="50" required
                   value="<?= e($categorie['libelle']) ?>">
            <label>
                <input type="checkbox" name="est_active" value="1"<?= versBooleen($categorie['est_active']) ? ' checked' : '' ?>>
                <?= e(t('catalogue.index.active')) ?>
            </label>
            <button type="submit" class="bouton bouton-secondaire"><?= e(t('catalogue.enregistrer')) ?></button>
        </form>
    <?php endforeach; ?>

    <form method="post" action="<?= e(lien('categorie-enregistrer')) ?>" class="actions-formulaire">
        <?= champCsrf() ?>
        <input type="hidden" name="id" value="0">
        <label class="aide" for="categorie-nouvelle"><?= e(t('catalogue.index.nouvelle_categorie')) ?></label>
        <input type="text" id="categorie-nouvelle" name="libelle" maxlength="50" required>
        <button type="submit" class="bouton"><?= e(t('catalogue.index.ajouter_categorie')) ?></button>
    </form>
</section>

<?php // une carte par catégorie avec ses types ?>
<?php foreach ($parCategorie as $nomCategorie => $types): ?>
    <section class="carte" aria-labelledby="categorie-titre-<?= e(md5($nomCategorie)) ?>">
        <h2 id="categorie-titre-<?= e(md5($nomCategorie)) ?>"><?= e($nomCategorie) ?></h2>
        <?php if (!$types): ?>
            <p><?= e(t('catalogue.index.aucun_type')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Type</th>
                            <th scope="col">Code</th>
                            <th scope="col">Version</th>
                            <th scope="col"><?= e(t('catalogue.index.declarations')) ?></th>
                            <th scope="col"><?= e(t('catalogue.index.etat')) ?></th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($types as $type): ?>
                        <tr>
                            <td><a href="<?= e(lien('type-activite', ['id' => $type['id']])) ?>"><?= e($type['libelle']) ?></a></td>
                            <td><code><?= e($type['code']) ?></code></td>
                            <td>v<?= (int) $type['version'] ?></td>
                            <td><?= (int) $type['nb_activites'] ?></td>
                            <td>
                                <?php if (versBooleen($type['est_actif'])): ?>
                                    <span class="badge badge-soumise"><?= e(t('catalogue.actif')) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-import-ANNULE"><?= e(t('catalogue.desactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="<?= e(lien('type-activite-activation')) ?>">
                                    <?= champCsrf() ?>
                                    <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
                                    <input type="hidden" name="actif" value="<?= versBooleen($type['est_actif']) ? '0' : '1' ?>">
                                    <button type="submit" class="bouton bouton-secondaire">
                                        <?= e(t(versBooleen($type['est_actif']) ? 'catalogue.desactiver' : 'catalogue.reactiver')) ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

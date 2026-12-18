<div class="titre-page">
    <h1>Catalogue d'activités</h1>
    <a class="bouton" href="<?= e(lien('type-activite')) ?>">Ajouter un type</a>
</div>

<p class="aide">
    Les types d'activité sont regroupés par catégorie. Un type déjà utilisé ne peut pas être supprimé, seulement désactivé :
    les déclarations existantes gardent leur type. Chaque modification d'un type ou de ses champs crée une nouvelle version,
    et les anciennes versions restent consultables.
</p>

<section class="carte" aria-labelledby="titre-categories">
    <h2 id="titre-categories">Catégories</h2>
    <?php foreach ($categories as $categorie): ?>
        <form method="post" action="<?= e(lien('categorie-enregistrer')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $categorie['id'] ?>">
            <label class="aide" for="categorie-<?= (int) $categorie['id'] ?>">Nom de la catégorie</label>
            <input type="text" id="categorie-<?= (int) $categorie['id'] ?>" name="libelle" maxlength="50" required
                   value="<?= e($categorie['libelle']) ?>">
            <label>
                <input type="checkbox" name="est_active" value="1"<?= versBooleen($categorie['est_active']) ? ' checked' : '' ?>>
                Active
            </label>
            <button type="submit" class="bouton bouton-secondaire">Enregistrer</button>
        </form>
    <?php endforeach; ?>

    <form method="post" action="<?= e(lien('categorie-enregistrer')) ?>" class="actions-formulaire">
        <?= champCsrf() ?>
        <input type="hidden" name="id" value="0">
        <label class="aide" for="categorie-nouvelle">Nouvelle catégorie</label>
        <input type="text" id="categorie-nouvelle" name="libelle" maxlength="50" required>
        <button type="submit" class="bouton">Ajouter la catégorie</button>
    </form>
</section>

<?php foreach ($parCategorie as $nomCategorie => $types): ?>
    <section class="carte" aria-labelledby="categorie-titre-<?= e(md5($nomCategorie)) ?>">
        <h2 id="categorie-titre-<?= e(md5($nomCategorie)) ?>"><?= e($nomCategorie) ?></h2>
        <?php if (!$types): ?>
            <p>Aucun type dans cette catégorie.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Type</th>
                            <th scope="col">Code</th>
                            <th scope="col">Version</th>
                            <th scope="col">Déclarations</th>
                            <th scope="col">État</th>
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
                                    <span class="badge badge-soumise">Actif</span>
                                <?php else: ?>
                                    <span class="badge badge-import-ANNULE">Désactivé</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="<?= e(lien('type-activite-activation')) ?>">
                                    <?= champCsrf() ?>
                                    <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
                                    <input type="hidden" name="actif" value="<?= versBooleen($type['est_actif']) ? '0' : '1' ?>">
                                    <button type="submit" class="bouton bouton-secondaire">
                                        <?= versBooleen($type['est_actif']) ? 'Désactiver' : 'Réactiver' ?>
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

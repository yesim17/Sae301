<div class="titre-page">
    <h1><?= e(t('import.enseignement_titre')) ?></h1>
</div>
<p class="aide"><?= e(t('import.enseignement_aide')) ?></p>

<section class="carte">
    <h2><?= e(t('import.bibtex_titre_enseignement')) ?></h2>
    <p class="aide"><?= e(t('import.enseignement_colonnes', ['%colonnes%' => implode(';', $colonnes)])) ?></p>
    <form method="post" action="<?= e(lien('import-enseignement')) ?>" enctype="multipart/form-data">
        <?= champCsrf() ?>
        <div class="champ">
            <label for="fichier"><?= e(t('import.fichier_label')) ?></label>
            <input type="file" id="fichier" name="fichier" accept=".csv,text/csv,text/plain" required>
        </div>
        <button type="submit" class="bouton"><?= e(t('import.previsualiser_bouton')) ?></button>
    </form>
</section>

<section class="carte">
    <h2><?= e(t('import.enseignement_liste')) ?></h2>
    <?php if (!$imports): ?>
        <p class="aide"><?= e(t('import.aucun_import_enseignement')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('import.colonne_fichier')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_date')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_auteur')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_statut')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_lignes')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_erreurs')) ?></th>
                        <th scope="col"><span class="visuellement-cache"><?= e(t('import.colonne_actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($imports as $import): ?>
                        <tr>
                            <td><?= e($import['nom_fichier']) ?></td>
                            <td class="sans-retour"><?= e(dateHeureFr($import['cree_le'])) ?></td>
                            <td><?= e(nomComplet($import)) ?></td>
                            <td><span class="badge badge-import-<?= e($import['statut']) ?>"><?= e(t('import.statut.' . $import['statut'])) ?></span></td>
                            <td><?= (int) $import['nb_lignes'] ?></td>
                            <td><?= (int) $import['nb_erreurs'] ?></td>
                            <td><a href="<?= e(lien('import', ['id' => $import['id']])) ?>"><?= e(t('import.action_voir')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

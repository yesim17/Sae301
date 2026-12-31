<?php
// views/import/_historique.php
// tableau des imports déjà faits
?>
<div class="tableau-defilant">
    <table>
        <thead>
        <tr>
            <th scope="col">Date</th>
            <th scope="col"><?= e(t('import.historique.fichier')) ?></th>
            <th scope="col"><?= e(t('import.historique.importe_par')) ?></th>
            <th scope="col" class="colonne-centree"><?= e(t('import.historique.lignes')) ?></th>
            <th scope="col" class="colonne-centree"><?= e(t('import.historique.en_erreur')) ?></th>
            <th scope="col"><?= e(t('activite.colonne.statut')) ?></th>
            <th scope="col"><span class="visuellement-cache"><?= e(t('import.historique.rapport')) ?></span></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($imports as $ligneImport): ?>
            <tr>
                <td><?= e(dateHeureFr($ligneImport['cree_le'])) ?></td>
                <td><?= e($ligneImport['nom_fichier']) ?></td>
                <td><?= e(nomComplet($ligneImport)) ?></td>
                <td class="colonne-centree"><?= (int) $ligneImport['nb_lignes'] ?></td>
                <td class="colonne-centree"><?= (int) $ligneImport['nb_erreurs'] ?></td>
                <td><span class="badge badge-import-<?= e($ligneImport['statut']) ?>"><?= e(t('import.statut.' . $ligneImport['statut'])) ?></span></td>
                <td><a href="<?= e(lien('import', ['id' => $ligneImport['id']])) ?>"><?= e(t('import.historique.voir_rapport')) ?></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

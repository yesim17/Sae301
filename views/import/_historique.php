<?php
// US-12 : tableau des imports (page « Mes imports » et page « Import enseignement »). Variable : $imports.
?>
<div class="tableau-defilant">
    <table>
        <thead>
        <tr>
            <th scope="col">Date</th>
            <th scope="col">Fichier ou source</th>
            <th scope="col">Importé par</th>
            <th scope="col" class="colonne-centree">Lignes</th>
            <th scope="col" class="colonne-centree">En erreur</th>
            <th scope="col">Statut</th>
            <th scope="col"><span class="visuellement-cache">Rapport</span></th>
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
                <td><span class="badge badge-import-<?= e($ligneImport['statut']) ?>"><?= e(STATUTS_IMPORT[$ligneImport['statut']]) ?></span></td>
                <td><a href="<?= e(lien('import', ['id' => $ligneImport['id']])) ?>">Voir le rapport</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php
/** Lien de tri d'une colonne : conserve tous les filtres et inverse le sens si la colonne est déjà triée. */
$enteteTri = function (string $cle, string $cleLibelle) use ($filtres): string {
    $estActive = $filtres['tri'] === $cle;
    $sens = ($estActive && $filtres['sens'] === 'asc') ? 'desc' : 'asc';
    $parametres = array_merge($filtres, ['tri' => $cle, 'sens' => $sens]);
    $aria = $estActive ? ' aria-sort="' . ($filtres['sens'] === 'asc' ? 'ascending' : 'descending') . '"' : '';
    $fleche = $estActive ? ($filtres['sens'] === 'asc' ? ' ▲' : ' ▼') : '';
    return '<th scope="col"' . $aria . '><a href="' . e(lien('activites', $parametres)) . '">'
        . e(t($cleLibelle)) . $fleche . '</a></th>';
};
$peutSoumettre = peutAcceder('soumettre');
// Libellé d'un statut d'activité : le code reste celui de la base, seul l'affichage est traduit.
$libelleStatut = function (string $statut): string {
    return isset(STATUTS_ACTIVITE[$statut]) ? t('activite.statut.' . $statut) : $statut;
};
$nombreActivites = count($activites);
?>
<div class="titre-page">
    <h1><?= e(t('activite.liste.titre')) ?></h1>
    <div style="display: flex; gap: 10px; align-items: center;">
    <a class="bouton bouton-secondaire" href="<?= e(lien('generer_rapport')) ?>"><?= e(t('activite.liste.generer_rapport')) ?></a>        <?php if (peutAcceder('declarer')): ?>
            <a class="bouton" href="<?= e(lien('declarer')) ?>"><?= e(t('activite.liste.declarer')) ?></a>
        <?php endif; ?>
    </div>
</div>

<form class="filtres carte" method="get" action="index.php">
    <input type="hidden" name="page" value="activites">
    <input type="hidden" name="tri" value="<?= e($filtres['tri']) ?>">
    <input type="hidden" name="sens" value="<?= e($filtres['sens']) ?>">

    <div class="champ champ-large">
        <label for="q"><?= e(t('activite.liste.rechercher')) ?></label>
        <input type="search" id="q" name="q" value="<?= e($filtres['q']) ?>" placeholder="<?= e(t('activite.liste.placeholder_recherche')) ?>">
    </div>
    <div class="champ">
        <label for="du"><?= e(t('activite.liste.du')) ?></label>
        <input type="date" id="du" name="du" value="<?= e($filtres['du']) ?>">
    </div>
    <div class="champ">
        <label for="au"><?= e(t('activite.liste.au')) ?></label>
        <input type="date" id="au" name="au" value="<?= e($filtres['au']) ?>">
    </div>
    <div class="champ">
        <label for="nature"><?= e(t('activite.liste.nature')) ?></label>
        <select id="nature" name="nature">
            <option value=""><?= e(t('activite.liste.toutes')) ?></option>
            <option value="individuelle"<?= $filtres['nature'] === 'individuelle' ? ' selected' : '' ?>><?= e(t('activite.nature.individuelle')) ?></option>
            <option value="collective"<?= $filtres['nature'] === 'collective' ? ' selected' : '' ?>><?= e(t('activite.nature.collective')) ?></option>
        </select>
    </div>
    <div class="champ">
        <label for="type"><?= e(t('activite.colonne.type')) ?></label>
        <select id="type" name="type">
            <option value=""><?= e(t('activite.liste.tous')) ?></option>
            <?php foreach ($types as $type): ?>
                <option value="<?= (int) $type['id'] ?>"<?= $filtres['type'] === (string) $type['id'] ? ' selected' : '' ?>><?= e($type['libelle']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label for="statut"><?= e(t('activite.colonne.statut')) ?></label>
        <select id="statut" name="statut">
            <option value=""><?= e(t('activite.liste.tous')) ?></option>
            <?php foreach (STATUTS_ACTIVITE as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $filtres['statut'] === $code ? ' selected' : '' ?>><?= e($libelleStatut($code)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="actions-filtres">
        <button type="submit" class="bouton"><?= e(t('activite.liste.appliquer')) ?></button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('activites')) ?>"><?= e(t('activite.liste.reinitialiser')) ?></a>
    </div>
</form>

<?php if (!$activites): ?>
    <div class="carte vide" role="status">
        <?php if ($filtresActifs): ?>
            <p><strong><?= e($filtres['q'] !== '' ? t('activite.liste.aucun_resultat_q', ['%q%' => $filtres['q']]) : t('activite.liste.aucun_resultat')) ?></strong></p>
            <p><?= e(t('activite.liste.modifier_criteres')) ?> <a href="<?= e(lien('activites')) ?>"><?= e(t('activite.liste.reinitialiser_filtres')) ?></a>.</p>
        <?php else: ?>
            <p><strong><?= e(t('activite.liste.dossier_vide')) ?></strong></p>
            <?php if (peutAcceder('declarer')): ?>
                <p><a href="<?= e(lien('declarer')) ?>"><?= e(t('activite.liste.declarer_premiere')) ?></a></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php else: ?>
    <form method="post" action="<?= e(lien('soumettre')) ?>">
        <?= champCsrf() ?>
        <?php foreach ($filtres as $cle => $valeur): ?>
            <input type="hidden" name="retour[<?= e($cle) ?>]" value="<?= e($valeur) ?>">
        <?php endforeach; ?>

        <div class="barre-liste">
            <p><?= (int) $nombreActivites ?> <?= e($nombreActivites > 1 ? t('activite.liste.activites') : t('activite.liste.activite')) ?></p>
            <?php if ($peutSoumettre): ?>
                <button type="submit" class="bouton bouton-secondaire"><?= e(t('activite.liste.soumettre_selection')) ?></button>
            <?php endif; ?>
        </div>

        <div class="tableau-defilant carte">
            <table>
                <thead>
                    <tr>
                        <?php if ($peutSoumettre): ?>
                            <th scope="col" class="colonne-case">
                                <input type="checkbox" id="tout-selectionner" aria-label="<?= e(t('activite.liste.selectionner_tous')) ?>">
                            </th>
                        <?php endif; ?>
                        <?= $enteteTri('date', 'activite.colonne.date') ?>
                        <?= $enteteTri('titre', 'activite.colonne.titre') ?>
                        <?= $enteteTri('type', 'activite.colonne.type') ?>
                        <?= $enteteTri('nature', 'activite.colonne.nature') ?>
                        <?= $enteteTri('statut', 'activite.colonne.statut') ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activites as $activite): ?>
                        <?php $soumettable = $activite['statut'] === 'brouillon' && (int) $activite['personnel_id'] === (int) moi()['id']; ?>
                        <tr>
                            <?php if ($peutSoumettre): ?>
                                <td class="colonne-case">
                                    <?php if ($soumettable): ?>
                                        <input type="checkbox" class="case-activite" name="selection[]" value="<?= (int) $activite['id'] ?>" aria-label="<?= e(t('activite.liste.selectionner_activite', ['%titre%' => $activite['titre']])) ?>">
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td class="sans-retour"><?= e(dateFr($activite['date_activite'])) ?></td>
                            <td><a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>"><?= e($activite['titre']) ?></a></td>
                            <td><?= e($activite['type_libelle']) ?></td>
                            <td><?= e($activite['est_collective'] ? t('activite.nature.collective') : t('activite.nature.individuelle')) ?></td>
                            <td><span class="badge badge-<?= e($activite['statut']) ?>"><?= e($libelleStatut($activite['statut'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
<?php endif; ?>

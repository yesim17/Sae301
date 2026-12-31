<?php
// views/import/rapport.php
// rapport d'un import
// avant la validation c'est la prévisualisation et rien n'est enregistré
$statut = $import['statut'];
$prefixe = $statut === 'PREVISUALISE' ? 'import.rapport.prevu.' : 'import.rapport.fait.';
$resultats = [
    'CREATION' => t($prefixe . 'CREATION'),
    'MISE_A_JOUR' => t($prefixe . 'MISE_A_JOUR'),
    'IDENTIQUE' => t($prefixe . 'IDENTIQUE'),
];
// le bouton valider est grisé s'il n'y a rien à enregistrer
$aEnregistrer = $resume['CREATION'] + $resume['MISE_A_JOUR'] + $resume['IDENTIQUE'];
?>
<div class="titre-page">
    <h1><?= e(t($statut === 'PREVISUALISE' ? 'import.rapport.titre_previsualisation' : 'import.rapport.titre_compte_rendu')) ?></h1>
    <a href="<?= e(lien($retour)) ?>"><?= e(t('import.rapport.retour')) ?></a>
</div>

<section class="carte" aria-labelledby="titre-import">
    <h2 id="titre-import"><?= e($import['nom_fichier']) ?></h2>
    <dl class="fiche">
        <div><dt><?= e(t('import.rapport.nature')) ?></dt><dd><?= e(t('import.nature.' . $import['nature'])) ?></dd></div>
        <?php if ($import['pour_personnel_id'] !== null): ?>
            <div><dt><?= e(t('import.rapport.dossier')) ?></dt><dd><?= e(trim($import['pour_prenom'] . ' ' . ($import['pour_nom_usage'] ?: $import['pour_nom']))) ?></dd></div>
        <?php endif; ?>
        <div><dt><?= e(t('import.historique.importe_par')) ?></dt><dd><?= e(t('import.rapport.par_le', ['%nom%' => nomComplet($import), '%date%' => dateHeureFr($import['cree_le'])])) ?></dd></div>
        <div><dt><?= e(t('activite.colonne.statut')) ?></dt><dd><span class="badge badge-import-<?= e($statut) ?>"><?= e(t('import.statut.' . $statut)) ?></span>
            <?php if ($import['valide_le'] !== null): ?> <?= e(t('import.rapport.le', ['%date%' => dateHeureFr($import['valide_le'])])) ?><?php endif; ?></dd></div>
        <?php if ($import['annule_le'] !== null): ?>
            <div><dt><?= e(t('import.rapport.annule_le')) ?></dt><dd><?= e(dateHeureFr($import['annule_le'])) ?></dd></div>
        <?php endif; ?>
    </dl>

    <?php // nombre de lignes par résultat ?>
    <ul class="resume-import">
        <li><strong><?= $resume['total'] ?></strong> <?= e(t('import.rapport.resume_total')) ?></li>
        <li><strong><?= $resume['CREATION'] ?></strong> <?= e(t($statut === 'PREVISUALISE' ? 'import.rapport.a_ajouter' : 'import.rapport.ajoutees')) ?></li>
        <li><strong><?= $resume['MISE_A_JOUR'] ?></strong> <?= e(t($statut === 'PREVISUALISE' ? 'import.rapport.a_mettre_a_jour' : 'import.rapport.mises_a_jour')) ?></li>
        <li><strong><?= $resume['IDENTIQUE'] ?></strong> <?= e(t('import.rapport.deja_a_jour')) ?></li>
        <li class="resume-erreurs"><strong><?= $resume['bloquantes'] ?></strong> <?= e(t('import.rapport.en_erreur')) ?></li>
        <?php if ($resume['avertissements'] > 0): ?>
            <li class="resume-avertissements"><strong><?= $resume['avertissements'] ?></strong> <?= e(t('import.rapport.avertissement')) ?></li>
        <?php endif; ?>
    </ul>

    <?php // boutons selon le statut de l'import ?>
    <?php if ($statut === 'PREVISUALISE'): ?>
        <div class="message message-attention" role="status">
            <p><?= e(t('import.rapport.attention')) ?></p>
        </div>
        <div class="actions-formulaire">
            <form method="post" action="<?= e(lien('import-valider')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $import['id'] ?>">
                <button type="submit" class="bouton"<?= $aEnregistrer === 0 ? ' disabled' : '' ?>>
                    <?= e(t('import.rapport.valider', ['%n%' => $aEnregistrer])) ?>
                </button>
            </form>
            <form method="post" action="<?= e(lien('import-abandonner')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $import['id'] ?>">
                <button type="submit" class="bouton bouton-secondaire"><?= e(t('import.rapport.abandonner')) ?></button>
            </form>
        </div>
    <?php elseif ($statut === 'VALIDE'): ?>
        <form method="post" action="<?= e(lien('import-annuler')) ?>">
            <?= champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $import['id'] ?>">
            <button type="submit" class="bouton bouton-secondaire"><?= e(t('import.rapport.annuler')) ?></button>
            <p class="aide"><?= e(t('import.rapport.annuler_aide')) ?></p>
        </form>
    <?php else: ?>
        <p><?= e(t('import.rapport.annule')) ?></p>
    <?php endif; ?>
</section>

<?php // en rouge les lignes bloquées et en orange les avertissements ?>
<section class="carte" aria-labelledby="titre-lignes">
    <h2 id="titre-lignes"><?= e(t('import.rapport.lignes_titre')) ?></h2>
    <p class="aide"><?= e(t('import.rapport.lignes_aide')) ?></p>
    <div class="tableau-defilant">
        <table>
            <thead>
            <tr>
                <th scope="col"><?= e(t('import.rapport.numero')) ?></th>
                <th scope="col"><?= e(t('import.rapport.personnel')) ?></th>
                <th scope="col">Type</th>
                <th scope="col"><?= e(t('activite.colonne.titre')) ?></th>
                <th scope="col">Date</th>
                <th scope="col"><?= e(t('import.rapport.resultat')) ?></th>
                <th scope="col"><?= e(t('import.rapport.anomalies')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($lignes as $ligne): ?>
                <tr class="<?= $ligne['bloquante'] ? 'ligne-bloquante' : ($ligne['anomalie'] !== null ? 'ligne-avertie' : '') ?>">
                    <td><?= (int) $ligne['numero'] ?></td>
                    <td>
                        <?php if ($ligne['personnel_id'] !== null): ?>
                            <?= e(nomComplet($ligne)) ?>
                        <?php elseif ($ligne['identifiant'] !== null): ?>
                            <?= e($ligne['identifiant']) ?> (<?= e(t('import.rapport.inconnu')) ?>)
                        <?php endif; ?>
                    </td>
                    <td><?= e($ligne['type_libelle']) ?></td>
                    <td><?= e($ligne['titre']) ?></td>
                    <td><?= e(dateFr($ligne['date_activite'])) ?></td>
                    <td>
                        <?php if ($ligne['bloquante']): ?>
                            <?= e(t('import.rapport.ignoree')) ?>
                        <?php elseif ($ligne['action'] !== null): ?>
                            <?= e($resultats[$ligne['action']]) ?>
                            <?php if ($ligne['activite_id'] !== null && $statut === 'VALIDE'): ?>
                                (<a href="<?= e(lien('activite', ['id' => $ligne['activite_id']])) ?>"><?= e(t('import.rapport.voir')) ?></a>)
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="texte-libre"><?= e($ligne['anomalie']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

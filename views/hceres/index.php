<?php
// views/hceres/index.php
// demande du rapport HCERES et liste des demandes

// libellé de chaque état
$libellesStatut = [
    'en_attente' => t('hceres.statut.en_attente'),
    'en_cours'   => t('hceres.statut.en_cours'),
    'pret'       => t('hceres.statut.pret'),
    'erreur'     => t('hceres.statut.erreur'),
];
?>
<h1><?= e(t('hceres.titre')) ?></h1>

<p><?= e(t('hceres.intro')) ?></p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form method="post" action="<?= e(lien('hceres-demander')) ?>" class="formulaire">
    <?= champCsrf() ?>
    <div class="champ">
        <label for="date_debut"><?= e(t('hceres.date_debut')) ?></label>
        <input type="date" id="date_debut" name="date_debut" value="<?= e($valeurs['date_debut']) ?>" required>
    </div>
    <div class="champ">
        <label for="date_fin"><?= e(t('hceres.date_fin')) ?></label>
        <input type="date" id="date_fin" name="date_fin" value="<?= e($valeurs['date_fin']) ?>" required>
    </div>
    <button type="submit"><?= e(t('hceres.bouton')) ?></button>
</form>

<h2><?= e(t('hceres.mes_demandes')) ?></h2>

<?php // le lien de téléchargement apparaît quand le rapport est prêt ?>
<?php if (empty($demandes)): ?>
    <p><?= e(t('hceres.aucune_demande')) ?></p>
<?php else: ?>
    <table class="tableau">
        <thead>
            <tr>
                <th><?= e(t('hceres.colonne.periode')) ?></th>
                <th><?= e(t('hceres.colonne.statut')) ?></th>
                <th><?= e(t('hceres.colonne.avertissement')) ?></th>
                <th><?= e(t('hceres.colonne.demandee_le')) ?></th>
                <th><?= e(t('hceres.colonne.telechargement')) ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($demandes as $demande): ?>
            <tr>
                <td><?= e(t('hceres.periode', [
                    '%debut%' => dateFr($demande['date_debut']),
                    '%fin%' => dateFr($demande['date_fin']),
                ])) ?></td>
                <td><?= e($libellesStatut[$demande['statut']] ?? $demande['statut']) ?></td>
                <td><?= e($demande['avertissement'] ?? '-') ?></td>
                <td><?= e(dateFr($demande['cree_le'])) ?></td>
                <td>
                    <?php if ($demande['statut'] === 'pret'): ?>
                        <a href="<?= e(lien('hceres-telecharger', ['id' => $demande['id']])) ?>"><?= e(t('hceres.telecharger')) ?></a>
                    <?php elseif ($demande['statut'] === 'erreur'): ?>
                        <span class="erreur"><?= e($demande['message_erreur'] ?? t('hceres.erreur_inconnue')) ?></span>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

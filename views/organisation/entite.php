<?php
// US-04 : une ligne de l'arbre de l'organisation (incluse par views/organisation/index.php).
// Attend $entite (une entité) et $responsables (les responsables en cours, rangés par identifiant d'entité).
?>
<strong><?= e(t('organisation.type.' . $entite['type_entite'])) ?></strong> : <?= e($entite['nom']) ?>
<?php if (!$entite['est_actif']): ?> <em>(<?= e(t('organisation.inactif')) ?>)</em><?php endif; ?>
<?php foreach ($responsables[(int) $entite['id']] ?? [] as $responsable): ?>
    <span class="pastille-responsable"><?= e(t('organisation.responsable_format', [
        '%fonction%' => t('organisation.fonction.' . $responsable['fonction']),
        '%nom%' => nomComplet($responsable),
    ])) ?></span>
<?php endforeach; ?>

<?php
// views/organisation/entite.php
// une case de l'organigramme
?>
<div class="organigramme-case organigramme-<?= e(strtolower($entite['type_entite'])) ?><?= $entite['est_actif'] ? '' : ' organigramme-inactif' ?>">
    <span class="organigramme-type"><?= e(t('organisation.type.' . $entite['type_entite'])) ?></span>
    <strong class="organigramme-nom"><?= e($entite['nom']) ?></strong>
    <?php if (!$entite['est_actif']): ?><em>(<?= e(t('organisation.inactif')) ?>)</em><?php endif; ?>
    <?php foreach ($responsables[(int) $entite['id']] ?? [] as $responsable): ?>
        <span class="pastille-responsable"><?= e(t('organisation.responsable_format', [
            '%fonction%' => t('organisation.fonction.' . $responsable['fonction']),
            '%nom%' => nomComplet($responsable),
        ])) ?></span>
    <?php endforeach; ?>
</div>

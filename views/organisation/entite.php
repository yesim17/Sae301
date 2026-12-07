<?php
// US-04 : une ligne de l'arbre de l'organisation (incluse par views/organisation/index.php).
// Attend $entite (une entité) et $responsables (les responsables en cours, rangés par identifiant d'entité).
?>
<strong><?= e(TYPES_ENTITE[$entite['type_entite']]) ?></strong> : <?= e($entite['nom']) ?>
<?php if (!$entite['est_actif']): ?> <em>(inactif)</em><?php endif; ?>
<?php foreach ($responsables[(int) $entite['id']] ?? [] as $responsable): ?>
    <span class="pastille-responsable"><?= e((FONCTIONS_GESTION[$responsable['fonction']] ?? $responsable['fonction']) . ' : ' . nomComplet($responsable)) ?></span>
<?php endforeach; ?>

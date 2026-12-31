<?php
// views/activite/bilan.php
// bilan d'équipe avec les activités collectives
?>
<div class="titre-page">
    <h1><?= e(t('activite.bilan.titre')) ?></h1>
</div>
<p class="aide"><?= e(t('activite.bilan.aide')) ?></p>

<?php if (!$activites): ?>
    <div class="carte vide" role="status">
        <p><strong><?= e(t('activite.bilan.vide')) ?></strong></p>
    </div>
<?php else: ?>
    <?php foreach ($activites as $activite): ?>
        <section class="carte">
            <h2><a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>"><?= e($activite['titre']) ?></a></h2>
            <p class="aide">
                <?= e(dateFr($activite['date_activite'])) ?>
                · <?= e($activite['type_libelle']) ?>
                · <?= e(t('activite.bilan.declaree_par')) ?> <?= e(nomComplet($activite)) ?>
            </p>
            <?php // co-participants avec leur rôle et leur statut ?>
            <ul class="liste-participants">
                <?php foreach ($participants[$activite['id']] ?? [] as $participant): ?>
                    <li>
                        <span><?= e(libellePersonnel($participant)) ?> - <?= e($participant['role']) ?></span>
                        <span class="badge badge-<?= e($participant['statut']) ?>"><?= e(isset(STATUTS_PARTICIPATION[$participant['statut']]) ? t('activite.participation.' . strtolower($participant['statut'])) : $participant['statut']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

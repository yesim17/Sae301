<div class="titre-page">
    <h1><?= e(t('alerte.titre')) ?></h1>
</div>

<?php if (!$alertes): ?>
    <div class="carte vide" role="status">
        <p><strong><?= e(t('alerte.aucune')) ?></strong></p>
    </div>
<?php else: ?>
    <?php foreach ($alertes as $alerte): ?>
        <section class="carte alerte<?= $alerte['est_lue'] ? '' : ' alerte-non-lue' ?>">
            <div class="alerte-entete">
                <h2><?= e($alerte['titre']) ?></h2>
                <?php if ($alerte['statut'] !== null): ?>
                    <span class="badge badge-<?= e($alerte['statut']) ?>"><?= e(t('alerte.statut.' . strtolower((string) $alerte['statut']))) ?></span>
                <?php endif; ?>
            </div>
            <p><?= e($alerte['message']) ?></p>
            <p class="aide"><?= e(t('alerte.recue_le', ['%date%' => dateHeureFr($alerte['cree_le'])])) ?></p>

            <div class="actions-alerte">
                <?php if ($alerte['statut'] === 'EN_ATTENTE'): ?>
                    <form method="post" action="<?= e(lien('alerte-repondre')) ?>">
                        <?= champCsrf() ?>
                        <input type="hidden" name="participation_id" value="<?= (int) $alerte['participation_id'] ?>">
                        <button type="submit" class="bouton" name="reponse" value="confirmer"><?= e(t('alerte.confirmer')) ?></button>
                        <button type="submit" class="bouton bouton-secondaire" name="reponse" value="refuser"><?= e(t('alerte.refuser')) ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($alerte['activite_id'] !== null): ?>
                    <a href="<?= e(lien('activite', ['id' => $alerte['activite_id']])) ?>"><?= e(t('alerte.voir_activite')) ?></a>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

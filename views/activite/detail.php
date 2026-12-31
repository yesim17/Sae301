<?php
// views/activite/detail.php
// détail d'une activité avec ses co-participants
?>
<div class="titre-page">
    <h1><?= e($activite['titre']) ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('activites')) ?>"><?= e(t('activite.detail.retour')) ?></a>
</div>

<?php // message si la période est gelée ?>
<?php if (!empty($messageGel)): ?>
    <div class="message message-erreur" role="status"><?= e($messageGel) ?></div>
<?php endif; ?>

<section class="carte">
    <dl class="fiche">
        <div><dt><?= e(t('activite.colonne.date')) ?></dt><dd><?= e(dateFr($activite['date_activite'])) ?></dd></div>
        <div><dt><?= e(t('activite.colonne.type')) ?></dt><dd><?= e($activite['type_libelle']) ?></dd></div>
        <div><dt><?= e(t('activite.colonne.nature')) ?></dt><dd><?= e($activite['est_collective'] ? t('activite.nature.collective') : t('activite.nature.individuelle')) ?></dd></div>
        <div><dt><?= e(t('activite.colonne.statut')) ?></dt><dd><span class="badge badge-<?= e($activite['statut']) ?>"><?= e(isset(STATUTS_ACTIVITE[$activite['statut']]) ? t('activite.statut.' . $activite['statut']) : $activite['statut']) ?></span></dd></div>
        <div><dt><?= e(t('activite.detail.declaree_par')) ?></dt><dd><?= e(nomComplet($activite)) ?></dd></div>
        <div><dt><?= e(t('activite.detail.structure')) ?></dt><dd><?= e($activite['structure_nom'] ?: t('activite.commun.aucune')) ?></dd></div>
    </dl>
    <?php if ($activite['description'] !== null && $activite['description'] !== ''): ?>
        <h2><?= e(t('activite.detail.description')) ?></h2>
        <p class="texte-libre"><?= e($activite['description']) ?></p>
    <?php endif; ?>
    <?php // une activité importée en brouillon peut encore être complétée ?>
    <?php if (!empty($activite['cle_import']) && $activite['statut'] === 'brouillon'
        && (int) $activite['personnel_id'] === (int) moi()['id'] && peutAcceder('import-completer')): ?>
        <p class="aide"><?= e(t('activite.detail.vient_import')) ?>
            <a href="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>"><?= e(t('activite.detail.completer')) ?></a></p>
    <?php endif; ?>
</section>

<?php // tableau des co-participants ?>
<?php if ($activite['est_collective']): ?>
    <section class="carte">
        <h2><?= e(t('activite.detail.co_participants')) ?></h2>
        <?php if (!$participants): ?>
            <p><?= e(t('activite.detail.aucun_participant')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                    <tr>
                        <th scope="col"><?= e(t('activite.detail.personne')) ?></th>
                        <th scope="col"><?= e(t('activite.detail.role')) ?></th>
                        <th scope="col"><?= e(t('activite.detail.reponse')) ?></th>
                        <?php if ($peutModifierParticipants): ?><th scope="col"><span class="visuellement-cache"><?= e(t('activite.detail.actions')) ?></span></th><?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($participants as $participant): ?>
                        <tr>
                            <td><?= e(libellePersonnel($participant)) ?></td>
                            <td><?= e($participant['role']) ?></td>
                            <td><span class="badge badge-<?= e($participant['statut']) ?>"><?= e(isset(STATUTS_PARTICIPATION[$participant['statut']]) ? t('activite.participation.' . strtolower($participant['statut'])) : $participant['statut']) ?></span></td>
                            <?php if ($peutModifierParticipants): ?>
                                <td>
                                    <?php // on retire seulement quelqu'un qui n'a pas confirmé ?>
                                    <?php if ($participant['statut'] !== 'CONFIRME'): ?>
                                        <form method="post" action="<?= e(lien('participant-retirer')) ?>">
                                            <?= champCsrf() ?>
                                            <input type="hidden" name="activite_id" value="<?= (int) $activite['id'] ?>">
                                            <input type="hidden" name="participation_id" value="<?= (int) $participant['id'] ?>">
                                            <button type="submit" class="bouton bouton-secondaire"><?= e(t('activite.detail.retirer')) ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php // ajout d'un co-participant pour le déclarant ?>
        <?php if ($peutModifierParticipants): ?>
            <h3><?= e(t('activite.detail.ajouter_participant')) ?></h3>
            <form class="ligne-participant" method="post" action="<?= e(lien('participant-ajouter')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="activite_id" value="<?= (int) $activite['id'] ?>">
                <div class="champ">
                    <label for="ajout-personnel"><?= e(t('activite.detail.membre_personnel')) ?></label>
                    <select id="ajout-personnel" name="personnel_id">
                        <option value=""><?= e(t('activite.detail.choisir_personne')) ?></option>
                        <?php foreach ($collegues as $collegue): ?>
                            <option value="<?= (int) $collegue['id'] ?>"><?= e(libellePersonnel($collegue)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="ajout-role"><?= e(t('activite.detail.role')) ?> <span class="requis">*</span></label>
                    <select id="ajout-role" name="role">
                        <option value=""><?= e(t('activite.detail.choisir_role')) ?></option>
                        <?php foreach (ROLES_PARTICIPATION as $role): ?>
                            <option value="<?= e($role) ?>"><?= e($role) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="bouton"><?= e(t('activite.detail.ajouter')) ?></button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (!empty($fusion)): ?>
    <?php // j'ai fusionné ma déclaration ici et je peux annuler ?>
    <section class="carte" aria-labelledby="titre-fusion">
        <h2 id="titre-fusion"><?= e(t('activite.fusion.titre')) ?></h2>
        <p><?= e(t('activite.fusion.resume', [
            '%date%' => dateHeureFr($fusion['fusionne_le']),
            '%titre%' => $fusion['titre'],
            '%date_activite%' => dateFr($fusion['date_activite']),
            '%role%' => $fusion['role'],
        ])) ?></p>
        <?php if (!empty($messageGelFusion)): ?>
            <p class="message message-erreur" role="status"><?= e(t('activite.fusion.annulation_impossible', ['%raison%' => $messageGelFusion])) ?></p>
        <?php else: ?>
            <p class="aide"><?= e(t('activite.fusion.aide')) ?></p>
            <form method="post" action="<?= e(lien('fusion-annuler')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="fusion_id" value="<?= (int) $fusion['id'] ?>">
                <button type="submit" class="bouton bouton-secondaire"><?= e(t('activite.fusion.annuler')) ?></button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

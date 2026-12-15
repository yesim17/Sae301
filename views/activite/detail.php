<div class="titre-page">
    <h1><?= e($activite['titre']) ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('activites')) ?>">Retour au dossier</a>
</div>

<?php if (!empty($messageGel)): ?>
    <div class="message message-erreur" role="status"><?= e($messageGel) ?></div>
<?php endif; ?>

<section class="carte">
    <dl class="fiche">
        <div><dt>Date</dt><dd><?= e(dateFr($activite['date_activite'])) ?></dd></div>
        <div><dt>Type</dt><dd><?= e($activite['type_libelle']) ?></dd></div>
        <div><dt>Nature</dt><dd><?= $activite['est_collective'] ? 'Collective' : 'Individuelle' ?></dd></div>
        <div><dt>Statut</dt><dd><span class="badge badge-<?= e($activite['statut']) ?>"><?= e(STATUTS_ACTIVITE[$activite['statut']] ?? $activite['statut']) ?></span></dd></div>
        <div><dt>Déclarée par</dt><dd><?= e(nomComplet($activite)) ?></dd></div>
        <div><dt>Structure</dt><dd><?= e($activite['structure_nom'] ?: 'Aucune') ?></dd></div>
    </dl>
    <?php if ($activite['description'] !== null && $activite['description'] !== ''): ?>
        <h2>Description</h2>
        <p class="texte-libre"><?= e($activite['description']) ?></p>
    <?php endif; ?>
    <?php // US-12 : une donnée importée dans son dossier peut être contrôlée et complétée tant qu'elle est en brouillon. ?>
    <?php if (!empty($activite['cle_import']) && $activite['statut'] === 'brouillon'
        && (int) $activite['personnel_id'] === (int) moi()['id'] && peutAcceder('import-completer')): ?>
        <p class="aide">Cette activité vient d'un import.
            <a href="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>">La compléter</a></p>
    <?php endif; ?>
</section>

<?php if ($activite['est_collective']): ?>
    <section class="carte">
        <h2>Co-participants</h2>
        <?php if (!$participants): ?>
            <p>Aucun co-participant pour le moment.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                    <tr>
                        <th scope="col">Personne</th>
                        <th scope="col">Rôle</th>
                        <th scope="col">Réponse</th>
                        <?php if ($peutModifierParticipants): ?><th scope="col"><span class="visuellement-cache">Actions</span></th><?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($participants as $participant): ?>
                        <tr>
                            <td><?= e(libellePersonnel($participant)) ?></td>
                            <td><?= e($participant['role']) ?></td>
                            <td><span class="badge badge-<?= e($participant['statut']) ?>"><?= e(STATUTS_PARTICIPATION[$participant['statut']] ?? $participant['statut']) ?></span></td>
                            <?php if ($peutModifierParticipants): ?>
                                <td>
                                    <?php if ($participant['statut'] !== 'CONFIRME'): ?>
                                        <form method="post" action="<?= e(lien('participant-retirer')) ?>">
                                            <?= champCsrf() ?>
                                            <input type="hidden" name="activite_id" value="<?= (int) $activite['id'] ?>">
                                            <input type="hidden" name="participation_id" value="<?= (int) $participant['id'] ?>">
                                            <button type="submit" class="bouton bouton-secondaire">Retirer</button>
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

        <?php if ($peutModifierParticipants): ?>
            <h3>Ajouter un co-participant</h3>
            <form class="ligne-participant" method="post" action="<?= e(lien('participant-ajouter')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="activite_id" value="<?= (int) $activite['id'] ?>">
                <div class="champ">
                    <label for="ajout-personnel">Membre du personnel</label>
                    <select id="ajout-personnel" name="personnel_id">
                        <option value="">Choisir une personne</option>
                        <?php foreach ($collegues as $collegue): ?>
                            <option value="<?= (int) $collegue['id'] ?>"><?= e(libellePersonnel($collegue)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="ajout-role">Rôle <span class="requis">*</span></label>
                    <select id="ajout-role" name="role">
                        <option value="">Choisir un rôle</option>
                        <?php foreach (ROLES_PARTICIPATION as $role): ?>
                            <option value="<?= e($role) ?>"><?= e($role) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="bouton">Ajouter</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (!empty($fusion)): ?>
    <?php // US-08 : j'ai fusionné ma déclaration avec cette activité ; je peux annuler, sauf si une période est gelée. ?>
    <section class="carte" aria-labelledby="titre-fusion">
        <h2 id="titre-fusion">Votre déclaration fusionnée</h2>
        <p>Le <?= e(dateHeureFr($fusion['fusionne_le'])) ?>, vous avez fusionné votre déclaration
            « <?= e($fusion['titre']) ?> » du <?= e(dateFr($fusion['date_activite'])) ?> avec cette activité :
            vous en êtes co-participant(e) avec le rôle « <?= e($fusion['role']) ?> ».</p>
        <?php if (!empty($messageGelFusion)): ?>
            <p class="message message-erreur" role="status">Annulation impossible : <?= e($messageGelFusion) ?></p>
        <?php else: ?>
            <p class="aide">Si ce n'était pas la même activité, annulez la fusion : vous ne serez plus co-participant(e) ici,
                et votre déclaration redeviendra une activité séparée (en brouillon), avec vos co-participants.</p>
            <form method="post" action="<?= e(lien('fusion-annuler')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="fusion_id" value="<?= (int) $fusion['id'] ?>">
                <button type="submit" class="bouton bouton-secondaire">Annuler la fusion</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

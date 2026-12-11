
<div class="titre-page">
    <h1>Relances et rappels</h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<p class="aide">
    Les comptes désactivés ne reçoivent rien, et une personne ne reçoit qu'une seule relance
    tous les <?= (int) $reglages['delai_entre_relances_jours'] ?> jours.
</p>

<section class="carte" aria-labelledby="titre-reglages">
    <h2 id="titre-reglages">Réglages</h2>
    <form method="post" action="<?= e(lien('relances-reglages')) ?>">
        <?= champCsrf() ?>
        <div class="grille-champs">
            <div class="champ">
                <label for="seuil_inactivite_jours">Relance d'inactivité après (jours sans activité)</label>
                <input type="number" id="seuil_inactivite_jours" name="seuil_inactivite_jours" min="1" max="365" required
                       value="<?= (int) $reglages['seuil_inactivite_jours'] ?>">
            </div>
            <div class="champ">
                <label for="fenetre_rappel_jours">Rappel d'échéance (jours avant la date)</label>
                <input type="number" id="fenetre_rappel_jours" name="fenetre_rappel_jours" min="1" max="365" required
                       value="<?= (int) $reglages['fenetre_rappel_jours'] ?>">
            </div>
            <div class="champ">
                <label for="delai_entre_relances_jours">Délai entre deux relances (jours)</label>
                <input type="number" id="delai_entre_relances_jours" name="delai_entre_relances_jours" min="1" max="365" required
                       value="<?= (int) $reglages['delai_entre_relances_jours'] ?>">
            </div>
            <div class="champ">
                <label for="periodicite_envoi_jours">Envoi automatique tous les (jours)</label>
                <input type="number" id="periodicite_envoi_jours" name="periodicite_envoi_jours" min="1" max="365" required
                       value="<?= (int) $reglages['periodicite_envoi_jours'] ?>">
            </div>
        </div>
        <p>
            <label>
                <input type="checkbox" name="envoi_automatique" value="1"<?= $reglages['envoi_automatique'] ? ' checked' : '' ?>>
                Envoyer les relances automatiquement
            </label>
        </p>
        <p class="aide">
            L'envoi automatique est fait par le script <code>scripts/relances_automatiques.php</code>, à lancer
            chaque jour avec cron (par exemple <code>0 8 * * * php /chemin/du/site/scripts/relances_automatiques.php</code>).
            Il n'envoie que si la périodicité choisie est écoulée.
            <?php if ($reglages['dernier_envoi_auto']): ?>
                Dernier envoi automatique : <?= e(dateHeureFr($reglages['dernier_envoi_auto'])) ?>.
            <?php else: ?>
                Aucun envoi automatique pour le moment.
            <?php endif; ?>
        </p>
        <button type="submit" class="bouton">Enregistrer les réglages</button>
    </form>
</section>

<section class="carte">
    <h2>Relance d'inactivité</h2>
    <p class="aide">Personnels actifs sans aucune activité déclarée depuis plus de <?= (int) $reglages['seuil_inactivite_jours'] ?> jours.</p>
    <?php if (!$inactifs): ?>
        <p>Personne à relancer.</p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col">Personnel</th>
                    <th scope="col">Dernière activité</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($inactifs as $p): ?>
                    <tr>
                        <td><?= e(libellePersonnel($p)) ?></td>
                        <td class="sans-retour"><?= $p['derniere_activite'] ? e(dateFr($p['derniere_activite'])) : 'Aucune' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <form method="post" action="<?= e(lien('relances-envoyer')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <input type="hidden" name="type" value="inactivite">
            <button type="submit" class="bouton">Envoyer la relance (<?= count($inactifs) ?>)</button>
        </form>
    <?php endif; ?>
</section>

<section class="carte">
    <h2>Rappel d'échéance</h2>
    <p class="aide">
        Campagnes ouvertes qui se terminent dans les <?= (int) $reglages['fenetre_rappel_jours'] ?> prochains jours,
        pour les personnels qui n'ont encore rien soumis. Une campagne terminée ou clôturée n'envoie plus de rappel.
    </p>
    <?php if (!$echeances): ?>
        <p>Aucun rappel à envoyer.</p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col">Personnel</th>
                    <th scope="col">Campagne</th>
                    <th scope="col">Échéance</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($echeances as $p): ?>
                    <tr>
                        <td><?= e(libellePersonnel($p)) ?></td>
                        <td><?= e($p['campagne_titre']) ?></td>
                        <td class="sans-retour"><?= e(dateFr($p['date_fin'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <form method="post" action="<?= e(lien('relances-envoyer')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <input type="hidden" name="type" value="echeance">
            <button type="submit" class="bouton">Envoyer les rappels (<?= count($echeances) ?>)</button>
        </form>
    <?php endif; ?>
</section>

<section class="carte">
    <h2>Appels à projets</h2>
    <p class="aide">
        Ajoutez un appel avec sa date de retour et les personnels concernés : un rappel leur est envoyé quand la date
        approche (dans les <?= (int) $reglages['fenetre_rappel_jours'] ?> prochains jours). Plus aucun rappel n'est envoyé
        une fois la date passée ou l'appel retiré.
    </p>
    <?php if ($appels): ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col">Appel à projets</th>
                    <th scope="col">Date de retour</th>
                    <th scope="col">Personnels concernés</th>
                    <th scope="col">Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($appels as $a): ?>
                    <tr>
                        <td><?= e($a['titre']) ?></td>
                        <td class="sans-retour"><?= e(dateFr($a['date_retour'])) ?></td>
                        <td><?= (int) $a['nb_destinataires'] ?></td>
                        <td>
                            <form method="post" action="<?= e(lien('appel-projets-retirer')) ?>">
                                <?= champCsrf() ?>
                                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="bouton bouton-secondaire">Retirer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>Aucun appel à projets en cours.</p>
    <?php endif; ?>

    <?php if ($rappelsAppels): ?>
        <h3>Rappels à envoyer</h3>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col">Personnel</th>
                    <th scope="col">Appel à projets</th>
                    <th scope="col">Date de retour</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rappelsAppels as $p): ?>
                    <tr>
                        <td><?= e(libellePersonnel($p)) ?></td>
                        <td><?= e($p['appel_titre']) ?></td>
                        <td class="sans-retour"><?= e(dateFr($p['date_retour'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <form method="post" action="<?= e(lien('relances-envoyer')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <input type="hidden" name="type" value="appels">
            <button type="submit" class="bouton">Envoyer les rappels (<?= count($rappelsAppels) ?>)</button>
        </form>
    <?php endif; ?>

    <h3>Ajouter un appel à projets</h3>
    <form method="post" action="<?= e(lien('appel-projets-ajouter')) ?>">
        <?= champCsrf() ?>
        <div class="grille-champs">
            <div class="champ">
                <label for="titre-appel">Titre</label>
                <input type="text" id="titre-appel" name="titre" maxlength="255" required>
            </div>
            <div class="champ">
                <label for="date-retour-appel">Date de retour</label>
                <input type="date" id="date-retour-appel" name="date_retour" required>
            </div>
        </div>
        <fieldset>
            <legend>Personnels concernés</legend>
            <?php foreach ($personnels as $p): ?>
                <div>
                    <label>
                        <input type="checkbox" name="destinataires[]" value="<?= (int) $p['id'] ?>">
                        <?= e(libellePersonnel($p)) ?>
                    </label>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <button type="submit" class="bouton">Ajouter l'appel</button>
    </form>
</section>

<section class="carte">
    <h2>Dernières relances envoyées</h2>
    <?php if (!$historique): ?>
        <p>Aucune relance envoyée pour le moment.</p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Personnel</th>
                    <th scope="col">Type</th>
                    <th scope="col">Campagne ou appel</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($historique as $r): ?>
                    <tr>
                        <td class="sans-retour"><?= e(dateHeureFr($r['envoyee_le'])) ?></td>
                        <td><?= e(libellePersonnel($r)) ?></td>
                        <td><?= e(TYPES_RELANCE_LIBELLES[$r['type_relance']] ?? $r['type_relance']) ?></td>
                        <td><?= e($r['campagne_titre'] ?? $r['appel_titre']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="titre-page">
    <h1><?= e(t('relance.titre')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<p class="aide">
    <?= e(t('relance.aide_envoi', ['%jours%' => (int) $reglages['delai_entre_relances_jours']])) ?>
</p>

<section class="carte" aria-labelledby="titre-reglages">
    <h2 id="titre-reglages"><?= e(t('relance.reglages')) ?></h2>
    <form method="post" action="<?= e(lien('relances-reglages')) ?>">
        <?= champCsrf() ?>
        <div class="grille-champs">
            <div class="champ">
                <label for="seuil_inactivite_jours"><?= e(t('relance.seuil_inactivite')) ?></label>
                <input type="number" id="seuil_inactivite_jours" name="seuil_inactivite_jours" min="1" max="365" required
                       value="<?= (int) $reglages['seuil_inactivite_jours'] ?>">
            </div>
            <div class="champ">
                <label for="fenetre_rappel_jours"><?= e(t('relance.fenetre_rappel')) ?></label>
                <input type="number" id="fenetre_rappel_jours" name="fenetre_rappel_jours" min="1" max="365" required
                       value="<?= (int) $reglages['fenetre_rappel_jours'] ?>">
            </div>
            <div class="champ">
                <label for="delai_entre_relances_jours"><?= e(t('relance.delai_entre_relances')) ?></label>
                <input type="number" id="delai_entre_relances_jours" name="delai_entre_relances_jours" min="1" max="365" required
                       value="<?= (int) $reglages['delai_entre_relances_jours'] ?>">
            </div>
            <div class="champ">
                <label for="periodicite_envoi_jours"><?= e(t('relance.periodicite_envoi')) ?></label>
                <input type="number" id="periodicite_envoi_jours" name="periodicite_envoi_jours" min="1" max="365" required
                       value="<?= (int) $reglages['periodicite_envoi_jours'] ?>">
            </div>
        </div>
        <p>
            <label>
                <input type="checkbox" name="envoi_automatique" value="1"<?= $reglages['envoi_automatique'] ? ' checked' : '' ?>>
                <?= e(t('relance.envoyer_automatiquement')) ?>
            </label>
        </p>
        <p class="aide">
            <?= e(t('relance.aide_auto_script')) ?>
            <code>scripts/relances_automatiques.php</code><?= e(t('relance.aide_auto_cron')) ?>
            <code>0 8 * * * php /chemin/du/site/scripts/relances_automatiques.php</code><?= e(t('relance.aide_auto_fin')) ?>
            <?php if ($reglages['dernier_envoi_auto']): ?>
                <?= e(t('relance.dernier_envoi', ['%date%' => dateHeureFr($reglages['dernier_envoi_auto'])])) ?>
            <?php else: ?>
                <?= e(t('relance.aucun_envoi_auto')) ?>
            <?php endif; ?>
        </p>
        <button type="submit" class="bouton"><?= e(t('relance.enregistrer_reglages')) ?></button>
    </form>
</section>

<section class="carte">
    <h2><?= e(t('relance.inactivite_titre')) ?></h2>
    <p class="aide"><?= e(t('relance.inactivite_aide', ['%jours%' => (int) $reglages['seuil_inactivite_jours']])) ?></p>
    <?php if (!$inactifs): ?>
        <p><?= e(t('relance.personne_a_relancer')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('relance.colonne_personnel')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_derniere_activite')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($inactifs as $p): ?>
                    <tr>
                        <td><?= e(libellePersonnel($p)) ?></td>
                        <td class="sans-retour"><?= $p['derniere_activite'] ? e(dateFr($p['derniere_activite'])) : e(t('relance.aucune')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <form method="post" action="<?= e(lien('relances-envoyer')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <input type="hidden" name="type" value="inactivite">
            <button type="submit" class="bouton"><?= e(t('relance.envoyer_relance', ['%nombre%' => count($inactifs)])) ?></button>
        </form>
    <?php endif; ?>
</section>

<section class="carte">
    <h2><?= e(t('relance.echeance_titre')) ?></h2>
    <p class="aide">
        <?= e(t('relance.echeance_aide', ['%jours%' => (int) $reglages['fenetre_rappel_jours']])) ?>
    </p>
    <?php if (!$echeances): ?>
        <p><?= e(t('relance.aucun_rappel')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('relance.colonne_personnel')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_campagne')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_echeance')) ?></th>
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
            <button type="submit" class="bouton"><?= e(t('relance.envoyer_rappels', ['%nombre%' => count($echeances)])) ?></button>
        </form>
    <?php endif; ?>
</section>

<section class="carte">
    <h2><?= e(t('relance.appels_titre')) ?></h2>
    <p class="aide">
        <?= e(t('relance.appels_aide', ['%jours%' => (int) $reglages['fenetre_rappel_jours']])) ?>
    </p>
    <?php if ($appels): ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('relance.colonne_appel')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_date_retour')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_destinataires')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_action')) ?></th>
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
                                <button type="submit" class="bouton bouton-secondaire"><?= e(t('relance.retirer')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p><?= e(t('relance.aucun_appel')) ?></p>
    <?php endif; ?>

    <?php if ($rappelsAppels): ?>
        <h3><?= e(t('relance.rappels_a_envoyer')) ?></h3>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('relance.colonne_personnel')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_appel')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_date_retour')) ?></th>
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
            <button type="submit" class="bouton"><?= e(t('relance.envoyer_rappels', ['%nombre%' => count($rappelsAppels)])) ?></button>
        </form>
    <?php endif; ?>

    <h3><?= e(t('relance.ajouter_appel_titre')) ?></h3>
    <form method="post" action="<?= e(lien('appel-projets-ajouter')) ?>">
        <?= champCsrf() ?>
        <div class="grille-champs">
            <div class="champ">
                <label for="titre-appel"><?= e(t('relance.colonne_appel_titre')) ?></label>
                <input type="text" id="titre-appel" name="titre" maxlength="255" required>
            </div>
            <div class="champ">
                <label for="date-retour-appel"><?= e(t('relance.colonne_date_retour')) ?></label>
                <input type="date" id="date-retour-appel" name="date_retour" required>
            </div>
        </div>
        <fieldset>
            <legend><?= e(t('relance.colonne_destinataires')) ?></legend>
            <?php foreach ($personnels as $p): ?>
                <div>
                    <label>
                        <input type="checkbox" name="destinataires[]" value="<?= (int) $p['id'] ?>">
                        <?= e(libellePersonnel($p)) ?>
                    </label>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <button type="submit" class="bouton"><?= e(t('relance.ajouter_appel')) ?></button>
    </form>
</section>

<section class="carte">
    <h2><?= e(t('relance.historique_titre')) ?></h2>
    <?php if (!$historique): ?>
        <p><?= e(t('relance.aucun_historique')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('relance.colonne_date')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_personnel')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_type')) ?></th>
                    <th scope="col"><?= e(t('relance.colonne_campagne_ou_appel')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($historique as $r): ?>
                    <tr>
                        <td class="sans-retour"><?= e(dateHeureFr($r['envoyee_le'])) ?></td>
                        <td><?= e(libellePersonnel($r)) ?></td>
                        <td><?= e(t('relance.type.' . strtolower((string) $r['type_relance']))) ?></td>
                        <td><?= e($r['campagne_titre'] ?? $r['appel_titre']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

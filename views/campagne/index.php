<?php
// views/campagne/index.php
// création et liste des campagnes avec les réouvertures
?>
<form action="index.php?page=campagnes" method="POST">
    <?= champCsrf() ?>

    <div class="form-group mb-3">
        <label for="titre"><?= e(t('campagne.form.titre')) ?></label>
        <input type="text" id="titre" name="titre" class="form-control"
               value="<?= htmlspecialchars($valeurs['titre'] ?? '') ?>" required>
        <?php if (isset($erreurs['titre'])): ?>
            <div class="text-danger"><?= $erreurs['titre'] ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group mb-3">
        <label for="periode_reference"><?= e(t('campagne.form.periode')) ?></label>
        <input type="text" id="periode_reference" name="periode_reference" class="form-control"
               value="<?= htmlspecialchars($valeurs['periode_reference'] ?? '') ?>" required>
        <?php if (isset($erreurs['periode_reference'])): ?>
            <div class="text-danger"><?= $erreurs['periode_reference'] ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group mb-3">
        <label for="nature"><?= e(t('campagne.form.nature')) ?></label>
        <select id="nature" name="nature" class="form-control" required>
            <option value=""><?= e(t('campagne.form.selectionner')) ?></option>
            <option value="Saisie des activités" <?= ($valeurs['nature'] ?? '') === 'Saisie des activités' ? 'selected' : '' ?>><?= e(t('campagne.nature.saisie')) ?></option>
            <option value="Validation annuelle" <?= ($valeurs['nature'] ?? '') === 'Validation annuelle' ? 'selected' : '' ?>><?= e(t('campagne.nature.validation')) ?></option>
            <option value="Autre" <?= ($valeurs['nature'] ?? '') === 'Autre' ? 'selected' : '' ?>><?= e(t('campagne.nature.autre')) ?></option>
        </select>
        <?php if (isset($erreurs['nature'])): ?>
            <div class="text-danger"><?= $erreurs['nature'] ?></div>
        <?php endif; ?>
    </div>

    <div class="row">
        <div class="col-md-6 form-group mb-3">
            <label for="date_debut"><?= e(t('campagne.form.date_debut')) ?></label>
            <input type="date" id="date_debut" name="date_debut" class="form-control"
                   value="<?= htmlspecialchars($valeurs['date_debut'] ?? '') ?>" required>
            <?php if (isset($erreurs['date_debut'])): ?>
                <div class="text-danger"><?= $erreurs['date_debut'] ?></div>
            <?php endif; ?>
        </div>
        <div class="col-md-6 form-group mb-3">
            <label for="date_fin"><?= e(t('campagne.form.date_fin')) ?></label>
            <input type="date" id="date_fin" name="date_fin" class="form-control"
                   value="<?= htmlspecialchars($valeurs['date_fin'] ?? '') ?>" required>
            <?php if (isset($erreurs['date_fin'])): ?>
                <div class="text-danger"><?= $erreurs['date_fin'] ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-group mb-3">
        <label for="description"><?= e(t('campagne.form.description')) ?></label>
        <textarea id="description" name="description" class="form-control" rows="3"><?= htmlspecialchars($valeurs['description'] ?? '') ?></textarea>
    </div>

    <button type="submit" class="btn btn-primary"><?= e(t('campagne.form.enregistrer')) ?></button>
</form>

<section class="carte">
    <h2><?= e(t('campagne.liste.titre')) ?></h2>
    <?php if (!$campagnes): ?>
        <p><?= e(t('campagne.liste.vide')) ?></p>
    <?php else: ?>
        <?php $aujourdhui = date('Y-m-d'); ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('campagne.colonne.titre')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.nature')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.periode')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.statut')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.donnees')) ?></th>
                    <th scope="col"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($campagnes as $campagne): ?>
                    <?php
                    // statut affiché et ce qu'on a le droit de faire
                    if (!$campagne['est_actif']) {
                        $statut = t('campagne.statut.cloturee');
                    } elseif ($campagne['date_fin'] < $aujourdhui) {
                        $statut = t('campagne.statut.terminee');
                    } elseif ($campagne['date_debut'] > $aujourdhui) {
                        $statut = t('campagne.statut.a_venir');
                    } else {
                        $statut = t('campagne.statut.en_cours');
                    }
                    $cloturable = $campagne['est_actif'] && $campagne['date_fin'] >= $aujourdhui;
                    $gelee = campagneGelee($campagne);
                    $actives = $reouverturesActives[(int) $campagne['id']] ?? [];
                    ?>
                    <tr>
                        <td><?= e($campagne['titre']) ?></td>
                        <td><?= e(libelleNature($campagne['nature'])) ?></td>
                        <td class="sans-retour"><?= e(dateFr($campagne['date_debut'])) ?> → <?= e(dateFr($campagne['date_fin'])) ?></td>
                        <td><?= e($statut) ?></td>
                        <td>
                            <?php // données modifiables gelées ou rouvertes ?>
                            <?php if (!$gelee): ?>
                                <?= e(t('campagne.donnees.modifiables')) ?>
                            <?php elseif (!$actives): ?>
                                <span class="badge badge-REFUSE"><?= e(t('campagne.donnees.gelees')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-EN_ATTENTE"><?= e(t('campagne.donnees.rouvertes')) ?></span>
                                <?php foreach ($actives as $reouverture): ?>
                                    <div>
                                        <?= e($reouverture['cible_libelle']) ?><br>
                                        <?= e(t('campagne.motif')) ?> : <?= e($reouverture['motif']) ?>
                                        <?php if (peutAcceder('campagne-regeler')): ?>
                                            <form method="post" action="<?= e(lien('campagne-regeler')) ?>">
                                                <?= champCsrf() ?>
                                                <input type="hidden" name="reouverture_id" value="<?= (int) $reouverture['id'] ?>">
                                                <button type="submit" class="bouton bouton-secondaire"><?= e(t('campagne.action.geler_a_nouveau')) ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php // bouton pour clôturer ?>
                            <?php if ($cloturable): ?>
                                <form method="post" action="<?= e(lien('campagne-cloturer')) ?>"
                                      onsubmit="return confirm('<?= e(t('campagne.rouvrir.confirmer')) ?>');">
                                    <?= champCsrf() ?>
                                    <input type="hidden" name="campagne_id" value="<?= (int) $campagne['id'] ?>">
                                    <button type="submit" class="bouton bouton-secondaire"><?= e(t('campagne.action.cloturer')) ?></button>
                                </form>
                            <?php endif; ?>
                            <?php // formulaire de réouverture avec un motif obligatoire ?>
                            <?php if ($gelee && peutAcceder('campagne-rouvrir')): ?>
                                <details>
                                    <summary><?= e(t('campagne.rouvrir.titre')) ?></summary>
                                    <form method="post" action="<?= e(lien('campagne-rouvrir')) ?>">
                                        <?= champCsrf() ?>
                                        <input type="hidden" name="campagne_id" value="<?= (int) $campagne['id'] ?>">
                                        <div class="champ">
                                            <label for="cible-<?= (int) $campagne['id'] ?>"><?= e(t('campagne.rouvrir.pour_qui')) ?></label>
                                            <select id="cible-<?= (int) $campagne['id'] ?>" name="personnel_cible_id">
                                                <option value=""><?= e(t('campagne.tout_le_monde')) ?></option>
                                                <?php foreach ($personnels as $personnel): ?>
                                                    <option value="<?= (int) $personnel['id'] ?>"><?= e(libellePersonnel($personnel)) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="champ">
                                            <label for="motif-<?= (int) $campagne['id'] ?>"><?= e(t('campagne.rouvrir.motif')) ?> <span class="requis">*</span></label>
                                            <textarea id="motif-<?= (int) $campagne['id'] ?>" name="motif" rows="2" maxlength="500" required></textarea>
                                        </div>
                                        <button type="submit" class="bouton"><?= e(t('campagne.action.rouvrir')) ?></button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</section>

<?php // historique des réouvertures ?>
<?php if ($historiqueReouvertures): ?>
    <section class="carte">
        <h2><?= e(t('campagne.reouvertures.titre')) ?></h2>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col"><?= e(t('campagne.colonne.campagne')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.pour')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.motif')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.rouverte_le')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.par')) ?></th>
                    <th scope="col"><?= e(t('campagne.colonne.etat')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($historiqueReouvertures as $ligne): ?>
                    <tr>
                        <td><?= e($ligne['campagne_titre']) ?></td>
                        <td><?= e($ligne['cible_libelle']) ?></td>
                        <td><?= e($ligne['motif']) ?></td>
                        <td class="sans-retour"><?= e(dateHeureFr($ligne['ouvert_le'])) ?></td>
                        <td><?= e($ligne['par_libelle']) ?></td>
                        <td><?= $ligne['ferme_le'] === null ? e(t('campagne.statut.en_cours')) : e(t('campagne.refermee_le', ['%date%' => dateHeureFr($ligne['ferme_le'])])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php
// views/gabarit/version.php
// page d'un gabarit avec ses versions
?>
<div class="titre-page">
    <h1><?= e($gabarit['libelle']) ?> <small>(<?= e($gabarit['code']) ?>)</small></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('gabarits')) ?>"><?= e(t('gabarit.version.retour')) ?></a>
</div>

<?php // mise en page utilisée aujourd'hui ?>
<section class="carte" aria-labelledby="titre-courante">
    <h2 id="titre-courante"><?= e(t('gabarit.version.courante_titre')) ?></h2>
    <?php if ($courante === null): ?>
        <p><?= e(t('gabarit.version.sans_rubriques')) ?></p>
    <?php else: ?>
        <p>
            <?= e($courante['version'] !== null
                ? t('gabarit.version.version_n', ['%n%' => (int) $courante['version']])
                : t('gabarit.version.origine_application')) ?>
            : <strong><?= e($courante['titre']) ?></strong>
        </p>
        <p><?= e($courante['objet']) ?></p>
        <ul>
            <?php foreach ($courante['rubriques'] as $libelle => $codes): ?>
                <li><?= e(t('gabarit.rubrique_format', ['%libelle%' => $libelle, '%codes%' => $codes ? implode(', ', $codes) : t('gabarit.aucun_type')])) ?></li>
            <?php endforeach; ?>
        </ul>
        <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit-correspondance', ['id' => $gabarit['id']])) ?>">
            <?= e(t('gabarit.version.modifier_correspondance')) ?>
        </a>
    <?php endif; ?>
</section>

<?php // envoi d'un nouveau fichier en brouillon ?>
<section class="carte" aria-labelledby="titre-chargement">
    <h2 id="titre-chargement"><?= e(t('gabarit.version.chargement_titre')) ?></h2>
    <p class="aide">
        <?= e(t('gabarit.version.json_format')) ?> <code>{"titre": "...", "objet": "...", "rubriques": [{"libelle": "...", "types": ["CODE_TYPE"]}]}</code>.
        <?= e(t('gabarit.version.json_brouillon')) ?>
        <?= e(t('gabarit.version.json_exemple')) ?> <code>exemples/gabarit-exemple.json</code>.
    </p>
    <form method="post" action="<?= e(lien('gabarit-charger')) ?>" enctype="multipart/form-data">
        <?= champCsrf() ?>
        <input type="hidden" name="gabarit_id" value="<?= (int) $gabarit['id'] ?>">
        <div class="champ">
            <label for="fichier"><?= e(t('gabarit.version.fichier')) ?> <span class="requis">*</span></label>
            <input type="file" id="fichier" name="fichier" accept=".json,application/json" required>
        </div>
        <button type="submit" class="bouton"><?= e(t('gabarit.version.charger')) ?></button>
    </form>
</section>

<section class="carte" aria-labelledby="titre-versions">
    <h2 id="titre-versions">Versions</h2>
    <?php if (!$versions): ?>
        <p><?= e(t('gabarit.version.aucune_version')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Version</th>
                        <th scope="col"><?= e(t('gabarit.version.etat')) ?></th>
                        <th scope="col"><?= e(t('gabarit.version.fichier_colonne')) ?></th>
                        <th scope="col"><?= e(t('gabarit.version.chargee_le')) ?></th>
                        <th scope="col"><?= e(t('gabarit.version.active_du')) ?></th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($versions as $version): ?>
                    <tr>
                        <td>v<?= (int) $version['numero'] ?></td>
                        <td>
                            <?php if ($version['statut'] === 'ACTIF'): ?>
                                <span class="badge badge-soumise"><?= e(t('gabarit.version.active')) ?></span>
                            <?php elseif ($version['statut'] === 'BROUILLON'): ?>
                                <span class="badge badge-EN_ATTENTE"><?= e(t('gabarit.version.brouillon')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-import-ANNULE"><?= e(t('gabarit.version.archivee')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($version['nom_fichier']) ?></td>
                        <td class="sans-retour"><?= e(dateHeureFr($version['cree_le'])) ?></td>
                        <td class="sans-retour">
                            <?php if ($version['actif_depuis'] !== null): ?>
                                <?= e(dateHeureFr($version['actif_depuis'])) ?>
                                <?= $version['archive_le'] !== null ? ' ' . e(t('gabarit.version.au', ['%date%' => dateHeureFr($version['archive_le'])])) : '' ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit-version', ['id' => $version['id']])) ?>"><?= e(t('gabarit.version.consulter')) ?></a>
                            <?php // brouillon avec ses erreurs puis activer ou abandonner
                                  // formaction change la cible du bouton ?>
                            <?php if ($version['statut'] === 'BROUILLON'): ?>
                                <?php if ($version['erreurs']): ?>
                                    <p class="erreur-champ"><?= e(t('gabarit.version.invalide', ['%erreurs%' => implode(' ', $version['erreurs'])])) ?></p>
                                <?php endif; ?>
                                <form method="post" action="<?= e(lien('gabarit-activer')) ?>" class="actions-formulaire">
                                    <?= champCsrf() ?>
                                    <input type="hidden" name="version_id" value="<?= (int) $version['id'] ?>">
                                    <button type="submit" class="bouton"><?= e(t('gabarit.version.activer')) ?></button>
                                    <button type="submit" class="bouton bouton-secondaire" formaction="<?= e(lien('gabarit-abandonner')) ?>"><?= e(t('gabarit.version.abandonner')) ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

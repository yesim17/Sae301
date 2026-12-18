<div class="titre-page">
    <h1><?= e($gabarit['libelle']) ?> <small>(<?= e($gabarit['code']) ?>)</small></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('gabarits')) ?>">Retour aux gabarits</a>
</div>

<section class="carte" aria-labelledby="titre-courante">
    <h2 id="titre-courante">Mise en page utilisée aujourd'hui</h2>
    <?php if ($courante === null): ?>
        <p>Ce gabarit n'a pas de rubriques : il produit un rapport simple. Chargez un fichier pour lui donner une mise en page.</p>
    <?php else: ?>
        <p>
            <?= $courante['version'] !== null ? 'Version ' . (int) $courante['version'] : "Mise en page d'origine de l'application" ?>
            : <strong><?= e($courante['titre']) ?></strong>
        </p>
        <p><?= e($courante['objet']) ?></p>
        <ul>
            <?php foreach ($courante['rubriques'] as $libelle => $codes): ?>
                <li><?= e($libelle) ?> : <?= $codes ? e(implode(', ', $codes)) : 'aucun type' ?></li>
            <?php endforeach; ?>
        </ul>
        <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit-correspondance', ['id' => $gabarit['id']])) ?>">
            Modifier la correspondance types / rubriques
        </a>
    <?php endif; ?>
</section>

<section class="carte" aria-labelledby="titre-chargement">
    <h2 id="titre-chargement">Charger un nouveau fichier</h2>
    <p class="aide">
        Fichier JSON : <code>{"titre": "...", "objet": "...", "rubriques": [{"libelle": "...", "types": ["CODE_TYPE"]}]}</code>.
        Le fichier est gardé en brouillon : il n'est utilisé qu'après vérification et activation.
        Un exemple est fourni dans <code>exemples/gabarit-exemple.json</code>.
    </p>
    <form method="post" action="<?= e(lien('gabarit-charger')) ?>" enctype="multipart/form-data">
        <?= champCsrf() ?>
        <input type="hidden" name="gabarit_id" value="<?= (int) $gabarit['id'] ?>">
        <div class="champ">
            <label for="fichier">Fichier de gabarit (.json) <span class="requis">*</span></label>
            <input type="file" id="fichier" name="fichier" accept=".json,application/json" required>
        </div>
        <button type="submit" class="bouton">Charger en brouillon</button>
    </form>
</section>

<section class="carte" aria-labelledby="titre-versions">
    <h2 id="titre-versions">Versions</h2>
    <?php if (!$versions): ?>
        <p>Aucune version chargée : c'est la mise en page d'origine qui est utilisée.</p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Version</th>
                        <th scope="col">État</th>
                        <th scope="col">Fichier</th>
                        <th scope="col">Chargée le</th>
                        <th scope="col">Active du</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($versions as $version): ?>
                    <tr>
                        <td>v<?= (int) $version['numero'] ?></td>
                        <td>
                            <?php if ($version['statut'] === 'ACTIF'): ?>
                                <span class="badge badge-soumise">Active</span>
                            <?php elseif ($version['statut'] === 'BROUILLON'): ?>
                                <span class="badge badge-EN_ATTENTE">Brouillon</span>
                            <?php else: ?>
                                <span class="badge badge-import-ANNULE">Archivée</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($version['nom_fichier']) ?></td>
                        <td class="sans-retour"><?= e(dateHeureFr($version['cree_le'])) ?></td>
                        <td class="sans-retour">
                            <?php if ($version['actif_depuis'] !== null): ?>
                                <?= e(dateHeureFr($version['actif_depuis'])) ?>
                                <?= $version['archive_le'] !== null ? ' au ' . e(dateHeureFr($version['archive_le'])) : '' ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit-version', ['id' => $version['id']])) ?>">Consulter</a>
                            <?php if ($version['statut'] === 'BROUILLON'): ?>
                                <?php if ($version['erreurs']): ?>
                                    <p class="erreur-champ">Invalide : <?= e(implode(' ', $version['erreurs'])) ?></p>
                                <?php endif; ?>
                                <form method="post" action="<?= e(lien('gabarit-activer')) ?>" class="actions-formulaire">
                                    <?= champCsrf() ?>
                                    <input type="hidden" name="version_id" value="<?= (int) $version['id'] ?>">
                                    <button type="submit" class="bouton">Vérifier et activer</button>
                                    <button type="submit" class="bouton bouton-secondaire" formaction="<?= e(lien('gabarit-abandonner')) ?>">Abandonner</button>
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

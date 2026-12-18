<?php
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
$cible = $type !== null ? lien('type-activite', ['id' => $type['id']]) : lien('type-activite');
?>
<div class="titre-page">
    <h1><?= $type !== null ? e($type['libelle']) . ' (version ' . (int) $type['version'] . ')' : "Ajouter un type d'activité" ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('catalogue')) ?>">Retour au catalogue</a>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e($cible) ?>" novalidate>
    <?= champCsrf() ?>
    <div class="champ">
        <label for="code">Code <?= $type === null ? '<span class="requis">*</span>' : '' ?></label>
        <input type="text" id="code" name="code" maxlength="50" value="<?= e($valeurs['code']) ?>"<?= $type !== null ? ' readonly' : '' ?>>
        <p class="aide">Majuscules, chiffres et tirets bas. Le code ne change plus après la création.</p>
        <?= $erreurChamp('code') ?>
    </div>
    <div class="champ">
        <label for="libelle">Nom du type <span class="requis">*</span></label>
        <input type="text" id="libelle" name="libelle" maxlength="255" value="<?= e($valeurs['libelle']) ?>">
        <?= $erreurChamp('libelle') ?>
    </div>
    <div class="champ">
        <label for="categorie">Catégorie <span class="requis">*</span></label>
        <select id="categorie" name="categorie">
            <?php foreach ($categories as $categorie): ?>
                <option value="<?= e($categorie['libelle']) ?>"<?= $valeurs['categorie'] === $categorie['libelle'] ? ' selected' : '' ?>>
                    <?= e($categorie['libelle']) ?><?= versBooleen($categorie['est_active']) ? '' : ' (désactivée)' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('categorie') ?>
    </div>
    <div class="champ">
        <label for="description">Description</label>
        <textarea id="description" name="description" rows="3" maxlength="1000"><?= e($valeurs['description']) ?></textarea>
        <?= $erreurChamp('description') ?>
    </div>
    <div class="champ">
        <label>
            <input type="checkbox" name="est_collectif" value="1"<?= $valeurs['est_collectif'] ? ' checked' : '' ?>>
            Activité collective (proposée en mode « collective »)
        </label>
    </div>
    <?php if ($type !== null): ?>
        <div class="champ">
            <label for="motif">Motif de la modification (gardé dans l'historique)</label>
            <input type="text" id="motif" name="motif" maxlength="255" value="<?= e($valeurs['motif']) ?>">
        </div>
    <?php endif; ?>
    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= $type !== null ? 'Enregistrer (nouvelle version)' : 'Créer le type' ?></button>
    </div>
</form>

<?php if ($type !== null): ?>
    <section class="carte" aria-labelledby="titre-etat">
        <h2 id="titre-etat">Désactiver ou supprimer</h2>
        <p>
            Ce type est utilisé par <strong><?= (int) $usages ?></strong> enregistrement<?= $usages > 1 ? 's' : '' ?>
            (déclarations, fusions, lignes d'import).
            <?= $usages > 0 ? 'Il ne peut pas être supprimé : seule la désactivation est possible.' : 'Il n\'a jamais servi : il peut être supprimé.' ?>
        </p>
        <div class="actions-formulaire">
            <form method="post" action="<?= e(lien('type-activite-activation')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
                <input type="hidden" name="retour" value="type">
                <input type="hidden" name="actif" value="<?= versBooleen($type['est_actif']) ? '0' : '1' ?>">
                <button type="submit" class="bouton bouton-secondaire"><?= versBooleen($type['est_actif']) ? 'Désactiver ce type' : 'Réactiver ce type' ?></button>
            </form>
            <?php if ($usages === 0): ?>
                <form method="post" action="<?= e(lien('type-activite-supprimer')) ?>">
                    <?= champCsrf() ?>
                    <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
                    <button type="submit" class="bouton bouton-secondaire">Supprimer ce type</button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="carte" aria-labelledby="titre-champs">
        <h2 id="titre-champs">Champs de la déclaration</h2>
        <p class="aide">
            Les champs de base sont fixés par l'application. Vous pouvez ajouter des champs : un champ obligatoire n'est exigé
            que pour les déclarations créées à partir de sa date d'effet, donc les formulaires déjà enregistrés restent valides.
        </p>
        <?php if ($champsDeBase): ?>
            <h3>Champs de base</h3>
            <ul>
                <?php foreach ($champsDeBase as $nom => $champ): ?>
                    <li><?= e($champ['libelle']) ?> (<?= e(FORMATS_CHAMP[$champ['format']] ?? $champ['format']) ?><?= !empty($champ['obligatoire']) ? ', obligatoire' : '' ?>)</li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3>Champs ajoutés</h3>
        <?php if (!$champs): ?>
            <p>Aucun champ ajouté.</p>
        <?php else: ?>
            <?php foreach ($champs as $champ): ?>
                <form method="post" action="<?= e(lien('champ-enregistrer')) ?>" class="grille-champs carte">
                    <?= champCsrf() ?>
                    <input type="hidden" name="type_id" value="<?= (int) $type['id'] ?>">
                    <input type="hidden" name="champ_id" value="<?= (int) $champ['id'] ?>">
                    <div class="champ">
                        <label for="libelle-<?= (int) $champ['id'] ?>">Libellé</label>
                        <input type="text" id="libelle-<?= (int) $champ['id'] ?>" name="libelle" maxlength="255" value="<?= e($champ['libelle']) ?>">
                        <p class="aide">Nom technique : <code><?= e($champ['nom']) ?></code></p>
                    </div>
                    <div class="champ">
                        <label for="format-<?= (int) $champ['id'] ?>">Format</label>
                        <select id="format-<?= (int) $champ['id'] ?>" name="format">
                            <?php foreach (FORMATS_CHAMP as $valeur => $libelleFormat): ?>
                                <option value="<?= e($valeur) ?>"<?= $champ['format'] === $valeur ? ' selected' : '' ?>><?= e($libelleFormat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="date-<?= (int) $champ['id'] ?>">Date d'effet</label>
                        <input type="date" id="date-<?= (int) $champ['id'] ?>" name="date_effet" value="<?= e($champ['date_effet']) ?>">
                    </div>
                    <div class="champ">
                        <label for="ordre-<?= (int) $champ['id'] ?>">Ordre</label>
                        <input type="number" id="ordre-<?= (int) $champ['id'] ?>" name="ordre" min="0" max="999" value="<?= (int) $champ['ordre'] ?>">
                    </div>
                    <div class="champ">
                        <label><input type="checkbox" name="obligatoire" value="1"<?= versBooleen($champ['obligatoire']) ? ' checked' : '' ?>> Obligatoire</label>
                        <?= versBooleen($champ['est_actif']) ? '<span class="badge badge-soumise">Actif</span>' : '<span class="badge badge-import-ANNULE">Désactivé</span>' ?>
                    </div>
                    <div class="actions-formulaire">
                        <button type="submit" class="bouton bouton-secondaire">Enregistrer</button>
                        <button type="submit" class="bouton bouton-secondaire" formaction="<?= e(lien('champ-activation')) ?>"
                                name="actif" value="<?= versBooleen($champ['est_actif']) ? '0' : '1' ?>">
                            <?= versBooleen($champ['est_actif']) ? 'Désactiver' : 'Réactiver' ?>
                        </button>
                    </div>
                </form>
            <?php endforeach; ?>
        <?php endif; ?>

        <h3>Ajouter un champ</h3>
        <form method="post" action="<?= e(lien('champ-enregistrer')) ?>" class="grille-champs">
            <?= champCsrf() ?>
            <input type="hidden" name="type_id" value="<?= (int) $type['id'] ?>">
            <input type="hidden" name="champ_id" value="0">
            <div class="champ">
                <label for="nouveau-nom">Nom technique <span class="requis">*</span></label>
                <input type="text" id="nouveau-nom" name="nom" maxlength="40" required>
                <p class="aide">Minuscules, chiffres et tirets bas (par exemple <code>nb_pages</code>).</p>
            </div>
            <div class="champ">
                <label for="nouveau-libelle">Libellé <span class="requis">*</span></label>
                <input type="text" id="nouveau-libelle" name="libelle" maxlength="255" required>
            </div>
            <div class="champ">
                <label for="nouveau-format">Format</label>
                <select id="nouveau-format" name="format">
                    <?php foreach (FORMATS_CHAMP as $valeur => $libelleFormat): ?>
                        <option value="<?= e($valeur) ?>"><?= e($libelleFormat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="nouvelle-date">Date d'effet</label>
                <input type="date" id="nouvelle-date" name="date_effet" value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="champ">
                <label for="nouvel-ordre">Ordre</label>
                <input type="number" id="nouvel-ordre" name="ordre" min="0" max="999" value="0">
            </div>
            <div class="champ">
                <label><input type="checkbox" name="obligatoire" value="1"> Obligatoire</label>
            </div>
            <div class="actions-formulaire">
                <button type="submit" class="bouton">Ajouter le champ</button>
            </div>
        </form>
    </section>

    <section class="carte" aria-labelledby="titre-versions">
        <h2 id="titre-versions">Historique des versions</h2>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Version</th>
                        <th scope="col">Date</th>
                        <th scope="col">Auteur</th>
                        <th scope="col">Motif</th>
                        <th scope="col">Contenu à cette version</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($versions as $version): ?>
                    <?php $donnees = $version['donnees']; ?>
                    <tr>
                        <td>v<?= (int) $version['numero'] ?><?= (int) $version['numero'] === (int) $type['version'] ? ' (actuelle)' : '' ?></td>
                        <td class="sans-retour"><?= e(dateHeureFr($version['cree_le'])) ?></td>
                        <td><?= $version['auteur_id'] !== null ? e(trim($version['auteur_prenom'] . ' ' . $version['auteur_nom'])) : 'Automatique' ?></td>
                        <td><?= e($version['motif']) ?></td>
                        <td>
                            <?= e($donnees['libelle'] ?? '') ?>, <?= e($donnees['categorie'] ?? '') ?>,
                            <?= !empty($donnees['est_actif']) ? 'actif' : 'désactivé' ?>
                            <?php if (!empty($donnees['champs'])): ?>
                                <br>Champs ajoutés :
                                <?php foreach ($donnees['champs'] as $i => $champ): ?>
                                    <?= $i > 0 ? ', ' : '' ?><?= e($champ['libelle']) ?><?= !empty($champ['obligatoire']) ? ' (obligatoire dès le ' . e(dateFr($champ['date_effet'])) . ')' : '' ?><?= empty($champ['est_actif']) ? ' (désactivé)' : '' ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

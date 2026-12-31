<?php
// views/catalogue/type.php
// page d'un type ou création si $type est null

// message d'erreur d'un champ
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
// adresse du formulaire
$cible = $type !== null ? lien('type-activite', ['id' => $type['id']]) : lien('type-activite');
?>
<div class="titre-page">
    <h1><?= $type !== null
        ? e(t('catalogue.type.titre_version', ['%libelle%' => $type['libelle'], '%version%' => (int) $type['version']]))
        : e(t('catalogue.type.titre_ajout')) ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('catalogue')) ?>"><?= e(t('catalogue.type.retour')) ?></a>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php // le code ne se change qu'à la création ?>
<form class="carte" method="post" action="<?= e($cible) ?>" novalidate>
    <?= champCsrf() ?>
    <div class="champ">
        <label for="code">Code <?= $type === null ? '<span class="requis">*</span>' : '' ?></label>
        <input type="text" id="code" name="code" maxlength="50" value="<?= e($valeurs['code']) ?>"<?= $type !== null ? ' readonly' : '' ?>>
        <p class="aide"><?= e(t('catalogue.type.code_aide')) ?></p>
        <?= $erreurChamp('code') ?>
    </div>
    <div class="champ">
        <label for="libelle"><?= e(t('catalogue.type.libelle')) ?> <span class="requis">*</span></label>
        <input type="text" id="libelle" name="libelle" maxlength="255" value="<?= e($valeurs['libelle']) ?>">
        <?= $erreurChamp('libelle') ?>
    </div>
    <div class="champ">
        <label for="categorie"><?= e(t('catalogue.type.categorie')) ?> <span class="requis">*</span></label>
        <select id="categorie" name="categorie">
            <?php foreach ($categories as $categorie): ?>
                <option value="<?= e($categorie['libelle']) ?>"<?= $valeurs['categorie'] === $categorie['libelle'] ? ' selected' : '' ?>>
                    <?= e($categorie['libelle']) ?><?= versBooleen($categorie['est_active']) ? '' : ' (' . e(t('catalogue.type.desactivee')) . ')' ?>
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
            <?= e(t('catalogue.type.collectif')) ?>
        </label>
    </div>
    <?php if ($type !== null): ?>
        <div class="champ">
            <label for="motif"><?= e(t('catalogue.type.motif')) ?></label>
            <input type="text" id="motif" name="motif" maxlength="255" value="<?= e($valeurs['motif']) ?>">
        </div>
    <?php endif; ?>
    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= e(t($type !== null ? 'catalogue.enregistrer_version' : 'catalogue.type.creer')) ?></button>
    </div>
</form>

<?php if ($type !== null): ?>
    <?php // la suppression seulement si le type n'a jamais servi ?>
    <section class="carte" aria-labelledby="titre-etat">
        <h2 id="titre-etat"><?= e(t('catalogue.type.etat_titre')) ?></h2>
        <p>
            <?= e(t('catalogue.type.usages_debut')) ?> <strong><?= (int) $usages ?></strong>
            <?= e(t($usages > 1 ? 'catalogue.type.usages_plusieurs' : 'catalogue.type.usages_un')) ?>
            <?= e(t($usages > 0 ? 'catalogue.type.non_supprimable' : 'catalogue.type.supprimable')) ?>
        </p>
        <div class="actions-formulaire">
            <form method="post" action="<?= e(lien('type-activite-activation')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
                <input type="hidden" name="retour" value="type">
                <input type="hidden" name="actif" value="<?= versBooleen($type['est_actif']) ? '0' : '1' ?>">
                <button type="submit" class="bouton bouton-secondaire"><?= e(t(versBooleen($type['est_actif']) ? 'catalogue.type.desactiver_type' : 'catalogue.type.reactiver_type')) ?></button>
            </form>
            <?php if ($usages === 0): ?>
                <form method="post" action="<?= e(lien('type-activite-supprimer')) ?>">
                    <?= champCsrf() ?>
                    <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
                    <button type="submit" class="bouton bouton-secondaire"><?= e(t('catalogue.type.supprimer_type')) ?></button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <?php // champs du type et ajout d'un champ ?>
    <section class="carte" aria-labelledby="titre-champs">
        <h2 id="titre-champs"><?= e(t('catalogue.type.champs_titre')) ?></h2>
        <p class="aide"><?= e(t('catalogue.type.champs_aide')) ?></p>
        <?php if ($champsDeBase): ?>
            <h3><?= e(t('catalogue.type.champs_base')) ?></h3>
            <ul>
                <?php foreach ($champsDeBase as $nom => $champ): ?>
                    <?php // nom du champ traduit sinon celui du code
                    $cle = 'activite.champ.' . $type['code'] . '.' . $nom;
                    $libelleChamp = t($cle) === $cle ? $champ['libelle'] : t($cle);
                    $formatChamp = isset(FORMATS_CHAMP[$champ['format']]) ? t('catalogue.format.' . $champ['format']) : $champ['format']; ?>
                    <li><?= e($libelleChamp) ?> (<?= e($formatChamp) ?><?= !empty($champ['obligatoire']) ? ', ' . e(t('catalogue.type.obligatoire_min')) : '' ?>)</li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3><?= e(t('catalogue.type.champs_ajoutes')) ?></h3>
        <?php if (!$champs): ?>
            <p><?= e(t('catalogue.type.aucun_champ')) ?></p>
        <?php else: ?>
            <?php foreach ($champs as $champ): ?>
                <form method="post" action="<?= e(lien('champ-enregistrer')) ?>" class="grille-champs carte">
                    <?= champCsrf() ?>
                    <input type="hidden" name="type_id" value="<?= (int) $type['id'] ?>">
                    <input type="hidden" name="champ_id" value="<?= (int) $champ['id'] ?>">
                    <div class="champ">
                        <label for="libelle-<?= (int) $champ['id'] ?>"><?= e(t('catalogue.type.libelle_champ')) ?></label>
                        <input type="text" id="libelle-<?= (int) $champ['id'] ?>" name="libelle" maxlength="255" value="<?= e($champ['libelle']) ?>">
                        <p class="aide"><?= e(t('catalogue.type.nom_technique_deux_points')) ?> <code><?= e($champ['nom']) ?></code></p>
                    </div>
                    <div class="champ">
                        <label for="format-<?= (int) $champ['id'] ?>">Format</label>
                        <select id="format-<?= (int) $champ['id'] ?>" name="format">
                            <?php foreach (FORMATS_CHAMP as $valeur => $libelleFormat): ?>
                                <option value="<?= e($valeur) ?>"<?= $champ['format'] === $valeur ? ' selected' : '' ?>><?= e(t('catalogue.format.' . $valeur)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="date-<?= (int) $champ['id'] ?>"><?= e(t('catalogue.type.date_effet')) ?></label>
                        <input type="date" id="date-<?= (int) $champ['id'] ?>" name="date_effet" value="<?= e($champ['date_effet']) ?>">
                    </div>
                    <div class="champ">
                        <label for="ordre-<?= (int) $champ['id'] ?>"><?= e(t('catalogue.type.ordre')) ?></label>
                        <input type="number" id="ordre-<?= (int) $champ['id'] ?>" name="ordre" min="0" max="999" value="<?= (int) $champ['ordre'] ?>">
                    </div>
                    <div class="champ">
                        <label><input type="checkbox" name="obligatoire" value="1"<?= versBooleen($champ['obligatoire']) ? ' checked' : '' ?>> <?= e(t('catalogue.type.obligatoire')) ?></label>
                        <?php if (versBooleen($champ['est_actif'])): ?>
                            <span class="badge badge-soumise"><?= e(t('catalogue.actif')) ?></span>
                        <?php else: ?>
                            <span class="badge badge-import-ANNULE"><?= e(t('catalogue.desactive')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="actions-formulaire">
                        <button type="submit" class="bouton bouton-secondaire"><?= e(t('catalogue.enregistrer')) ?></button>
                        <button type="submit" class="bouton bouton-secondaire" formaction="<?= e(lien('champ-activation')) ?>"
                                name="actif" value="<?= versBooleen($champ['est_actif']) ? '0' : '1' ?>">
                            <?= e(t(versBooleen($champ['est_actif']) ? 'catalogue.desactiver' : 'catalogue.reactiver')) ?>
                        </button>
                    </div>
                </form>
            <?php endforeach; ?>
        <?php endif; ?>

        <h3><?= e(t('catalogue.type.ajouter_champ_titre')) ?></h3>
        <form method="post" action="<?= e(lien('champ-enregistrer')) ?>" class="grille-champs">
            <?= champCsrf() ?>
            <input type="hidden" name="type_id" value="<?= (int) $type['id'] ?>">
            <input type="hidden" name="champ_id" value="0">
            <div class="champ">
                <label for="nouveau-nom"><?= e(t('catalogue.type.nom_technique')) ?> <span class="requis">*</span></label>
                <input type="text" id="nouveau-nom" name="nom" maxlength="40" required>
                <p class="aide"><?= e(t('catalogue.type.nom_aide')) ?> <code>nb_pages</code></p>
            </div>
            <div class="champ">
                <label for="nouveau-libelle"><?= e(t('catalogue.type.libelle_champ')) ?> <span class="requis">*</span></label>
                <input type="text" id="nouveau-libelle" name="libelle" maxlength="255" required>
            </div>
            <div class="champ">
                <label for="nouveau-format">Format</label>
                <select id="nouveau-format" name="format">
                    <?php foreach (FORMATS_CHAMP as $valeur => $libelleFormat): ?>
                        <option value="<?= e($valeur) ?>"><?= e(t('catalogue.format.' . $valeur)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="nouvelle-date"><?= e(t('catalogue.type.date_effet')) ?></label>
                <input type="date" id="nouvelle-date" name="date_effet" value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="champ">
                <label for="nouvel-ordre"><?= e(t('catalogue.type.ordre')) ?></label>
                <input type="number" id="nouvel-ordre" name="ordre" min="0" max="999" value="0">
            </div>
            <div class="champ">
                <label><input type="checkbox" name="obligatoire" value="1"> <?= e(t('catalogue.type.obligatoire')) ?></label>
            </div>
            <div class="actions-formulaire">
                <button type="submit" class="bouton"><?= e(t('catalogue.type.ajouter_champ')) ?></button>
            </div>
        </form>
    </section>

    <?php // historique des versions ?>
    <section class="carte" aria-labelledby="titre-versions">
        <h2 id="titre-versions"><?= e(t('catalogue.type.versions_titre')) ?></h2>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Version</th>
                        <th scope="col">Date</th>
                        <th scope="col"><?= e(t('catalogue.type.auteur')) ?></th>
                        <th scope="col"><?= e(t('catalogue.type.motif_colonne')) ?></th>
                        <th scope="col"><?= e(t('catalogue.type.contenu')) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($versions as $version): ?>
                    <?php $donnees = $version['donnees']; ?>
                    <tr>
                        <td>v<?= (int) $version['numero'] ?><?= (int) $version['numero'] === (int) $type['version'] ? ' (' . e(t('catalogue.type.actuelle')) . ')' : '' ?></td>
                        <td class="sans-retour"><?= e(dateHeureFr($version['cree_le'])) ?></td>
                        <td><?= $version['auteur_id'] !== null ? e(trim($version['auteur_prenom'] . ' ' . $version['auteur_nom'])) : e(t('catalogue.type.automatique')) ?></td>
                        <td><?= e($version['motif']) ?></td>
                        <td>
                            <?= e($donnees['libelle'] ?? '') ?>, <?= e($donnees['categorie'] ?? '') ?>,
                            <?= e(t(!empty($donnees['est_actif']) ? 'catalogue.type.actif_min' : 'catalogue.type.desactive_min')) ?>
                            <?php if (!empty($donnees['champs'])): ?>
                                <br><?= e(t('catalogue.type.champs_ajoutes_deux_points')) ?>
                                <?php foreach ($donnees['champs'] as $i => $champ): ?>
                                    <?= $i > 0 ? ', ' : '' ?><?= e($champ['libelle']) ?><?= !empty($champ['obligatoire']) ? ' ' . e(t('catalogue.type.obligatoire_des', ['%date%' => dateFr($champ['date_effet'])])) : '' ?><?= empty($champ['est_actif']) ? ' (' . e(t('catalogue.type.desactive_min')) . ')' : '' ?>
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

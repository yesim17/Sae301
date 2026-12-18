<?php
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
?>
<div class="titre-page">
    <h1>Gabarits documentaires</h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<p class="aide">
    Un gabarit donne la mise en page d'un document (titre, objet, rubriques). Chaque nouveau fichier chargé crée une version
    en brouillon, vérifiée avant son activation. Quand une nouvelle version est activée, l'ancienne est archivée : un bilan
    sur une période passée utilise la version qui était active à la fin de cette période.
</p>

<section class="carte" aria-labelledby="titre-liste">
    <h2 id="titre-liste">Gabarits</h2>
    <div class="tableau-defilant">
        <table>
            <thead>
                <tr>
                    <th scope="col">Gabarit</th>
                    <th scope="col">Code</th>
                    <th scope="col">Statut concerné</th>
                    <th scope="col">Version active</th>
                    <th scope="col">Versions</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($gabarits as $gabarit): ?>
                <tr>
                    <td><a href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>"><?= e($gabarit['libelle']) ?></a></td>
                    <td><code><?= e($gabarit['code']) ?></code></td>
                    <td><?= e($gabarit['statut_requis']) ?></td>
                    <td>
                        <?php if ($gabarit['version_active'] !== null): ?>
                            v<?= (int) $gabarit['version_active'] ?>
                        <?php elseif (!empty($gabarit['annexe'])): ?>
                            Mise en page d'origine
                        <?php else: ?>
                            Rapport simple
                        <?php endif; ?>
                    </td>
                    <td><?= (int) $gabarit['nb_versions'] ?><?= (int) $gabarit['nb_brouillons'] > 0 ? ' (' . (int) $gabarit['nb_brouillons'] . ' en brouillon)' : '' ?></td>
                    <td>
                        <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>">Versions</a>
                        <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit-correspondance', ['id' => $gabarit['id']])) ?>">Correspondance</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="carte" aria-labelledby="titre-creation">
    <h2 id="titre-creation">Ajouter un gabarit</h2>
    <form method="post" action="<?= e(lien('gabarits')) ?>" novalidate>
        <?= champCsrf() ?>
        <div class="grille-champs">
            <div class="champ">
                <label for="code">Code <span class="requis">*</span></label>
                <input type="text" id="code" name="code" maxlength="50" value="<?= e($valeurs['code']) ?>">
                <?= $erreurChamp('code') ?>
            </div>
            <div class="champ">
                <label for="libelle">Nom <span class="requis">*</span></label>
                <input type="text" id="libelle" name="libelle" maxlength="255" value="<?= e($valeurs['libelle']) ?>">
                <?= $erreurChamp('libelle') ?>
            </div>
            <div class="champ">
                <label for="statut_requis">Statut concerné <span class="requis">*</span></label>
                <input type="text" id="statut_requis" name="statut_requis" maxlength="100" list="statuts" value="<?= e($valeurs['statut_requis']) ?>">
                <datalist id="statuts">
                    <?php foreach ($statuts as $statut): ?>
                        <option value="<?= e($statut) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <?= $erreurChamp('statut_requis') ?>
            </div>
        </div>
        <div class="champ">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="2" maxlength="1000"><?= e($valeurs['description']) ?></textarea>
            <?= $erreurChamp('description') ?>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton">Créer le gabarit</button>
        </div>
    </form>
</section>

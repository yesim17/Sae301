<?php
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
$cible = $profil !== null ? lien('personnel-form', ['id' => $profil['id']]) : lien('personnel-form');
?>
<div class="titre-page">
    <h1><?= $profil !== null ? 'Modifier un profil' : 'Créer un profil' ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e($cible) ?>" novalidate>
    <?= champCsrf() ?>

    <div class="champ">
        <label for="nom">Nom <span class="requis">*</span></label>
        <input type="text" id="nom" name="nom" maxlength="100" value="<?= e($valeurs['nom']) ?>">
        <?= $erreurChamp('nom') ?>
    </div>
    <div class="champ">
        <label for="nom_usage">Nom d'usage</label>
        <input type="text" id="nom_usage" name="nom_usage" maxlength="100" value="<?= e($valeurs['nom_usage']) ?>">
        <?= $erreurChamp('nom_usage') ?>
    </div>
    <div class="champ">
        <label for="prenom">Prénom <span class="requis">*</span></label>
        <input type="text" id="prenom" name="prenom" maxlength="100" value="<?= e($valeurs['prenom']) ?>">
        <?= $erreurChamp('prenom') ?>
    </div>
    <div class="champ">
        <label for="statut">Statut <span class="requis">*</span></label>
        <select id="statut" name="statut">
            <option value="">Choisir un statut</option>
            <?php foreach ($statuts as $statut): ?>
                <option value="<?= e($statut) ?>"<?= $valeurs['statut'] === $statut ? ' selected' : '' ?>><?= e($statut) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('statut') ?>
    </div>
    <div class="champ">
        <label for="identifiant_scientifique">Identifiant scientifique</label>
        <input type="text" id="identifiant_scientifique" name="identifiant_scientifique" maxlength="100" value="<?= e($valeurs['identifiant_scientifique']) ?>">
        <p class="aide">Obligatoire si un homonyme exact existe déjà.</p>
        <?= $erreurChamp('identifiant_scientifique') ?>
    </div>
    <div class="champ">
        <label for="structure_id">Structure</label>
        <select id="structure_id" name="structure_id">
            <option value="">Aucune</option>
            <?php foreach ($structures as $structure): ?>
                <option value="<?= (int) $structure['id'] ?>"<?= $valeurs['structure_id'] === (int) $structure['id'] ? ' selected' : '' ?>><?= e($structure['nom']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('structure_id') ?>
    </div>

    <?php if ($gereRoles): ?>
        <fieldset>
            <legend>Rôles</legend>
            <?php foreach ($roles as $role): ?>
                <label class="case">
                    <input type="checkbox" name="roles[]" value="<?= (int) $role['id'] ?>"<?= in_array((int) $role['id'], $rolesCoches, true) ? ' checked' : '' ?>>
                    <?= e($role['libelle']) ?>
                </label>
            <?php endforeach; ?>
            <?= $erreurChamp('roles') ?>
        </fieldset>
    <?php elseif ($profil === null): ?>
        <p class="aide">Ce profil recevra le rôle « Personnel standard ». Les autres rôles sont attribués par un administrateur.</p>
    <?php endif; ?>

    <div class="actions-formulaire">
        <button type="submit" class="bouton">Enregistrer</button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('personnels')) ?>">Annuler</a>
    </div>
</form>

<?php if ($profil !== null): ?>
    <?php // Historique du profil : un changement de statut ou de nom d'usage ne fait jamais disparaître l'ancienne valeur. ?>
    <section class="carte">
        <h2>Historique du profil</h2>
        <?php if (!$profil['est_actif']): ?>
            <p class="aide">Ce profil est désactivé : il n'est pas supprimé, et tout son historique est conservé.</p>
        <?php endif; ?>

        <h3>Statuts</h3>
        <?php if (!$historiqueStatuts): ?>
            <p class="aide">Aucun statut enregistré.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Statut</th><th scope="col">Du</th><th scope="col">Au</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historiqueStatuts as $periode): ?>
                            <tr>
                                <td><?= e($periode['statut']) ?></td>
                                <td><?= e(dateFr($periode['date_debut'])) ?></td>
                                <td><?= $periode['date_fin'] === null ? '<em>en cours</em>' : e(dateFr($periode['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3>Noms d'usage</h3>
        <?php if (!$historiqueNomsUsage): ?>
            <p class="aide">Aucun nom d'usage enregistré.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Nom d'usage</th><th scope="col">Du</th><th scope="col">Au</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historiqueNomsUsage as $periode): ?>
                            <tr>
                                <td>
                                    <?php if ($periode['nom_usage'] === null || $periode['nom_usage'] === ''): ?>
                                        <em>Aucun (nom de naissance)</em>
                                    <?php else: ?>
                                        <?= e($periode['nom_usage']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(dateFr($periode['date_debut'])) ?></td>
                                <td><?= $periode['date_fin'] === null ? '<em>en cours</em>' : e(dateFr($periode['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

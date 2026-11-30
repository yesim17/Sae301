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

    <?php // Quotité de recherche (US-04) : facultative, la date d'effet n'est demandée que si elle change. ?>
    <fieldset>
        <legend>Quotité de recherche</legend>
        <?php if ($quotiteEnCours !== null): ?>
            <p class="aide">Quotité en cours : <?= (int) $quotiteEnCours['quotite'] ?> % depuis le <?= e(dateFr($quotiteEnCours['date_debut'])) ?>.</p>
        <?php elseif ($profil !== null): ?>
            <p class="aide">Quotité non renseignée.</p>
        <?php endif; ?>
        <div class="champ">
            <label for="quotite">Quotité de recherche (%)</label>
            <input type="number" id="quotite" name="quotite" min="0" max="100" step="1" value="<?= e($valeurs['quotite']) ?>">
            <p class="aide">Part du temps consacrée à la recherche, de 0 à 100 %.</p>
            <?= $erreurChamp('quotite') ?>
        </div>
        <div class="champ">
            <label for="date_effet_quotite">Date d'effet</label>
            <input type="date" id="date_effet_quotite" name="date_effet_quotite" value="<?= e($valeurs['date_effet_quotite']) ?>">
            <p class="aide">Obligatoire quand la quotité change : l'ancienne valeur s'arrête à cette date et reste dans l'historique.</p>
            <?= $erreurChamp('date_effet_quotite') ?>
        </div>
    </fieldset>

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
    <?php // Historique du profil : un changement de statut, de nom d'usage ou de quotité ne fait jamais disparaître l'ancienne valeur. ?>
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

        <h3>Quotités de recherche</h3>
        <?php if (!$historiqueQuotites): ?>
            <p class="aide">Quotité non renseignée.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Quotité</th><th scope="col">Du</th><th scope="col">Au</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historiqueQuotites as $periode): ?>
                            <tr>
                                <td><?= (int) $periode['quotite'] ?> %</td>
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

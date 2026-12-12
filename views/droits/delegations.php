<?php
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
/** État d'une délégation : la valeur vient de la requête SQL (français), elle est traduite ici. */
$libelleEtat = function (string $etat): string {
    return match ($etat) {
        'À venir'  => t('droits.etat.a_venir'),
        'En cours' => t('droits.etat.en_cours'),
        'Expirée'  => t('droits.etat.expiree'),
        'Révoquée' => t('droits.etat.revoquee'),
        default    => $etat,
    };
};
?>
<div class="titre-page">
    <h1><?= e(t('droits.delegations.titre')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<section class="carte">
    <h2><?= e(t('droits.delegations.sous_titre')) ?></h2>
    <?php if (!$roles): ?>
        <p><?= e(t('droits.delegations.aucun_role')) ?></p>
    <?php else: ?>
        <form method="post" action="<?= e(lien('delegations')) ?>" novalidate>
            <?= champCsrf() ?>
            <div class="grille-champs">
                <div class="champ">
                    <label for="delegataire_id"><?= e(t('droits.delegations.collegue')) ?> <span class="requis">*</span></label>
                    <select id="delegataire_id" name="delegataire_id">
                        <option value=""><?= e(t('droits.delegations.choisir_personne')) ?></option>
                        <?php foreach ($collegues as $collegue): ?>
                            <option value="<?= (int) $collegue['id'] ?>"<?= $valeurs['delegataire_id'] === (int) $collegue['id'] ? ' selected' : '' ?>><?= e(libellePersonnel($collegue)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $erreurChamp('delegataire_id') ?>
                </div>
                <div class="champ">
                    <label for="role_id"><?= e(t('droits.delegations.role_delegue')) ?> <span class="requis">*</span></label>
                    <select id="role_id" name="role_id">
                        <option value=""><?= e(t('droits.delegations.choisir_role')) ?></option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>"<?= $valeurs['role_id'] === (int) $role['id'] ? ' selected' : '' ?>><?= e($role['libelle']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $erreurChamp('role_id') ?>
                </div>
                <div class="champ">
                    <label for="date_debut"><?= e(t('droits.delegations.debut')) ?> <span class="requis">*</span></label>
                    <input type="datetime-local" id="date_debut" name="date_debut" value="<?= e($valeurs['date_debut']) ?>">
                    <?= $erreurChamp('date_debut') ?>
                </div>
                <div class="champ">
                    <label for="date_fin"><?= e(t('droits.delegations.fin')) ?> <span class="requis">*</span></label>
                    <input type="datetime-local" id="date_fin" name="date_fin" value="<?= e($valeurs['date_fin']) ?>">
                    <?= $erreurChamp('date_fin') ?>
                </div>
            </div>
            <div class="actions-formulaire">
                <button type="submit" class="bouton"><?= e(t('droits.delegations.creer')) ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="carte">
    <h2><?= e(t('droits.delegations.donnees')) ?></h2>
    <?php if (!$delegationsDonnees): ?>
        <p><?= e(t('droits.delegations.aucune_donnee')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('droits.colonne.collegue')) ?></th>
                        <th scope="col"><?= e(t('droits.colonne.role')) ?></th>
                        <th scope="col"><?= e(t('droits.colonne.periode')) ?></th>
                        <th scope="col"><?= e(t('droits.colonne.etat')) ?></th>
                        <th scope="col"><span class="visuellement-cache"><?= e(t('droits.colonne.actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($delegationsDonnees as $delegation): ?>
                        <tr>
                            <td><?= e(trim($delegation['delegataire_prenom'] . ' ' . ($delegation['delegataire_nom_usage'] ?: $delegation['delegataire_nom']))) ?></td>
                            <td><?= e($delegation['role']) ?></td>
                            <td><?= e(dateHeureFr($delegation['date_debut'])) ?><br><?= e(t('droits.delegations.jusqu_au')) ?> <?= e(dateHeureFr($delegation['date_fin'])) ?></td>
                            <td><?= e($libelleEtat((string) $delegation['etat'])) ?></td>
                            <td>
                                <?php if ($delegation['est_actif']): ?>
                                    <form method="post" action="<?= e(lien('delegation-revoquer')) ?>">
                                        <?= champCsrf() ?>
                                        <input type="hidden" name="id" value="<?= (int) $delegation['id'] ?>">
                                        <button type="submit" class="bouton bouton-secondaire"><?= e(t('droits.delegations.revoquer')) ?></button>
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

<section class="carte">
    <h2><?= e(t('droits.delegations.recues')) ?></h2>
    <?php if (!$delegationsRecues): ?>
        <p><?= e(t('droits.delegations.aucune_recue')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('droits.colonne.de_la_part_de')) ?></th>
                        <th scope="col"><?= e(t('droits.colonne.role')) ?></th>
                        <th scope="col"><?= e(t('droits.colonne.periode')) ?></th>
                        <th scope="col"><?= e(t('droits.colonne.etat')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($delegationsRecues as $delegation): ?>
                        <tr>
                            <td><?= e(trim($delegation['donneur_prenom'] . ' ' . ($delegation['donneur_nom_usage'] ?: $delegation['donneur_nom']))) ?></td>
                            <td><?= e($delegation['role']) ?></td>
                            <td><?= e(dateHeureFr($delegation['date_debut'])) ?><br><?= e(t('droits.delegations.jusqu_au')) ?> <?= e(dateHeureFr($delegation['date_fin'])) ?></td>
                            <td><?= e($libelleEtat((string) $delegation['etat'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

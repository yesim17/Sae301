<?php
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
$cible = $profil !== null ? lien('personnel-form', ['id' => $profil['id']]) : lien('personnel-form');
?>
<div class="titre-page">
    <h1><?= $profil !== null ? e(t('personnel.formulaire.titre_modifier')) : e(t('personnel.formulaire.titre_creer')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e($cible) ?>" novalidate>
    <?= champCsrf() ?>

    <div class="champ">
        <label for="nom"><?= e(t('personnel.formulaire.nom')) ?> <span class="requis">*</span></label>
        <input type="text" id="nom" name="nom" maxlength="100" value="<?= e($valeurs['nom']) ?>">
        <?= $erreurChamp('nom') ?>
    </div>
    <div class="champ">
        <label for="nom_usage"><?= e(t('personnel.formulaire.nom_usage')) ?></label>
        <input type="text" id="nom_usage" name="nom_usage" maxlength="100" value="<?= e($valeurs['nom_usage']) ?>">
        <?= $erreurChamp('nom_usage') ?>
    </div>
    <div class="champ">
        <label for="prenom"><?= e(t('personnel.formulaire.prenom')) ?> <span class="requis">*</span></label>
        <input type="text" id="prenom" name="prenom" maxlength="100" value="<?= e($valeurs['prenom']) ?>">
        <?= $erreurChamp('prenom') ?>
    </div>
    <div class="champ">
        <label for="statut"><?= e(t('personnel.formulaire.statut')) ?> <span class="requis">*</span></label>
        <select id="statut" name="statut">
            <option value=""><?= e(t('personnel.formulaire.choisir_statut')) ?></option>
            <?php foreach ($statuts as $statut): ?>
                <option value="<?= e($statut) ?>"<?= $valeurs['statut'] === $statut ? ' selected' : '' ?>><?= e($statut) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('statut') ?>
    </div>
    <div class="champ">
        <label for="identifiant_scientifique"><?= e(t('personnel.formulaire.identifiant_scientifique')) ?></label>
        <input type="text" id="identifiant_scientifique" name="identifiant_scientifique" maxlength="100" value="<?= e($valeurs['identifiant_scientifique']) ?>">
        <p class="aide"><?= e(t('personnel.formulaire.aide_identifiant')) ?></p>
        <?= $erreurChamp('identifiant_scientifique') ?>
    </div>
    <div class="champ">
        <label for="structure_id"><?= e(t('personnel.formulaire.structure')) ?></label>
        <select id="structure_id" name="structure_id">
            <option value=""><?= e(t('personnel.formulaire.aucune_structure')) ?></option>
            <?php foreach ($structures as $structure): ?>
                <option value="<?= (int) $structure['id'] ?>"<?= $valeurs['structure_id'] === (int) $structure['id'] ? ' selected' : '' ?>><?= e($structure['nom']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('structure_id') ?>
    </div>

    <?php // Quotité de recherche (US-04) : facultative, la date d'effet n'est demandée que si elle change. ?>
    <fieldset>
        <legend><?= e(t('personnel.formulaire.quotite_legende')) ?></legend>
        <?php if ($quotiteEnCours !== null): ?>
            <p class="aide"><?= e(t('personnel.formulaire.quotite_en_cours', [
                '%quotite%' => (int) $quotiteEnCours['quotite'],
                '%date%' => dateFr($quotiteEnCours['date_debut']),
            ])) ?></p>
        <?php elseif ($profil !== null): ?>
            <p class="aide"><?= e(t('personnel.formulaire.quotite_non_renseignee')) ?></p>
        <?php endif; ?>
        <div class="champ">
            <label for="quotite"><?= e(t('personnel.formulaire.quotite_libelle')) ?></label>
            <input type="number" id="quotite" name="quotite" min="0" max="100" step="1" value="<?= e($valeurs['quotite']) ?>">
            <p class="aide"><?= e(t('personnel.formulaire.quotite_aide')) ?></p>
            <?= $erreurChamp('quotite') ?>
        </div>
        <div class="champ">
            <label for="date_effet_quotite"><?= e(t('personnel.formulaire.date_effet')) ?></label>
            <input type="date" id="date_effet_quotite" name="date_effet_quotite" value="<?= e($valeurs['date_effet_quotite']) ?>">
            <p class="aide"><?= e(t('personnel.formulaire.date_effet_aide')) ?></p>
            <?= $erreurChamp('date_effet_quotite') ?>
        </div>
    </fieldset>

    <?php if ($gereRoles): ?>
        <fieldset>
            <legend><?= e(t('personnel.formulaire.roles_legende')) ?></legend>
            <?php foreach ($roles as $role): ?>
                <label class="case">
                    <input type="checkbox" name="roles[]" value="<?= (int) $role['id'] ?>"<?= in_array((int) $role['id'], $rolesCoches, true) ? ' checked' : '' ?>>
                    <?= e($role['libelle']) ?>
                </label>
            <?php endforeach; ?>
            <?= $erreurChamp('roles') ?>
        </fieldset>
    <?php elseif ($profil === null): ?>
        <p class="aide"><?= e(t('personnel.formulaire.roles_aide_defaut')) ?></p>
    <?php endif; ?>

    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= e(t('personnel.formulaire.enregistrer')) ?></button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('personnels')) ?>"><?= e(t('personnel.formulaire.annuler')) ?></a>
    </div>
</form>

<?php if ($profil !== null): ?>
    <?php // US-04 : rattachements aux groupes. Plusieurs groupes en même temps sont possibles ;
          // un rattachement terminé reste dans l'historique plus bas. ?>
    <?php $enCours = rattachementsEnCours($rattachements); ?>
    <section class="carte" aria-labelledby="titre-rattachements">
        <h2 id="titre-rattachements"><?= e(t('personnel.rattachements.titre')) ?></h2>
        <?php if (!$enCours): ?>
            <p class="aide"><?= e(t('personnel.rattachements.aucun')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.rattachements.colonne_groupe')) ?></th>
                            <th scope="col"><?= e(t('personnel.rattachements.colonne_departement')) ?></th>
                            <th scope="col"><?= e(t('personnel.rattachements.colonne_depuis')) ?></th>
                            <th scope="col"><?= e(t('personnel.rattachements.colonne_terminer')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($enCours as $rattachement): ?>
                            <tr>
                                <td><?= e($rattachement['groupe']) ?></td>
                                <td><?= e($rattachement['departement'] ?? '—') ?></td>
                                <td><?= e(dateFr($rattachement['date_debut'])) ?></td>
                                <td>
                                    <form method="post" action="<?= e(lien('rattachement-terminer')) ?>">
                                        <?= champCsrf() ?>
                                        <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                                        <input type="hidden" name="rattachement_id" value="<?= (int) $rattachement['id'] ?>">
                                        <label for="fin-<?= (int) $rattachement['id'] ?>"><?= e(t('personnel.rattachements.date_fin')) ?></label>
                                        <input type="date" id="fin-<?= (int) $rattachement['id'] ?>" name="date_fin" required>
                                        <button type="submit" class="bouton bouton-secondaire"><?= e(t('personnel.rattachements.terminer')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3><?= e(t('personnel.rattachements.ajouter')) ?></h3>
        <?php if (!$groupes): ?>
            <p class="aide"><?= e(t('personnel.rattachements.aucun_groupe')) ?></p>
        <?php else: ?>
            <form method="post" action="<?= e(lien('rattachement-ajouter')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                <div class="champ">
                    <label for="entite_id"><?= e(t('personnel.rattachements.colonne_groupe')) ?> <span class="requis">*</span></label>
                    <select id="entite_id" name="entite_id" required>
                        <option value=""><?= e(t('personnel.rattachements.choisir_groupe')) ?></option>
                        <?php foreach ($groupes as $groupe): ?>
                            <option value="<?= (int) $groupe['id'] ?>"><?= e($groupe['departement'] . ' › ' . $groupe['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="date_debut_rattachement"><?= e(t('personnel.rattachements.date_debut')) ?> <span class="requis">*</span></label>
                    <input type="date" id="date_debut_rattachement" name="date_debut" required>
                </div>
                <button type="submit" class="bouton"><?= e(t('personnel.rattachements.rattacher')) ?></button>
            </form>
        <?php endif; ?>
    </section>

    <?php // US-04 : responsabilités (fonctions de gestion). Tant qu'un mandat est en cours, le personnel a le rôle
          // Responsable sur l'entité et tout ce qui est en dessous. Un mandat terminé reste dans l'historique plus bas. ?>
    <?php $mandatsEnCours = responsabilitesEnCours($responsabilites); ?>
    <section class="carte" aria-labelledby="titre-responsabilites">
        <h2 id="titre-responsabilites"><?= e(t('personnel.responsabilites.titre')) ?></h2>
        <?php if (!$mandatsEnCours): ?>
            <p class="aide"><?= e(t('personnel.responsabilites.aucune')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.responsabilites.colonne_fonction')) ?></th>
                            <th scope="col"><?= e(t('personnel.responsabilites.colonne_entite')) ?></th>
                            <th scope="col"><?= e(t('personnel.responsabilites.colonne_depuis')) ?></th>
                            <th scope="col"><?= e(t('personnel.responsabilites.colonne_fin')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mandatsEnCours as $mandat): ?>
                            <tr>
                                <td><?= e(t('organisation.fonction.' . $mandat['fonction'])) ?></td>
                                <td><?= e(t('organisation.entite_format', [
                                    '%type%' => t('organisation.type.' . $mandat['type_entite']),
                                    '%nom%' => $mandat['entite'],
                                ])) ?></td>
                                <td><?= e(dateFr($mandat['date_debut'])) ?></td>
                                <td>
                                    <form method="post" action="<?= e(lien('responsabilite-terminer')) ?>">
                                        <?= champCsrf() ?>
                                        <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                                        <input type="hidden" name="responsabilite_id" value="<?= (int) $mandat['id'] ?>">
                                        <label for="fin-mandat-<?= (int) $mandat['id'] ?>"><?= e(t('personnel.rattachements.date_fin')) ?></label>
                                        <input type="date" id="fin-mandat-<?= (int) $mandat['id'] ?>" name="date_fin" required>
                                        <button type="submit" class="bouton bouton-secondaire"><?= e(t('personnel.responsabilites.terminer')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3><?= e(t('personnel.responsabilites.confier_titre')) ?></h3>
        <?php if (!$entitesResponsabilite): ?>
            <p class="aide"><?= e(t('personnel.responsabilites.organisation_absente')) ?></p>
        <?php else: ?>
            <form method="post" action="<?= e(lien('responsabilite-ajouter')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                <div class="champ">
                    <label for="fonction"><?= e(t('personnel.responsabilites.colonne_fonction')) ?> <span class="requis">*</span></label>
                    <select id="fonction" name="fonction" required>
                        <option value=""><?= e(t('personnel.responsabilites.choisir_fonction')) ?></option>
                        <?php foreach (array_keys(FONCTIONS_GESTION) as $code): ?>
                            <option value="<?= e($code) ?>"><?= e(t('organisation.fonction.' . $code)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="entite_responsabilite"><?= e(t('personnel.responsabilites.colonne_entite')) ?> <span class="requis">*</span></label>
                    <select id="entite_responsabilite" name="entite_id" required>
                        <option value=""><?= e(t('personnel.responsabilites.choisir_entite')) ?></option>
                        <?php foreach ($entitesResponsabilite as $entite): ?>
                            <option value="<?= (int) $entite['id'] ?>"><?= e($entite['libelle']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="date_debut_mandat"><?= e(t('personnel.responsabilites.debut')) ?> <span class="requis">*</span></label>
                    <input type="date" id="date_debut_mandat" name="date_debut" required>
                </div>
                <p class="aide"><?= e(t('personnel.responsabilites.aide')) ?></p>
                <button type="submit" class="bouton"><?= e(t('personnel.responsabilites.confier')) ?></button>
            </form>
        <?php endif; ?>
    </section>

    <?php // Historique du profil : un changement de statut, de nom d'usage, de quotité, de rattachement ou de responsabilité ne fait jamais disparaître l'ancienne valeur. ?>
    <section class="carte">
        <h2><?= e(t('personnel.historique.titre')) ?></h2>
        <?php if (!$profil['est_actif']): ?>
            <p class="aide"><?= e(t('personnel.historique.desactive')) ?></p>
        <?php endif; ?>

        <h3><?= e(t('personnel.historique.statuts')) ?></h3>
        <?php if (!$historiqueStatuts): ?>
            <p class="aide"><?= e(t('personnel.historique.aucun_statut')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.historique.colonne_statut')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_du')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_au')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historiqueStatuts as $periode): ?>
                            <tr>
                                <td><?= e($periode['statut']) ?></td>
                                <td><?= e(dateFr($periode['date_debut'])) ?></td>
                                <td><?= $periode['date_fin'] === null ? '<em>' . e(t('personnel.historique.en_cours')) . '</em>' : e(dateFr($periode['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3><?= e(t('personnel.historique.noms_usage')) ?></h3>
        <?php if (!$historiqueNomsUsage): ?>
            <p class="aide"><?= e(t('personnel.historique.aucun_nom_usage')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.historique.colonne_nom_usage')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_du')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_au')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historiqueNomsUsage as $periode): ?>
                            <tr>
                                <td>
                                    <?php if ($periode['nom_usage'] === null || $periode['nom_usage'] === ''): ?>
                                        <em><?= e(t('personnel.historique.aucun_nom_naissance')) ?></em>
                                    <?php else: ?>
                                        <?= e($periode['nom_usage']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(dateFr($periode['date_debut'])) ?></td>
                                <td><?= $periode['date_fin'] === null ? '<em>' . e(t('personnel.historique.en_cours')) . '</em>' : e(dateFr($periode['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3><?= e(t('personnel.historique.rattachements')) ?></h3>
        <?php if (!$rattachements): ?>
            <p class="aide"><?= e(t('personnel.historique.aucun_rattachement')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.rattachements.colonne_groupe')) ?></th>
                            <th scope="col"><?= e(t('personnel.rattachements.colonne_departement')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_du')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_au')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rattachements as $rattachement): ?>
                            <tr>
                                <td><?= e($rattachement['groupe']) ?></td>
                                <td><?= e($rattachement['departement'] ?? '—') ?></td>
                                <td><?= e(dateFr($rattachement['date_debut'])) ?></td>
                                <td><?= $rattachement['date_fin'] === null ? '<em>' . e(t('personnel.historique.en_cours')) . '</em>' : e(dateFr($rattachement['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3><?= e(t('personnel.historique.responsabilites')) ?></h3>
        <?php if (!$responsabilites): ?>
            <p class="aide"><?= e(t('personnel.historique.aucune_responsabilite')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.responsabilites.colonne_fonction')) ?></th>
                            <th scope="col"><?= e(t('personnel.responsabilites.colonne_entite')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_du')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_au')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($responsabilites as $mandat): ?>
                            <tr>
                                <td><?= e(t('organisation.fonction.' . $mandat['fonction'])) ?></td>
                                <td><?= e(t('organisation.entite_format', [
                                    '%type%' => t('organisation.type.' . $mandat['type_entite']),
                                    '%nom%' => $mandat['entite'],
                                ])) ?></td>
                                <td><?= e(dateFr($mandat['date_debut'])) ?></td>
                                <td><?= $mandat['date_fin'] === null ? '<em>' . e(t('personnel.historique.en_cours')) . '</em>' : e(dateFr($mandat['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3><?= e(t('personnel.historique.quotites')) ?></h3>
        <?php if (!$historiqueQuotites): ?>
            <p class="aide"><?= e(t('personnel.formulaire.quotite_non_renseignee')) ?></p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('personnel.historique.colonne_quotite')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_du')) ?></th>
                            <th scope="col"><?= e(t('personnel.historique.colonne_au')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historiqueQuotites as $periode): ?>
                            <tr>
                                <td><?= e(t('personnel.historique.quotite_valeur', ['%quotite%' => (int) $periode['quotite']])) ?></td>
                                <td><?= e(dateFr($periode['date_debut'])) ?></td>
                                <td><?= $periode['date_fin'] === null ? '<em>' . e(t('personnel.historique.en_cours')) . '</em>' : e(dateFr($periode['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

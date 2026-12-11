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
    <?php // US-04 : rattachements aux groupes. Plusieurs groupes en même temps sont possibles ;
          // un rattachement terminé reste dans l'historique plus bas. ?>
    <?php $enCours = rattachementsEnCours($rattachements); ?>
    <section class="carte" aria-labelledby="titre-rattachements">
        <h2 id="titre-rattachements">Rattachements aux groupes</h2>
        <?php if (!$enCours): ?>
            <p class="aide">Aucun rattachement en cours.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Groupe</th><th scope="col">Département</th><th scope="col">Depuis le</th><th scope="col">Terminer</th></tr>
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
                                        <label for="fin-<?= (int) $rattachement['id'] ?>">Date de fin</label>
                                        <input type="date" id="fin-<?= (int) $rattachement['id'] ?>" name="date_fin" required>
                                        <button type="submit" class="bouton bouton-secondaire">Terminer</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3>Ajouter un rattachement</h3>
        <?php if (!$groupes): ?>
            <p class="aide">Aucun groupe n'existe encore : créez-en un dans la page « Organisation ».</p>
        <?php else: ?>
            <form method="post" action="<?= e(lien('rattachement-ajouter')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                <div class="champ">
                    <label for="entite_id">Groupe <span class="requis">*</span></label>
                    <select id="entite_id" name="entite_id" required>
                        <option value="">Choisir un groupe</option>
                        <?php foreach ($groupes as $groupe): ?>
                            <option value="<?= (int) $groupe['id'] ?>"><?= e($groupe['departement'] . ' › ' . $groupe['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="date_debut_rattachement">Date de début <span class="requis">*</span></label>
                    <input type="date" id="date_debut_rattachement" name="date_debut" required>
                </div>
                <button type="submit" class="bouton">Rattacher</button>
            </form>
        <?php endif; ?>
    </section>

    <?php // US-04 : responsabilités (fonctions de gestion). Tant qu'un mandat est en cours, le personnel a le rôle
          // Responsable sur l'entité et tout ce qui est en dessous. Un mandat terminé reste dans l'historique plus bas. ?>
    <?php $mandatsEnCours = responsabilitesEnCours($responsabilites); ?>
    <section class="carte" aria-labelledby="titre-responsabilites">
        <h2 id="titre-responsabilites">Responsabilités</h2>
        <?php if (!$mandatsEnCours): ?>
            <p class="aide">Aucune responsabilité en cours.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Fonction</th><th scope="col">Entité</th><th scope="col">Depuis le</th><th scope="col">Fin de mandat</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mandatsEnCours as $mandat): ?>
                            <tr>
                                <td><?= e(FONCTIONS_GESTION[$mandat['fonction']] ?? $mandat['fonction']) ?></td>
                                <td><?= e(TYPES_ENTITE[$mandat['type_entite']] . ' : ' . $mandat['entite']) ?></td>
                                <td><?= e(dateFr($mandat['date_debut'])) ?></td>
                                <td>
                                    <form method="post" action="<?= e(lien('responsabilite-terminer')) ?>">
                                        <?= champCsrf() ?>
                                        <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                                        <input type="hidden" name="responsabilite_id" value="<?= (int) $mandat['id'] ?>">
                                        <label for="fin-mandat-<?= (int) $mandat['id'] ?>">Date de fin</label>
                                        <input type="date" id="fin-mandat-<?= (int) $mandat['id'] ?>" name="date_fin" required>
                                        <button type="submit" class="bouton bouton-secondaire">Terminer le mandat</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3>Confier une responsabilité</h3>
        <?php if (!$entitesResponsabilite): ?>
            <p class="aide">L'organisation n'est pas encore créée : commencez par la page « Organisation ».</p>
        <?php else: ?>
            <form method="post" action="<?= e(lien('responsabilite-ajouter')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="personnel_id" value="<?= (int) $profil['id'] ?>">
                <div class="champ">
                    <label for="fonction">Fonction <span class="requis">*</span></label>
                    <select id="fonction" name="fonction" required>
                        <option value="">Choisir une fonction</option>
                        <?php foreach (FONCTIONS_GESTION as $code => $libelle): ?>
                            <option value="<?= e($code) ?>"><?= e($libelle) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="entite_responsabilite">Entité <span class="requis">*</span></label>
                    <select id="entite_responsabilite" name="entite_id" required>
                        <option value="">Choisir une entité</option>
                        <?php foreach ($entitesResponsabilite as $entite): ?>
                            <option value="<?= (int) $entite['id'] ?>"><?= e($entite['libelle']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="champ">
                    <label for="date_debut_mandat">Début du mandat <span class="requis">*</span></label>
                    <input type="date" id="date_debut_mandat" name="date_debut" required>
                </div>
                <p class="aide">Le personnel obtient le rôle Responsable sur cette entité et tout ce qui est en dessous, jusqu'à la fin de son mandat.</p>
                <button type="submit" class="bouton">Confier la responsabilité</button>
            </form>
        <?php endif; ?>
    </section>

    <?php // Historique du profil : un changement de statut, de nom d'usage, de quotité, de rattachement ou de responsabilité ne fait jamais disparaître l'ancienne valeur. ?>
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

        <h3>Rattachements</h3>
        <?php if (!$rattachements): ?>
            <p class="aide">Aucun rattachement enregistré.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Groupe</th><th scope="col">Département</th><th scope="col">Du</th><th scope="col">Au</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rattachements as $rattachement): ?>
                            <tr>
                                <td><?= e($rattachement['groupe']) ?></td>
                                <td><?= e($rattachement['departement'] ?? '—') ?></td>
                                <td><?= e(dateFr($rattachement['date_debut'])) ?></td>
                                <td><?= $rattachement['date_fin'] === null ? '<em>en cours</em>' : e(dateFr($rattachement['date_fin'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3>Responsabilités</h3>
        <?php if (!$responsabilites): ?>
            <p class="aide">Aucune responsabilité enregistrée.</p>
        <?php else: ?>
            <div class="tableau-defilant">
                <table>
                    <thead>
                        <tr><th scope="col">Fonction</th><th scope="col">Entité</th><th scope="col">Du</th><th scope="col">Au</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($responsabilites as $mandat): ?>
                            <tr>
                                <td><?= e(FONCTIONS_GESTION[$mandat['fonction']] ?? $mandat['fonction']) ?></td>
                                <td><?= e(TYPES_ENTITE[$mandat['type_entite']] . ' : ' . $mandat['entite']) ?></td>
                                <td><?= e(dateFr($mandat['date_debut'])) ?></td>
                                <td><?= $mandat['date_fin'] === null ? '<em>en cours</em>' : e(dateFr($mandat['date_fin'])) ?></td>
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

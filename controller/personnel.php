<?php
// controller/personnel.php
// Gestion administrative des profils : création, correction d'identité, statut, quotité,
// rattachements aux groupes et responsabilités sur une entité (US-04), désactivation.

require_once __DIR__ . '/../model/personnel.php';
require_once __DIR__ . '/../model/reference.php';
require_once __DIR__ . '/../model/organisation.php';

function pageListePersonnels(PDO $pdo): void
{
    afficher('personnel/liste', ['personnels' => listerPersonnels($pdo)]);
}

/** Statuts proposés : la liste métier, plus le statut actuel du profil s'il n'en fait pas partie. */
function statutsProposes(?array $profil): array
{
    $statuts = STATUTS_PERSONNEL;
    if ($profil !== null && !in_array($profil['statut'], $statuts, true)) {
        $statuts[] = $profil['statut'];
    }
    return $statuts;
}

function validerProfil(PDO $pdo, array $v, array $statuts, array $structures, int $id): array
{
    $erreurs = [];

    if ($v['nom'] === '') {
        $erreurs['nom'] = t('personnel.erreurs.nom_obligatoire');
    } elseif (tropLong($v['nom'], 100)) {
        $erreurs['nom'] = t('personnel.erreurs.nom_trop_long');
    }
    if ($v['prenom'] === '') {
        $erreurs['prenom'] = t('personnel.erreurs.prenom_obligatoire');
    } elseif (tropLong($v['prenom'], 100)) {
        $erreurs['prenom'] = t('personnel.erreurs.prenom_trop_long');
    }
    if (tropLong($v['nom_usage'], 100)) {
        $erreurs['nom_usage'] = t('personnel.erreurs.nom_usage_trop_long');
    }
    if (!in_array($v['statut'], $statuts, true)) {
        $erreurs['statut'] = t('personnel.erreurs.statut_obligatoire');
    }
    if ($v['structure_id'] !== 0
        && !in_array($v['structure_id'], array_map('intval', array_column($structures, 'id')), true)) {
        $erreurs['structure_id'] = t('personnel.erreurs.structure_inconnue');
    }

    if (tropLong($v['identifiant_scientifique'], 100)) {
        $erreurs['identifiant_scientifique'] = t('personnel.erreurs.identifiant_trop_long');
    } elseif ($v['identifiant_scientifique'] !== ''
        && identifiantDejaPris($pdo, $v['identifiant_scientifique'], $id)) {
        $erreurs['identifiant_scientifique'] = t('personnel.erreurs.identifiant_pris');
    } elseif ($v['identifiant_scientifique'] === '' && $v['nom'] !== '' && $v['prenom'] !== '') {
        $homonymes = chercherHomonymes($pdo, $v['nom'], $v['nom_usage'], $v['prenom'], $id);
        if ($homonymes) {
            $noms = implode(', ', array_map('libellePersonnel', $homonymes));
            $erreurs['identifiant_scientifique'] = t('personnel.erreurs.homonyme', ['%noms%' => $noms]);
        }
    }

    // Quotité de recherche (facultative) : un entier de 0 à 100, avec une date d'effet quand elle change.
    $quotite = $v['quotite'] ?? '';
    if ($quotite !== '') {
        if (!ctype_digit($quotite) || (int) $quotite > 100) {
            $erreurs['quotite'] = t('personnel.erreurs.quotite_invalide');
        } else {
            $enCours = $id > 0 ? quotiteEnCours($pdo, $id) : null;
            $change = $enCours === null || (int) $enCours['quotite'] !== (int) $quotite;
            $dateEffet = $v['date_effet_quotite'] ?? '';
            if ($change && $dateEffet === '') {
                $erreurs['date_effet_quotite'] = t('personnel.erreurs.date_effet_obligatoire');
            } elseif ($change && !dateValide($dateEffet)) {
                $erreurs['date_effet_quotite'] = t('personnel.erreurs.date_effet_invalide');
            } elseif ($change && $enCours !== null && $dateEffet < $enCours['date_debut']) {
                // Sinon la nouvelle période commencerait avant l'ancienne : l'historique serait incohérent.
                $erreurs['date_effet_quotite'] = t('personnel.erreurs.date_effet_avant', [
                    '%date%' => dateFr($enCours['date_debut']),
                ]);
            }
        }
    }
    return $erreurs;
}

/** Valeurs du formulaire prêtes pour le modèle : la quotité devient un entier, ou null si elle est vide. */
function donneesProfil(array $valeurs): array
{
    $valeurs['quotite'] = $valeurs['quotite'] === '' ? null : (int) $valeurs['quotite'];
    return $valeurs;
}

function pageFormulairePersonnel(PDO $pdo): void
{
    $id = idDepuis(get('id'));
    $profil = null;
    if (get('id') !== '') {
        $profil = trouverPersonnel($pdo, $id);
        if ($profil === null) {
            erreur(404, t('personnel.erreurs.profil_inexistant'));
        }
        // Ouvrir le profil d'une autre personne, c'est consulter une donnée individuelle : on la trace.
        // (Un enregistrement est tracé à part, par le modèle, avec la valeur précédente.)
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && $id !== (int) moi()['id']) {
            journaliserConsultation($pdo, (int) moi()['id'], 'personnel', $id);
        }
    }

    $structures = structures($pdo);
    $roles = rolesACocher(roles($pdo));
    $statuts = statutsProposes($profil);
    $idsRoles = array_map('intval', array_column($roles, 'id'));

    // Seul un administrateur titulaire attribue les rôles. Sinon, un gestionnaire pourrait se donner
    // le rôle d'administrateur, et un délégataire conserver ses droits après la fin de la délégation.
    $gereRoles = estTitulaire('ADMIN_FONCTIONNEL');
    $rolesCoches = $profil !== null ? rolesDuPersonnel($pdo, $id) : [];

    $quotiteEnCours = $profil !== null ? quotiteEnCours($pdo, $id) : null;

    $erreurs = [];
    $valeurs = [
        'nom' => $profil['nom'] ?? '',
        'nom_usage' => $profil['nom_usage'] ?? '',
        'prenom' => $profil['prenom'] ?? '',
        'statut' => $profil['statut'] ?? '',
        'identifiant_scientifique' => $profil['identifiant_scientifique'] ?? '',
        'structure_id' => (int) ($profil['structure_id'] ?? 0),
        // La date d'effet reste vide : elle n'est demandée que si la quotité change.
        'quotite' => $quotiteEnCours !== null ? (string) $quotiteEnCours['quotite'] : '',
        'date_effet_quotite' => '',
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = [
            'nom' => post('nom'),
            'nom_usage' => post('nom_usage'),
            'prenom' => post('prenom'),
            'statut' => post('statut'),
            'identifiant_scientifique' => post('identifiant_scientifique'),
            'structure_id' => idDepuis(post('structure_id')),
            'quotite' => post('quotite'),
            'date_effet_quotite' => post('date_effet_quotite'),
        ];
        $erreurs = validerProfil($pdo, $valeurs, $statuts, $structures, $id);

        if ($gereRoles) {
            $recus = is_array($_POST['roles'] ?? null) ? $_POST['roles'] : [];
            $recus = array_map(function ($valeur) {
                return is_string($valeur) ? idDepuis($valeur) : 0;
            }, $recus);
            $nouveauxRoles = array_values(array_intersect($idsRoles, $recus));

            // Empêche un administrateur de perdre lui-même l'accès à l'administration.
            $roleAdmin = 0;
            foreach ($roles as $role) {
                if ($role['code'] === 'ADMIN_FONCTIONNEL') {
                    $roleAdmin = (int) $role['id'];
                }
            }
            if ($id === (int) moi()['id'] && !in_array($roleAdmin, $nouveauxRoles, true)) {
                $erreurs['roles'] = t('personnel.erreurs.retirer_role_admin');
            }
            $rolesCoches = $nouveauxRoles;
        }

        if (!$erreurs) {
            if ($profil === null) {
                // Sans droit sur les rôles, un nouveau profil reçoit le rôle de base PERSONNEL.
                $rolesInitiaux = $gereRoles ? $nouveauxRoles : idsRolePersonnel($roles);
                creerPersonnel($pdo, donneesProfil($valeurs), $rolesInitiaux);
                flash('succes', t('personnel.flash.profil_cree'));
            } else {
                modifierPersonnel($pdo, $id, donneesProfil($valeurs), $gereRoles ? $nouveauxRoles : null);
                flash('succes', t('personnel.flash.profil_mis_a_jour'));
            }
            rediriger('personnels');
        }
    }

    afficher('personnel/formulaire', [
        'profil' => $profil,
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
        'statuts' => $statuts,
        'structures' => $structures,
        'roles' => $roles,
        'gereRoles' => $gereRoles,
        'rolesCoches' => $rolesCoches,
        // Historique affiché sous le formulaire : rien n'est jamais effacé, même après désactivation.
        'historiqueStatuts' => $profil !== null ? historiqueStatuts($pdo, $id) : [],
        'historiqueNomsUsage' => $profil !== null ? historiqueNomsUsage($pdo, $id) : [],
        'historiqueQuotites' => $profil !== null ? historiqueQuotites($pdo, $id) : [],
        'quotiteEnCours' => $quotiteEnCours,
        // US-04 : rattachements aux groupes (en cours et terminés) et groupes proposés pour en ajouter un.
        'rattachements' => $profil !== null ? rattachementsDuPersonnel($pdo, $id) : [],
        'groupes' => groupesActifs($pdo),
        // US-04 : responsabilités sur une entité (en cours et terminées) et entités proposées.
        'responsabilites' => $profil !== null ? responsabilitesDuPersonnel($pdo, $id) : [],
        'entitesResponsabilite' => entitesPourResponsabilite(arbreOrganisation($pdo)),
    ]);
}

/**
 * Rôles proposés en cases à cocher sur un profil. Le rôle Responsable n'y est pas :
 * il vient d'une responsabilité en cours (US-04), pas d'une case cochée à la main.
 */
function rolesACocher(array $roles): array
{
    $aCocher = [];
    foreach ($roles as $role) {
        if ($role['code'] !== 'RESPONSABLE') {
            $aCocher[] = $role;
        }
    }
    return $aCocher;
}

function idsRolePersonnel(array $roles): array
{
    foreach ($roles as $role) {
        if ($role['code'] === 'PERSONNEL') {
            return [(int) $role['id']];
        }
    }
    return [];
}

/** Désactive ou réactive un profil. Ses activités et participations restent en base. */
function changerActivation(PDO $pdo): void
{
    exigerPost();

    $profil = trouverPersonnel($pdo, idDepuis(post('id')));
    if ($profil === null) {
        erreur(404, t('personnel.erreurs.profil_inexistant'));
    }

    $activer = post('action') === 'reactiver';
    if (!$activer && (int) $profil['id'] === (int) moi()['id']) {
        flash('erreur', t('personnel.flash.desactiver_soi'));
        rediriger('personnels');
    }

    definirActivation($pdo, (int) $profil['id'], $activer);
    flash('succes', t($activer ? 'personnel.flash.profil_reactive' : 'personnel.flash.profil_desactive', [
        '%nom%' => nomComplet($profil),
    ]));
    rediriger('personnels');
}

// ---------- Rattachements aux groupes (US-04) ----------

/** Rattache le profil à un groupe à partir d'une date de début (formulaire de la fiche du profil). */
function ajouterRattachementDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, t('personnel.erreurs.profil_inexistant'));
    }
    $id = (int) $profil['id'];
    $entiteId = idDepuis(post('entite_id'));
    $dateDebut = post('date_debut');

    $erreurs = validerRattachement($pdo, $id, $entiteId, $dateDebut);
    if ($erreurs) {
        // On affiche toutes les erreurs ensemble en haut de la fiche.
        flash('erreur', implode(' ', $erreurs));
    } else {
        ajouterRattachement($pdo, $id, $entiteId, $dateDebut);
        flash('succes', t('personnel.flash.rattachement_ajoute', [
            '%nom%' => nomComplet($profil),
            '%date%' => dateFr($dateDebut),
        ]));
    }
    rediriger('personnel-form', ['id' => $id]);
}

/** Termine un rattachement en cours à une date de fin ; il reste visible dans l'historique. */
function terminerRattachementDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, t('personnel.erreurs.profil_inexistant'));
    }
    $id = (int) $profil['id'];

    $erreur = terminerRattachement($pdo, idDepuis(post('rattachement_id')), $id, post('date_fin'));
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', t('personnel.flash.rattachement_termine', ['%date%' => dateFr(post('date_fin'))]));
    }
    rediriger('personnel-form', ['id' => $id]);
}

// ---------- Responsabilités sur une entité (US-04) ----------

/** Confie une responsabilité au profil (formulaire de la fiche du profil). */
function ajouterResponsabiliteDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, t('personnel.erreurs.profil_inexistant'));
    }
    $id = (int) $profil['id'];
    $entiteId = idDepuis(post('entite_id'));
    $fonction = post('fonction');
    $dateDebut = post('date_debut');

    $erreurs = validerResponsabilite($pdo, $id, $entiteId, $fonction, $dateDebut);
    if ($erreurs) {
        flash('erreur', implode(' ', $erreurs));
    } else {
        ajouterResponsabilite($pdo, $id, $entiteId, $fonction, $dateDebut);
        flash('succes', t('personnel.flash.responsabilite_ajoutee', [
            '%nom%' => nomComplet($profil),
            '%fonction%' => t('organisation.fonction.' . $fonction),
            '%date%' => dateFr($dateDebut),
        ]));
    }
    rediriger('personnel-form', ['id' => $id]);
}

/** Fin de mandat : la responsabilité reste dans l'historique, le rôle Responsable est retiré après cette date. */
function terminerResponsabiliteDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, t('personnel.erreurs.profil_inexistant'));
    }
    $id = (int) $profil['id'];

    $erreur = terminerResponsabilite($pdo, idDepuis(post('responsabilite_id')), $id, post('date_fin'));
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', t('personnel.flash.responsabilite_terminee', ['%date%' => dateFr(post('date_fin'))]));
    }
    rediriger('personnel-form', ['id' => $id]);
}

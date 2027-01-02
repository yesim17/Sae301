<?php
// controller/personnel.php
// gestion des profils par l'administration

require_once __DIR__ . '/../model/personnel.php';
require_once __DIR__ . '/../model/reference.php';
require_once __DIR__ . '/../model/organisation.php';

// liste des personnels
function pageListePersonnels(PDO $pdo): void
{
    afficher('personnel/liste', ['personnels' => listerPersonnels($pdo)]);
}

// statuts proposés plus le statut actuel du profil
function statutsProposes(?array $profil): array
{
    $statuts = STATUTS_PERSONNEL;
    if ($profil !== null && !in_array($profil['statut'], $statuts, true)) {
        $statuts[] = $profil['statut'];
    }
    return $statuts;
}

// vérifie le formulaire d'un profil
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

    // sans identifiant on cherche les homonymes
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

    // quotité entre 0 et 100 avec une date d'effet si elle change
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
                // la nouvelle période ne peut pas commencer avant l'ancienne
                $erreurs['date_effet_quotite'] = t('personnel.erreurs.date_effet_avant', [
                    '%date%' => dateFr($enCours['date_debut']),
                ]);
            }
        }
    }
    return $erreurs;
}

// la quotité devient un entier ou null
function donneesProfil(array $valeurs): array
{
    $valeurs['quotite'] = $valeurs['quotite'] === '' ? null : (int) $valeurs['quotite'];
    return $valeurs;
}

// création ou modification d'un profil
function pageFormulairePersonnel(PDO $pdo): void
{
    $id = idDepuis(get('id'));
    $profil = null;
    if (get('id') !== '') {
        $profil = trouverPersonnel($pdo, $id);
        if ($profil === null) {
            erreur(404, t('personnel.erreurs.profil_inexistant'));
        }
        // ouvrir le profil de quelqu'un est noté dans le journal
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && $id !== (int) moi()['id']) {
            journaliserConsultation($pdo, (int) moi()['id'], 'personnel', $id);
        }
    }

    $structures = structures($pdo);
    $roles = rolesACocher(roles($pdo));
    $statuts = statutsProposes($profil);
    $idsRoles = array_map('intval', array_column($roles, 'id'));

    // seul un admin titulaire peut donner des rôles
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
        // la date d'effet est demandée seulement si la quotité change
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

        // on garde seulement les rôles qui existent
        if ($gereRoles) {
            $recus = is_array($_POST['roles'] ?? null) ? $_POST['roles'] : [];
            $recus = array_map(function ($valeur) {
                return is_string($valeur) ? idDepuis($valeur) : 0;
            }, $recus);
            $nouveauxRoles = array_values(array_intersect($idsRoles, $recus));

            // un admin ne peut pas s'enlever son propre rôle admin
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
                // sans droit sur les rôles le nouveau profil a juste PERSONNEL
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
        // les historiques ne sont jamais effacés
        'historiqueStatuts' => $profil !== null ? historiqueStatuts($pdo, $id) : [],
        'historiqueNomsUsage' => $profil !== null ? historiqueNomsUsage($pdo, $id) : [],
        'historiqueQuotites' => $profil !== null ? historiqueQuotites($pdo, $id) : [],
        'quotiteEnCours' => $quotiteEnCours,
        'rattachements' => $profil !== null ? rattachementsDuPersonnel($pdo, $id) : [],
        'groupes' => groupesActifs($pdo),
        'responsabilites' => $profil !== null ? responsabilitesDuPersonnel($pdo, $id) : [],
        'entitesResponsabilite' => entitesPourResponsabilite(arbreOrganisation($pdo)),
    ]);
}

// le rôle Responsable vient d'une responsabilité pas d'une case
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

// id du rôle PERSONNEL
function idsRolePersonnel(array $roles): array
{
    foreach ($roles as $role) {
        if ($role['code'] === 'PERSONNEL') {
            return [(int) $role['id']];
        }
    }
    return [];
}

// désactive ou réactive un profil
function changerActivation(PDO $pdo): void
{
    exigerPost();

    $profil = trouverPersonnel($pdo, idDepuis(post('id')));
    if ($profil === null) {
        erreur(404, t('personnel.erreurs.profil_inexistant'));
    }

    // on ne peut pas se désactiver soi-même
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

// rattachements aux groupes

// rattache le profil à un groupe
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

// termine un rattachement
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

// responsabilités

// donne une responsabilité au profil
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

// fin de mandat et le rôle Responsable est retiré après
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

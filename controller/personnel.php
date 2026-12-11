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
        $erreurs['nom'] = 'Le nom est obligatoire.';
    } elseif (tropLong($v['nom'], 100)) {
        $erreurs['nom'] = 'Le nom ne doit pas dépasser 100 caractères.';
    }
    if ($v['prenom'] === '') {
        $erreurs['prenom'] = 'Le prénom est obligatoire.';
    } elseif (tropLong($v['prenom'], 100)) {
        $erreurs['prenom'] = 'Le prénom ne doit pas dépasser 100 caractères.';
    }
    if (tropLong($v['nom_usage'], 100)) {
        $erreurs['nom_usage'] = "Le nom d'usage ne doit pas dépasser 100 caractères.";
    }
    if (!in_array($v['statut'], $statuts, true)) {
        $erreurs['statut'] = 'Le statut est obligatoire.';
    }
    if ($v['structure_id'] !== 0
        && !in_array($v['structure_id'], array_map('intval', array_column($structures, 'id')), true)) {
        $erreurs['structure_id'] = "Cette structure n'existe pas.";
    }

    if (tropLong($v['identifiant_scientifique'], 100)) {
        $erreurs['identifiant_scientifique'] = "L'identifiant ne doit pas dépasser 100 caractères.";
    } elseif ($v['identifiant_scientifique'] !== ''
        && identifiantDejaPris($pdo, $v['identifiant_scientifique'], $id)) {
        $erreurs['identifiant_scientifique'] = 'Cet identifiant scientifique est déjà utilisé par un autre profil.';
    } elseif ($v['identifiant_scientifique'] === '' && $v['nom'] !== '' && $v['prenom'] !== '') {
        $homonymes = chercherHomonymes($pdo, $v['nom'], $v['nom_usage'], $v['prenom'], $id);
        if ($homonymes) {
            $noms = implode(', ', array_map('libellePersonnel', $homonymes));
            $erreurs['identifiant_scientifique'] = 'Homonyme exact détecté (' . $noms
                . ') : un identifiant scientifique distinctif est obligatoire.';
        }
    }

    // Quotité de recherche (facultative) : un entier de 0 à 100, avec une date d'effet quand elle change.
    $quotite = $v['quotite'] ?? '';
    if ($quotite !== '') {
        if (!ctype_digit($quotite) || (int) $quotite > 100) {
            $erreurs['quotite'] = 'La quotité doit être un nombre entier entre 0 et 100.';
        } else {
            $enCours = $id > 0 ? quotiteEnCours($pdo, $id) : null;
            $change = $enCours === null || (int) $enCours['quotite'] !== (int) $quotite;
            $dateEffet = $v['date_effet_quotite'] ?? '';
            if ($change && $dateEffet === '') {
                $erreurs['date_effet_quotite'] = "La date d'effet est obligatoire quand la quotité change.";
            } elseif ($change && !dateValide($dateEffet)) {
                $erreurs['date_effet_quotite'] = "La date d'effet n'est pas une date valide.";
            } elseif ($change && $enCours !== null && $dateEffet < $enCours['date_debut']) {
                // Sinon la nouvelle période commencerait avant l'ancienne : l'historique serait incohérent.
                $erreurs['date_effet_quotite'] = "La date d'effet ne peut pas être avant le "
                    . dateFr($enCours['date_debut']) . ', début de la quotité en cours.';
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
            erreur(404, "Ce profil n'existe pas.");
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
                $erreurs['roles'] = "Vous ne pouvez pas retirer votre propre rôle d'administrateur.";
            }
            $rolesCoches = $nouveauxRoles;
        }

        if (!$erreurs) {
            if ($profil === null) {
                // Sans droit sur les rôles, un nouveau profil reçoit le rôle de base PERSONNEL.
                $rolesInitiaux = $gereRoles ? $nouveauxRoles : idsRolePersonnel($roles);
                creerPersonnel($pdo, donneesProfil($valeurs), $rolesInitiaux);
                flash('succes', 'Profil créé.');
            } else {
                modifierPersonnel($pdo, $id, donneesProfil($valeurs), $gereRoles ? $nouveauxRoles : null);
                flash('succes', 'Profil mis à jour.');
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
        erreur(404, "Ce profil n'existe pas.");
    }

    $activer = post('action') === 'reactiver';
    if (!$activer && (int) $profil['id'] === (int) moi()['id']) {
        flash('erreur', 'Vous ne pouvez pas désactiver votre propre profil.');
        rediriger('personnels');
    }

    definirActivation($pdo, (int) $profil['id'], $activer);
    flash('succes', 'Le profil de ' . nomComplet($profil) . ' a été '
        . ($activer ? 'réactivé.' : 'désactivé. Son historique est conservé.'));
    rediriger('personnels');
}

// ---------- Rattachements aux groupes (US-04) ----------

/** Rattache le profil à un groupe à partir d'une date de début (formulaire de la fiche du profil). */
function ajouterRattachementDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, "Ce profil n'existe pas.");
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
        flash('succes', nomComplet($profil) . ' est rattaché(e) au groupe à partir du ' . dateFr($dateDebut) . '.');
    }
    rediriger('personnel-form', ['id' => $id]);
}

/** Termine un rattachement en cours à une date de fin ; il reste visible dans l'historique. */
function terminerRattachementDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, "Ce profil n'existe pas.");
    }
    $id = (int) $profil['id'];

    $erreur = terminerRattachement($pdo, idDepuis(post('rattachement_id')), $id, post('date_fin'));
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', 'Le rattachement est terminé au ' . dateFr(post('date_fin')) . ". Il reste dans l'historique du profil.");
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
        erreur(404, "Ce profil n'existe pas.");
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
        flash('succes', nomComplet($profil) . ' reçoit la fonction « ' . FONCTIONS_GESTION[$fonction]
            . ' » à partir du ' . dateFr($dateDebut) . ', avec le rôle Responsable sur ce périmètre.');
    }
    rediriger('personnel-form', ['id' => $id]);
}

/** Fin de mandat : la responsabilité reste dans l'historique, le rôle Responsable est retiré après cette date. */
function terminerResponsabiliteDuProfil(PDO $pdo): void
{
    exigerPost();
    $profil = trouverPersonnel($pdo, idDepuis(post('personnel_id')));
    if ($profil === null) {
        erreur(404, "Ce profil n'existe pas.");
    }
    $id = (int) $profil['id'];

    $erreur = terminerResponsabilite($pdo, idDepuis(post('responsabilite_id')), $id, post('date_fin'));
    if ($erreur !== null) {
        flash('erreur', $erreur);
    } else {
        flash('succes', 'Le mandat se termine le ' . dateFr(post('date_fin'))
            . ". Il reste dans l'historique du profil, et le rôle Responsable est retiré après cette date.");
    }
    rediriger('personnel-form', ['id' => $id]);
}

<?php
// controller/droits.php
// grille des droits et délégations

require_once __DIR__ . '/../model/personnel.php';
require_once __DIR__ . '/../model/reference.php';

// grille des droits

// affiche la grille et enregistre les cases cochées
function pageGrille(PDO $pdo): void
{
    $roles = roles($pdo);
    $permissions = permissions($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $cochees = is_array($_POST['cases'] ?? null) ? $_POST['cases'] : [];

        // on ignore les valeurs inventées et les cases interdites
        $cases = [];
        foreach ($roles as $role) {
            foreach ($permissions as $permission) {
                if (isset($cochees[$role['id'] . '-' . $permission['id']])
                    && !caseInterdite($role['code'], $permission['code'])) {
                    $cases[] = [(int) $role['id'], (int) $permission['id']];
                }
            }
        }
        enregistrerGrille($pdo, $cases);
        flash('succes', t('droits.grille.enregistree'));
        rediriger('grille');
    }

    afficher('droits/grille', [
        'roles' => $roles,
        'permissions' => $permissions,
        'cases' => casesGrille($pdo),
    ]);
}

// délégations

// vérifie une délégation
function validerDelegation(array $v, array $collegues, array $roles): array
{
    $erreurs = [];

    // collègue actif et rôle qu'on a soi-même
    if (!in_array($v['delegataire_id'], array_map('intval', array_column($collegues, 'id')), true)) {
        $erreurs['delegataire_id'] = t('droits.erreur.collegue_actif');
    }
    if (!in_array($v['role_id'], array_map('intval', array_column($roles, 'id')), true)) {
        $erreurs['role_id'] = t('droits.erreur.role_detenu');
    }
    if (!dateHeureValide($v['date_debut'])) {
        $erreurs['date_debut'] = t('droits.erreur.debut_obligatoire');
    }
    if (!dateHeureValide($v['date_fin'])) {
        $erreurs['date_fin'] = t('droits.erreur.fin_obligatoire');
    }
    // la fin doit être après le début et pas déjà passée
    if (!isset($erreurs['date_debut']) && !isset($erreurs['date_fin'])) {
        if ($v['date_fin'] <= $v['date_debut']) {
            $erreurs['date_fin'] = t('droits.erreur.fin_apres_debut');
        } elseif ($v['date_fin'] <= date('Y-m-d\TH:i')) {
            $erreurs['date_fin'] = t('droits.erreur.fin_future');
        }
    }
    return $erreurs;
}

// délégations données et reçues
function pageDelegations(PDO $pdo): void
{
    $utilisateur = moi();
    $collegues = personnelsActifs($pdo, $utilisateur['id']);
    $roles = rolesDelegables($pdo, $utilisateur['id']);
    $erreurs = [];
    $valeurs = ['delegataire_id' => 0, 'role_id' => 0, 'date_debut' => '', 'date_fin' => ''];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $valeurs = [
            'delegataire_id' => idDepuis(post('delegataire_id')),
            'role_id' => idDepuis(post('role_id')),
            'date_debut' => post('date_debut'),
            'date_fin' => post('date_fin'),
        ];
        $erreurs = validerDelegation($valeurs, $collegues, $roles);

        // le T du champ date heure devient un espace pour la base
        if (!$erreurs) {
            creerDelegation(
                $pdo,
                $utilisateur['id'],
                $valeurs['delegataire_id'],
                $valeurs['role_id'],
                str_replace('T', ' ', $valeurs['date_debut']),
                str_replace('T', ' ', $valeurs['date_fin'])
            );
            flash('succes', t('droits.delegation.creee'));
            rediriger('delegations');
        }
    }

    afficher('droits/delegations', [
        'collegues' => $collegues,
        'roles' => $roles,
        'valeurs' => $valeurs,
        'erreurs' => $erreurs,
        'delegationsDonnees' => delegationsDe($pdo, 'donneur_ordre_id', $utilisateur['id']),
        'delegationsRecues' => delegationsDe($pdo, 'delegataire_id', $utilisateur['id']),
    ]);
}

// révoque une délégation qu'on a donnée
function annulerDelegation(PDO $pdo): void
{
    exigerPost();
    if (revoquerDelegation($pdo, idDepuis(post('id')), moi()['id'])) {
        flash('succes', t('droits.delegation.revoquee'));
    } else {
        flash('erreur', t('droits.delegation.non_revocable'));
    }
    rediriger('delegations');
}

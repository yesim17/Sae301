<?php
// model/journal.php
// Journal de traçabilité (US-01, §5.11 du sujet).
//
// - Créations, modifications et suppressions : enregistrées automatiquement par des déclencheurs
//   PostgreSQL (bddliquibase/changelogs/06-journal.sql). Aucun oubli possible : même une requête
//   écrite plus tard dans un nouveau contrôleur est tracée.
// - Consultations d'un dossier individuel : enregistrées ici, par journaliserConsultation().

/** Durée de conservation du journal, annoncée sur la page « Données personnelles ». */
const DUREE_CONSERVATION_JOURNAL = '1 year';

/** Nombre maximal de lignes affichées sur la page du journal. */
const LIMITE_AFFICHAGE_JOURNAL = 200;

const ACTIONS_JOURNAL = [
    'CREATION'     => 'Création',
    'MODIFICATION' => 'Modification',
    'SUPPRESSION'  => 'Suppression',
    'CONSULTATION' => 'Consultation',
];

/** Libellé lisible de chaque élément suivi (nom de la table, ou type de dossier consulté). */
const OBJETS_JOURNAL = [
    'personnel'                   => 'Profil',
    'personnel_role'              => "Rôle d'un profil",
    'personnel_statut_historique' => 'Historique de statut',
    'personnel_nom_usage_historique' => "Historique de nom d'usage",
    'role'                        => 'Rôle',
    'permission'                  => 'Permission',
    'role_permission'             => 'Grille des droits',
    'delegation_droit'            => 'Délégation',
    'activite'                    => 'Activité',
    'activite_participant'        => 'Participation',
    'campagne'                    => 'Campagne',
    'campagne_reouverture'        => 'Réouverture de campagne',
    'structure'                   => 'Structure',
    'type_activite'               => "Type d'activité",
    'gabarit'                     => 'Gabarit',
];

/**
 * Indique à PostgreSQL qui agit pendant cette requête : les déclencheurs lisent ce paramètre
 * pour remplir journal.auteur_id. null = action automatique (ex. : révocation d'une délégation échue).
 */
function definirAuteurJournal(PDO $pdo, ?int $personnelId): void
{
    $requete = $pdo->prepare("SELECT set_config('sae.personnel_id', :id, false)");
    $requete->execute(['id' => $personnelId === null ? '' : (string) $personnelId]);
}

/** Trace la consultation du dossier d'une personne (profil, activité). */
function journaliserConsultation(PDO $pdo, int $auteurId, string $objet, int $objetId): void
{
    $requete = $pdo->prepare(
        "INSERT INTO journal (auteur_id, action, objet, objet_id)
         VALUES (:auteur, 'CONSULTATION', :objet, :objet_id)"
    );
    $requete->execute(['auteur' => $auteurId, 'objet' => $objet, 'objet_id' => $objetId]);
}

/** Supprime les entrées plus anciennes que la durée de conservation (appelée à chaque requête). */
function purgerJournal(PDO $pdo): void
{
    $pdo->exec("DELETE FROM journal WHERE date_action < NOW() - INTERVAL '" . DUREE_CONSERVATION_JOURNAL . "'");
}

/**
 * Dernières entrées du journal, les plus récentes d'abord.
 * $filtres : ['action' => code de ACTIONS_JOURNAL ou '', 'objet' => clé de OBJETS_JOURNAL ou ''].
 * Les valeurs JSON sont décodées en tableaux PHP.
 */
function lireJournal(PDO $pdo, array $filtres, int $limite = LIMITE_AFFICHAGE_JOURNAL): array
{
    $conditions = [];
    $parametres = [];
    if (isset(ACTIONS_JOURNAL[$filtres['action'] ?? ''])) {
        $conditions[] = 'j.action = :action';
        $parametres['action'] = $filtres['action'];
    }
    if (isset(OBJETS_JOURNAL[$filtres['objet'] ?? ''])) {
        $conditions[] = 'j.objet = :objet';
        $parametres['objet'] = $filtres['objet'];
    }

    $requete = $pdo->prepare(
        'SELECT j.id, j.date_action, j.auteur_id, j.action, j.objet, j.objet_id,
                j.valeur_precedente, j.valeur_nouvelle,
                p.prenom, p.nom, p.nom_usage, p.identifiant_scientifique
         FROM journal j
         LEFT JOIN personnel p ON p.id = j.auteur_id'
        . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '')
        . ' ORDER BY j.date_action DESC, j.id DESC LIMIT ' . max(1, $limite)
    );
    $requete->execute($parametres);

    $lignes = $requete->fetchAll();
    foreach ($lignes as &$ligne) {
        $ligne['valeur_precedente'] = decoderValeurJournal($ligne['valeur_precedente']);
        $ligne['valeur_nouvelle'] = decoderValeurJournal($ligne['valeur_nouvelle']);
    }
    return $lignes;
}

/** Une valeur JSON du journal devient un tableau PHP (null si absente ou illisible). */
function decoderValeurJournal($json): ?array
{
    if (!is_string($json) || $json === '') {
        return null;
    }
    $valeur = json_decode($json, true);
    return is_array($valeur) ? $valeur : null;
}

/**
 * Champs techniques qui changent à chaque modification : ils restent enregistrés dans le journal,
 * mais ne sont pas affichés dans la liste des changements, pour qu'elle reste lisible.
 */
const CHAMPS_TECHNIQUES_JOURNAL = ['mis_a_jour_le'];

/**
 * Ce qui a changé entre la valeur précédente et la nouvelle, champ par champ :
 * ['champ' => ['avant' => ..., 'apres' => ...]].
 * - Création : tous les champs, avec 'avant' à null.
 * - Suppression : tous les champs, avec 'apres' à null.
 * - Modification : seulement les champs dont la valeur a changé (hors champs techniques).
 */
function differencesJournal(?array $avant, ?array $apres): array
{
    $differences = [];
    $champs = array_unique(array_merge(array_keys($avant ?? []), array_keys($apres ?? [])));
    foreach ($champs as $champ) {
        $ancienne = $avant[$champ] ?? null;
        $nouvelle = $apres[$champ] ?? null;
        if ($avant !== null && $apres !== null
            && ($ancienne === $nouvelle || in_array($champ, CHAMPS_TECHNIQUES_JOURNAL, true))) {
            continue;
        }
        $differences[$champ] = ['avant' => $ancienne, 'apres' => $nouvelle];
    }
    return $differences;
}

/** Valeur d'un champ du journal prête à afficher (texte court, une seule ligne). */
function texteValeurJournal($valeur, int $longueurMax = 80): string
{
    if ($valeur === null) {
        return '(vide)';
    }
    if (is_bool($valeur)) {
        return $valeur ? 'oui' : 'non';
    }
    if (is_array($valeur)) {
        $valeur = json_encode($valeur, JSON_UNESCAPED_UNICODE);
    }
    $texte = preg_replace('/\s+/u', ' ', (string) $valeur);
    return mb_strimwidth($texte, 0, $longueurMax, '…', 'UTF-8');
}

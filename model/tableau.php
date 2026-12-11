<?php
// model/tableau.php
// US-15 : tableau de bord consolidé d'un responsable, sur une période et un périmètre (groupe, département
// ou laboratoire) qu'il choisit, avec un affichage personnalisable gardé d'une visite à l'autre.
//
// Règle de comptage (elle est aussi expliquée sur la page) :
// 1. Un personnel fait partie d'une entité pendant les dates de ses rattachements (table personnel_rattachement).
// 2. Une activité compte pour une entité si elle est soumise, datée dans la période, et si l'un de ses membres
//    (son déclarant, ou un participant qui a confirmé) était rattaché à cette entité le jour de l'activité.
//    Un personnel parti garde donc ses activités dans le bilan de la période où il était là.
// 3. Chaque ligne du tableau (département, groupe ou personne) compte chacune de ses activités une seule fois.
//    Une activité qui concerne plusieurs lignes apparaît dans chacune d'elles, mais le total du périmètre ne la
//    compte qu'une fois : le total peut donc être plus petit que la somme des sous-totaux. L'écart est expliqué
//    sous le tableau, avec la liste des activités partagées. Il en va de même pour l'effectif.
// 4. Les brouillons, les participations en attente ou refusées et les personnels exclus par le responsable
//    ne sont pas comptés.
//
// Les fonctions qui calculent (sans base de données) sont séparées de celles qui lisent la base :
// elles sont testées seules dans tests/Tableau/TableauDeBordTest.php.

require_once __DIR__ . '/organisation.php';
require_once __DIR__ . '/doublon.php';

/** Colonnes possibles du tableau des volumes, dans l'ordre par défaut. La colonne du nom est toujours affichée. */
const COLONNES_TABLEAU_BORD = [
    'effectif' => 'Effectif',
    'publications' => 'Publications',
    'encadrement' => 'Encadrement doctoral',
    'contrats' => 'Contrats et financements',
    'production' => 'Production technique',
    'rayonnement' => 'Rayonnement',
    'responsabilites' => 'Responsabilités',
    'individuelles' => 'Activités individuelles',
    'total' => 'Total des activités',
];

/** Colonne du tableau pour chaque catégorie du catalogue (type_activite.categorie). */
const COLONNE_DE_CATEGORIE = [
    'Publications' => 'publications',
    'Encadrement doctoral' => 'encadrement',
    'Contrats et financements' => 'contrats',
    'Production technique' => 'production',
    'Rayonnement' => 'rayonnement',
    'Responsabilités' => 'responsabilites',
    'Activités individuelles' => 'individuelles',
];

/** Ce que contient chaque ligne du tableau selon le type du périmètre choisi. */
const LIGNES_PAR_PERIMETRE = [
    'LABORATOIRE' => 'Département',
    'DEPARTEMENT' => 'Groupe',
    'GROUPE' => 'Personnel',
];

const ORDRE_TYPES_ENTITE = ['LABORATOIRE' => 1, 'DEPARTEMENT' => 2, 'GROUPE' => 3];

// ---------- Outils sur les dates ----------

function jourSuivant(string $date): string
{
    return date('Y-m-d', strtotime($date . ' +1 day'));
}

/** Vrai si la période [debut ; fin] (fin vide = toujours en cours) croise la période [de ; a]. */
function periodesSeCroisent(string $debut, ?string $fin, string $de, string $a): bool
{
    return $debut <= $a && ($fin === null || $fin >= $de);
}

/** Vrai si le jour donné est dans la période [debut ; fin] (fin vide = toujours en cours). */
function jourDansPeriode(string $jour, string $debut, ?string $fin): bool
{
    return $debut <= $jour && ($fin === null || $fin >= $jour);
}

/**
 * Regroupe des périodes qui se touchent ou se chevauchent : passer d'un groupe à un autre du même périmètre
 * le lendemain n'est ni une sortie ni une entrée. Chaque période : ['debut' => ..., 'fin' => ... ou null].
 */
function periodesFusionnees(array $periodes): array
{
    // Tri par date de début (tri par sélection : les listes sont courtes).
    $n = count($periodes);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            if ($periodes[$j]['debut'] < $periodes[$i]['debut']) {
                $temporaire = $periodes[$i];
                $periodes[$i] = $periodes[$j];
                $periodes[$j] = $temporaire;
            }
        }
    }
    $fusion = [];
    foreach ($periodes as $periode) {
        $derniere = count($fusion) - 1;
        if ($derniere >= 0 && ($fusion[$derniere]['fin'] === null
                || $periode['debut'] <= jourSuivant($fusion[$derniere]['fin']))) {
            // La période prolonge la précédente : on garde la fin la plus tardive (null = en cours).
            if ($fusion[$derniere]['fin'] !== null
                && ($periode['fin'] === null || $periode['fin'] > $fusion[$derniere]['fin'])) {
                $fusion[$derniere]['fin'] = $periode['fin'];
            }
        } else {
            $fusion[] = ['debut' => $periode['debut'], 'fin' => $periode['fin']];
        }
    }
    return $fusion;
}

// ---------- Calcul du tableau (sans base de données) ----------

/**
 * Lignes du tableau pour une entité : ses départements (laboratoire), ses groupes (département),
 * ou ses membres pendant la période, sans les exclus (groupe).
 * Chaque ligne : ['cle' => ..., 'nom' => ..., 'entites' => [...]] ou ['cle' => ..., 'nom' => ..., 'personnel' => id].
 * $toutesEntites : toutes les entités (id, nom, type_entite, parent_id) ; $rattachements : ceux du périmètre.
 */
function lignesDuPerimetre(array $entite, array $toutesEntites, array $rattachements,
                           string $debut, string $fin, array $exclus): array
{
    $lignes = [];
    if ($entite['type_entite'] === 'GROUPE') {
        foreach ($rattachements as $rattachement) {
            $personnel = (int) $rattachement['personnel_id'];
            $cle = 'p' . $personnel;
            if (!isset($lignes[$cle]) && !in_array($personnel, $exclus, true)
                && periodesSeCroisent($rattachement['date_debut'], $rattachement['date_fin'], $debut, $fin)) {
                $lignes[$cle] = ['cle' => $cle, 'nom' => nomComplet($rattachement), 'personnel' => $personnel];
            }
        }
        return array_values($lignes);
    }
    foreach ($toutesEntites as $enfant) {
        if ((int) $enfant['parent_id'] === (int) $entite['id']) {
            $lignes[] = ['cle' => 'e' . $enfant['id'], 'nom' => $enfant['nom'],
                         'entites' => sousEntites($toutesEntites, (int) $enfant['id'])];
        }
    }
    return $lignes;
}

/** L'entité et toutes celles qui sont en dessous (un département et ses groupes, par exemple). */
function sousEntites(array $toutesEntites, int $racine): array
{
    $ids = [$racine];
    $ajout = true;
    while ($ajout) {
        $ajout = false;
        foreach ($toutesEntites as $entite) {
            if ($entite['parent_id'] !== null && in_array((int) $entite['parent_id'], $ids, true)
                && !in_array((int) $entite['id'], $ids, true)) {
                $ids[] = (int) $entite['id'];
                $ajout = true;
            }
        }
    }
    return $ids;
}

/** Ligne du tableau à laquelle appartient un rattachement, ou null. */
function ligneDuRattachement(array $lignes, array $rattachement): ?string
{
    foreach ($lignes as $ligne) {
        if (isset($ligne['personnel']) && $ligne['personnel'] === (int) $rattachement['personnel_id']) {
            return $ligne['cle'];
        }
        if (isset($ligne['entites']) && in_array((int) $rattachement['entite_id'], $ligne['entites'], true)) {
            return $ligne['cle'];
        }
    }
    return null;
}

/** Une ligne de chiffres à zéro : effectif, une colonne par catégorie, total. */
function chiffresAZero(): array
{
    return array_fill_keys(array_keys(COLONNES_TABLEAU_BORD), 0);
}

/**
 * Consolide le périmètre sur la période. Les tableaux associatifs servent d'ensembles : une activité
 * ou une personne déjà présente dans un ensemble n'y est pas ajoutée deux fois (comptage unique).
 *
 * $rattachements : rattachements aux entités du périmètre (personnel_id, entite_id, date_debut, date_fin) ;
 * $participations : une ligne par activité et par membre (activite_id, titre, date_activite, categorie,
 * personnel_id) ; $exclus : identifiants des personnels retirés des calculs.
 *
 * Renvoie les lignes avec leurs chiffres, le total du périmètre, la somme des sous-totaux, et les activités
 * et personnes partagées entre plusieurs lignes (c'est l'écart entre les deux).
 */
function consoliderPerimetre(array $lignes, array $rattachements, array $participations,
                             string $debut, string $fin, array $exclus): array
{
    $membresLigne = [];
    $membresTotal = [];
    $lignesDuMembre = [];
    $activitesLigne = [];
    $activitesTotal = [];
    $lignesDeLActivite = [];
    $infosActivite = [];
    $nomsLignes = [];
    foreach ($lignes as $ligne) {
        $membresLigne[$ligne['cle']] = [];
        $activitesLigne[$ligne['cle']] = [];
        $nomsLignes[$ligne['cle']] = $ligne['nom'];
    }

    // Effectifs : les personnes rattachées pendant la période.
    foreach ($rattachements as $rattachement) {
        $personnel = (int) $rattachement['personnel_id'];
        $cle = ligneDuRattachement($lignes, $rattachement);
        if ($cle === null || in_array($personnel, $exclus, true)
            || !periodesSeCroisent($rattachement['date_debut'], $rattachement['date_fin'], $debut, $fin)) {
            continue;
        }
        $membresLigne[$cle][$personnel] = true;
        $membresTotal[$personnel] = true;
        $lignesDuMembre[$personnel][$cle] = true;
    }

    // Activités : chacune compte pour la ligne où son membre était rattaché le jour de l'activité.
    foreach ($participations as $participation) {
        $personnel = (int) $participation['personnel_id'];
        if (in_array($personnel, $exclus, true)) {
            continue;
        }
        $activite = (int) $participation['activite_id'];
        foreach ($rattachements as $rattachement) {
            if ((int) $rattachement['personnel_id'] !== $personnel
                || !jourDansPeriode($participation['date_activite'], $rattachement['date_debut'], $rattachement['date_fin'])) {
                continue;
            }
            $cle = ligneDuRattachement($lignes, $rattachement);
            if ($cle === null) {
                continue;
            }
            $activitesLigne[$cle][$activite] = $participation['categorie'];
            $activitesTotal[$activite] = $participation['categorie'];
            $lignesDeLActivite[$activite][$cle] = true;
            $infosActivite[$activite] = $participation;
        }
    }

    $resultat = ['lignes' => [], 'total' => chiffresAZero(), 'somme' => chiffresAZero(),
                 'activites_partagees' => [], 'personnes_partagees' => []];
    foreach ($lignes as $ligne) {
        $chiffres = chiffresAZero();
        $chiffres['effectif'] = count($membresLigne[$ligne['cle']]);
        foreach ($activitesLigne[$ligne['cle']] as $categorie) {
            if (isset(COLONNE_DE_CATEGORIE[$categorie])) {
                $chiffres[COLONNE_DE_CATEGORIE[$categorie]]++;
            }
            $chiffres['total']++;
        }
        foreach ($chiffres as $colonne => $nombre) {
            $resultat['somme'][$colonne] += $nombre;
        }
        $resultat['lignes'][] = ['cle' => $ligne['cle'], 'nom' => $ligne['nom']] + $chiffres;
    }

    $resultat['total']['effectif'] = count($membresTotal);
    foreach ($activitesTotal as $categorie) {
        if (isset(COLONNE_DE_CATEGORIE[$categorie])) {
            $resultat['total'][COLONNE_DE_CATEGORIE[$categorie]]++;
        }
        $resultat['total']['total']++;
    }

    foreach ($lignesDeLActivite as $activite => $cles) {
        if (count($cles) > 1) {
            $noms = [];
            foreach (array_keys($cles) as $cle) {
                $noms[] = $nomsLignes[$cle];
            }
            $resultat['activites_partagees'][] = [
                'id' => $activite,
                'titre' => $infosActivite[$activite]['titre'],
                'date_activite' => $infosActivite[$activite]['date_activite'],
                'lignes' => $noms,
            ];
        }
    }
    foreach ($lignesDuMembre as $personnel => $cles) {
        if (count($cles) > 1) {
            $resultat['personnes_partagees'][] = $personnel;
        }
    }
    return $resultat;
}

/**
 * Entrées et sorties du périmètre pendant la période. Les rattachements d'une même personne sont d'abord
 * regroupés : changer de groupe à l'intérieur du périmètre n'est ni une sortie ni une entrée.
 * Renvoie ['entrees' => [personnel_id => date], 'sorties' => [personnel_id => date], 'partis' => [personnel_id => date]]
 * ('partis' : personnes qui ne sont plus dans le périmètre aujourd'hui, avec la date de leur départ).
 */
function mouvementsDuPerimetre(array $rattachements, string $debut, string $fin, ?string $aujourdhui = null): array
{
    $aujourdhui = $aujourdhui ?? date('Y-m-d');
    $periodesParPersonne = [];
    foreach ($rattachements as $rattachement) {
        $periodesParPersonne[(int) $rattachement['personnel_id']][] = [
            'debut' => $rattachement['date_debut'], 'fin' => $rattachement['date_fin'],
        ];
    }
    $mouvements = ['entrees' => [], 'sorties' => [], 'partis' => []];
    foreach ($periodesParPersonne as $personnel => $periodes) {
        $fusion = periodesFusionnees($periodes);
        foreach ($fusion as $periode) {
            if ($periode['debut'] >= $debut && $periode['debut'] <= $fin) {
                $mouvements['entrees'][$personnel] = $periode['debut'];
            }
            if ($periode['fin'] !== null && $periode['fin'] >= $debut && $periode['fin'] <= $fin) {
                $mouvements['sorties'][$personnel] = $periode['fin'];
            }
        }
        $derniere = $fusion[count($fusion) - 1];
        if ($derniere['fin'] !== null && $derniere['fin'] < $aujourdhui) {
            $mouvements['partis'][$personnel] = $derniere['fin'];
        }
    }
    return $mouvements;
}

/** Trie les lignes sur une colonne (ou sur le nom), puis sur le nom pour départager les égalités. */
function trierLignes(array $lignes, string $tri, string $sens): array
{
    if (!$lignes) {
        return [];
    }
    $sensTri = $sens === 'DESC' ? SORT_DESC : SORT_ASC;
    $noms = [];
    foreach ($lignes as $ligne) {
        // Sans accents ni majuscules : « Équipe » se range avec les E.
        $noms[] = strtr(mb_strtolower($ligne['nom'], 'UTF-8'), SANS_ACCENTS);
    }
    if ($tri === 'nom' || !isset(COLONNES_TABLEAU_BORD[$tri])) {
        array_multisort($noms, $sensTri, SORT_STRING, $lignes);
        return $lignes;
    }
    array_multisort(array_column($lignes, $tri), $sensTri, SORT_NUMERIC, $noms, SORT_ASC, SORT_STRING, $lignes);
    return $lignes;
}

/** Nombre de personnes par statut (statut à la fin de la période), du plus fréquent au plus rare. */
function effectifsParStatut(array $statuts): array
{
    $effectifs = [];
    foreach ($statuts as $statut) {
        $effectifs[$statut] = ($effectifs[$statut] ?? 0) + 1;
    }
    arsort($effectifs);
    return $effectifs;
}

/**
 * Contrôle les réglages envoyés par le formulaire. $saisie : debut, fin, entite, colonnes (cochées),
 * ordre (position de chaque colonne), tri, sens. Renvoie ['reglages' => ..., 'erreurs' => ...].
 */
function validerReglages(array $saisie, array $anciens): array
{
    $erreurs = [];
    $reglages = $anciens;
    if (!dateValide($saisie['debut']) || !dateValide($saisie['fin'])) {
        $erreurs['periode'] = 'Les deux dates de la période doivent être valides.';
    } elseif ($saisie['debut'] > $saisie['fin']) {
        $erreurs['periode'] = 'La date de début doit être avant la date de fin.';
    } else {
        $reglages['debut'] = $saisie['debut'];
        $reglages['fin'] = $saisie['fin'];
    }
    $reglages['entite_id'] = $saisie['entite'];

    // Colonnes cochées, rangées selon le numéro d'ordre choisi (à égalité, dans l'ordre par défaut).
    $colonnes = [];
    $rang = 0;
    foreach (array_keys(COLONNES_TABLEAU_BORD) as $colonne) {
        $rang++;
        if (in_array($colonne, $saisie['colonnes'], true)) {
            $ordre = $saisie['ordre'][$colonne] ?? '';
            $position = ctype_digit((string) $ordre) ? (int) $ordre : 99;
            $colonnes[$colonne] = $position * 100 + $rang;
        }
    }
    if (!$colonnes) {
        $erreurs['colonnes'] = 'Choisissez au moins une colonne à afficher.';
    } else {
        asort($colonnes);
        $reglages['colonnes'] = array_keys($colonnes);
    }

    if ($saisie['tri'] === 'nom' || isset(COLONNES_TABLEAU_BORD[$saisie['tri']])) {
        $reglages['tri'] = $saisie['tri'];
    }
    $reglages['sens'] = $saisie['sens'] === 'DESC' ? 'DESC' : 'ASC';
    return ['reglages' => $reglages, 'erreurs' => $erreurs];
}

/**
 * Personnels exclus après envoi du formulaire : ceux de la liste affichée qui ne sont pas cochés,
 * plus ceux exclus avant qui n'étaient pas dans la liste (un autre périmètre, par exemple).
 */
function exclusApresChoix(array $anciensExclus, array $affiches, array $inclus): array
{
    $exclus = [];
    foreach ($anciensExclus as $id) {
        if (!in_array($id, $affiches, true)) {
            $exclus[] = $id;
        }
    }
    foreach ($affiches as $id) {
        if (!in_array($id, $inclus, true) && !in_array($id, $exclus, true)) {
            $exclus[] = $id;
        }
    }
    sort($exclus);
    return $exclus;
}

// ---------- Lecture en base ----------

/** Entités du périmètre d'un responsable, de la plus haute (laboratoire) à la plus basse (groupe). */
function entitesDuPerimetre(PDO $pdo, array $perimetre): array
{
    $entites = [];
    foreach ($pdo->query('SELECT id, nom, type_entite, parent_id FROM entite ORDER BY nom')->fetchAll() as $entite) {
        if (in_array((int) $entite['id'], $perimetre, true)) {
            $entites[] = $entite;
        }
    }
    $types = array_column($entites, 'type_entite');
    $rangs = [];
    foreach ($types as $type) {
        $rangs[] = ORDRE_TYPES_ENTITE[$type];
    }
    array_multisort($rangs, SORT_ASC, array_column($entites, 'nom'), SORT_ASC, SORT_STRING, $entites);
    return $entites;
}

/** Rattachements (toutes dates) des personnels aux entités données, avec le nom et le statut de la personne. */
function rattachementsDesEntites(PDO $pdo, array $entites): array
{
    if (!$entites) {
        return [];
    }
    $marques = implode(',', array_fill(0, count($entites), '?'));
    $requete = $pdo->prepare(
        "SELECT r.personnel_id, r.entite_id, r.date_debut, r.date_fin,
                p.prenom, p.nom, p.nom_usage, p.identifiant_scientifique
         FROM personnel_rattachement r
         JOIN personnel p ON p.id = r.personnel_id
         WHERE r.entite_id IN ($marques)
         ORDER BY p.nom, p.prenom, r.date_debut"
    );
    $requete->execute($entites);
    return $requete->fetchAll();
}

/**
 * Statut de chaque personnel à une date : celui de l'historique (US-06) s'il couvre cette date,
 * sinon le statut actuel du profil.
 */
function statutsALaDate(PDO $pdo, array $personnels, string $date): array
{
    if (!$personnels) {
        return [];
    }
    $marques = implode(',', array_fill(0, count($personnels), '?'));
    $requete = $pdo->prepare(
        "SELECT p.id, COALESCE(
                    (SELECT h.statut FROM personnel_statut_historique h
                     WHERE h.personnel_id = p.id AND h.date_debut <= ? AND (h.date_fin IS NULL OR h.date_fin >= ?)
                     ORDER BY h.date_debut DESC LIMIT 1),
                    p.statut) AS statut
         FROM personnel p
         WHERE p.id IN ($marques)"
    );
    $requete->execute(array_merge([$date, $date], $personnels));
    $statuts = [];
    foreach ($requete->fetchAll() as $ligne) {
        $statuts[(int) $ligne['id']] = $ligne['statut'] ?? 'Non renseigné';
    }
    return $statuts;
}

/**
 * Activités soumises de la période, une ligne par activité et par membre : le déclarant,
 * et chaque participant qui a confirmé sa participation.
 */
function participationsDeLaPeriode(PDO $pdo, array $personnels, string $debut, string $fin): array
{
    if (!$personnels) {
        return [];
    }
    $marques = implode(',', array_fill(0, count($personnels), '?'));
    $requete = $pdo->prepare(
        "SELECT a.id AS activite_id, a.titre, a.date_activite, t.categorie, a.personnel_id
         FROM activite a
         JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.statut = 'soumise' AND a.date_activite BETWEEN ? AND ? AND a.personnel_id IN ($marques)
         UNION
         SELECT a.id, a.titre, a.date_activite, t.categorie, ap.personnel_id
         FROM activite a
         JOIN type_activite t ON t.id = a.type_activite_id
         JOIN activite_participant ap ON ap.activite_id = a.id
         WHERE a.statut = 'soumise' AND a.date_activite BETWEEN ? AND ?
           AND ap.statut = 'CONFIRME' AND ap.personnel_id IN ($marques)
         ORDER BY date_activite, activite_id"
    );
    $requete->execute(array_merge([$debut, $fin], $personnels, [$debut, $fin], $personnels));
    return $requete->fetchAll();
}

/**
 * Tout ce qu'affiche le tableau de bord pour une entité et une période, sans les personnels exclus :
 * lignes et total des volumes, activités partagées, effectifs par statut, entrées et sorties,
 * et la liste des personnels du périmètre (pour choisir ceux qui sont inclus).
 */
function tableauDeBord(PDO $pdo, int $entiteId, string $debut, string $fin, array $exclus): array
{
    $toutesEntites = $pdo->query('SELECT id, nom, type_entite, parent_id FROM entite')->fetchAll();
    $entite = trouverEntite($pdo, $entiteId);
    $rattachements = rattachementsDesEntites($pdo, sousEntites($toutesEntites, $entiteId));

    // Les personnels du périmètre pendant la période (exclus compris, pour la liste à cocher).
    $personnels = [];
    foreach ($rattachements as $rattachement) {
        if (periodesSeCroisent($rattachement['date_debut'], $rattachement['date_fin'], $debut, $fin)) {
            $personnels[(int) $rattachement['personnel_id']] = $rattachement;
        }
    }
    $retenus = [];
    foreach (array_keys($personnels) as $id) {
        if (!in_array($id, $exclus, true)) {
            $retenus[] = $id;
        }
    }

    $lignes = lignesDuPerimetre($entite, $toutesEntites, $rattachements, $debut, $fin, $exclus);
    $consolidation = consoliderPerimetre($lignes, $rattachements,
        participationsDeLaPeriode($pdo, $retenus, $debut, $fin), $debut, $fin, $exclus);

    $mouvements = mouvementsDuPerimetre($rattachements, $debut, $fin);
    $statuts = statutsALaDate($pdo, $retenus, $fin < date('Y-m-d') ? $fin : date('Y-m-d'));

    $membres = [];
    foreach ($personnels as $id => $personnel) {
        $membres[] = [
            'id' => $id,
            'nom' => nomComplet($personnel),
            'exclu' => in_array($id, $exclus, true),
            'parti_le' => $mouvements['partis'][$id] ?? null,
        ];
    }
    $entrees = [];
    $sorties = [];
    foreach ($retenus as $id) {
        if (isset($mouvements['entrees'][$id])) {
            $entrees[] = ['nom' => nomComplet($personnels[$id]), 'date' => $mouvements['entrees'][$id]];
        }
        if (isset($mouvements['sorties'][$id])) {
            $sorties[] = ['nom' => nomComplet($personnels[$id]), 'date' => $mouvements['sorties'][$id]];
        }
    }

    return $consolidation + [
        'entite' => $entite,
        'libelle_lignes' => LIGNES_PAR_PERIMETRE[$entite['type_entite']],
        'statuts' => effectifsParStatut($statuts),
        'entrees' => $entrees,
        'sorties' => $sorties,
        'membres' => $membres,
    ];
}

// ---------- Préférences du responsable ----------

/** Réglages par défaut : le plus haut périmètre, l'année en cours, toutes les colonnes, tri par nom. */
function reglagesParDefaut(array $entites): array
{
    return [
        'entite_id' => (int) $entites[0]['id'],
        'debut' => date('Y') . '-01-01',
        'fin' => date('Y') . '-12-31',
        'tri' => 'nom',
        'sens' => 'ASC',
        'colonnes' => array_keys(COLONNES_TABLEAU_BORD),
        'exclus' => [],
    ];
}

/**
 * Réglages enregistrés par le responsable lors de sa dernière visite. Si son ancien périmètre n'est plus
 * dans ses responsabilités, on prend le périmètre par défaut.
 */
function chargerReglages(PDO $pdo, int $personnelId, array $entites): array
{
    $reglages = reglagesParDefaut($entites);
    $requete = $pdo->prepare('SELECT * FROM preference_tableau_bord WHERE personnel_id = :id');
    $requete->execute(['id' => $personnelId]);
    $preference = $requete->fetch();
    if ($preference) {
        if ($preference['entite_id'] !== null && in_array((int) $preference['entite_id'], array_map('intval', array_column($entites, 'id')), true)) {
            $reglages['entite_id'] = (int) $preference['entite_id'];
        }
        $reglages['debut'] = $preference['date_debut'];
        $reglages['fin'] = $preference['date_fin'];
        $reglages['tri'] = $preference['tri'];
        $reglages['sens'] = $preference['sens'];

        $requete = $pdo->prepare('SELECT colonne FROM preference_colonne WHERE personnel_id = :id ORDER BY position');
        $requete->execute(['id' => $personnelId]);
        $colonnes = [];
        foreach ($requete->fetchAll() as $ligne) {
            if (isset(COLONNES_TABLEAU_BORD[$ligne['colonne']])) {
                $colonnes[] = $ligne['colonne'];
            }
        }
        if ($colonnes) {
            $reglages['colonnes'] = $colonnes;
        }
    }
    $requete = $pdo->prepare('SELECT exclu_id FROM preference_exclusion WHERE personnel_id = :id ORDER BY exclu_id');
    $requete->execute(['id' => $personnelId]);
    $reglages['exclus'] = array_map('intval', array_column($requete->fetchAll(), 'exclu_id'));
    return $reglages;
}

/** Enregistre les réglages du responsable (remplace les précédents). */
function enregistrerReglages(PDO $pdo, int $personnelId, array $reglages): void
{
    $pdo->beginTransaction();
    foreach (['preference_tableau_bord', 'preference_colonne', 'preference_exclusion'] as $table) {
        $requete = $pdo->prepare("DELETE FROM $table WHERE personnel_id = :id");
        $requete->execute(['id' => $personnelId]);
    }
    $requete = $pdo->prepare(
        'INSERT INTO preference_tableau_bord (personnel_id, entite_id, date_debut, date_fin, tri, sens)
         VALUES (:id, :entite, :debut, :fin, :tri, :sens)'
    );
    $requete->execute([
        'id' => $personnelId, 'entite' => $reglages['entite_id'], 'debut' => $reglages['debut'],
        'fin' => $reglages['fin'], 'tri' => $reglages['tri'], 'sens' => $reglages['sens'],
    ]);
    $requete = $pdo->prepare('INSERT INTO preference_colonne (personnel_id, colonne, position) VALUES (:id, :colonne, :position)');
    foreach ($reglages['colonnes'] as $position => $colonne) {
        $requete->execute(['id' => $personnelId, 'colonne' => $colonne, 'position' => $position + 1]);
    }
    $requete = $pdo->prepare('INSERT INTO preference_exclusion (personnel_id, exclu_id) VALUES (:id, :exclu)');
    foreach ($reglages['exclus'] as $exclu) {
        $requete->execute(['id' => $personnelId, 'exclu' => $exclu]);
    }
    $pdo->commit();
}

/** Revient à l'affichage par défaut : les préférences du responsable sont effacées. */
function effacerReglages(PDO $pdo, int $personnelId): void
{
    foreach (['preference_tableau_bord', 'preference_colonne', 'preference_exclusion'] as $table) {
        $requete = $pdo->prepare("DELETE FROM $table WHERE personnel_id = :id");
        $requete->execute(['id' => $personnelId]);
    }
}

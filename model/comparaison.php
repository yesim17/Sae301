<?php
function agregerActivitesParType(PDO $pdo, string $debut, string $fin): array
{
    $requete = $pdo->prepare(
            "SELECT COALESCE(t.libelle, 'Sans type') AS type,
                COUNT(*) AS total
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.date_activite BETWEEN CAST(:debut AS date) AND CAST(:fin AS date)
         GROUP BY type
         ORDER BY type"
    );
    $requete->execute(['debut' => $debut, 'fin' => $fin]);
    return $requete->fetchAll();
}

/**
 * US-17 : activités soumises d'un niveau de l'organisation (laboratoire, département ou groupe) sur une période,
 * comptées par type d'activité. $entiteIds : l'entité choisie et toutes celles qui sont en dessous.
 *
 * Même règle de comptage que le tableau de bord (US-15) : une activité compte si son déclarant, ou un participant
 * qui a confirmé, était rattaché à l'une de ces entités le jour de l'activité. Une activité n'est comptée qu'une
 * seule fois, même si plusieurs membres de l'entité y participent. Les brouillons ne comptent pas.
 */
function agregerActivitesParTypePerimetre(PDO $pdo, array $entiteIds, string $debut, string $fin): array
{
    if (!$entiteIds) {
        return [];
    }
    $marques = implode(',', array_fill(0, count($entiteIds), '?'));
    $requete = $pdo->prepare(
            "SELECT COALESCE(t.libelle, 'Sans type') AS type,
                COUNT(*) AS total
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.statut = 'soumise'
           AND a.date_activite BETWEEN CAST(? AS date) AND CAST(? AS date)
           AND EXISTS (
               SELECT 1 FROM personnel_rattachement r
               WHERE r.entite_id IN ($marques)
                 AND r.date_debut <= a.date_activite
                 AND (r.date_fin IS NULL OR r.date_fin >= a.date_activite)
                 AND (r.personnel_id = a.personnel_id
                      OR EXISTS (
                          SELECT 1 FROM activite_participant ap
                          WHERE ap.activite_id = a.id
                            AND ap.personnel_id = r.personnel_id
                            AND ap.statut = 'CONFIRME')))
         GROUP BY type
         ORDER BY type"
    );
    $requete->execute(array_merge([$debut, $fin], array_map('intval', $entiteIds)));
    return $requete->fetchAll();
}

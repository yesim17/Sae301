<?php
// model/campagne.php
// Campagnes de déclaration.

require_once __DIR__ . '/journal.php';

/** Enregistre une campagne et renvoie son identifiant. */
function ajouterCampagne($pdo, $titre, $description, $periode_reference, $nature, $date_debut, $date_fin, $cree_par) {
    $sql = "INSERT INTO campagne (titre, description, periode_reference, nature, date_debut, date_fin, cree_par) 
            VALUES (:titre, :description, :periode, :nature, :debut, :fin, :cree_par)
            RETURNING id";

    $stmt = $pdo->prepare($sql);
    $ok = $stmt->execute([
        ':titre' => $titre,
        ':description' => $description,
        ':periode' => $periode_reference,
        ':nature' => $nature,
        ':debut' => $date_debut,
        ':fin' => $date_fin,
        ':cree_par' => $cree_par
    ]);
    $id = (int) $stmt->fetchColumn();
    $stmt->closeCursor();
    journaliserChangement($pdo, 'campagne', ['id' => $id], null);
    return $ok;
}

function listerCampagnes(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, titre, description, nature, periode_reference, date_debut, date_fin, est_actif
         FROM campagne ORDER BY date_debut DESC, id DESC'
    )->fetchAll();
}

function verifierChevauchementCampagne($pdo, $nature, $date_debut, $date_fin) {
    $sql = "SELECT COUNT(*) FROM campagne 
            WHERE nature = :nature 
            AND est_actif = TRUE
            AND date_debut <= :date_fin 
            AND date_fin >= :date_debut";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':nature' => $nature,
        ':date_debut' => $date_debut,
        ':date_fin' => $date_fin
    ]);

    return $stmt->fetchColumn() > 0;
}

/** Clôture une campagne avant terme (elle n'enverra plus de rappel). Renvoie false si elle est introuvable ou déjà clôturée. */
function fermerCampagne(PDO $pdo, int $id): bool
{
    $avant = ligneJournal($pdo, 'campagne', ['id' => $id]);
    $requete = $pdo->prepare(
        'UPDATE campagne SET est_actif = FALSE, mis_a_jour_le = NOW()
         WHERE id = :id AND est_actif = TRUE'
    );
    $requete->execute(['id' => $id]);
    if ($requete->rowCount() === 0) {
        return false;
    }
    journaliserChangement($pdo, 'campagne', ['id' => $id], $avant);
    return true;
}
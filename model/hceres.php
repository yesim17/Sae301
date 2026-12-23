<?php

require_once __DIR__ . '/export.php';

const DOSSIER_RAPPORTS_HCERES = __DIR__ . '/../stockage/rapports-hceres';

function campagnesNonCloseesSurPeriode(PDO $pdo, string $dateDebut, string $dateFin): array
{
    $requete = $pdo->prepare(
        "SELECT id, nom, date_debut, date_fin, statut
         FROM campagne
         WHERE date_fin >= :debut AND date_debut <= :fin
           AND statut <> 'cloturee'
         ORDER BY date_debut ASC"
    );
    $requete->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    return $requete->fetchAll();
}

function construireAvertissement(array $campagnes): ?string
{
    if (empty($campagnes)) {
        return null;
    }
    $noms = [];
    foreach ($campagnes as $campagne) {
        $noms[] = $campagne['nom'];
    }
    $nombre = count($campagnes);
    $mot = $nombre > 1 ? 'campagnes non clôturées' : 'campagne non clôturée';
    return "Les données peuvent être instables : " . $nombre . " " . $mot . " sur la période (" . implode(', ', $noms) . ").";
}

function creerDemandeRapportHceres(PDO $pdo, int $personnelId, string $dateDebut, string $dateFin, ?string $avertissement): int
{
    $requete = $pdo->prepare(
        'INSERT INTO rapport_hceres (demande_par, date_debut, date_fin, avertissement)
         VALUES (:p, :d, :f, :a) RETURNING id'
    );
    $requete->execute([
        'p' => $personnelId,
        'd' => $dateDebut,
        'f' => $dateFin,
        'a' => $avertissement,
    ]);
    return (int) $requete->fetchColumn();
}

function demandesRapportHceresPourPersonnel(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT id, date_debut, date_fin, statut, avertissement, chemin_fichier, message_erreur, cree_le, traite_le
         FROM rapport_hceres WHERE demande_par = :p ORDER BY cree_le DESC LIMIT 20'
    );
    $requete->execute(['p' => $personnelId]);
    return $requete->fetchAll();
}

function demandeRapportHceresParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT r.*, p.email, p.nom, p.prenom
         FROM rapport_hceres r
         JOIN personnel p ON p.id = r.demande_par
         WHERE r.id = :id'
    );
    $requete->execute(['id' => $id]);
    $ligne = $requete->fetch();
    return $ligne ?: null;
}

function prendreProchaineDemandeHceres(PDO $pdo): ?array
{
    $pdo->beginTransaction();
    $requete = $pdo->prepare(
        "UPDATE rapport_hceres SET statut = 'en_cours'
         WHERE id = (
            SELECT id FROM rapport_hceres WHERE statut = 'en_attente'
            ORDER BY cree_le ASC LIMIT 1 FOR UPDATE SKIP LOCKED
         )
         RETURNING id"
    );
    $requete->execute();
    $id = $requete->fetchColumn();
    $pdo->commit();
    if (!$id) {
        return null;
    }
    return demandeRapportHceresParId($pdo, (int) $id);
}

function marquerDemandePrete(PDO $pdo, int $id, string $cheminFichier): void
{
    $requete = $pdo->prepare(
        "UPDATE rapport_hceres SET statut = 'pret', chemin_fichier = :c, traite_le = CURRENT_TIMESTAMP WHERE id = :id"
    );
    $requete->execute(['c' => $cheminFichier, 'id' => $id]);
}

function marquerDemandeErreur(PDO $pdo, int $id, string $erreur): void
{
    $requete = $pdo->prepare(
        "UPDATE rapport_hceres SET statut = 'erreur', message_erreur = :e, traite_le = CURRENT_TIMESTAMP WHERE id = :id"
    );
    $requete->execute(['e' => $erreur, 'id' => $id]);
}

function volumesConsolidesLaboratoire(PDO $pdo, string $dateDebut, string $dateFin): array
{
    $requeteEffectifs = $pdo->prepare(
        "SELECT COALESCE(statut, 'Non renseigné') AS statut, COUNT(*) AS nombre
         FROM personnel WHERE est_actif = TRUE GROUP BY statut ORDER BY statut"
    );
    $requeteEffectifs->execute();
    $effectifs = $requeteEffectifs->fetchAll();

    $requeteActivites = $pdo->prepare(
        "SELECT COALESCE(t.libelle, 'Non classé') AS type, COUNT(DISTINCT a.id) AS nombre
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.date_activite BETWEEN :debut AND :fin AND a.statut <> 'brouillon'
         GROUP BY t.libelle ORDER BY nombre DESC"
    );
    $requeteActivites->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    $activites = $requeteActivites->fetchAll();

    $requeteTotal = $pdo->prepare(
        "SELECT COUNT(DISTINCT a.id) FROM activite a
         WHERE a.date_activite BETWEEN :debut AND :fin AND a.statut <> 'brouillon'"
    );
    $requeteTotal->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    $totalActivites = (int) $requeteTotal->fetchColumn();

    $requetePublications = $pdo->prepare(
        "SELECT COUNT(DISTINCT a.id) FROM activite a
         JOIN type_activite t ON t.id = a.type_activite_id
         WHERE t.code = 'PUBLICATION' AND a.date_activite BETWEEN :debut AND :fin
           AND a.statut <> 'brouillon'"
    );
    $requetePublications->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    $nombrePublications = (int) $requetePublications->fetchColumn();

    return [
        'effectifs' => $effectifs,
        'activites_par_type' => $activites,
        'total_activites' => $totalActivites,
        'nombre_publications' => $nombrePublications,
    ];
}

function genererDocxHceres(array $demande, array $volumes): string
{
    $titre = 'Rapport HCERES';
    $sousTitre = 'Évaluation du laboratoire du ' . dateFr($demande['date_debut']) . ' au ' . dateFr($demande['date_fin']);

    $corps = wordParagraphe(wordTexte($titre, '<w:b/><w:sz w:val="40"/>'));
    $corps .= wordParagraphe(wordTexte($sousTitre, '<w:i/>'));

    if (!empty($demande['avertissement'])) {
        $corps .= wordParagraphe(wordTexte('Avertissement : ' . $demande['avertissement'], '<w:b/>'));
    }

    $corps .= wordParagraphe(wordTexte('1. Présentation du laboratoire', '<w:b/><w:sz w:val="28"/>'));
    $corps .= wordParagraphe(wordTexte(
        "Ce rapport consolide les données du laboratoire sur la période demandée. " .
        "Il suit la structure attendue par le guide HCERES en vigueur : effectifs, production scientifique, activités."
    ));

    $corps .= wordParagraphe(wordTexte('2. Effectifs par statut', '<w:b/><w:sz w:val="28"/>'));
    if (empty($volumes['effectifs'])) {
        $corps .= wordParagraphe(wordTexte('Aucun effectif à afficher.'));
    } else {
        foreach ($volumes['effectifs'] as $ligne) {
            $corps .= wordParagraphe(wordTexte('- ' . $ligne['statut'] . ' : ' . $ligne['nombre']));
        }
    }

    $corps .= wordParagraphe(wordTexte('3. Production scientifique', '<w:b/><w:sz w:val="28"/>'));
    $corps .= wordParagraphe(wordTexte('Nombre de publications sur la période : ' . $volumes['nombre_publications']));

    $corps .= wordParagraphe(wordTexte('4. Activités par type', '<w:b/><w:sz w:val="28"/>'));
    $corps .= wordParagraphe(wordTexte('Nombre total d\'activités : ' . $volumes['total_activites']));
    if (empty($volumes['activites_par_type'])) {
        $corps .= wordParagraphe(wordTexte('Aucune activité sur la période.'));
    } else {
        foreach ($volumes['activites_par_type'] as $ligne) {
            $corps .= wordParagraphe(wordTexte('- ' . $ligne['type'] . ' : ' . $ligne['nombre']));
        }
    }

    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>' . $corps
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
        . '</w:body></w:document>';

    $relations = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '</Types>';

    return creerZip([
        '[Content_Types].xml' => $contentTypes,
        '_rels/.rels' => $relations,
        'word/document.xml' => $document,
    ]);
}

function cheminFichierHceres(int $id): string
{
    if (!is_dir(DOSSIER_RAPPORTS_HCERES)) {
        mkdir(DOSSIER_RAPPORTS_HCERES, 0755, true);
    }
    return DOSSIER_RAPPORTS_HCERES . '/rapport-hceres-' . $id . '.docx';
}

function envoyerEmailLienRapport(array $demande, string $urlBase): bool
{
    if (empty($demande['email'])) {
        return false;
    }
    $url = rtrim($urlBase, '/') . '/index.php?page=hceres-telecharger&id=' . (int) $demande['id'];
    $sujet = 'Votre rapport HCERES est prêt';
    $message = "Bonjour " . trim($demande['prenom'] . ' ' . $demande['nom']) . ",\n\n"
        . "Votre rapport HCERES couvrant la période du " . dateFr($demande['date_debut'])
        . " au " . dateFr($demande['date_fin']) . " est prêt.\n\n"
        . "Téléchargez-le ici : " . $url . "\n\n"
        . "Suivi des activités du laboratoire.";
    $entetes = "From: no-reply@laboratoire.local\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";
    return @mail($demande['email'], $sujet, $message, $entetes);
}

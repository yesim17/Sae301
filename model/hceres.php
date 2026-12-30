<?php
// model/hceres.php
// rapport HCERES côté base et fichier
// une demande passe par en_attente en_cours pret ou erreur

require_once __DIR__ . '/export.php';

// dossier des fichiers Word générés
const DOSSIER_RAPPORTS_HCERES = __DIR__ . '/../stockage/rapports-hceres';

// campagnes encore ouvertes sur la période
// même règle que le gel
function campagnesNonCloseesSurPeriode(PDO $pdo, string $dateDebut, string $dateFin): array
{
    $requete = $pdo->prepare(
        "SELECT id, titre, date_debut, date_fin
         FROM campagne
         WHERE date_fin >= :debut AND date_debut <= :fin
           AND est_actif = TRUE
           AND date_fin >= CURRENT_DATE
         ORDER BY date_debut ASC"
    );
    $requete->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    return $requete->fetchAll();
}

// avertissement si des campagnes sont encore ouvertes sinon null
function construireAvertissement(array $campagnes): ?string
{
    if (empty($campagnes)) {
        return null;
    }
    $noms = [];
    foreach ($campagnes as $campagne) {
        $noms[] = $campagne['titre'];
    }
    $nombre = count($campagnes);
    $cle = $nombre > 1 ? 'hceres.avertissement_plusieurs' : 'hceres.avertissement_une';
    return t($cle, ['%nombre%' => $nombre, '%noms%' => implode(', ', $noms)]);
}

// enregistre une demande en attente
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

// les 20 dernières demandes d'une personne
function demandesRapportHceresPourPersonnel(PDO $pdo, int $personnelId): array
{
    $requete = $pdo->prepare(
        'SELECT id, date_debut, date_fin, statut, avertissement, chemin_fichier, message_erreur, cree_le, traite_le
         FROM rapport_hceres WHERE demande_par = :p ORDER BY cree_le DESC LIMIT 20'
    );
    $requete->execute(['p' => $personnelId]);
    return $requete->fetchAll();
}

// une demande avec le nom de la personne ou null
function demandeRapportHceresParId(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT r.*, p.nom, p.prenom
         FROM rapport_hceres r
         JOIN personnel p ON p.id = r.demande_par
         WHERE r.id = :id'
    );
    $requete->execute(['id' => $id]);
    $ligne = $requete->fetch();
    return $ligne ?: null;
}

// prend la plus vieille demande en attente
// SKIP LOCKED pour que deux scripts ne prennent pas la même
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

// la demande est prête
function marquerDemandePrete(PDO $pdo, int $id, string $cheminFichier): void
{
    $requete = $pdo->prepare(
        "UPDATE rapport_hceres SET statut = 'pret', chemin_fichier = :c, traite_le = CURRENT_TIMESTAMP WHERE id = :id"
    );
    $requete->execute(['c' => $cheminFichier, 'id' => $id]);
}

// la demande est en erreur avec le message
function marquerDemandeErreur(PDO $pdo, int $id, string $erreur): void
{
    $requete = $pdo->prepare(
        "UPDATE rapport_hceres SET statut = 'erreur', message_erreur = :e, traite_le = CURRENT_TIMESTAMP WHERE id = :id"
    );
    $requete->execute(['e' => $erreur, 'id' => $id]);
}

// chiffres du labo sur la période sans les brouillons
function volumesConsolidesLaboratoire(PDO $pdo, string $dateDebut, string $dateFin): array
{
    // personnels actifs par statut
    $requeteEffectifs = $pdo->prepare(
        "SELECT statut, COUNT(*) AS nombre
         FROM personnel WHERE est_actif = TRUE GROUP BY statut ORDER BY statut"
    );
    $requeteEffectifs->execute();
    $effectifs = [];
    foreach ($requeteEffectifs->fetchAll() as $ligne) {
        if ($ligne['statut'] === null) {
            $ligne['statut'] = t('hceres.document.statut_non_renseigne');
        }
        $effectifs[] = $ligne;
    }

    // activités par type de la plus fréquente à la moins fréquente
    $requeteActivites = $pdo->prepare(
        "SELECT t.libelle AS type, COUNT(DISTINCT a.id) AS nombre
         FROM activite a
         LEFT JOIN type_activite t ON t.id = a.type_activite_id
         WHERE a.date_activite BETWEEN :debut AND :fin AND a.statut <> 'brouillon'
         GROUP BY t.libelle ORDER BY nombre DESC"
    );
    $requeteActivites->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    $activites = [];
    foreach ($requeteActivites->fetchAll() as $ligne) {
        if ($ligne['type'] === null) {
            $ligne['type'] = t('hceres.document.type_non_classe');
        }
        $activites[] = $ligne;
    }

    $requeteTotal = $pdo->prepare(
        "SELECT COUNT(DISTINCT a.id) FROM activite a
         WHERE a.date_activite BETWEEN :debut AND :fin AND a.statut <> 'brouillon'"
    );
    $requeteTotal->execute(['debut' => $dateDebut, 'fin' => $dateFin]);
    $totalActivites = (int) $requeteTotal->fetchColumn();

    // publications donc les types de la catégorie Publications
    $requetePublications = $pdo->prepare(
        "SELECT COUNT(DISTINCT a.id) FROM activite a
         JOIN type_activite t ON t.id = a.type_activite_id
         WHERE t.categorie = 'Publications' AND a.date_activite BETWEEN :debut AND :fin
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

// construit le fichier Word
// un docx c'est un zip avec du XML dedans
function genererDocxHceres(array $demande, array $volumes): string
{
    // titre période et avertissement
    $titre = t('hceres.document.titre');
    $sousTitre = t('hceres.document.sous_titre', [
        '%debut%' => dateFr($demande['date_debut']),
        '%fin%' => dateFr($demande['date_fin']),
    ]);

    $corps = wordParagraphe(wordTexte($titre, '<w:b/><w:sz w:val="40"/>'));
    $corps .= wordParagraphe(wordTexte($sousTitre, '<w:i/>'));

    if (!empty($demande['avertissement'])) {
        $corps .= wordParagraphe(wordTexte(
            t('hceres.document.avertissement', ['%texte%' => $demande['avertissement']]),
            '<w:b/>'
        ));
    }

    // partie 1 présentation du labo
    $corps .= wordParagraphe(wordTexte(t('hceres.document.presentation_titre'), '<w:b/><w:sz w:val="28"/>'));
    $corps .= wordParagraphe(wordTexte(t('hceres.document.presentation_texte')));

    // partie 2 effectifs
    $corps .= wordParagraphe(wordTexte(t('hceres.document.effectifs_titre'), '<w:b/><w:sz w:val="28"/>'));
    if (empty($volumes['effectifs'])) {
        $corps .= wordParagraphe(wordTexte(t('hceres.document.aucun_effectif')));
    } else {
        foreach ($volumes['effectifs'] as $ligne) {
            $corps .= wordParagraphe(wordTexte('- ' . $ligne['statut'] . ' : ' . $ligne['nombre']));
        }
    }

    // partie 3 production scientifique
    $corps .= wordParagraphe(wordTexte(t('hceres.document.production_titre'), '<w:b/><w:sz w:val="28"/>'));
    $corps .= wordParagraphe(wordTexte(
        t('hceres.document.nombre_publications', ['%nombre%' => $volumes['nombre_publications']])
    ));

    // partie 4 activités par type
    $corps .= wordParagraphe(wordTexte(t('hceres.document.activites_titre'), '<w:b/><w:sz w:val="28"/>'));
    $corps .= wordParagraphe(wordTexte(
        t('hceres.document.total_activites', ['%nombre%' => $volumes['total_activites']])
    ));
    if (empty($volumes['activites_par_type'])) {
        $corps .= wordParagraphe(wordTexte(t('hceres.document.aucune_activite')));
    } else {
        foreach ($volumes['activites_par_type'] as $ligne) {
            $corps .= wordParagraphe(wordTexte('- ' . $ligne['type'] . ' : ' . $ligne['nombre']));
        }
    }

    // le document en A4
    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>' . $corps
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
        . '</w:body></w:document>';

    // fichier qui dit à Word où est le document
    $relations = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    // type de chaque fichier du zip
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

// chemin du fichier Word et on crée le dossier si besoin
function cheminFichierHceres(int $id): string
{
    if (!is_dir(DOSSIER_RAPPORTS_HCERES)) {
        mkdir(DOSSIER_RAPPORTS_HCERES, 0755, true);
    }
    return DOSSIER_RAPPORTS_HCERES . '/rapport-hceres-' . $id . '.docx';
}

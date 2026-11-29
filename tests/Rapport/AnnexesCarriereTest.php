<?php
// tests/Rapport/AnnexesCarriereTest.php
// US-18, points 2 à 4 : chaque statut obtient son annexe de carrière (qualification MCF, avancement,
// dispositifs indemnitaires), une annexe d'un autre statut est bloquée, et chaque annexe a son
// propre titre et ses propres rubriques. Les annexes viennent du changelog 08-annexes-rapport.sql.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class AnnexesCarriereTest extends RapportTestCase
{
    /** Base de test + annexes + un personnel par statut concerné (Jean, Nadia et Thomas existent déjà). */
    private function baseAvecAnnexes(): PDO
    {
        $pdo = $this->baseDeTest();
        $this->ajouterAnnexesDeCarriere($pdo);
        $this->ajouterPersonnel($pdo, 4, 'Camille', 'Doctorante');
        $this->ajouterPersonnel($pdo, 5, 'Lucas', 'Technicien');
        $this->ajouterPersonnel($pdo, 6, 'Inès', 'Ingénieure d\'études');
        $this->ajouterPersonnel($pdo, 7, 'Paul', 'Ingénieur de recherche');
        $this->ajouterPersonnel($pdo, 8, 'Anne', 'Professeure des universités');
        return $pdo;
    }

    /** Codes des annexes proposées à un personnel (les gabarits de rapport simple sont ignorés). */
    private function annexesProposees(PDO $pdo, int $personnelId, string $statut): array
    {
        $annexes = array_filter(
            gabaritsDisponibles($pdo, $personnelId, $statut),
            fn (array $gabarit): bool => !empty($gabarit['annexe'])
        );
        return array_values(array_column($annexes, 'annexe', 'code'));
    }

    public function testUnDoctorantObtientLAnnexeDeQualificationMcf(): void
    {
        $pdo = $this->baseAvecAnnexes();

        self::assertSame(['QUALIFICATION_MCF'], $this->annexesProposees($pdo, 4, 'Doctorante'), 'annexe de Camille');
    }

    public function testLesPersonnelsTechniquesObtiennentLAnnexeDAvancement(): void
    {
        $pdo = $this->baseAvecAnnexes();

        self::assertSame(['AVANCEMENT'], $this->annexesProposees($pdo, 5, 'Technicien'), 'technicien');
        self::assertSame(['AVANCEMENT'], $this->annexesProposees($pdo, 6, 'Ingénieure d\'études'), 'ingénieure d\'études');
        self::assertSame(['AVANCEMENT'], $this->annexesProposees($pdo, 7, 'Ingénieur de recherche'), 'ingénieur de recherche');
    }

    public function testLesEnseignantsChercheursObtiennentLAnnexeIndemnitaire(): void
    {
        $pdo = $this->baseAvecAnnexes();

        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 1, 'Maître de conférences'), 'maître de conférences');
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 2, 'Maîtresse de conférences'), 'maîtresse de conférences');
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 3, 'Enseignant-chercheur'), 'enseignant-chercheur');
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 8, 'Professeure des universités'), 'professeure des universités');
    }

    public function testLesGabaritsDeRapportSimpleRestentProposesAvecLAnnexe(): void
    {
        $codes = array_column(gabaritsDisponibles($this->baseAvecAnnexes(), 1, 'Maître de conférences'), 'code');

        // L'ordre suit le libellé ; le formulaire sépare de toute façon rapports et annexes.
        self::assertEqualsCanonicalizing(['ENS_COURS_MCF', 'ENS_COURS_MCF_F', 'ANNEXE_INDEM_MCF'], $codes, 'gabarits de Jean');
    }

    public function testBloqueLAnnexeDUnAutreStatutAvecUnMessageDAlerte(): void
    {
        // Lucas, technicien, demande l'annexe indemnitaire des maîtres de conférences.
        $resultat = verifierCompatibiliteGabarit(
            $this->baseAvecAnnexes(),
            'ANNEXE_INDEM_MCF',
            5,
            'Technicien',
            '2026-01-01',
            '2026-06-30'
        );

        self::assertFalse($resultat['autorise'], 'annexe d\'un autre statut acceptée');
        self::assertNull($resultat['gabarit'], 'gabarit renvoyé malgré le blocage');
        self::assertStringContainsString('Signal d\'alerte', $resultat['message'], 'message d\'alerte');
        self::assertStringContainsString('Maître de conférences', $resultat['message'], 'statut requis cité');
    }

    public function testLeControleurNeProduitAucunFichierPourLAnnexeDUnAutreStatut(): void
    {
        // Jean, maître de conférences, demande l'annexe de qualification réservée aux doctorants.
        $valeurs = ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'gabarit' => 'ANNEXE_QUALIF_MCF', 'format' => 'pdf'];
        $resultat = preparerRapport($this->baseAvecAnnexes(), $this->utilisateurDeTest(), $valeurs);

        self::assertNotNull($resultat['alerte'], 'aucune alerte');
        self::assertStringContainsString('Signal d\'alerte', $resultat['alerte'], 'message d\'alerte');
        self::assertNull($resultat['export'], 'un fichier a été produit malgré le blocage');
    }

    public function testAutoriseLAnnexeDeQualificationSurUnePeriodeOuJEtaisDoctorant(): void
    {
        // Jean était doctorant jusqu'au 31/12/2025 : l'annexe est justifiée pour l'année 2025 seulement.
        $pdo = $this->baseAvecAnnexes();
        $pdo->exec("UPDATE personnel_statut_historique SET date_debut = '2026-01-01' WHERE personnel_id = 1");
        $pdo->exec("INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut, date_fin) VALUES (1, 'Doctorant', '2022-10-01', '2025-12-31')");

        $en2025 = verifierCompatibiliteGabarit($pdo, 'ANNEXE_QUALIF_MCF', 1, 'Maître de conférences', '2025-01-01', '2025-12-31');
        $en2026 = verifierCompatibiliteGabarit($pdo, 'ANNEXE_QUALIF_MCF', 1, 'Maître de conférences', '2026-01-01', '2026-06-30');

        self::assertTrue($en2025['autorise'], 'annexe refusée sur une période de doctorat');
        self::assertTrue($en2025['retroactif'], 'annexe non marquée rétroactive');
        self::assertFalse($en2026['autorise'], 'annexe acceptée hors de la période de doctorat');
    }

    public function testLAnnexeDAvancementAUnTitreEtDesRubriquesPropres(): void
    {
        $pdo = $this->baseAvecAnnexes();
        $html = html_entity_decode(htmlRapport([], [
            'personnel' => ['prenom' => 'Lucas', 'nom' => 'Moreau', 'statut' => 'Technicien'],
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-06-30',
            'gabarit' => gabaritParCode($pdo, 'ANNEXE_AVANC_TECH'),
        ]), ENT_QUOTES, 'UTF-8');

        self::assertStringContainsString('<div class="titre">Dossier d\'avancement</div>', $html, 'titre de l\'annexe');
        foreach (array_keys(ANNEXES_CARRIERE['AVANCEMENT']['rubriques']) as $rubrique) {
            self::assertStringContainsString('— ' . $rubrique, $html, "rubrique « $rubrique » absente");
        }
        self::assertStringNotContainsString('Rapport d\'activités 2026', $html, 'titre du rapport simple utilisé');
    }

    public function testChaqueAnnexeAUnTitreDifferent(): void
    {
        $titres = array_column(ANNEXES_CARRIERE, 'titre');

        self::assertSame(['QUALIFICATION_MCF', 'AVANCEMENT', 'INDEMNITAIRE'], array_keys(ANNEXES_CARRIERE), 'annexes prévues');
        self::assertSame($titres, array_unique($titres), 'deux annexes ont le même titre');
    }

    public function testRangeLesActivitesDansLesRubriquesDeLAnnexeIndemnitaire(): void
    {
        // Jean : 1 et 6 sont de l'enseignement (ENS), 2 de la recherche (RECH).
        $activites = getActivitesConfirmees($this->baseAvecAnnexes(), 1, '2026-01-01', '2026-06-30');
        $rubriques = rubriquesAnnexe(ANNEXES_CARRIERE['INDEMNITAIRE'], $activites);

        self::assertSame([1, 6], array_map('intval', array_column($rubriques['Enseignement'], 'id')), 'enseignement');
        self::assertSame([2], array_map('intval', array_column($rubriques['Recherche'], 'id')), 'recherche');
        self::assertSame([], $rubriques['Encadrement'], 'une rubrique vide reste présente');
        self::assertArrayNotHasKey(RUBRIQUE_AUTRES, $rubriques, '« Autres activités » ne sert pas ici');
    }

    public function testUneActiviteDUnTypeNonPrevuVaDansAutresActivites(): void
    {
        $rubriques = rubriquesAnnexe(ANNEXES_CARRIERE['AVANCEMENT'], [['id' => 99, 'type_code' => 'CONF_INVITE']]);

        self::assertSame([99], array_column($rubriques[RUBRIQUE_AUTRES] ?? [], 'id'), 'activité non rangée');
    }

    public function testLAnnexeEstTelechargeeEnPdfEtEnCsvAvecSonPropreNom(): void
    {
        $pdo = $this->baseAvecAnnexes();
        $lucas = ['id' => 5, 'nom' => 'Test', 'nom_usage' => null, 'prenom' => 'Lucas', 'statut' => 'Technicien'];
        $valeurs = ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'gabarit' => 'ANNEXE_AVANC_TECH', 'format' => 'pdf'];

        $pdf = preparerRapport($pdo, $lucas, $valeurs)['export'];
        $csv = preparerRapport($pdo, $lucas, ['format' => 'csv'] + $valeurs)['export'];

        self::assertSame('annexe_avancement_2026-01-01_2026-06-30.pdf', $pdf['nom_fichier'] ?? null, 'nom du PDF');
        self::assertSame('%PDF-', substr($pdf['contenu'], 0, 5), 'signature PDF');
        self::assertSame('annexe_avancement_2026-01-01_2026-06-30.csv', $csv['nom_fichier'] ?? null, 'nom du CSV');
    }
}

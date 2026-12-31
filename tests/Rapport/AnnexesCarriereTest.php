<?php
// tests/Rapport/AnnexesCarriereTest.php
// chaque statut a son annexe de carrière
// qualification MCF pour les doctorants puis avancement pour les techniques puis indemnitaire pour les enseignants chercheurs

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class AnnexesCarriereTest extends RapportTestCase
{
    // base avec les annexes et une personne par statut
    private function baseAvecAnnexes(): PDO
    {
        // on part de la base de test et on ajoute les annexes du vrai changelog
        $pdo = $this->baseDeTest();
        $this->ajouterAnnexesDeCarriere($pdo);
        // puis une personne pour chaque statut qui nous intéresse
        $this->ajouterPersonnel($pdo, 4, 'Camille', 'Doctorante');
        $this->ajouterPersonnel($pdo, 5, 'Lucas', 'Technicien');
        $this->ajouterPersonnel($pdo, 6, 'Inès', 'Ingénieure d\'études');
        $this->ajouterPersonnel($pdo, 7, 'Paul', 'Ingénieur de recherche');
        $this->ajouterPersonnel($pdo, 8, 'Anne', 'Professeure des universités');
        return $pdo;
    }

    // renvoie les codes des annexes proposées à une personne
    private function annexesProposees(PDO $pdo, int $personnelId, string $statut): array
    {
        // on garde seulement les gabarits qui ont une annexe
        $annexes = array_filter(
            gabaritsDisponibles($pdo, $personnelId, $statut),
            fn (array $gabarit): bool => !empty($gabarit['annexe'])
        );
        return array_values(array_column($annexes, 'annexe', 'code'));
    }

    // un doctorant a l'annexe de qualification MCF
    // Camille est doctorante
    public function testUnDoctorantObtientLAnnexeDeQualificationMcf(): void
    {
        // base avec les annexes
        $pdo = $this->baseAvecAnnexes();

        // elle a seulement l'annexe de qualification
        self::assertSame(['QUALIFICATION_MCF'], $this->annexesProposees($pdo, 4, 'Doctorante'), 'annexe de Camille');
    }

    // les techniques ont l'annexe d'avancement
    // technicien ingénieure d'études et ingénieur de recherche
    public function testLesPersonnelsTechniquesObtiennentLAnnexeDAvancement(): void
    {
        // base avec les annexes
        $pdo = $this->baseAvecAnnexes();

        // les trois ont l'annexe d'avancement
        self::assertSame(['AVANCEMENT'], $this->annexesProposees($pdo, 5, 'Technicien'), 'technicien');
        self::assertSame(['AVANCEMENT'], $this->annexesProposees($pdo, 6, 'Ingénieure d\'études'), 'ingénieure d\'études');
        self::assertSame(['AVANCEMENT'], $this->annexesProposees($pdo, 7, 'Ingénieur de recherche'), 'ingénieur de recherche');
    }

    // les enseignants chercheurs ont l'annexe indemnitaire
    // au masculin comme au féminin
    public function testLesEnseignantsChercheursObtiennentLAnnexeIndemnitaire(): void
    {
        // base avec les annexes
        $pdo = $this->baseAvecAnnexes();

        // Jean Nadia Thomas et Anne ont l'annexe indemnitaire
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 1, 'Maître de conférences'), 'maître de conférences');
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 2, 'Maîtresse de conférences'), 'maîtresse de conférences');
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 3, 'Enseignant-chercheur'), 'enseignant-chercheur');
        self::assertSame(['INDEMNITAIRE'], $this->annexesProposees($pdo, 8, 'Professeure des universités'), 'professeure des universités');
    }

    // les rapports simples restent proposés avec l'annexe
    // l'annexe s'ajoute aux gabarits habituels de Jean
    public function testLesGabaritsDeRapportSimpleRestentProposesAvecLAnnexe(): void
    {
        // on lit tous les gabarits de Jean
        $codes = array_column(gabaritsDisponibles($this->baseAvecAnnexes(), 1, 'Maître de conférences'), 'code');

        // ses deux rapports simples et son annexe
        self::assertEqualsCanonicalizing(['ENS_COURS_MCF', 'ENS_COURS_MCF_F', 'ANNEXE_INDEM_MCF'], $codes, 'gabarits de Jean');
    }

    // l'annexe d'un autre statut est bloquée avec un message
    // on vérifie le message d'alerte
    public function testBloqueLAnnexeDUnAutreStatutAvecUnMessageDAlerte(): void
    {
        // Lucas technicien demande l'annexe des MCF
        $resultat = verifierCompatibiliteGabarit(
            $this->baseAvecAnnexes(),
            'ANNEXE_INDEM_MCF',
            5,
            'Technicien',
            '2026-01-01',
            '2026-06-30'
        );

        // c'est refusé sans gabarit
        self::assertFalse($resultat['autorise'], 'annexe d\'un autre statut acceptée');
        self::assertNull($resultat['gabarit'], 'gabarit renvoyé malgré le blocage');
        // le message parle d'alerte et cite le statut demandé
        self::assertStringContainsString('Signal d\'alerte', $resultat['message'], 'message d\'alerte');
        self::assertStringContainsString('Maître de conférences', $resultat['message'], 'statut requis cité');
    }

    // le contrôleur ne fait aucun fichier pour l'annexe d'un autre statut
    // on passe par preparerRapport comme le contrôleur
    public function testLeControleurNeProduitAucunFichierPourLAnnexeDUnAutreStatut(): void
    {
        // Jean MCF demande l'annexe des doctorants
        $valeurs = ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'gabarit' => 'ANNEXE_QUALIF_MCF', 'format' => 'pdf'];
        // on prépare le rapport
        $resultat = preparerRapport($this->baseAvecAnnexes(), $this->utilisateurDeTest(), $valeurs);

        // une alerte et pas de fichier
        self::assertNotNull($resultat['alerte'], 'aucune alerte');
        self::assertStringContainsString('Signal d\'alerte', $resultat['alerte'], 'message d\'alerte');
        self::assertNull($resultat['export'], 'un fichier a été produit malgré le blocage');
    }

    // l'annexe de qualification passe sur une période où j'étais doctorant
    // avec le même historique la période change tout
    public function testAutoriseLAnnexeDeQualificationSurUnePeriodeOuJEtaisDoctorant(): void
    {
        // Jean était doctorant jusqu'à fin 2025
        $pdo = $this->baseAvecAnnexes();
        // son statut actuel commence en 2026 et on ajoute sa période de doctorant
        $pdo->exec("UPDATE personnel_statut_historique SET date_debut = '2026-01-01' WHERE personnel_id = 1");
        $pdo->exec("INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut, date_fin) VALUES (1, 'Doctorant', '2022-10-01', '2025-12-31')");

        // on vérifie la même annexe sur 2025 puis sur 2026
        $en2025 = verifierCompatibiliteGabarit($pdo, 'ANNEXE_QUALIF_MCF', 1, 'Maître de conférences', '2025-01-01', '2025-12-31');
        $en2026 = verifierCompatibiliteGabarit($pdo, 'ANNEXE_QUALIF_MCF', 1, 'Maître de conférences', '2026-01-01', '2026-06-30');

        // en 2025 c'est permis et rétroactif
        self::assertTrue($en2025['autorise'], 'annexe refusée sur une période de doctorat');
        self::assertTrue($en2025['retroactif'], 'annexe non marquée rétroactive');
        // en 2026 c'est refusé
        self::assertFalse($en2026['autorise'], 'annexe acceptée hors de la période de doctorat');
    }

    // l'annexe d'avancement a son titre et ses rubriques
    // on regarde le HTML de l'annexe d'avancement
    public function testLAnnexeDAvancementAUnTitreEtDesRubriquesPropres(): void
    {
        // base avec les annexes
        $pdo = $this->baseAvecAnnexes();
        // on fabrique le HTML sans activité pour Lucas
        $html = html_entity_decode(htmlRapport([], [
            'personnel' => ['prenom' => 'Lucas', 'nom' => 'Moreau', 'statut' => 'Technicien'],
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-06-30',
            'gabarit' => gabaritParCode($pdo, 'ANNEXE_AVANC_TECH'),
        ]), ENT_QUOTES, 'UTF-8');

        // le titre est celui de l'annexe
        self::assertStringContainsString('<div class="titre">Dossier d\'avancement</div>', $html, 'titre de l\'annexe');
        // chaque rubrique prévue est affichée
        foreach (array_keys(ANNEXES_CARRIERE['AVANCEMENT']['rubriques']) as $rubrique) {
            self::assertStringContainsString('- ' . $rubrique, $html, "rubrique « $rubrique » absente");
        }
        // et pas le titre du rapport simple
        self::assertStringNotContainsString('Rapport d\'activités 2026', $html, 'titre du rapport simple utilisé');
    }

    // chaque annexe a un titre différent
    // on regarde la constante ANNEXES_CARRIERE
    public function testChaqueAnnexeAUnTitreDifferent(): void
    {
        // on récupère les titres
        $titres = array_column(ANNEXES_CARRIERE, 'titre');

        // il y a bien les trois annexes
        self::assertSame(['QUALIFICATION_MCF', 'AVANCEMENT', 'INDEMNITAIRE'], array_keys(ANNEXES_CARRIERE), 'annexes prévues');
        // et aucun titre en double
        self::assertSame($titres, array_unique($titres), 'deux annexes ont le même titre');
    }

    // les activités sont rangées dans les rubriques de l'annexe indemnitaire
    // on range les activités de Jean du premier semestre
    public function testRangeLesActivitesDansLesRubriquesDeLAnnexeIndemnitaire(): void
    {
        // 1 et 6 sont de l'enseignement et 2 de la recherche
        $activites = getActivitesConfirmees($this->baseAvecAnnexes(), 1, '2026-01-01', '2026-06-30');
        // on les range dans les rubriques de l'annexe indemnitaire
        $rubriques = rubriquesAnnexe(ANNEXES_CARRIERE['INDEMNITAIRE'], $activites);

        // les cours dans Enseignement et l'article dans Recherche
        self::assertSame([1, 6], array_map('intval', array_column($rubriques['Enseignement'], 'id')), 'enseignement');
        self::assertSame([2], array_map('intval', array_column($rubriques['Recherche'], 'id')), 'recherche');
        // une rubrique vide est quand même là
        self::assertSame([], $rubriques['Encadrement'], 'une rubrique vide reste présente');
        // et autres activités n'existe pas car tout est rangé
        self::assertArrayNotHasKey(RUBRIQUE_AUTRES, $rubriques, '« Autres activités » ne sert pas ici');
    }

    // un type pas prévu va dans autres activités
    // par exemple une conférence invitée dans l'annexe d'avancement
    public function testUneActiviteDUnTypeNonPrevuVaDansAutresActivites(): void
    {
        // on range une seule activité avec un type que l'annexe ne connaît pas
        $rubriques = rubriquesAnnexe(ANNEXES_CARRIERE['AVANCEMENT'], [['id' => 99, 'type_code' => 'CONF_INVITE']]);

        // elle va dans autres activités
        self::assertSame([99], array_column($rubriques[RUBRIQUE_AUTRES] ?? [], 'id'), 'activité non rangée');
    }

    // l'annexe se télécharge en PDF et en CSV avec son nom
    // Lucas télécharge son annexe
    public function testLAnnexeEstTelechargeeEnPdfEtEnCsvAvecSonPropreNom(): void
    {
        // base avec les annexes et Lucas technicien
        $pdo = $this->baseAvecAnnexes();
        $lucas = ['id' => 5, 'nom' => 'Test', 'nom_usage' => null, 'prenom' => 'Lucas', 'statut' => 'Technicien'];
        $valeurs = ['date_debut' => '2026-01-01', 'date_fin' => '2026-06-30', 'gabarit' => 'ANNEXE_AVANC_TECH', 'format' => 'pdf'];

        // on prépare le PDF puis le CSV
        $pdf = preparerRapport($pdo, $lucas, $valeurs)['export'];
        $csv = preparerRapport($pdo, $lucas, ['format' => 'csv'] + $valeurs)['export'];

        // le PDF porte le nom de l'annexe et commence par %PDF-
        self::assertSame('annexe_avancement_2026-01-01_2026-06-30.pdf', $pdf['nom_fichier'] ?? null, 'nom du PDF');
        self::assertSame('%PDF-', substr($pdf['contenu'], 0, 5), 'signature PDF');
        // le CSV aussi porte le nom de l'annexe
        self::assertSame('annexe_avancement_2026-01-01_2026-06-30.csv', $csv['nom_fichier'] ?? null, 'nom du CSV');
    }
}

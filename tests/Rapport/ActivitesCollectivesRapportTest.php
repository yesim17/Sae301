<?php
// tests/Rapport/ActivitesCollectivesRapportTest.php
// US-18, point 1 : le rapport reprend les activités collectives d'un collègue où ma participation
// est confirmée. Une participation en attente ou refusée n'y figure pas, et il n'y a jamais de doublon.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class ActivitesCollectivesRapportTest extends RapportTestCase
{
    /**
     * Base de test + activités collectives. Jean (1) est le personnel du rapport.
     * 10 : déclarée par Nadia, Jean confirmé (Contributeur)       -> dans le rapport
     * 11 : déclarée par Nadia, Jean en attente, Thomas confirmé    -> absente
     * 12 : déclarée par Nadia, Jean a refusé                       -> absente
     * 13 : brouillon de Nadia, Jean confirmé                        -> absente (brouillon)
     * 14 : déclarée par Nadia, Jean confirmé, hors période          -> absente
     * 15 : déclarée par Jean, où il figure aussi comme participant  -> une seule fois
     */
    private function baseAvecActivitesCollectives(): PDO
    {
        $pdo = $this->baseDeTest();
        $pdo->exec(
            "INSERT INTO activite (id, personnel_id, titre, date_activite, est_collective, statut, type_activite_id) VALUES
                (10, 2, 'Projet ANR partagé', '2026-03-10', 1, 'soumise', 2),
                (11, 2, 'Colloque en attente', '2026-03-12', 1, 'soumise', 2),
                (12, 2, 'Plateforme refusée', '2026-03-14', 1, 'soumise', 2),
                (13, 2, 'Brouillon collectif', '2026-03-16', 1, 'brouillon', 2),
                (14, 2, 'Projet hors période', '2025-11-02', 1, 'soumise', 2),
                (15, 1, 'Séminaire de Jean', '2026-04-01', 1, 'soumise', 2);
            INSERT INTO activite_participant (activite_id, personnel_id, role, statut) VALUES
                (10, 1, 'Contributeur', 'CONFIRME'),
                (11, 1, 'Co-organisateur', 'EN_ATTENTE'),
                (11, 3, 'Responsable', 'CONFIRME'),
                (12, 1, 'Appui technique', 'REFUSE'),
                (13, 1, 'Contributeur', 'CONFIRME'),
                (14, 1, 'Contributeur', 'CONFIRME'),
                (15, 1, 'Responsable', 'CONFIRME'),
                (15, 2, 'Contributeur', 'CONFIRME');"
        );
        return $pdo;
    }

    private function activitesDeJean(): array
    {
        return getActivitesConfirmees($this->baseAvecActivitesCollectives(), 1, '2026-01-01', '2026-06-30');
    }

    /** Ligne de l'activité demandée, ou null si elle n'est pas dans le rapport. */
    private function ligne(array $activites, int $id): ?array
    {
        foreach ($activites as $activite) {
            if ((int) $activite['id'] === $id) {
                return $activite;
            }
        }
        return null;
    }

    public function testInclutLActiviteCollectiveDUnCollegueOuMaParticipationEstConfirmee(): void
    {
        $ligne = $this->ligne($this->activitesDeJean(), 10);

        self::assertNotNull($ligne, 'activité collective confirmée absente du rapport');
        self::assertFalse($ligne['est_declarant'], 'Jean ne doit pas apparaître comme déclarant');
        self::assertSame('Contributeur', $ligne['role_participation'], 'rôle confirmé');
    }

    public function testExclutUneParticipationEnAttenteMemeSiUnAutreAConfirme(): void
    {
        self::assertNull($this->ligne($this->activitesDeJean(), 11), 'participation en attente dans le rapport');
    }

    public function testExclutUneParticipationRefusee(): void
    {
        self::assertNull($this->ligne($this->activitesDeJean(), 12), 'participation refusée dans le rapport');
    }

    public function testExclutLeBrouillonDUnCollegueMemeAvecUneParticipationConfirmee(): void
    {
        self::assertNull($this->ligne($this->activitesDeJean(), 13), 'brouillon collectif dans le rapport');
    }

    public function testAppliqueLaPeriodeAuxParticipations(): void
    {
        self::assertNull($this->ligne($this->activitesDeJean(), 14), 'participation hors période dans le rapport');
    }

    public function testPasDeDoublonQuandJeSuisDeclarantEtParticipant(): void
    {
        $activites = $this->activitesDeJean();
        $occurrences = array_count_values(array_map('intval', array_column($activites, 'id')));

        self::assertSame(1, $occurrences[15] ?? 0, 'activité 15 en double');
        self::assertTrue($this->ligne($activites, 15)['est_declarant'], 'Jean a déclaré l\'activité 15');
    }

    public function testLeRapportContientExactementLesBonnesActivitesDansLOrdreChronologique(): void
    {
        self::assertSame([1, 2, 10, 15, 6], array_map('intval', array_column($this->activitesDeJean(), 'id')));
    }

    public function testLaParticipationDeJeanNApparaitPasDansLeRapportDeNadia(): void
    {
        // Nadia a déclaré 10 à 14 ; elle participe à 15 (déclarée par Jean), confirmée.
        $ids = array_map('intval', array_column(
            getActivitesConfirmees($this->baseAvecActivitesCollectives(), 2, '2026-01-01', '2026-06-30'),
            'id'
        ));

        self::assertSame([4, 10, 11, 12, 15], $ids, 'rapport de Nadia');
    }

    public function testLeCsvIndiqueMaPlaceDansChaqueActivite(): void
    {
        $csv = contenuCsv($this->activitesDeJean());

        self::assertStringContainsString('Projet ANR partagé', $csv, 'activité collective absente du CSV');
        self::assertStringContainsString('Co-participant (Contributeur)', $csv, 'rôle du co-participant');
        self::assertStringContainsString('Déclarant', $csv, 'activités déclarées par Jean');
        self::assertStringNotContainsString('Colloque en attente', $csv, 'participation en attente dans le CSV');
    }

    public function testLePdfIndiqueLeRoleDuCoParticipant(): void
    {
        $html = html_entity_decode(htmlRapport($this->activitesDeJean(), $this->contexteDeTest()), ENT_QUOTES, 'UTF-8');

        self::assertStringContainsString('Projet ANR partagé', $html, 'activité collective absente du PDF');
        self::assertStringContainsString('collective, co-participant : Contributeur', $html, 'rôle affiché');
        self::assertStringNotContainsString('Plateforme refusée', $html, 'participation refusée dans le PDF');
    }
}

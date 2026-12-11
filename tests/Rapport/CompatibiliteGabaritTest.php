<?php
// tests/Rapport/CompatibiliteGabaritTest.php
// Tâche 3 de la US : contrôle serveur de la compatibilité du gabarit et historique du statut.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class CompatibiliteGabaritTest extends RapportTestCase
{
    public function testAutoriseLeGabaritDuStatutActuel(): void
    {
        $resultat = verifierCompatibiliteGabarit($this->baseDeTest(), 'ENS_COURS_MCF', 1, 'Maître de conférences');

        self::assertTrue($resultat['autorise'], 'autorisation');
        self::assertFalse($resultat['retroactif'], 'rétroactivité');
    }

    public function testAccepteLeGabaritDUneVarianteDeGenreDuMemeStatut(): void
    {
        $resultat = verifierCompatibiliteGabarit($this->baseDeTest(), 'ENS_COURS_MCF', 2, 'Maîtresse de conférences');

        self::assertTrue($resultat['autorise'], 'autorisation');
        self::assertSame('Cours magistraux et TD', $resultat['gabarit']['libelle'] ?? null, 'gabarit retenu');
    }

    public function testBloqueUnGabaritDUnAutreStatutEtFournitUnMessage(): void
    {
        $resultat = verifierCompatibiliteGabarit(
            $this->baseDeTest(),
            'RECH_DOCTORAT',
            1,
            'Maître de conférences',
            '2026-01-01',
            '2026-06-30'
        );

        self::assertFalse($resultat['autorise'], 'autorisation');
        self::assertNotSame('', $resultat['message'], "message d'alerte absent");
        self::assertNull($resultat['gabarit'], 'gabarit renvoyé malgré le blocage');
    }

    public function testBloqueUnCodeDeGabaritInconnu(): void
    {
        $resultat = verifierCompatibiliteGabarit($this->baseDeTest(), 'GABARIT_INEXISTANT', 1, 'Maître de conférences');

        self::assertFalse($resultat['autorise'], 'autorisation');
        self::assertNull($resultat['gabarit'], 'gabarit');
    }

    public function testAutoriseUnGabaritRetroactifJustifieParLaPeriode(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec("UPDATE personnel_statut_historique SET date_fin = '2025-12-31' WHERE personnel_id = 1");
        $pdo->exec("INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut, date_fin) VALUES (1, 'Doctorant', '2024-09-01', '2025-12-31')");

        $resultat = verifierCompatibiliteGabarit($pdo, 'RECH_DOCTORAT', 1, 'Maître de conférences', '2025-01-01', '2025-12-31');

        self::assertTrue($resultat['autorise'], 'autorisation');
        self::assertTrue($resultat['retroactif'], 'rétroactivité');
    }

    public function testBloqueUnGabaritRetroactifHorsDeLaPeriodeDuStatut(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec("UPDATE personnel_statut_historique SET date_fin = '2025-12-31' WHERE personnel_id = 1");
        $pdo->exec("INSERT INTO personnel_statut_historique (personnel_id, statut, date_debut, date_fin) VALUES (1, 'Doctorant', '2024-09-01', '2025-12-31')");

        $resultat = verifierCompatibiliteGabarit($pdo, 'RECH_DOCTORAT', 1, 'Maître de conférences', '2026-01-01', '2026-06-30');

        self::assertFalse($resultat['autorise'], 'autorisation');
    }

    public function testHistoriseLeChangementDeStatutDuProfil(): void
    {
        $pdo = $this->baseDeTest();
        modifierPersonnel($pdo, 1, [
            'nom' => 'Dupont',
            'nom_usage' => '',
            'prenom' => 'Jean',
            'statut' => 'Professeur des universités',
            'identifiant_scientifique' => 'JDUPONT2026',
            'structure_id' => 0,
        ], null);

        $lignes = $pdo->query('SELECT statut, date_debut, date_fin FROM personnel_statut_historique WHERE personnel_id = 1 ORDER BY id')->fetchAll();

        self::assertCount(2, $lignes, 'nombre de périodes');
        self::assertSame('Maître de conférences', $lignes[0]['statut'], 'ancien statut');
        self::assertNotNull($lignes[0]['date_fin'], 'ancienne période non clôturée');
        self::assertSame('Professeur des universités', $lignes[1]['statut'], 'nouveau statut');
        self::assertNull($lignes[1]['date_fin'], 'nouvelle période ouverte');
    }

    public function testNOuvrePasDePeriodeQuandLeStatutNeChangePas(): void
    {
        $pdo = $this->baseDeTest();
        modifierPersonnel($pdo, 1, [
            'nom' => 'Dupont',
            'nom_usage' => '',
            'prenom' => 'Jean',
            'statut' => 'Maître de conférences',
            'identifiant_scientifique' => 'JDUPONT2026',
            'structure_id' => 0,
        ], null);

        $nombre = (int) $pdo->query('SELECT COUNT(*) FROM personnel_statut_historique WHERE personnel_id = 1')->fetchColumn();

        self::assertSame(1, $nombre, "périodes d'historique");
    }
}

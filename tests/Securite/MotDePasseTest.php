<?php
// tests/Securite/MotDePasseTest.php
// US-01 : aucun mot de passe en clair (password_hash / password_verify) pour la connexion locale.

declare(strict_types=1);

require_once __DIR__ . '/SecuriteTestCase.php';

final class MotDePasseTest extends SecuriteTestCase
{
    public function testAccepteLeBonMotDePasse(): void
    {
        $resultat = authentifierLocalement($this->baseDeTest(), 'ysehil2026', '1234');

        self::assertSame(['id' => 1, 'erreur' => null], $resultat);
    }

    public function testRefuseUnMauvaisMotDePasse(): void
    {
        $resultat = authentifierLocalement($this->baseDeTest(), 'YSEHIL2026', '12345');

        self::assertNull($resultat['id']);
        self::assertSame('Identifiant ou mot de passe incorrect.', $resultat['erreur']);
    }

    public function testDonneLeMemeMessagePourUnIdentifiantInconnu(): void
    {
        $resultat = authentifierLocalement($this->baseDeTest(), 'PERSONNE', '1234');

        self::assertSame('Identifiant ou mot de passe incorrect.', $resultat['erreur']);
    }

    public function testRefuseUnMotDePasseStockeEnClair(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec("UPDATE personnel SET password_hash = '1234' WHERE id = 1");

        self::assertNull(authentifierLocalement($pdo, 'YSEHIL2026', '1234')['id'], 'comparaison en clair');
    }

    public function testRefuseUnProfilSansMotDePasse(): void
    {
        self::assertNull(authentifierLocalement($this->baseDeTest(), 'JDUPONT2026', '')['id']);
    }

    public function testNeSignaleLeCompteDesactiveQuApresUnMotDePasseCorrect(): void
    {
        $pdo = $this->baseDeTest();

        self::assertSame('Ce compte a été désactivé.', authentifierLocalement($pdo, 'LMOREAU2026', '1234')['erreur']);
        self::assertSame(
            'Identifiant ou mot de passe incorrect.',
            authentifierLocalement($pdo, 'LMOREAU2026', 'faux')['erreur'],
            "l'état du compte est révélé sans mot de passe"
        );
    }

    public function testRefuseUnCaractereNulQuiTronqueraitLeMotDePasse(): void
    {
        self::assertNull(authentifierLocalement($this->baseDeTest(), 'YSEHIL2026', "1234\0abc")['id']);
    }

    public function testRemplaceUnHachageDeLaMigrationSqlParLAlgorithmeActuel(): void
    {
        $pdo = $this->baseDeTest();
        // Format $2a$ : celui des mots de passe hachés par l'ancienne version de la migration 04,
        // encore présents dans les bases créées avant sa simplification.
        $ancien = crypt('1234', '$2a$04$' . str_repeat('a', 22));
        $requete = $pdo->prepare('UPDATE personnel SET password_hash = :hash WHERE id = 1');
        $requete->execute(['hash' => $ancien]);

        self::assertSame(1, authentifierLocalement($pdo, 'YSEHIL2026', '1234')['id']);

        $nouveau = (string) $pdo->query('SELECT password_hash FROM personnel WHERE id = 1')->fetchColumn();
        self::assertStringStartsWith('$2y$', $nouveau);
        self::assertTrue(password_verify('1234', $nouveau));
    }
}

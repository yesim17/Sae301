<?php
// tests/Securite/MotDePasseTest.php
// aucun mot de passe en clair pour la connexion
// les mots de passe sont hachés avec password_hash et vérifiés avec password_verify

declare(strict_types=1);

require_once __DIR__ . '/SecuriteTestCase.php';

final class MotDePasseTest extends SecuriteTestCase
{
    // le bon mot de passe passe
    // Yesim a le mot de passe 1234 et son identifiant marche aussi en minuscules
    public function testAccepteLeBonMotDePasse(): void
    {
        // on se connecte avec le bon mot de passe
        $resultat = authentifierLocalement($this->baseDeTest(), 'ysehil2026', '1234');

        // on reçoit son id et pas d'erreur
        self::assertSame(['id' => 1, 'erreur' => null], $resultat);
    }

    // un mauvais mot de passe est refusé
    // un caractère de plus suffit pour refuser
    public function testRefuseUnMauvaisMotDePasse(): void
    {
        // on se connecte avec 12345
        $resultat = authentifierLocalement($this->baseDeTest(), 'YSEHIL2026', '12345');

        // pas d'id et un message vague
        self::assertNull($resultat['id']);
        self::assertSame('Identifiant ou mot de passe incorrect.', $resultat['erreur']);
    }

    // même message pour un identifiant inconnu
    // comme ça on ne peut pas deviner quels identifiants existent
    public function testDonneLeMemeMessagePourUnIdentifiantInconnu(): void
    {
        // on se connecte avec un identifiant qui n'existe pas
        $resultat = authentifierLocalement($this->baseDeTest(), 'PERSONNE', '1234');

        // le message est le même que pour un mauvais mot de passe
        self::assertSame('Identifiant ou mot de passe incorrect.', $resultat['erreur']);
    }

    // un mot de passe gardé en clair est refusé
    // si quelqu'un met 1234 en clair dans la base ça ne doit pas marcher
    public function testRefuseUnMotDePasseStockeEnClair(): void
    {
        // on remplace le hachage par le texte 1234
        $pdo = $this->baseDeTest();
        $pdo->exec("UPDATE personnel SET password_hash = '1234' WHERE id = 1");

        // la connexion est refusée
        self::assertNull(authentifierLocalement($pdo, 'YSEHIL2026', '1234')['id'], 'comparaison en clair');
    }

    // un profil sans mot de passe est refusé
    // Jean n'a pas de mot de passe dans la base de test
    public function testRefuseUnProfilSansMotDePasse(): void
    {
        // même avec un mot de passe vide il est refusé
        self::assertNull(authentifierLocalement($this->baseDeTest(), 'JDUPONT2026', '')['id']);
    }

    // compte désactivé signalé seulement après un bon mot de passe
    // sinon on saurait qu'un compte existe sans connaître son mot de passe
    public function testNeSignaleLeCompteDesactiveQuApresUnMotDePasseCorrect(): void
    {
        // Lucas est désactivé
        $pdo = $this->baseDeTest();

        // avec le bon mot de passe on lui dit que son compte est désactivé
        self::assertSame('Ce compte a été désactivé.', authentifierLocalement($pdo, 'LMOREAU2026', '1234')['erreur']);
        // avec un mauvais il a le message habituel
        self::assertSame(
            'Identifiant ou mot de passe incorrect.',
            authentifierLocalement($pdo, 'LMOREAU2026', 'faux')['erreur'],
            "l'état du compte est révélé sans mot de passe"
        );
    }

    // un caractère nul est refusé
    // le hachage s'arrête au caractère nul donc 1234 suivi de n'importe quoi pourrait passer
    public function testRefuseUnCaractereNulQuiTronqueraitLeMotDePasse(): void
    {
        // la connexion est refusée
        self::assertNull(authentifierLocalement($this->baseDeTest(), 'YSEHIL2026', "1234\0abc")['id']);
    }

    // un vieux hachage de la migration est refait avec l'algo actuel
    // les hachages en $2a$ sont remplacés par du $2y$ à la connexion
    public function testRemplaceUnHachageDeLaMigrationSqlParLAlgorithmeActuel(): void
    {
        $pdo = $this->baseDeTest();
        // format $2a$ des vieux hachages de la migration 04
        $ancien = crypt('1234', '$2a$04$' . str_repeat('a', 22));
        // on met ce vieux hachage à Yesim
        $requete = $pdo->prepare('UPDATE personnel SET password_hash = :hash WHERE id = 1');
        $requete->execute(['hash' => $ancien]);

        // la connexion marche avec l'ancien hachage
        self::assertSame(1, authentifierLocalement($pdo, 'YSEHIL2026', '1234')['id']);

        // et le hachage dans la base a été refait en $2y$
        $nouveau = (string) $pdo->query('SELECT password_hash FROM personnel WHERE id = 1')->fetchColumn();
        self::assertStringStartsWith('$2y$', $nouveau);
        self::assertTrue(password_verify('1234', $nouveau));
    }
}

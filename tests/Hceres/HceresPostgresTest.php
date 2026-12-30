<?php
// tests/Hceres/HceresPostgresTest.php
// rapport HCERES sur la vraie base PostgreSQL
// chaque test vérifie un des bugs corrigés
// tout se passe en 1990 2998 et 2999 pour ne pas toucher aux vraies données
// on nettoie à la main avant et après chaque test grâce à l'identifiant TESTHCERES

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/param.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/hceres.php';

final class HceresPostgresTest extends TestCase
{
    private ?PDO $pdo = null;
    // l'id de la personne de test Hélène
    private int $personnel = 0;

    // avant chaque test on se connecte et on crée la personne de test
    protected function setUp(): void
    {
        // on se connecte à la vraie base avec les infos de config/param.php
        try {
            $this->pdo = new PDO('pgsql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            // si la base ne répond pas on saute le test
            self::markTestSkipped('Base PostgreSQL injoignable (config/param.php) : ' . $e->getMessage());
        }
        // sans la table rapport_hceres c'est que liquibase n'a pas été lancé
        if ($this->pdo->query("SELECT to_regclass('rapport_hceres')")->fetchColumn() === null) {
            self::markTestSkipped("Table rapport_hceres absente : lancez d'abord « liquibase update ».");
        }

        // on enlève les restes d'un lancement coupé
        $this->nettoyer();

        // on crée Hélène avec un identifiant facile à retrouver pour la supprimer
        $this->personnel = (int) $this->pdo->query(
            "INSERT INTO personnel (nom, prenom, statut, identifiant_scientifique)
             VALUES ('Test', 'Hélène', 'Doctorant', 'TESTHCERES') RETURNING id"
        )->fetchColumn();
    }

    // après chaque test on nettoie
    protected function tearDown(): void
    {
        // si le test a été sauté il n'y a rien à nettoyer
        if ($this->pdo !== null) {
            $this->nettoyer();
        }
    }

    // supprime tout ce que le test crée grâce à l'identifiant TESTHCERES et au titre des campagnes
    private function nettoyer(): void
    {
        // les activités puis la personne puis les campagnes de test
        $this->pdo->exec("DELETE FROM activite WHERE personnel_id IN (SELECT id FROM personnel WHERE identifiant_scientifique = 'TESTHCERES')");
        $this->pdo->exec("DELETE FROM personnel WHERE identifiant_scientifique = 'TESTHCERES'");
        $this->pdo->exec("DELETE FROM campagne WHERE titre LIKE 'Campagne test HCERES%'");
    }

    // crée une campagne de test active ou non
    private function campagne(string $titre, string $debut, string $fin, bool $active): void
    {
        $requete = $this->pdo->prepare(
            "INSERT INTO campagne (titre, description, periode_reference, nature, date_debut, date_fin, est_actif)
             VALUES (:titre, '', '1990', 'Autre', :debut, :fin, :active)"
        );
        // PostgreSQL attend t ou f pour un booléen envoyé en texte
        $requete->execute(['titre' => $titre, 'debut' => $debut, 'fin' => $fin, 'active' => $active ? 't' : 'f']);
    }

    // crée une activité de test d'Hélène en juin 1990
    private function activite(string $codeType, string $statut): void
    {
        // on retrouve l'id du type avec son code dans la même requête
        $requete = $this->pdo->prepare(
            "INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id)
             SELECT :p, 'Activité test HCERES', '1990-06-15', FALSE, :statut, id FROM type_activite WHERE code = :code"
        );
        $requete->execute(['p' => $this->personnel, 'statut' => $statut, 'code' => $codeType]);
    }

    // renvoie les titres des campagnes du test pas fermées sur la période
    private function campagnesDuTest(string $debut, string $fin): array
    {
        $titres = [];
        // on garde seulement nos campagnes de test et pas les vraies
        foreach (campagnesNonCloseesSurPeriode($this->pdo, $debut, $fin) as $campagne) {
            if (str_starts_with($campagne['titre'], 'Campagne test HCERES')) {
                $titres[] = $campagne['titre'];
            }
        }
        return $titres;
    }

    // seule la campagne active de la période est signalée
    // une campagne désactivée ou en dehors des dates ne doit pas sortir
    public function testSeuleUneCampagneActiveDeLaPeriodeEstSignalee(): void
    {
        // campagnes en 2998 et 2999 pour ne rien gêner
        $this->campagne('Campagne test HCERES ouverte', '2998-01-01', '2998-12-31', true);
        $this->campagne('Campagne test HCERES désactivée', '2998-01-01', '2998-12-31', false);
        $this->campagne('Campagne test HCERES hors période', '2999-01-01', '2999-12-31', true);

        // seule la campagne ouverte de 2998 sort
        self::assertSame(['Campagne test HCERES ouverte'], $this->campagnesDuTest('2998-01-01', '2998-12-31'));
    }

    // une campagne finie même encore active n'est pas signalée
    // la date de fin en 1990 est passée donc la campagne est close
    public function testUneCampagneDontLaDateDeFinEstPasseeNEstPasSignalee(): void
    {
        // campagne encore active mais finie depuis longtemps
        $this->campagne('Campagne test HCERES finie', '1990-01-01', '1990-12-31', true);

        // rien n'est signalé
        self::assertSame([], $this->campagnesDuTest('1990-01-01', '1990-12-31'));
    }

    // une demande se relit avec le nom de la personne
    // on vérifie que la demande ramène bien les infos de la personne
    public function testUneDemandeSeRelitAvecLeNomDeLaPersonne(): void
    {
        // Hélène demande un rapport sur 1990
        $id = creerDemandeRapportHceres($this->pdo, $this->personnel, '1990-01-01', '1990-12-31', null);

        // on relit la demande
        $demande = demandeRapportHceresParId($this->pdo, $id);

        // elle existe avec le prénom d'Hélène et le statut en attente
        self::assertNotNull($demande);
        self::assertSame('Hélène', $demande['prenom']);
        self::assertSame('en_attente', $demande['statut']);
        // et on la retrouve dans la liste des demandes d'Hélène
        self::assertCount(1, demandesRapportHceresPourPersonnel($this->pdo, $this->personnel));
    }

    // le script prend la plus vieille demande et la met prête
    // c'est ce que fait le script qui génère les rapports
    public function testLeScriptPrendLaDemandeLaPlusAncienneEtLaMarquePrete(): void
    {
        // Hélène fait une demande
        $id = creerDemandeRapportHceres($this->pdo, $this->personnel, '1990-01-01', '1990-12-31', null);
        // on la vieillit pour que le script la prenne en premier
        $this->pdo->exec("UPDATE rapport_hceres SET cree_le = '1990-01-01 00:00:00' WHERE id = $id");

        // le script prend la prochaine demande
        $demande = prendreProchaineDemandeHceres($this->pdo);

        // c'est bien la nôtre et elle passe en cours
        self::assertNotNull($demande);
        self::assertSame($id, (int) $demande['id']);
        self::assertSame('en_cours', $demande['statut']);

        // une fois le fichier fait la demande passe à prêt
        marquerDemandePrete($this->pdo, $id, '/chemin/rapport.docx');
        self::assertSame('pret', demandeRapportHceresParId($this->pdo, $id)['statut']);
    }

    // les publications sont comptées sans les brouillons
    // seules les activités soumises comptent
    public function testLesPublicationsSontCompteesSansLesBrouillons(): void
    {
        // on lit les chiffres de 1990 avant d'ajouter nos activités
        $avant = volumesConsolidesLaboratoire($this->pdo, '1990-01-01', '1990-12-31');

        // deux publications soumises puis un brouillon puis un enseignement
        $this->activite('PUBLI_ARTICLE', 'soumise');
        $this->activite('PUBLI_OUVRAGE', 'soumise');
        $this->activite('PUBLI_ARTICLE', 'brouillon');
        $this->activite('ENS', 'soumise');

        // on relit les chiffres après
        $apres = volumesConsolidesLaboratoire($this->pdo, '1990-01-01', '1990-12-31');

        // on regarde la différence pour ne pas dépendre des vraies données
        self::assertSame(2, $apres['nombre_publications'] - $avant['nombre_publications'], 'deux publications, sans le brouillon');
        self::assertSame(3, $apres['total_activites'] - $avant['total_activites'], 'trois activités, sans le brouillon');
    }

    // envoyer le formulaire enregistre la demande sans planter
    // on envoie le vrai formulaire et on vérifie qu'il ne s'arrête pas sur une erreur
    public function testEnvoyerLeFormulaireEnregistreLaDemandeSansPlanter(): void
    {
        // une campagne ouverte pour avoir un avertissement
        $this->campagne('Campagne test HCERES ouverte', '2998-01-01', '2998-12-31', true);

        // le formulaire est envoyé dans un autre processus
        $commande = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/demander_rapport.php')
            . ' ' . $this->personnel . ' 2998-01-01 2998-12-31 2>&1';
        // on lance le script et on récupère ce qu'il affiche et son code de sortie
        exec($commande, $sortie, $code);
        $texte = implode("\n", $sortie);

        // le code 0 veut dire que le script s'est bien terminé
        self::assertSame(0, $code, "le script s'est arrêté sur une erreur : " . $texte);
        // et le message de succès est affiché
        self::assertStringContainsString('succes : Votre demande a bien été prise en compte.', $texte);

        // la demande est dans la base avec l'avertissement de la campagne ouverte
        $demandes = demandesRapportHceresPourPersonnel($this->pdo, $this->personnel);
        self::assertCount(1, $demandes, 'la demande est enregistrée');
        self::assertStringContainsString('Campagne test HCERES ouverte', (string) $demandes[0]['avertissement']);
    }
}

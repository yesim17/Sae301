<?php
// tests/Import/LectureImportTest.php
// US-12 : lecture des fichiers importés et des identifiants de chercheur (tests unitaires, sans base de données).
// Règles vérifiées :
// - l'ORCID est contrôlé par expression régulière et par sa clé de contrôle ; IdHAL et IdRef ont leur format ;
// - un fichier BibTeX est lu référence par référence (accents LaTeX, auteurs, blocs ignorés, référence mal écrite) ;
// - chaque référence devient une ligne avec son type d'activité, sa date, sa clé et ses anomalies ;
// - un fichier CSV d'enseignement est lu quel que soit son séparateur, et chaque ligne est contrôlée.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../model/lecture_import.php';

final class LectureImportTest extends TestCase
{
    private const BIBTEX_HAL = <<<'BIB'
% Export HAL
@comment{jabref-meta: databaseType:bibtex;}
@string{rfi = "Revue française d'informatique"}
@article{dupont:hal-01234567,
  TITLE = {{Apprentissage {\'e}tat de l'art : r\'eseaux et s\'ecurit\'e}},
  AUTHOR = {Dupont, Jean and Martin, Sophie and others},
  JOURNAL = {{Revue fran{\c c}aise d'informatique}},
  VOLUME = {12}, NUMBER = {3}, PAGES = {45--67},
  YEAR = {2025}, MONTH = Jun,
  DOI = {https://doi.org/10.1000/XYZ123},
  URL = {https://hal.science/~dupont/hal-01234567},
  HAL_ID = {hal-01234567},
}
Pour toute question : contact@labo.fr
@inproceedings{conf,
  title = "Une communication {\"u}ber \textit{tout}",
  author = "Jean Dupont",
  booktitle = {Actes de la conf} # { 2024},
  year = 2024,
  orcid = {0000-0002-1825-0097}
}
BIB;

    // ---------- Identifiants ----------

    public function testUnOrcidValideEstAccepteMemeEcritCommeUneAdresse(): void
    {
        self::assertSame('0000-0002-1825-0097', normaliserOrcid('0000-0002-1825-0097'));
        self::assertSame('0000-0002-1825-0097', normaliserOrcid(' https://orcid.org/0000-0002-1825-0097 '));
        self::assertSame('0000-0002-1694-233X', normaliserOrcid('0000-0002-1694-233x'), 'la clé X est acceptée');
    }

    public function testUnOrcidAvecUneFauteDeFrappeEstRefuse(): void
    {
        self::assertNull(normaliserOrcid('0000-0002-1825-0098'), 'mauvaise clé de contrôle');
        self::assertNull(normaliserOrcid('0000-0002-1825-009'), 'un chiffre manque');
        self::assertNull(normaliserOrcid('0000 0002 1825 0097'), 'sans tirets');
        self::assertNull(normaliserOrcid(''));
    }

    public function testIdHalEtIdRefOntLeurFormat(): void
    {
        self::assertSame('jean-dupont', normaliserIdHal('Jean-Dupont'));
        self::assertSame('jean.dupont2', normaliserIdHal('https://cv.hal.science/jean.dupont2'));
        self::assertNull(normaliserIdHal('jean dupont'), 'pas d\'espace');
        self::assertNull(normaliserIdHal('-jean'), 'pas de tiret au début');
        self::assertSame('03181589X', normaliserIdRef('https://www.idref.fr/03181589x'));
        self::assertNull(normaliserIdRef('0318158'), 'trop court');
        self::assertNull(normaliserIdRef('0318158AX'), 'une lettre au milieu');
    }

    // ---------- BibTeX ----------

    public function testLesBlocsQuiNeSontPasDesReferencesSontIgnores(): void
    {
        $references = lireBibtex(self::BIBTEX_HAL);
        self::assertCount(2, $references, '@comment, @string et l\'adresse mail ne sont pas des références');
        self::assertSame(['article', 'inproceedings'], array_column($references, 'type'));
        self::assertSame([1, 2], array_column($references, 'numero'));
    }

    public function testUneReferenceHalEstLueAvecSesAccentsEtSesAuteurs(): void
    {
        $ligne = ligneDepuisReference(lireBibtex(self::BIBTEX_HAL)[0]);

        self::assertFalse($ligne['bloquante'], implode(' ', $ligne['anomalies']));
        self::assertSame('PUBLI_ARTICLE', $ligne['type_code']);
        self::assertSame("Apprentissage état de l'art : réseaux et sécurité", $ligne['titre']);
        self::assertSame('2025-06-01', $ligne['date_activite'], 'MONTH = Jun donne le 1er juin');
        self::assertSame(
            "Auteurs : Jean Dupont, Sophie Martin, et al.\n"
            . "Revue : Revue française d'informatique\n"
            . "Volume, numéro et pages : vol. 12, n° 3, p. 45–67\n"
            . 'DOI ou URL : https://doi.org/10.1000/xyz123',
            $ligne['description']
        );
    }

    public function testLesChampsEntreGuillemetsEtReliesParDieseSontLus(): void
    {
        $ligne = ligneDepuisReference(lireBibtex(self::BIBTEX_HAL)[1]);

        self::assertSame('Une communication über tout', $ligne['titre'], '\\textit est retiré, son contenu gardé');
        self::assertSame('PUBLI_COMM_ACTES', $ligne['type_code']);
        self::assertSame('2024-01-01', $ligne['date_activite'], 'sans mois : le 1er janvier');
        self::assertStringContainsString('Conférence : Actes de la conf 2024', $ligne['description']);
        self::assertSame('0000-0002-1825-0097', $ligne['identifiant'], 'identifiant du chercheur lu dans la référence');
    }

    public function testUnLienOuUnDoiEstGardeTelQuel(): void
    {
        $champs = lireBibtex(self::BIBTEX_HAL)[0]['champs'];
        self::assertSame('https://hal.science/~dupont/hal-01234567', $champs['url'], 'le ~ ne devient pas une espace');
    }

    public function testLaCleEstLeDoiPuisLIdentifiantHalPuisLeTitreEtLAnnee(): void
    {
        $avecDoi = ligneDepuisReference(['numero' => 1, 'type' => 'article', 'champs' => [
            'title' => 'A', 'year' => '2024', 'doi' => 'https://doi.org/10.1/ABC', 'hal_id' => 'hal-1v2']]);
        $avecHal = ligneDepuisReference(['numero' => 1, 'type' => 'article', 'champs' => [
            'title' => 'A', 'year' => '2024', 'hal_id' => 'hal-0042v3']]);
        $sansIdentifiant = ligneDepuisReference(['numero' => 1, 'type' => 'article', 'champs' => [
            'title' => "L'Étude (version 2)", 'year' => '2024']]);

        self::assertSame('doi:10.1/abc', $avecDoi['cle']);
        self::assertSame('hal:hal-0042', $avecHal['cle'], 'la version HAL (v3) ne compte pas');
        self::assertSame('titre:l etude version 2 2024', $sansIdentifiant['cle']);
    }

    public function testUnChampObligatoireOuUnTypeNonPrisEnChargeBloqueLaLigne(): void
    {
        $sansRevue = ligneDepuisReference(['numero' => 1, 'type' => 'article', 'champs' => [
            'title' => 'A', 'author' => 'Dupont, Jean', 'year' => '2024']]);
        $these = ligneDepuisReference(['numero' => 2, 'type' => 'phdthesis', 'champs' => [
            'title' => 'Ma thèse', 'year' => '2024']]);
        $sansAnnee = ligneDepuisReference(['numero' => 3, 'type' => 'book', 'champs' => [
            'title' => 'Livre', 'author' => 'A', 'publisher' => 'Ed']]);

        self::assertTrue($sansRevue['bloquante']);
        self::assertSame(['Champ obligatoire manquant : « Revue ».'], $sansRevue['anomalies']);
        self::assertTrue($these['bloquante']);
        self::assertStringContainsString('@phdthesis', $these['anomalies'][0]);
        self::assertTrue($sansAnnee['bloquante']);
        self::assertSame(['Année de publication manquante ou invalide.'], $sansAnnee['anomalies']);
    }

    public function testUneReferenceMalFermeeEstSignaleeEtLesSuivantesSontLues(): void
    {
        $references = lireBibtex("@article{a, title={Sans fin, year={2022}\n@book{b, title={Livre}, author={A}, publisher={E}, year={2021}}");

        self::assertCount(2, $references);
        self::assertStringContainsString('mal fermée', $references[0]['erreur']);
        self::assertSame('Livre', $references[1]['champs']['title']);
        self::assertTrue(ligneDepuisReference($references[0])['bloquante']);
    }

    public function testUnFichierSansReferenceEstUnFormatNonSupporte(): void
    {
        self::assertNull(erreurFormatBibtex(self::BIBTEX_HAL));
        self::assertStringStartsWith('Format non supporté', erreurFormatBibtex("identifiant;date\nx;y"));
        self::assertStringStartsWith('Format non supporté', erreurFormatBibtex("PK\0\0binaire"));
    }

    // ---------- CSV d'enseignement ----------

    public function testLeSeparateurEstDevineEtLesAutresNomsDeColonnesSontAcceptes(): void
    {
        $pointVirgule = lireCsv("\xEF\xBB\xBFIdentifiant;Date;Intitulé;Volume horaire\nA;01/02/2026;\"Cours; partie 1\";10\n\n");
        $virgule = lireCsv("identifiant,date,enseignement,heures\nA,2026-02-01,Cours,10\n");

        self::assertSame(['identifiant', 'date', 'enseignement', 'heures'], entetesEnseignement($pointVirgule[0]['valeurs']));
        self::assertSame('Cours; partie 1', $pointVirgule[1]['valeurs'][2], 'un ; entre guillemets reste dans la valeur');
        self::assertCount(2, $pointVirgule, 'la ligne vide est sautée');
        self::assertSame(['identifiant', 'date', 'enseignement', 'heures'], entetesEnseignement($virgule[0]['valeurs']));
    }

    public function testUneColonneObligatoireManquanteEstUnFormatNonSupporte(): void
    {
        self::assertNull(erreurFormatEnseignement("identifiant;date;enseignement;heures\nA;01/02/2026;Cours;10"));
        $erreur = erreurFormatEnseignement("identifiant;date;cours\nA;01/02/2026;Cours");
        self::assertStringStartsWith('Format non supporté', $erreur);
        self::assertStringContainsString(': heures.', $erreur);
        self::assertStringContainsString('aucune ligne', erreurFormatEnseignement("identifiant;date;enseignement;heures\n"));
    }

    public function testUneLigneDEnseignementCorrecteDevientUnEnseignement(): void
    {
        $entetes = ['identifiant', 'date', 'enseignement', 'type', 'formation', 'heures'];
        $ligne = ligneDepuisEnseignement(2, $entetes, ['0000-0002-1825-0097', '15/01/2026', 'R3.07 SQL', 'TD', 'BUT Info', '24,50']);

        self::assertFalse($ligne['bloquante'], implode(' ', $ligne['anomalies']));
        self::assertSame('ENS', $ligne['type_code']);
        self::assertSame('R3.07 SQL (TD)', $ligne['titre']);
        self::assertSame('2026-01-15', $ligne['date_activite']);
        self::assertSame("Volume horaire (heures) : 24.5\nFormation ou groupe : BUT Info", $ligne['description']);
        self::assertSame('0000-0002-1825-0097', $ligne['identifiant']);
    }

    public function testLesErreursDUneLigneDEnseignementSontToutesSignalees(): void
    {
        $entetes = ['identifiant', 'date', 'enseignement', 'heures'];
        $ligne = ligneDepuisEnseignement(3, $entetes, ['', '31/02/2026', '', 'beaucoup']);

        self::assertTrue($ligne['bloquante']);
        self::assertCount(4, $ligne['anomalies'], implode(' / ', $ligne['anomalies']));
        self::assertNull($ligne['cle']);
    }

    public function testLaCleDUnEnseignementNeDependPasDesHeures(): void
    {
        $entetes = ['identifiant', 'date', 'enseignement', 'type', 'heures'];
        $avant = ligneDepuisEnseignement(2, $entetes, ['A', '2026-01-15', 'R3.07 SQL', 'TD', '24']);
        $apres = ligneDepuisEnseignement(2, $entetes, ['A', '15/01/2026', 'r3.07 sql', 'td', '26']);
        $autreType = ligneDepuisEnseignement(2, $entetes, ['A', '2026-01-15', 'R3.07 SQL', 'TP', '24']);

        self::assertSame($avant['cle'], $apres['cle'], 'même enseignement : un ré-import le met à jour');
        self::assertNotSame($avant['cle'], $autreType['cle'], 'le TP est un autre enseignement que le TD');
    }

    public function testLesFichiersDExempleSontLus(): void
    {
        // Fichiers d'exemple pour la démonstration (tests/Import/fichiers) : seule la thèse est refusée.
        $texte = (string) file_get_contents(__DIR__ . '/fichiers/publications-exemple.bib');
        self::assertNull(erreurFormatBibtex($texte));
        $bloquees = [];
        foreach (lireBibtex($texte) as $reference) {
            $bloquees[] = ligneDepuisReference($reference)['bloquante'];
        }
        self::assertSame([false, false, false, true], $bloquees);

        $csv = (string) file_get_contents(__DIR__ . '/fichiers/enseignement-exemple.csv');
        self::assertNull(erreurFormatEnseignement($csv));
        $lignes = lireCsv($csv);
        $entetes = entetesEnseignement($lignes[0]['valeurs']);
        foreach (array_slice($lignes, 1) as $ligne) {
            // Le personnel inexistant (dernière ligne) n'est repéré qu'en base : ici, toutes les lignes sont bien écrites.
            self::assertFalse(ligneDepuisEnseignement($ligne['numero'], $entetes, $ligne['valeurs'])['bloquante']);
        }
    }

    public function testLAdresseDeHalDemandeDuBibtexPourLIdentifiant(): void
    {
        $adresse = adresseHal('orcid', '0000-0002-1825-0097');
        self::assertStringStartsWith('https://api.archives-ouvertes.fr/search/?', $adresse);
        parse_str((string) parse_url($adresse, PHP_URL_QUERY), $parametres);
        self::assertSame('authORCIDIdExt_s:"0000-0002-1825-0097"', $parametres['q']);
        self::assertSame('bibtex', $parametres['wt']);
    }
}

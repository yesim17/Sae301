<?php
// tests/Rapport/FormatsExportTest.php
// US-20 : choix du format d'export (traitement de texte, tableur, LaTeX).
// - LaTeX : les caractères spéciaux sont échappés ;
// - traitement de texte : le graphique « activités par rubrique » est intégré au document ;
// - tableur : chaque activité occupe une ligne.
// Les fichiers .docx et .xlsx sont des archives ZIP : lireZip() les relit sans dépendre de l'extension zip de PHP.

declare(strict_types=1);

require_once __DIR__ . '/RapportTestCase.php';

final class FormatsExportTest extends RapportTestCase
{
    // ---------- Outils de lecture ----------

    /** Relit une archive ZIP (annuaire central) et vérifie la somme de contrôle de chaque fichier. */
    private function lireZip(string $zip): array
    {
        self::assertStringStartsWith('PK', $zip, "ce n'est pas une archive ZIP");
        $fin = unpack('Vsignature/vdisque/vdisqueAnnuaire/vnombre/vtotal/Vtaille/Vdecalage/vcommentaire', substr($zip, -22));
        self::assertSame(0x06054b50, $fin['signature'], "fin d'archive introuvable");

        $fichiers = [];
        $position = $fin['decalage'];
        for ($i = 0; $i < $fin['total']; $i++) {
            $entree = unpack(
                'Vsignature/vcree/vversion/vdrapeaux/vmethode/vheure/vdate/Vcrc/Vcompresse/Vtaille/vnom/vextra/vcommentaire/vdisque/vinterne/Vexterne/Vdecalage',
                substr($zip, $position, 46)
            );
            self::assertSame(0x02014b50, $entree['signature'], "entrée de l'annuaire invalide");
            $nom = substr($zip, $position + 46, $entree['nom']);
            $position += 46 + $entree['nom'] + $entree['extra'] + $entree['commentaire'];

            $local = unpack('Vsignature/vversion/vdrapeaux/vmethode/vheure/vdate/Vcrc/Vcompresse/Vtaille/vnom/vextra', substr($zip, $entree['decalage'], 30));
            self::assertSame(0x04034b50, $local['signature'], "en-tête du fichier $nom invalide");
            $donnees = substr($zip, $entree['decalage'] + 30 + $local['nom'] + $local['extra'], $entree['compresse']);
            $contenu = $entree['methode'] === 8 ? (string) gzinflate($donnees) : $donnees;

            self::assertSame($entree['taille'], strlen($contenu), "taille de $nom");
            self::assertSame($entree['crc'], crc32($contenu), "somme de contrôle de $nom");
            $fichiers[$nom] = $contenu;
        }
        return $fichiers;
    }

    /** Charge un fichier XML : échoue si le XML est mal formé. */
    private function chargerXml(string $nom, string $xml): DOMDocument
    {
        $ancien = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $correct = $document->loadXML($xml);
        $erreurs = array_map(fn (LibXMLError $e): string => trim($e->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($ancien);

        self::assertTrue($correct, "XML mal formé dans $nom : " . implode(' | ', $erreurs));
        return $document;
    }

    /** Vérifie que chaque fichier XML de l'archive est bien formé. */
    private function verifierXmlDeLArchive(array $fichiers): void
    {
        foreach ($fichiers as $nom => $contenu) {
            if (str_ends_with($nom, '.xml') || str_ends_with($nom, '.rels')) {
                $this->chargerXml($nom, $contenu);
            }
        }
    }

    /** Texte brut du document Word. */
    private function texteDuDocx(array $fichiers): string
    {
        return $this->chargerXml('word/document.xml', $fichiers['word/document.xml'])->documentElement->textContent;
    }

    /** Lignes de la feuille du tableur : [numéro de ligne => [lettre de colonne => [type, style, valeur]]]. */
    private function lignesDuTableur(array $fichiers): array
    {
        $document = $this->chargerXml('xl/worksheets/sheet1.xml', $fichiers['xl/worksheets/sheet1.xml']);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $lignes = [];
        foreach ($xpath->query('//m:sheetData/m:row') as $ligne) {
            $numero = (int) $ligne->getAttribute('r');
            foreach ($xpath->query('m:c', $ligne) as $cellule) {
                $colonne = preg_replace('/\d+/', '', $cellule->getAttribute('r'));
                $lignes[$numero][$colonne] = [
                    'type' => $cellule->getAttribute('t'),
                    'style' => $cellule->getAttribute('s'),
                    'valeur' => $cellule->textContent,
                    'formule' => $xpath->query('m:f', $cellule)->length > 0,
                ];
            }
        }
        return $lignes;
    }

    private function activitesConfirmeesDeTest(): array
    {
        return getActivitesConfirmees($this->baseDeTest(), 1, '2026-01-01', '2026-06-30');
    }

    /** Activités aux contenus piégés : caractères spéciaux de LaTeX et de XML, sauts de ligne, formule. */
    private function activitesPiegees(): array
    {
        return [
            [
                'date_activite' => '2026-03-05',
                'titre' => 'Article A&B: 100% _vrai_ {x} $5 #1 ~ ^ \\ <fin>',
                'type_libelle' => 'Recherche',
                'type_code' => 'RECH',
                'est_collective' => 1,
                'statut' => 'soumise',
                'description' => "[note] ligne 1\n\nligne 2 \"cité\" & 'autre'",
            ],
            [
                'date_activite' => '2026-04-01',
                'titre' => '=1+1',
                'type_libelle' => 'Recherche',
                'type_code' => 'RECH',
                'est_collective' => 0,
                'statut' => 'soumise',
                'description' => null,
            ],
        ];
    }

    // ---------- Choix du format ----------

    public function testLeFormulaireProposeLesFormatsDeLaUs20(): void
    {
        foreach (['pdf', 'docx', 'xlsx', 'csv', 'tex'] as $format) {
            self::assertArrayHasKey($format, FORMATS_EXPORT, "format $format absent de la liste");
        }
        self::assertStringContainsString('Word', FORMATS_EXPORT['docx'], 'traitement de texte');
        self::assertStringContainsString('Excel', FORMATS_EXPORT['xlsx'], 'tableur');
        self::assertStringContainsString('LaTeX', FORMATS_EXPORT['tex'], 'LaTeX');
    }

    public function testLeFormulaireAccepteChaqueFormatEtRefuseLesAutres(): void
    {
        foreach (array_keys(FORMATS_EXPORT) as $format) {
            $erreurs = validerRapport(['format' => $format] + $this->formulaireValide());
            self::assertArrayNotHasKey('format', $erreurs, "format $format refusé");
        }

        $erreurs = validerRapport(['format' => 'odt'] + $this->formulaireValide());
        self::assertArrayHasKey('format', $erreurs, 'format inconnu accepté');
    }

    public function testChaqueFormatABonTypeMimeEtBonNomDeFichier(): void
    {
        $attendus = [
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'rapport_activites_2026-01-01_2026-06-30.docx'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'rapport_activites_2026-01-01_2026-06-30.xlsx'],
            'tex' => ['application/x-tex; charset=UTF-8', 'rapport_activites_2026-01-01_2026-06-30.tex'],
        ];

        foreach ($attendus as $format => [$mime, $nom]) {
            $export = genererExport($this->activitesConfirmeesDeTest(), $this->contexteDeTest(), $format);

            self::assertSame($mime, $export['type_mime'], "type MIME $format");
            self::assertSame($nom, $export['nom_fichier'], "nom du fichier $format");
            self::assertContains(
                'Content-Disposition: attachment; filename="' . $nom . '"',
                entetesTelechargement($export),
                "téléchargement forcé $format"
            );
        }
    }

    // ---------- LaTeX ----------

    public function testLatexEchappeLesDixCaracteresSpeciaux(): void
    {
        self::assertSame(
            '\textbackslash{} \{ \} \$ \& \# \textasciicircum{} \_ \% \textasciitilde{}',
            echapperLatex('\\ { } $ & # ^ _ % ~')
        );
        self::assertSame('Un texte simple, accentué : é à ç', echapperLatex('Un texte simple, accentué : é à ç'));
    }

    public function testLatexNeLaisseAucunCaractereSpecialNonEchappe(): void
    {
        $tex = contenuLatex($this->activitesPiegees(), $this->contexteDeTest());
        $corps = substr($tex, (int) strpos($tex, '\\begin{document}'));

        // On retire ce que le fichier écrit volontairement : les caractères échappés.
        $sansEchappes = preg_replace('/\\\\(?:[&%$#_{}]|textbackslash\{\}|textasciitilde\{\}|textasciicircum\{\})/', '', $corps);

        self::assertSame(0, preg_match('/[&%$#_^~]/', $sansEchappes), 'caractère spécial laissé tel quel : ' . $sansEchappes);
        self::assertSame(
            0,
            preg_match('/\\\\(?!begin|end|item|par|small|newline|maketitle|section|subsection|textbf)/', $sansEchappes),
            "antislash qui ne vient pas d'une commande du modèle"
        );
        self::assertSame(
            substr_count($sansEchappes, '{'),
            substr_count($sansEchappes, '}'),
            'accolades non équilibrées'
        );
        self::assertStringContainsString('Article A\\&B: 100\\% \\_vrai\\_ \\{x\\} \\$5 \\#1', $tex, 'titre échappé');
    }

    public function testLeLatexEstUnDocumentCompletEtLesLignesDeLaDescriptionSontSeparees(): void
    {
        $tex = contenuLatex($this->activitesPiegees(), $this->contexteDeTest());

        self::assertStringContainsString('\\documentclass', $tex, 'classe du document');
        self::assertStringContainsString('\\begin{document}', $tex, 'début du document');
        self::assertStringEndsWithExport("\\end{document}\n", $tex);
        self::assertStringContainsString("[note] ligne 1 \\newline\nligne 2", $tex, 'lignes de la description');
        // « \\[ » serait lu par LaTeX comme une option de saut de ligne : on utilise \newline.
        self::assertStringNotContainsString('\\\\[', $tex, 'séquence \\\\[ dangereuse');
    }

    public function testLatexNEcritJamaisUneListeVide(): void
    {
        $contexte = $this->contexteDeTest();
        $contexte['gabarit']['annexe'] = 'AVANCEMENT';

        $tex = contenuLatex([], $contexte);

        self::assertStringNotContainsString("\\begin{itemize}\n\\end{itemize}", $tex, 'liste vide (erreur LaTeX)');
        self::assertSame(0, substr_count($tex, '\\begin{itemize}'), "aucune activité : pas de liste");
        self::assertStringContainsString('Aucune activité dans cette rubrique.', $tex, 'rubrique vide signalée');
    }

    public function testLeLatexSeCompileQuandPdflatexEstInstalle(): void
    {
        if (!function_exists('exec')) {
            self::markTestSkipped('exec() est désactivé.');
        }
        exec('pdflatex --version 2>&1', $sortie, $code);
        if ($code !== 0) {
            self::markTestSkipped("pdflatex n'est pas installé.");
        }

        $dossier = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'latex_' . uniqid();
        mkdir($dossier);
        file_put_contents($dossier . DIRECTORY_SEPARATOR . 'rapport.tex', contenuLatex($this->activitesPiegees(), $this->contexteDeTest()));

        $commande = 'cd ' . escapeshellarg($dossier) . ' && pdflatex -interaction=nonstopmode -halt-on-error rapport.tex 2>&1';
        exec($commande, $journal, $code);
        $journal = implode("\n", $journal);

        $paquetFrancaisAbsent = str_contains($journal, "Unknown option 'french'");
        $pdfProduit = is_file($dossier . DIRECTORY_SEPARATOR . 'rapport.pdf');
        array_map('unlink', glob($dossier . DIRECTORY_SEPARATOR . '*') ?: []);
        rmdir($dossier);

        if ($paquetFrancaisAbsent) {
            self::markTestSkipped("babel-french n'est pas installé dans cette distribution LaTeX.");
        }
        self::assertSame(0, $code, 'pdflatex a échoué : ' . substr($journal, -600));
        self::assertTrue($pdfProduit, 'aucun PDF produit');
    }

    // ---------- Traitement de texte (.docx) ----------

    public function testLeDocxEstUneArchiveValideAvecSesParties(): void
    {
        $docx = contenuDocx($this->activitesConfirmeesDeTest(), $this->contexteDeTest());
        $fichiers = $this->lireZip($docx);

        foreach (['[Content_Types].xml', '_rels/.rels', 'word/document.xml', 'word/styles.xml', 'word/_rels/document.xml.rels', 'word/charts/chart1.xml'] as $partie) {
            self::assertArrayHasKey($partie, $fichiers, "partie $partie absente");
        }
        $this->verifierXmlDeLArchive($fichiers);
    }

    public function testLeDocxContientLesActivitesDuRapportEtRienD(): void
    {
        $fichiers = $this->lireZip(contenuDocx($this->activitesConfirmeesDeTest(), $this->contexteDeTest()));
        $texte = $this->texteDuDocx($fichiers);

        self::assertStringContainsString("Rapport d'activités 2026", $texte, 'titre');
        self::assertStringContainsString('Jean Dupont', $texte, 'nom du personnel');
        self::assertStringContainsString('Cours magistraux', $texte, 'activité confirmée absente');
        self::assertStringContainsString('Article publié', $texte, 'activité confirmée absente');
        self::assertStringContainsString('10/02/2026', $texte, 'date en français');
        self::assertStringContainsString('Enseignement (2)', $texte, 'rubrique et son nombre');
        self::assertStringContainsString('Recherche (1)', $texte, 'rubrique et son nombre');
        self::assertStringNotContainsString('Brouillon en cours', $texte, 'un brouillon figure dans le document');
        self::assertStringNotContainsString('Cours de Nadia', $texte, "activité d'un autre personnel");
        self::assertStringNotContainsString('Hors période', $texte, 'activité hors période');
    }

    public function testLeDocxIntegreLeGraphiqueDesActivitesParRubrique(): void
    {
        $fichiers = $this->lireZip(contenuDocx($this->activitesConfirmeesDeTest(), $this->contexteDeTest()));

        // Le graphique est référencé dans le document, relié à sa partie et déclaré dans les types de contenu.
        self::assertStringContainsString('<c:chart', $fichiers['word/document.xml'], 'graphique absent du document');
        self::assertStringContainsString('r:id="rId2"', $fichiers['word/document.xml'], 'relation du graphique');
        self::assertStringContainsString('Target="charts/chart1.xml"', $fichiers['word/_rels/document.xml.rels'], 'relation vers chart1.xml');
        self::assertStringContainsString('/word/charts/chart1.xml', $fichiers['[Content_Types].xml'], 'type de contenu du graphique');

        // Les données du graphique sont celles des rubriques : Enseignement 2, Recherche 1.
        $graphique = $this->chargerXml('chart1.xml', $fichiers['word/charts/chart1.xml']);
        $xpath = new DOMXPath($graphique);
        $xpath->registerNamespace('c', 'http://schemas.openxmlformats.org/drawingml/2006/chart');
        $categories = [];
        foreach ($xpath->query('//c:cat//c:v') as $noeud) {
            $categories[] = $noeud->textContent;
        }
        $valeurs = [];
        foreach ($xpath->query('//c:val//c:v') as $noeud) {
            $valeurs[] = (int) $noeud->textContent;
        }
        self::assertSame(['Enseignement', 'Recherche'], $categories, 'rubriques du graphique');
        self::assertSame([2, 1], $valeurs, 'valeurs du graphique');
    }

    public function testLeDocxEchappeLesCaracteresDuXml(): void
    {
        $fichiers = $this->lireZip(contenuDocx($this->activitesPiegees(), $this->contexteDeTest()));

        $this->verifierXmlDeLArchive($fichiers);
        $texte = $this->texteDuDocx($fichiers);
        self::assertStringContainsString('Article A&B: 100% _vrai_ {x} $5 #1 ~ ^ \\ <fin>', $texte, 'titre restitué tel quel');
        self::assertStringContainsString("ligne 2 \"cité\" & 'autre'", $texte, 'description restituée telle quelle');
    }

    public function testLeDocxSupprimeLesCaracteresDeControleInterditsEnXml(): void
    {
        $activites = [[
            'date_activite' => '2026-03-05',
            'titre' => "Titre avec\x00 un\x0B caractère\x1F interdit",
            'type_libelle' => 'Recherche',
            'est_collective' => 0,
            'statut' => 'soumise',
        ]];

        $fichiers = $this->lireZip(contenuDocx($activites, $this->contexteDeTest()));

        $this->verifierXmlDeLArchive($fichiers);
        self::assertStringContainsString('Titre avec un caractère interdit', $this->texteDuDocx($fichiers));
    }

    public function testSansActiviteLeDocxResteValideEtSansGraphique(): void
    {
        $fichiers = $this->lireZip(contenuDocx([], $this->contexteDeTest()));

        $this->verifierXmlDeLArchive($fichiers);
        self::assertArrayNotHasKey('word/charts/chart1.xml', $fichiers, 'graphique inutile sans activité');
        self::assertStringNotContainsString('<c:chart', $fichiers['word/document.xml']);
        self::assertStringContainsString('Aucune activité confirmée sur cette période.', $this->texteDuDocx($fichiers));
    }

    public function testUneAnnexeEnWordMontreToutesSesRubriquesMemeVides(): void
    {
        $contexte = $this->contexteDeTest();
        $contexte['gabarit']['annexe'] = 'AVANCEMENT';
        $annexe = ANNEXES_CARRIERE['AVANCEMENT'];

        $fichiers = $this->lireZip(contenuDocx([], $contexte));
        $texte = $this->texteDuDocx($fichiers);

        self::assertStringContainsString($annexe['titre'], $texte, "titre de l'annexe");
        foreach (array_keys($annexe['rubriques']) as $rubrique) {
            self::assertStringContainsString($rubrique . ' (0)', $texte, "rubrique $rubrique");
        }
        self::assertStringContainsString('Aucune activité dans cette rubrique.', $texte, 'rubrique vide signalée');

        $graphique = $this->chargerXml('chart1.xml', $fichiers['word/charts/chart1.xml']);
        $xpath = new DOMXPath($graphique);
        $xpath->registerNamespace('c', 'http://schemas.openxmlformats.org/drawingml/2006/chart');
        self::assertSame(count($annexe['rubriques']), $xpath->query('//c:cat//c:pt')->length, 'une barre par rubrique');
    }

    public function testLeDocxSOuvreAvecZipArchive(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped("L'extension zip de PHP n'est pas installée.");
        }

        $chemin = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($chemin, contenuDocx($this->activitesConfirmeesDeTest(), $this->contexteDeTest()));
        $zip = new ZipArchive();
        $ouverture = $zip->open($chemin);
        $nombre = $ouverture === true ? $zip->numFiles : -1;
        $document = $ouverture === true ? $zip->getFromName('word/document.xml') : false;
        if ($ouverture === true) {
            $zip->close();
        }
        unlink($chemin);

        self::assertSame(true, $ouverture, 'ZipArchive refuse le fichier');
        self::assertSame(6, $nombre, 'nombre de parties');
        self::assertTrue($document !== false && str_contains($document, 'Cours magistraux'), 'document.xml illisible');
    }

    // ---------- Tableur (.xlsx) ----------

    public function testLeTableurAUneLigneParActivite(): void
    {
        $activites = $this->activitesConfirmeesDeTest();
        $fichiers = $this->lireZip(contenuXlsx($activites));
        $this->verifierXmlDeLArchive($fichiers);
        $lignes = $this->lignesDuTableur($fichiers);

        self::assertCount(count($activites) + 1, $lignes, "une ligne d'en-tête puis une ligne par activité");
        foreach ($activites as $i => $activite) {
            self::assertSame($activite['titre'], $lignes[$i + 2]['B']['valeur'], 'titre de la ligne ' . ($i + 2));
        }
    }

    public function testLeTableurAMemesColonnesQueLeCsv(): void
    {
        $activites = $this->activitesConfirmeesDeTest();
        $lignes = $this->lignesDuTableur($this->lireZip(contenuXlsx($activites)));

        $entetesCsv = explode(';', explode("\n", substr(contenuCsv($activites), 3))[0]);
        self::assertSame($entetesCsv, array_column($lignes[1], 'valeur'), 'colonnes différentes du CSV');
    }

    public function testUneDescriptionSurPlusieursLignesResteDansUneSeuleLigneDuTableur(): void
    {
        $lignes = $this->lignesDuTableur($this->lireZip(contenuXlsx($this->activitesPiegees())));

        self::assertCount(3, $lignes, 'un retour à la ligne de la description a créé une ligne de plus');
        self::assertStringContainsString("[note] ligne 1\n\nligne 2", $lignes[2]['F']['valeur'], 'description complète dans sa cellule');
    }

    public function testLeTableurNeTransformeJamaisUnTexteEnFormule(): void
    {
        $lignes = $this->lignesDuTableur($this->lireZip(contenuXlsx($this->activitesPiegees())));

        self::assertSame('=1+1', $lignes[3]['B']['valeur'], 'texte modifié');
        self::assertSame('inlineStr', $lignes[3]['B']['type'], 'la cellule doit être du texte');
        foreach ($lignes as $cellules) {
            foreach ($cellules as $cellule) {
                self::assertFalse($cellule['formule'], 'une cellule contient une formule');
            }
        }
    }

    public function testLaDateDuTableurEstUneVraieDateExcel(): void
    {
        $lignes = $this->lignesDuTableur($this->lireZip(contenuXlsx($this->activitesPiegees())));

        // 5 mars 2026 : 46086 jours après le 30/12/1899, la référence d'Excel. Le style 2 l'affiche en jj/mm/aaaa.
        self::assertSame('46086', $lignes[2]['A']['valeur'], 'numéro de série de la date');
        self::assertSame('', $lignes[2]['A']['type'], 'la date est un nombre, pas du texte');
        self::assertSame('2', $lignes[2]['A']['style'], 'style de date');
        self::assertSame(46063, numeroSerieExcel('2026-02-10'));
        self::assertNull(numeroSerieExcel('pas une date'));
        self::assertNull(numeroSerieExcel('2026-02-31'));
    }

    public function testSansActiviteLeTableurNeContientQueLEnTete(): void
    {
        $fichiers = $this->lireZip(contenuXlsx([]));
        $this->verifierXmlDeLArchive($fichiers);

        self::assertCount(1, $this->lignesDuTableur($fichiers), "seule la ligne d'en-tête");
    }

    // ---------- Archive ZIP ----------

    public function testLArchiveZipRestitueLesFichiersTelsQuels(): void
    {
        $fichiers = [
            'petit.txt' => 'bonjour',
            'dossier/accentué.xml' => str_repeat("<ligne>é à ç</ligne>\n", 500),
            'vide.txt' => '',
        ];

        self::assertSame($fichiers, $this->lireZip(creerZip($fichiers)));
    }

    public function testLArchiveZipSOuvreAvecZipArchive(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped("L'extension zip de PHP n'est pas installée.");
        }

        $chemin = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($chemin, creerZip(['a.txt' => 'bonjour', 'b/c.txt' => str_repeat('x', 3000)]));
        $zip = new ZipArchive();
        $ouverture = $zip->open($chemin);
        $a = $ouverture === true ? $zip->getFromName('a.txt') : false;
        $c = $ouverture === true ? $zip->getFromName('b/c.txt') : false;
        if ($ouverture === true) {
            $zip->close();
        }
        unlink($chemin);

        self::assertSame(true, $ouverture, 'ZipArchive refuse l\'archive');
        self::assertSame('bonjour', $a);
        self::assertSame(str_repeat('x', 3000), $c);
    }

    /** assertStringEndsWith n'existe pas dans le lanceur de tests léger : même contrôle, message clair. */
    private static function assertStringEndsWithExport(string $fin, string $texte): void
    {
        self::assertSame($fin, substr($texte, -strlen($fin)), 'fin du fichier');
    }
}

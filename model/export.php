<?php
// model/export.php
// exports du rapport en docx xlsx et LaTeX
// un docx ou un xlsx c'est un zip de fichiers XML qu'on écrit nous-mêmes
// donc pas de librairie à installer

// contenu commun

// nettoie un texte avant de l'écrire dans un fichier
function nettoyerTexteExport(string $texte): string
{
    $texte = str_replace(["\r\n", "\r"], "\n", mb_scrub($texte, 'UTF-8'));
    return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $texte);
}

// nature de l'activité avec la place de la personne
function natureActiviteExport(array $activite): string
{
    if (!$activite['est_collective']) {
        return 'individuelle';
    }
    if ($activite['est_declarant'] ?? true) {
        return 'collective';
    }
    $role = trim((string) ($activite['role_participation'] ?? ''));
    return 'collective, co-participant' . ($role !== '' ? ' : ' . $role : '');
}

// texte du genre 3 activités
function compterActivitesExport(int $nombre): string
{
    return $nombre . ' activité' . ($nombre > 1 ? 's' : '');
}

// structure du rapport en texte comme le PDF
function structureRapport(array $activites, array $contexte): array
{
    $personnel = $contexte['personnel'];
    $gabarit = $contexte['gabarit'] ?? [];
    $annexe = annexeDuGabarit($gabarit);

    $nom = trim(($personnel['prenom'] ?? '') . ' ' . (($personnel['nom_usage'] ?? '') ?: ($personnel['nom'] ?? '')));
    $statut = trim((string) ($personnel['statut'] ?? ''));
    $personne = $nom . ($statut !== '' ? ', ' . $statut . ',' : '');
    $periode = 'pour la période du ' . dateFr($contexte['date_debut']) . ' au ' . dateFr($contexte['date_fin']);
    $statutRequis = " «\u{00A0}" . ($gabarit['statut_requis'] ?? '') . "\u{00A0}»";

    // année ou année début et année fin
    $anneeDebut = substr($contexte['date_debut'], 0, 4);
    $anneeFin = substr($contexte['date_fin'], 0, 4);
    $annees = $anneeDebut === $anneeFin ? $anneeDebut : $anneeDebut . ' - ' . $anneeFin;

    if ($annexe !== null) {
        // annexe avec ses rubriques fixes même vides
        $titre = $annexe['titre'];
        $sousTitre = 'Annexe des dossiers de carrière';
        $rubriques = rubriquesAnnexe($annexe, $activites);
        $introduction = [
            $annexe['objet'],
            'Elle concerne ' . $personne . ' ' . $periode . ', au titre du statut' . $statutRequis . '.',
        ];
    } else {
        // rapport simple avec une rubrique par type
        $titre = "Rapport d'activités " . $annees;
        $sousTitre = 'Rapport individuel des personnels';
        $rubriques = [];
        foreach ($activites as $activite) {
            $type = trim((string) ($activite['type_libelle'] ?? '')) ?: RUBRIQUE_AUTRES;
            $rubriques[$type][] = $activite;
        }
        uksort($rubriques, function (string $a, string $b): int {
            return [$a === RUBRIQUE_AUTRES, mb_strtolower($a, 'UTF-8')] <=> [$b === RUBRIQUE_AUTRES, mb_strtolower($b, 'UTF-8')];
        });
        $introduction = [
            'Le présent rapport retrace les activités de ' . $personne . ' ' . $periode
                . '. Il est établi selon le gabarit' . " «\u{00A0}" . ($gabarit['libelle'] ?? '') . "\u{00A0}»"
                . ' réservé au statut' . $statutRequis . '.',
        ];
        if (trim((string) ($gabarit['description'] ?? '')) !== '') {
            $introduction[] = 'Annexe liée au statut : ' . $gabarit['description'] . '.';
        }
    }
    $introduction[] = "Y figurent les activités déclarées par l'intéressé et les activités collectives auxquelles sa "
        . "participation est confirmée\u{00A0}; les brouillons et les participations non confirmées en sont exclus.";

    return [
        'titre' => $titre,
        'sous_titre' => $sousTitre,
        'introduction' => $introduction,
        'rubriques' => $rubriques,
        'nombre' => count($activites),
    ];
}

// LaTeX

// échappe les caractères spéciaux de LaTeX en un seul passage
function echapperLatex(string $texte): string
{
    return strtr(nettoyerTexteExport($texte), [
        '\\' => '\textbackslash{}',
        '{' => '\{',
        '}' => '\}',
        '$' => '\$',
        '&' => '\&',
        '#' => '\#',
        '^' => '\textasciicircum{}',
        '_' => '\_',
        '%' => '\%',
        '~' => '\textasciitilde{}',
    ]);
}

// texte sur plusieurs lignes pour LaTeX
function echapperLatexLignes(string $texte): string
{
    $lignes = array_filter(array_map('trim', explode("\n", nettoyerTexteExport($texte))), fn (string $l): bool => $l !== '');
    return implode(" \\newline\n", array_map('echapperLatex', $lignes));
}

// document LaTeX à compiler avec pdflatex
function contenuLatex(array $activites, array $contexte): string
{
    $structure = structureRapport($activites, $contexte);
    $personnel = $contexte['personnel'];
    $nom = trim(($personnel['prenom'] ?? '') . ' ' . (($personnel['nom_usage'] ?? '') ?: ($personnel['nom'] ?? '')));
    $statut = trim((string) ($personnel['statut'] ?? ''));

    $tex = "% Rapport généré par Suivi des activités. À compiler avec pdflatex ou xelatex.\n"
        . "\\documentclass[11pt,a4paper]{article}\n"
        . "\\usepackage[utf8]{inputenc}\n"
        . "\\usepackage[T1]{fontenc}\n"
        . "\\usepackage[french]{babel}\n"
        . "\\usepackage[a4paper,margin=2.5cm]{geometry}\n"
        . "\\setlength{\\parindent}{0pt}\n"
        . "\\setlength{\\parskip}{0.7em}\n\n"
        . '\\title{' . echapperLatex($structure['titre']) . "}\n"
        . '\\author{' . echapperLatex($nom . ($statut !== '' ? ', ' . $statut : '')) . "}\n"
        . '\\date{' . echapperLatex(dateFr($contexte['date_debut']) . ' - ' . dateFr($contexte['date_fin'])) . "}\n\n"
        . "\\begin{document}\n"
        . "\\maketitle\n\n";

    foreach ($structure['introduction'] as $paragraphe) {
        $tex .= echapperLatex($paragraphe) . "\n\n";
    }

    $tex .= '\\section*{Activités confirmées sur la période : ' . compterActivitesExport($structure['nombre']) . "}\n\n";
    if ($structure['nombre'] === 0 && !$structure['rubriques']) {
        $tex .= "Aucune activité confirmée sur cette période.\n\n";
    }

    foreach ($structure['rubriques'] as $rubrique => $activitesDeLaRubrique) {
        $tex .= '\\subsection*{' . echapperLatex($rubrique) . ' (' . count($activitesDeLaRubrique) . ")}\n\n";
        if (!$activitesDeLaRubrique) {
            $tex .= "Aucune activité dans cette rubrique.\n\n";
            continue;
        }
        // une liste vide fait planter LaTeX
        $tex .= "\\begin{itemize}\n";
        foreach ($activitesDeLaRubrique as $activite) {
            $tex .= '\\item \\textbf{' . echapperLatex((string) $activite['titre']) . '} ('
                . echapperLatex(natureActiviteExport($activite)) . '), '
                . echapperLatex(dateFr($activite['date_activite'])) . ".\n";
            if (trim((string) ($activite['description'] ?? '')) !== '') {
                $tex .= '  \\par {\\small ' . echapperLatexLignes((string) $activite['description']) . "}\n";
            }
        }
        $tex .= "\\end{itemize}\n\n";
    }

    return $tex . "\\end{document}\n";
}

// archive zip pour les docx et xlsx

// crée un zip à partir d'une liste de fichiers
function creerZip(array $fichiers): string
{
    $corps = '';
    $annuaire = '';
    $nombre = 0;
    $dateDos = 33; // 01/01/1980 : la date de l'archive n'a pas d'importance ici.

    foreach ($fichiers as $nom => $contenu) {
        $nom = (string) $nom;
        $contenu = (string) $contenu;
        $crc = crc32($contenu);
        $taille = strlen($contenu);

        $methode = 0;
        $donnees = $contenu;
        $compresse = function_exists('gzdeflate') ? gzdeflate($contenu, 9) : false;
        if ($compresse !== false && strlen($compresse) < $taille) {
            $methode = 8;
            $donnees = $compresse;
        }

        $decalage = strlen($corps);
        $corps .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $methode, 0, $dateDos, $crc, strlen($donnees), $taille, strlen($nom), 0)
            . $nom . $donnees;
        $annuaire .= pack('V', 0x02014b50) . pack('vvvvvv', 20, 20, 0x0800, $methode, 0, $dateDos)
            . pack('VVV', $crc, strlen($donnees), $taille) . pack('vvvvv', strlen($nom), 0, 0, 0, 0)
            . pack('VV', 0, $decalage) . $nom;
        $nombre++;
    }

    return $corps . $annuaire . pack('VvvvvVVv', 0x06054b50, 0, 0, $nombre, $nombre, strlen($annuaire), strlen($corps), 0);
}

// texte sûr pour un fichier XML
function xmlTexte(string $texte): string
{
    return htmlspecialchars(nettoyerTexteExport($texte), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// bouts de XML qui reviennent dans tous les fichiers
const XML_ENTETE = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
const XML_RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
const XML_PAQUET_RELATIONS = 'http://schemas.openxmlformats.org/package/2006/relationships';

// Word

// texte d'un paragraphe Word avec une ligne par run
function wordTexte(string $texte, string $proprietes = ''): string
{
    $runs = '';
    foreach (explode("\n", nettoyerTexteExport($texte)) as $i => $ligne) {
        $runs .= '<w:r>' . ($proprietes !== '' ? '<w:rPr>' . $proprietes . '</w:rPr>' : '')
            . ($i > 0 ? '<w:br/>' : '')
            . '<w:t xml:space="preserve">' . xmlTexte($ligne) . '</w:t></w:r>';
    }
    return $runs;
}

// paragraphe Word
function wordParagraphe(string $contenu, string $style = ''): string
{
    return '<w:p>' . ($style !== '' ? '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' : '') . $contenu . '</w:p>';
}

// graphique Word du nombre d'activités par rubrique
function graphiqueRubriquesXml(array $comptes): string
{
    $libelles = array_keys($comptes);
    $valeurs = array_values($comptes);
    $fin = count($comptes) + 1;

    $categories = '';
    $nombres = '';
    foreach ($libelles as $i => $libelle) {
        $categories .= '<c:pt idx="' . $i . '"><c:v>' . xmlTexte((string) $libelle) . '</c:v></c:pt>';
        $nombres .= '<c:pt idx="' . $i . '"><c:v>' . (int) $valeurs[$i] . '</c:v></c:pt>';
    }
    $nb = count($comptes);

    return XML_ENTETE
        . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart"'
        . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="' . XML_RELATIONS . '">'
        . '<c:roundedCorners val="0"/>'
        . '<c:chart>'
        . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1200" b="1"/></a:pPr>'
        . '<a:r><a:rPr lang="fr-FR" sz="1200" b="1"/><a:t>Activités par rubrique</a:t></a:r></a:p></c:rich></c:tx>'
        . '<c:overlay val="0"/></c:title>'
        . '<c:autoTitleDeleted val="0"/>'
        . '<c:plotArea><c:layout/>'
        . '<c:barChart><c:barDir val="bar"/><c:grouping val="clustered"/><c:varyColors val="0"/>'
        . '<c:ser><c:idx val="0"/><c:order val="0"/>'
        . '<c:tx><c:strRef><c:f>Sheet1!$B$1</c:f><c:strCache><c:ptCount val="1"/><c:pt idx="0"><c:v>Activités</c:v></c:pt></c:strCache></c:strRef></c:tx>'
        . '<c:spPr><a:solidFill><a:srgbClr val="1D4F91"/></a:solidFill></c:spPr>'
        . '<c:invertIfNegative val="0"/>'
        . '<c:dLbls><c:dLblPos val="outEnd"/><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/>'
        . '<c:showSerName val="0"/><c:showPercent val="0"/><c:showBubbleSize val="0"/></c:dLbls>'
        . '<c:cat><c:strRef><c:f>Sheet1!$A$2:$A$' . $fin . '</c:f><c:strCache><c:ptCount val="' . $nb . '"/>' . $categories . '</c:strCache></c:strRef></c:cat>'
        . '<c:val><c:numRef><c:f>Sheet1!$B$2:$B$' . $fin . '</c:f><c:numCache><c:formatCode>General</c:formatCode><c:ptCount val="' . $nb . '"/>' . $nombres . '</c:numCache></c:numRef></c:val>'
        . '</c:ser>'
        . '<c:gapWidth val="60"/><c:axId val="111111111"/><c:axId val="222222222"/></c:barChart>'
        . '<c:catAx><c:axId val="111111111"/><c:scaling><c:orientation val="maxMin"/></c:scaling><c:delete val="0"/><c:axPos val="l"/>'
        . '<c:numFmt formatCode="General" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
        . '<c:crossAx val="222222222"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/><c:noMultiLvlLbl val="0"/></c:catAx>'
        . '<c:valAx><c:axId val="222222222"/><c:scaling><c:orientation val="minMax"/><c:min val="0"/></c:scaling><c:delete val="0"/><c:axPos val="b"/>'
        . '<c:majorGridlines/><c:numFmt formatCode="0" sourceLinked="0"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
        . '<c:crossAx val="111111111"/><c:crosses val="max"/><c:crossBetween val="between"/><c:majorUnit val="1"/></c:valAx>'
        . '</c:plotArea>'
        . '<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/>'
        . '</c:chart></c:chartSpace>';
}

// styles du document Word
function stylesWordXml(): string
{
    $style = function (string $id, string $nom, string $contenu, string $base = 'Normal', bool $perso = false): string {
        return '<w:style w:type="paragraph"' . ($perso ? ' w:customStyle="1"' : '') . ' w:styleId="' . $id . '">'
            . '<w:name w:val="' . $nom . '"/><w:basedOn w:val="' . $base . '"/><w:next w:val="Normal"/><w:qFormat/>' . $contenu . '</w:style>';
    };

    return XML_ENTETE
        . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>'
        . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="fr-FR"/></w:rPr></w:rPrDefault>'
        . '<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
        . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
        . $style('Title', 'Title', '<w:pPr><w:pBdr><w:bottom w:val="single" w:sz="18" w:space="4" w:color="111111"/></w:pBdr>'
            . '<w:spacing w:before="240" w:after="240"/><w:jc w:val="center"/></w:pPr>'
            . '<w:rPr><w:b/><w:caps/><w:sz w:val="32"/><w:szCs w:val="32"/></w:rPr>')
        . $style('Subtitle', 'Subtitle', '<w:pPr><w:spacing w:after="60"/></w:pPr><w:rPr><w:color w:val="1D4F91"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr>')
        . $style('Heading1', 'heading 1', '<w:pPr><w:keepNext/><w:spacing w:before="360" w:after="120"/><w:outlineLvl w:val="0"/></w:pPr>'
            . '<w:rPr><w:b/><w:color w:val="1D4F91"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr>')
        . $style('Heading2', 'heading 2', '<w:pPr><w:keepNext/><w:spacing w:before="240" w:after="60"/><w:outlineLvl w:val="1"/></w:pPr>'
            . '<w:rPr><w:b/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr>')
        . $style('Introduction', 'Introduction', '<w:pPr><w:jc w:val="both"/></w:pPr>', 'Normal', true)
        . $style('Activite', 'Activité', '<w:pPr><w:keepNext/><w:spacing w:before="60" w:after="0"/><w:ind w:left="284"/></w:pPr>', 'Normal', true)
        . $style('Description', 'Description', '<w:pPr><w:spacing w:after="60"/><w:ind w:left="567"/></w:pPr>'
            . '<w:rPr><w:color w:val="444444"/><w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr>', 'Normal', true)
        . '</w:styles>';
}

// document Word avec le même contenu que le PDF
function contenuDocx(array $activites, array $contexte): string
{
    $structure = structureRapport($activites, $contexte);

    // titres et introduction
    $corps = wordParagraphe(wordTexte('Suivi des activités', '<w:b/>'), 'Subtitle')
        . wordParagraphe(wordTexte($structure['sous_titre']), 'Subtitle')
        . wordParagraphe(wordTexte($structure['titre']), 'Title');
    foreach ($structure['introduction'] as $paragraphe) {
        $corps .= wordParagraphe(wordTexte($paragraphe), 'Introduction');
    }

    // nombre d'activités par rubrique pour le graphique
    $comptes = [];
    foreach ($structure['rubriques'] as $rubrique => $activitesDeLaRubrique) {
        $comptes[(string) $rubrique] = count($activitesDeLaRubrique);
    }

    $corps .= wordParagraphe(wordTexte('Activités confirmées sur la période : ' . compterActivitesExport($structure['nombre'])), 'Heading1');
    if ($structure['nombre'] === 0 && !$comptes) {
        $corps .= wordParagraphe(wordTexte('Aucune activité confirmée sur cette période.', '<w:i/>'));
    }

    $avecGraphique = $comptes !== [];
    if ($avecGraphique) {
        // hauteur du graphique selon le nombre de rubriques
        $hauteur = (int) (max(5.0, min(16.0, 3.0 + 0.8 * count($comptes))) * 360000);
        $corps .= '<w:p><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="5760000" cy="' . $hauteur . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="1" name="Graphique 1" descr="Nombre d\'activités par rubrique"/><wp:cNvGraphicFramePr/>'
            . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
            . '<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:r="' . XML_RELATIONS . '" r:id="rId2"/>'
            . '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }

    // une partie par rubrique
    foreach ($structure['rubriques'] as $rubrique => $activitesDeLaRubrique) {
        $corps .= wordParagraphe(wordTexte($rubrique . ' (' . count($activitesDeLaRubrique) . ')'), 'Heading2');
        if (!$activitesDeLaRubrique) {
            $corps .= wordParagraphe(wordTexte('Aucune activité dans cette rubrique.', '<w:i/>'), 'Activite');
            continue;
        }
        foreach ($activitesDeLaRubrique as $activite) {
            $corps .= wordParagraphe(
                wordTexte((string) $activite['titre'], '<w:b/>')
                . wordTexte(' (' . natureActiviteExport($activite) . '), ' . dateFr($activite['date_activite'])),
                'Activite'
            );
            if (trim((string) ($activite['description'] ?? '')) !== '') {
                $corps .= wordParagraphe(wordTexte((string) $activite['description']), 'Description');
            }
        }
    }

    // le fichier principal en A4
    $document = XML_ENTETE
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:r="' . XML_RELATIONS . '">'
        . '<w:body>' . $corps
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
        . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="709" w:footer="709" w:gutter="0"/></w:sectPr>'
        . '</w:body></w:document>';

    // fichiers techniques obligatoires d'un docx
    $contentTypes = XML_ENTETE
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
        . ($avecGraphique ? '<Override PartName="/word/charts/chart1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>' : '')
        . '</Types>';

    $fichiers = [
        '[Content_Types].xml' => $contentTypes,
        '_rels/.rels' => XML_ENTETE . '<Relationships xmlns="' . XML_PAQUET_RELATIONS . '">'
            . '<Relationship Id="rId1" Type="' . XML_RELATIONS . '/officeDocument" Target="word/document.xml"/></Relationships>',
        'word/document.xml' => $document,
        'word/styles.xml' => stylesWordXml(),
        'word/_rels/document.xml.rels' => XML_ENTETE . '<Relationships xmlns="' . XML_PAQUET_RELATIONS . '">'
            . '<Relationship Id="rId1" Type="' . XML_RELATIONS . '/styles" Target="styles.xml"/>'
            . ($avecGraphique ? '<Relationship Id="rId2" Type="' . XML_RELATIONS . '/chart" Target="charts/chart1.xml"/>' : '')
            . '</Relationships>',
    ];
    if ($avecGraphique) {
        $fichiers['word/charts/chart1.xml'] = graphiqueRubriquesXml($comptes);
    }

    return creerZip($fichiers);
}

// Excel

// lettre de colonne Excel
function lettreColonneXlsx(int $indice): string
{
    return chr(ord('A') + $indice);
}

// cellule texte donc jamais de formule même avec un =
function celluleTexteXlsx(string $reference, string $texte, int $style = 0): string
{
    return '<c r="' . $reference . '" t="inlineStr"' . ($style > 0 ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">'
        . xmlTexte($texte) . '</t></is></c>';
}

// date en numéro de série Excel ou null
function numeroSerieExcel(string $date): ?int
{
    $jour = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10), new DateTimeZone('UTC'));
    if ($jour === false || $jour->format('Y-m-d') !== substr($date, 0, 10)) {
        return null;
    }
    return (int) (new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC')))->diff($jour)->format('%r%a');
}

// classeur Excel avec une ligne par activité
function contenuXlsx(array $activites): string
{
    $entetes = ['Date', 'Titre', 'Type', 'Nature', 'Statut', 'Description', 'Participation'];
    $largeurs = [12, 40, 24, 14, 12, 60, 28];

    $lignes = '<row r="1">';
    foreach ($entetes as $i => $entete) {
        $lignes .= celluleTexteXlsx(lettreColonneXlsx($i) . '1', $entete, 1);
    }
    $lignes .= '</row>';

    $numero = 1;
    foreach ($activites as $activite) {
        $numero++;
        $date = (string) $activite['date_activite'];
        $serie = numeroSerieExcel($date);
        $cellules = [
            $serie !== null ? '<c r="A' . $numero . '" s="2"><v>' . $serie . '</v></c>' : celluleTexteXlsx('A' . $numero, $date),
            celluleTexteXlsx('B' . $numero, (string) $activite['titre']),
            celluleTexteXlsx('C' . $numero, (string) ($activite['type_libelle'] ?? '')),
            celluleTexteXlsx('D' . $numero, $activite['est_collective'] ? 'Collective' : 'Individuelle'),
            celluleTexteXlsx('E' . $numero, ucfirst((string) $activite['statut'])),
            celluleTexteXlsx('F' . $numero, (string) ($activite['description'] ?? ''), 3),
            celluleTexteXlsx('G' . $numero, libelleParticipation($activite)),
        ];
        $lignes .= '<row r="' . $numero . '">' . implode('', $cellules) . '</row>';
    }

    $colonnes = '';
    foreach ($largeurs as $i => $largeur) {
        $colonnes .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $largeur . '" customWidth="1"/>';
    }

    $feuille = XML_ENTETE
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:G' . $numero . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $colonnes . '</cols>'
        . '<sheetData>' . $lignes . '</sheetData></worksheet>';

    $styles = XML_ENTETE
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="left" vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    return creerZip([
        '[Content_Types].xml' => XML_ENTETE . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => XML_ENTETE . '<Relationships xmlns="' . XML_PAQUET_RELATIONS . '">'
            . '<Relationship Id="rId1" Type="' . XML_RELATIONS . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => XML_ENTETE . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="' . XML_RELATIONS . '">'
            . '<sheets><sheet name="Activités" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => XML_ENTETE . '<Relationships xmlns="' . XML_PAQUET_RELATIONS . '">'
            . '<Relationship Id="rId1" Type="' . XML_RELATIONS . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . XML_RELATIONS . '/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $feuille,
    ]);
}

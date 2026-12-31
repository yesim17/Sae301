<?php
// views/Rapport/pdf.php
// page HTML que Dompdf transforme en PDF
$personnel = $contexte['personnel'];
$gabarit = $contexte['gabarit'];
$annexe = annexeDuGabarit($gabarit);
// prénom puis nom d'usage ou nom
$nomAffiche = trim(
    ($personnel['prenom'] ?? '') . ' ' . (($personnel['nom_usage'] ?? '') ?: ($personnel['nom'] ?? ''))
);
$statut = trim((string) ($personnel['statut'] ?? ''));
$nombreActivites = count($activites);

// une année ou deux années dans le titre
$anneeDebut = substr($contexte['date_debut'], 0, 4);
$anneeFin = substr($contexte['date_fin'], 0, 4);
$annees = $anneeDebut === $anneeFin ? $anneeDebut : $anneeDebut . ' - ' . $anneeFin;

// un gabarit de la base s'affiche tel quel
// seule la mise en page du code est traduite
$deLaBase = isset($gabarit['annexe_definition']);

// texte de l'annexe de la base ou traduit
$texteAnnexe = fn (string $champ): string => $deLaBase
    ? (string) ($annexe[$champ] ?? '')
    : t('rapport.annexe.' . (string) ($gabarit['annexe'] ?? '') . '.' . $champ);

if ($annexe !== null) {
    // annexe avec ses rubriques même vides
    $titre = $texteAnnexe('titre');
    $sousTitre = t('rapport.pdf.sous_titre_annexe');
    $rubriques = rubriquesAnnexe($annexe, $activites);
} else {
    // rapport simple avec une rubrique par type
    $titre = t('rapport.pdf.titre_rapport', ['%annees%' => $annees]);
    $sousTitre = t('rapport.pdf.sous_titre_rapport');
    $rubriques = [];
    foreach ($activites as $activite) {
        $type = trim((string) ($activite['type_libelle'] ?? '')) ?: RUBRIQUE_AUTRES;
        $rubriques[$type][] = $activite;
    }
    // rubrique Autres à la fin
    uksort($rubriques, function (string $a, string $b): int {
        return [$a === RUBRIQUE_AUTRES, mb_strtolower($a, 'UTF-8')] <=> [$b === RUBRIQUE_AUTRES, mb_strtolower($b, 'UTF-8')];
    });
}

// nature de l'activité avec ma place
$nature = function (array $activite): string {
    if (!$activite['est_collective']) {
        return t('rapport.pdf.nature_individuelle');
    }
    if ($activite['est_declarant'] ?? true) {
        return t('rapport.pdf.nature_collective');
    }
    $role = trim((string) ($activite['role_participation'] ?? ''));
    return $role !== ''
        ? t('rapport.pdf.nature_coparticipant', ['%role%' => $role])
        : t('rapport.pdf.nature_coparticipant_sans_role');
};

// les rubriques du code sont traduites mais pas les types de la base
$libelleRubrique = function (string $rubrique) use ($annexe, $deLaBase): string {
    if (($annexe !== null && !$deLaBase) || $rubrique === RUBRIQUE_AUTRES) {
        return t('rapport.rubrique.' . $rubrique);
    }
    return $rubrique;
};

$pluriel = fn (int $n, string $cleSingulier, string $clePluriel): string
    => t($n > 1 ? $clePluriel : $cleSingulier, ['%nombre%' => $n]);
?>
<!doctype html>
<html lang="<?= e(langueCourante()) ?>">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 16mm 18mm 22mm; }
        body { font-family: Helvetica, "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.35; color: #111; }
        p { margin: 0 0 3mm; }

        .marque { font-size: 13pt; font-weight: bold; color: #1d4f91; margin: 0; }
        .marque-sous-titre { font-size: 8pt; color: #1d4f91; margin: 0; }

        .titre { margin: 12mm 0 9mm 36%; padding-bottom: 1.5mm; border-bottom: 2.5pt solid #111;
                 text-align: center; font-size: 15pt; font-weight: bold; text-transform: uppercase; }

        .introduction { text-align: justify; margin-bottom: 8mm; }

        table.sommaire { width: 100%; border-collapse: collapse; }
        .sommaire td { padding: 0.8mm 0; vertical-align: top; }
        .sommaire tr { page-break-inside: avoid; }
        .sommaire td.droite { width: 26mm; text-align: right; white-space: nowrap; }
        .rubrique td { padding-top: 3mm; font-weight: bold; }
        .element td.libelle { padding-left: 5mm; }
        .nature { font-size: 8.5pt; color: #555; }
        .element td.vide { color: #777; font-style: italic; }
        .description { margin-top: 0.5mm; padding-left: 3.5mm; font-size: 8.5pt; color: #444; }

        /* le numéro de page est ajouté après par contenuPdf */
        .pied { position: fixed; bottom: -13mm; left: 0; right: 0; font-size: 7.5pt; color: #1d4f91; }
    </style>
</head>
<body>
<?php // pied de page répété sur chaque page ?>
<div class="pied"><strong><?= e(t('app.titre')) ?></strong> - <?= e(t('rapport.pdf.document_genere', ['%date%' => dateFr(date('Y-m-d'))])) ?></div>

<p class="marque"><?= e(t('app.titre')) ?></p>
<p class="marque-sous-titre"><?= e($sousTitre) ?></p>

<div class="titre"><?= e($titre) ?></div>

<div class="introduction">
    <?php if ($annexe !== null): ?>
        <p><?= e($texteAnnexe('objet')) ?></p>
        <p>
            <?= e(t('rapport.pdf.annexe_intro')) ?> <strong><?= e($nomAffiche) ?></strong><?= $statut !== '' ? ', ' . e($statut) . ',' : '' ?>
            <?= e(t('rapport.pdf.periode_titre', [
                '%debut%' => dateFr($contexte['date_debut']),
                '%fin%' => dateFr($contexte['date_fin']),
                '%statut%' => $gabarit['statut_requis'],
            ])) ?>
        </p>
    <?php else: ?>
        <p>
            <?= e(t('rapport.pdf.rapport_intro')) ?> <strong><?= e($nomAffiche) ?></strong><?= $statut !== '' ? ', ' . e($statut) . ',' : '' ?>
            <?= e(t('rapport.pdf.periode', [
                '%debut%' => dateFr($contexte['date_debut']),
                '%fin%' => dateFr($contexte['date_fin']),
            ])) ?>
            <?= e(t('rapport.pdf.gabarit_utilise', [
                '%gabarit%' => $gabarit['libelle'],
                '%statut%' => $gabarit['statut_requis'],
            ])) ?>
        </p>
        <?php if (trim((string) ($gabarit['description'] ?? '')) !== ''): ?>
            <p><strong><?= e(t('rapport.pdf.annexe_liee')) ?></strong> <?= e($gabarit['description']) ?>.</p>
        <?php endif; ?>
    <?php endif; ?>
    <p><?= e(t('rapport.pdf.contenu')) ?></p>
</div>

<?php // sommaire avec chaque rubrique et ses activités ?>
<table class="sommaire">
    <tr class="rubrique">
        <td><?= e(t('rapport.pdf.rubrique_confirmees')) ?></td>
        <td class="droite"><?= e($pluriel($nombreActivites, 'rapport.pdf.nombre_activite', 'rapport.pdf.nombre_activites')) ?></td>
    </tr>
    <?php if ($nombreActivites === 0): ?>
        <tr class="element">
            <td class="libelle">&gt; <?= e(t('rapport.pdf.aucune_activite_periode')) ?></td>
            <td class="droite"></td>
        </tr>
    <?php endif; ?>

    <?php foreach ($rubriques as $rubrique => $activitesDeLaRubrique): ?>
        <tr class="rubrique">
            <td>- <?= e($libelleRubrique((string) $rubrique)) ?></td>
            <td class="droite"><?= count($activitesDeLaRubrique) ?></td>
        </tr>
        <?php if (!$activitesDeLaRubrique): ?>
            <tr class="element">
                <td class="libelle vide">&gt; <?= e(t('rapport.pdf.aucune_activite_rubrique')) ?></td>
                <td class="droite"></td>
            </tr>
        <?php endif; ?>
        <?php foreach ($activitesDeLaRubrique as $activite): ?>
            <tr class="element">
                <td class="libelle">
                    &gt; <?= e($activite['titre']) ?>
                    <span class="nature">(<?= e($nature($activite)) ?>)</span>
                    <?php if (trim((string) ($activite['description'] ?? '')) !== ''): ?>
                        <div class="description"><?= nl2br(e($activite['description'])) ?></div>
                    <?php endif; ?>
                </td>
                <td class="droite"><?= e(dateFr($activite['date_activite'])) ?></td>
            </tr>
        <?php endforeach; ?>
    <?php endforeach; ?>
</table>
</body>
</html>

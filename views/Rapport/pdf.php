<?php
// views/Rapport/pdf.php
// Gabarit HTML converti en PDF par Dompdf. Variables : $activites, $contexte.
// Mise en page de rapport administratif : titre souligné, introduction justifiée, puis les activités
// présentées comme un sommaire (une rubrique par type, la date alignée à droite).
$personnel = $contexte['personnel'];
$gabarit = $contexte['gabarit'];
$nomAffiche = trim(
    ($personnel['prenom'] ?? '') . ' ' . (($personnel['nom_usage'] ?? '') ?: ($personnel['nom'] ?? ''))
);
$statut = trim((string) ($personnel['statut'] ?? ''));
$nombreActivites = count($activites);

$anneeDebut = substr($contexte['date_debut'], 0, 4);
$anneeFin = substr($contexte['date_fin'], 0, 4);
$annees = $anneeDebut === $anneeFin ? $anneeDebut : $anneeDebut . ' – ' . $anneeFin;

// Regroupement par type, rubriques par ordre alphabétique ; les activités sans type viennent en dernier.
// Dans chaque rubrique, l'ordre chronologique de la requête est conservé.
$sansType = 'Autres activités';
$rubriques = [];
foreach ($activites as $activite) {
    $type = trim((string) ($activite['type_libelle'] ?? '')) ?: $sansType;
    $rubriques[$type][] = $activite;
}
uksort($rubriques, function (string $a, string $b) use ($sansType): int {
    return [$a === $sansType, mb_strtolower($a, 'UTF-8')] <=> [$b === $sansType, mb_strtolower($b, 'UTF-8')];
});

$pluriel = fn (int $n, string $mot): string => $n . ' ' . $mot . ($n > 1 ? 's' : '');
?>
<!doctype html>
<html lang="fr">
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
        .description { margin-top: 0.5mm; padding-left: 3.5mm; font-size: 8.5pt; color: #444; }

        /* Le numéro « Page X / Y » est ajouté à droite du pied par contenuPdf(), une fois le rendu terminé. */
        .pied { position: fixed; bottom: -13mm; left: 0; right: 0; font-size: 7.5pt; color: #1d4f91; }
    </style>
</head>
<body>
<div class="pied"><strong>Suivi des activités</strong> — Rapport généré le <?= e(dateFr(date('Y-m-d'))) ?></div>

<p class="marque">Suivi des activités</p>
<p class="marque-sous-titre">Rapport individuel des personnels</p>

<div class="titre">Rapport d'activités <?= e($annees) ?></div>

<div class="introduction">
    <p>
        Le présent rapport retrace les activités de <strong><?= e($nomAffiche) ?></strong><?= $statut !== '' ? ', ' . e($statut) . ',' : '' ?>
        pour la période du <?= e(dateFr($contexte['date_debut'])) ?> au <?= e(dateFr($contexte['date_fin'])) ?>.
        Il est établi selon le gabarit «&nbsp;<?= e($gabarit['libelle']) ?>&nbsp;» réservé au statut
        «&nbsp;<?= e($gabarit['statut_requis']) ?>&nbsp;». Seules les activités confirmées y figurent&nbsp;: les brouillons
        non soumis en sont exclus.
    </p>
    <?php if (trim((string) ($gabarit['description'] ?? '')) !== ''): ?>
        <p><strong>Annexe liée au statut&nbsp;:</strong> <?= e($gabarit['description']) ?>.</p>
    <?php endif; ?>
</div>

<table class="sommaire">
    <tr class="rubrique">
        <td>— Activités confirmées sur la période</td>
        <td class="droite"><?= e($pluriel($nombreActivites, 'activité')) ?></td>
    </tr>
    <?php if ($nombreActivites === 0): ?>
        <tr class="element">
            <td class="libelle">&gt; Aucune activité confirmée sur cette période.</td>
            <td class="droite"></td>
        </tr>
    <?php endif; ?>

    <?php foreach ($rubriques as $type => $activitesDuType): ?>
        <tr class="rubrique">
            <td>— <?= e($type) ?></td>
            <td class="droite"><?= count($activitesDuType) ?></td>
        </tr>
        <?php foreach ($activitesDuType as $activite): ?>
            <tr class="element">
                <td class="libelle">
                    &gt; <?= e($activite['titre']) ?>
                    <span class="nature">(<?= $activite['est_collective'] ? 'collective' : 'individuelle' ?>)</span>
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

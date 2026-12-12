<div class="titre-page">
    <h1><?= e(t('comparaison.titre')) ?></h1>
</div>
<p class="aide"><?= e(t('comparaison.aide')) ?></p>

<?php foreach ($erreurs as $texte): ?>
    <div class="message message-erreur" role="alert"><?= e($texte) ?></div>
<?php endforeach; ?>
<?php foreach ($alertes as $texte): ?>
    <div class="message message-alerte" role="status"><?= e($texte) ?></div>
<?php endforeach; ?>

<?php if (!$campagnes): ?>
    <div class="carte vide" role="status">
        <p><strong><?= e(t('comparaison.aucune_campagne')) ?></strong></p>
    </div>
<?php else: ?>
    <form class="carte" method="get" action="index.php">
        <input type="hidden" name="page" value="comparaison">
        <div class="grille-champs">
            <div class="champ">
                <label for="entite"><?= e(t('comparaison.niveau')) ?> <span class="requis">*</span></label>
                <select id="entite" name="entite" required>
                    <?php foreach ($entites as $choix): ?>
                        <option value="<?= (int) $choix['id'] ?>"<?= $idEntite === (int) $choix['id'] ? ' selected' : '' ?>>
                            <?= e(t('comparaison.option_entite', ['%type%' => t('tableau.type.' . $choix['type_entite']), '%nom%' => $choix['nom']])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="a"><?= e(t('comparaison.periode_a')) ?> <span class="requis">*</span></label>
                <select id="a" name="a" required>
                    <option value=""><?= e(t('comparaison.choisir_campagne')) ?></option>
                    <?php foreach ($campagnes as $campagne): ?>
                        <option value="<?= (int) $campagne['id'] ?>"<?= $idA === (int) $campagne['id'] ? ' selected' : '' ?>>
                            <?= e($campagne['titre']) ?> (<?= e(dateFr($campagne['date_debut'])) ?> → <?= e(dateFr($campagne['date_fin'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="b"><?= e(t('comparaison.periode_b')) ?> <span class="requis">*</span></label>
                <select id="b" name="b" required>
                    <option value=""><?= e(t('comparaison.choisir_campagne')) ?></option>
                    <?php foreach ($campagnes as $campagne): ?>
                        <option value="<?= (int) $campagne['id'] ?>"<?= $idB === (int) $campagne['id'] ? ' selected' : '' ?>>
                            <?= e($campagne['titre']) ?> (<?= e(dateFr($campagne['date_debut'])) ?> → <?= e(dateFr($campagne['date_fin'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton" name="comparer" value="1"><?= e(t('comparaison.comparer')) ?></button>
        </div>
    </form>
<?php endif; ?>

<?php if ($insuffisant): ?>
    <div class="carte vide" role="status">
        <p><strong><?= e(t('comparaison.insuffisant_titre')) ?></strong> <?= e(t('comparaison.insuffisant_texte')) ?></p>
    </div>
<?php elseif ($resultat !== null): ?>
    <?php $opts = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT; ?>
    <section class="carte">
        <h2><?= e(t('comparaison.graphique_titre')) ?></h2>
        <p class="aide">
            <?= e(t('comparaison.resume', [
                '%type%' => t('tableau.type.' . $resultat['entite']['type_entite']),
                '%entite%' => $resultat['entite']['nom'],
                '%titre_a%' => $resultat['a']['titre'],
                '%total_a%' => (int) $resultat['total_a'],
                '%titre_b%' => $resultat['b']['titre'],
                '%total_b%' => (int) $resultat['total_b'],
            ])) ?>
        </p>
        <canvas id="graphique" height="110"></canvas>
        <div class="actions-formulaire">
            <button type="button" class="bouton" id="export-png"><?= e(t('comparaison.exporter_png')) ?></button>
        </div>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        const types = <?= json_encode($resultat['types'], $opts) ?>;
        const serieA = <?= json_encode($resultat['serie_a'], $opts) ?>;
        const serieB = <?= json_encode($resultat['serie_b'], $opts) ?>;
        const nomA = <?= json_encode($resultat['a']['titre'], $opts) ?>;
        const nomB = <?= json_encode($resultat['b']['titre'], $opts) ?>;
        const texteCouleurPleine = <?= json_encode(t('comparaison.legende_pleine'), $opts) ?>;
        const texteCouleurClaire = <?= json_encode(t('comparaison.legende_claire'), $opts) ?>;
        const texteAxeX = <?= json_encode(t('comparaison.axe_x'), $opts) ?>;
        const texteAxeY = <?= json_encode(t('comparaison.axe_y'), $opts) ?>;
        const nomFichier = <?= json_encode(t('comparaison.nom_fichier'), $opts) ?>;

        // Une couleur par type d'activité : la période A en couleur pleine, la B en version claire
        const palette = ['#1c5fb4', '#e69a00', '#2ec27e', '#c01c28', '#813d9c', '#865e3c', '#26a269', '#e01b24'];
        const couleurs = types.map((t, i) => palette[i % palette.length]);
        const couleursClaires = couleurs.map(c => c + '88');

        const graphique = new Chart(document.getElementById('graphique'), {
            type: 'bar',
            data: {
                labels: types,
                datasets: [
                    { label: nomA, data: serieA, backgroundColor: couleurs, borderColor: couleurs, borderWidth: 2 },
                    { label: nomB, data: serieB, backgroundColor: couleursClaires, borderColor: couleurs, borderWidth: 2 }
                ]
            },
            options: {
                animation: false,
                // Barres moyennes : épaisseur plafonnée
                maxBarThickness: 56,
                barPercentage: 0.9,
                categoryPercentage: 0.6,
                plugins: {
                    legend: {
                        labels: {
                            // Légende : A = plein, B = clair (les couleurs identifient les types)
                            generateLabels: function (c) {
                                return [
                                    { text: nomA + ' ' + texteCouleurPleine, fillStyle: '#555', strokeStyle: '#555', lineWidth: 0, datasetIndex: 0 },
                                    { text: nomB + ' ' + texteCouleurClaire, fillStyle: '#bbb', strokeStyle: '#555', lineWidth: 1, datasetIndex: 1 }
                                ];
                            }
                        },
                        onClick: null
                    }
                },
                scales: {
                    x: { title: { display: true, text: texteAxeX } },
                    y: { beginAtZero: true, max: Math.max(...serieA, ...serieB) + 1, ticks: { precision: 0 }, title: { display: true, text: texteAxeY } }
                }
            },
            plugins: [{
                id: 'fondBlanc',
                beforeDraw(c) {
                    const x = c.ctx;
                    x.save();
                    x.globalCompositeOperation = 'destination-over';
                    x.fillStyle = '#fff';
                    x.fillRect(0, 0, c.width, c.height);
                    x.restore();
                }
            }]
        });

        document.getElementById('export-png').addEventListener('click', function () {
            const lien = document.createElement('a');
            lien.href = graphique.toBase64Image('image/png', 1);
            lien.download = nomFichier;
            lien.click();
        });
    </script>
<?php endif; ?>

<style>
    .message-alerte { background: var(--attente-fond); color: var(--attente); }
</style>

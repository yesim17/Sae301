<?php
// US-12 : import des données d'enseignement de l'établissement (administrateur fonctionnel).
// Variables : $erreurs, $imports (historique des imports d'enseignement).
?>
<div class="titre-page">
    <h1>Import des données d'enseignement</h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<section class="carte" aria-labelledby="titre-format">
    <h2 id="titre-format">Fichier attendu</h2>
    <p>Un fichier CSV (séparateur point-virgule ou virgule) de <?= TAILLE_MAX_IMPORT / 1024 / 1024 ?> Mo au maximum.
        Depuis Excel : « Enregistrer sous » puis « CSV ». La première ligne nomme les colonnes :</p>
    <div class="tableau-defilant">
        <table>
            <thead>
            <tr><th scope="col">Colonne</th><th scope="col">Contenu</th><th scope="col">Exemple</th></tr>
            </thead>
            <tbody>
            <tr><td><code>identifiant</code> <span class="requis">*</span></td><td>ORCID, IdHAL, IdRef ou identifiant du laboratoire de l'enseignant</td><td>0000-0002-1825-0097</td></tr>
            <tr><td><code>date</code> <span class="requis">*</span></td><td>Date de l'enseignement (JJ/MM/AAAA ou AAAA-MM-JJ)</td><td>15/01/2026</td></tr>
            <tr><td><code>enseignement</code> <span class="requis">*</span></td><td>Intitulé du cours</td><td>R3.07 SQL dans un langage de programmation</td></tr>
            <tr><td><code>heures</code> <span class="requis">*</span></td><td>Volume horaire</td><td>24,5</td></tr>
            <tr><td><code>type</code></td><td>CM, TD, TP…</td><td>TD</td></tr>
            <tr><td><code>formation</code></td><td>Formation ou groupe</td><td>BUT Informatique 2e année</td></tr>
            </tbody>
        </table>
    </div>
    <p class="aide">Une ligne d'un personnel inexistant est signalée puis ignorée. Le même enseignement (même intitulé,
        type, formation et date) importé une deuxième fois met à jour ses heures au lieu de créer un doublon.</p>
</section>

<section class="carte" aria-labelledby="titre-envoi">
    <h2 id="titre-envoi">Importer un fichier</h2>
    <form method="post" action="<?= e(lien('import-enseignement')) ?>" enctype="multipart/form-data" data-progression novalidate>
        <?= champCsrf() ?>
        <div class="champ">
            <label for="fichier">Fichier CSV <span class="requis">*</span></label>
            <input type="file" id="fichier" name="fichier" accept=".csv,.txt" required
                   <?= isset($erreurs['fichier']) ? 'aria-invalid="true"' : '' ?>>
        </div>
        <progress class="progression-import" max="100" value="0" hidden></progress>
        <p class="aide" data-etat aria-live="polite"></p>
        <button type="submit" class="bouton">Prévisualiser l'import</button>
    </form>
</section>

<section class="carte" aria-labelledby="titre-historique">
    <h2 id="titre-historique">Imports d'enseignement</h2>
    <?php if (!$imports): ?>
        <p>Aucun import pour le moment.</p>
    <?php else: ?>
        <?php require __DIR__ . '/_historique.php'; ?>
    <?php endif; ?>
</section>

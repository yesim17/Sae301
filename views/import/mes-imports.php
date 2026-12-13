<?php
// US-12 : page « Mes imports » du personnel.
// Variables : $identifiants (valeurs du formulaire), $enregistres (identifiants du profil), $erreurs,
// $imports (historique des imports de publications), $activites (activités importées dans le dossier).
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
$exemples = ['orcid' => '0000-0002-1825-0097', 'idhal' => 'jean-dupont', 'idref' => '03181589X'];
// Identifiants déjà enregistrés : chacun permet d'interroger HAL.
$identifiantsHal = [];
foreach ($enregistres as $nom => $valeur) {
    if ($valeur !== null) {
        $identifiantsHal[$nom] = $valeur;
    }
}
?>
<div class="titre-page">
    <h1>Mes imports</h1>
</div>
<p class="aide">Importez vos publications au lieu de les saisir une à une. Rien n'est enregistré avant votre validation :
    vous voyez d'abord ce qui a été trouvé et le rapport des anomalies.</p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<section class="carte" aria-labelledby="titre-identifiants">
    <h2 id="titre-identifiants">Mes identifiants de chercheur</h2>
    <p class="aide">Ils servent à retrouver vos publications dans HAL et à rattacher à votre dossier les données importées
        (publications, enseignements transmis par l'établissement).</p>
    <form method="post" action="<?= e(lien('identifiants-enregistrer')) ?>" novalidate>
        <?= champCsrf() ?>
        <div class="grille-champs">
            <?php foreach (IDENTIFIANTS_CHERCHEUR as $nom => $libelle): ?>
                <div class="champ">
                    <label for="<?= e($nom) ?>"><?= e($libelle) ?></label>
                    <input type="text" id="<?= e($nom) ?>" name="<?= e($nom) ?>" maxlength="100"
                           value="<?= e($identifiants[$nom] ?? '') ?>" placeholder="<?= e($exemples[$nom]) ?>"
                           <?= isset($erreurs[$nom]) ? 'aria-invalid="true"' : '' ?>>
                    <?= $erreurChamp($nom) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="submit" class="bouton">Enregistrer mes identifiants</button>
    </form>
</section>

<section class="carte" aria-labelledby="titre-importer">
    <h2 id="titre-importer">Importer mes publications</h2>

    <h3>Depuis un fichier bibliographique</h3>
    <p class="aide">Fichier BibTeX (.bib) de <?= TAILLE_MAX_IMPORT / 1024 / 1024 ?> Mo au maximum, exporté depuis HAL, Zotero,
        Google Scholar… Types reconnus : @<?= e(implode(', @', array_keys(TYPES_BIBTEX))) ?>.</p>
    <form method="post" action="<?= e(lien('import-publications')) ?>" enctype="multipart/form-data" data-progression>
        <?= champCsrf() ?>
        <div class="champ">
            <label for="fichier">Fichier BibTeX <span class="requis">*</span></label>
            <input type="file" id="fichier" name="fichier" accept=".bib" required>
        </div>
        <progress class="progression-import" max="100" value="0" hidden></progress>
        <p class="aide" data-etat aria-live="polite"></p>
        <button type="submit" class="bouton">Prévisualiser l'import</button>
    </form>

    <h3>Depuis HAL, avec mon identifiant</h3>
    <?php if (!$identifiantsHal): ?>
        <p class="aide">Enregistrez d'abord votre ORCID, votre IdHAL ou votre IdRef ci-dessus.</p>
    <?php else: ?>
        <form method="post" action="<?= e(lien('import-hal')) ?>" class="actions-formulaire">
            <?= champCsrf() ?>
            <?php foreach ($identifiantsHal as $nom => $valeur): ?>
                <button type="submit" class="bouton bouton-secondaire" name="identifiant" value="<?= e($nom) ?>">
                    Avec mon <?= e(IDENTIFIANTS_CHERCHEUR[$nom]) ?> (<?= e($valeur) ?>)
                </button>
            <?php endforeach; ?>
        </form>
        <p class="aide">Le site interroge HAL : il faut que le serveur ait accès à Internet.</p>
    <?php endif; ?>
</section>

<section class="carte" aria-labelledby="titre-importees">
    <h2 id="titre-importees">Données importées dans mon dossier</h2>
    <p class="aide">Elles arrivent en brouillon : contrôlez-les, complétez-les si besoin, puis soumettez-les depuis
        « Mon dossier ». Attention : un nouvel import de la même donnée remplace ses valeurs.</p>
    <?php if (!$activites): ?>
        <p>Aucune donnée importée pour le moment.</p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                <tr>
                    <th scope="col">Titre</th>
                    <th scope="col">Type</th>
                    <th scope="col">Date</th>
                    <th scope="col">Statut</th>
                    <th scope="col"><span class="visuellement-cache">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($activites as $activite): ?>
                    <tr>
                        <td><a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>"><?= e($activite['titre']) ?></a></td>
                        <td><?= e($activite['type_libelle']) ?></td>
                        <td><?= e(dateFr($activite['date_activite'])) ?></td>
                        <td><span class="badge badge-<?= e($activite['statut']) ?>"><?= e(STATUTS_ACTIVITE[$activite['statut']] ?? $activite['statut']) ?></span></td>
                        <td>
                            <?php if ($activite['statut'] === 'brouillon'): ?>
                                <a href="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>">Compléter</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="carte" aria-labelledby="titre-historique">
    <h2 id="titre-historique">Historique de mes imports</h2>
    <?php if (!$imports): ?>
        <p>Aucun import pour le moment.</p>
    <?php else: ?>
        <?php require __DIR__ . '/_historique.php'; ?>
    <?php endif; ?>
</section>

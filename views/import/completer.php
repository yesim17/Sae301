<?php
// US-12 : le personnel contrôle et complète une activité importée dans son dossier, tant qu'elle est en brouillon.
// Variables : $activite, $valeurs, $erreurs.
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};
?>
<div class="titre-page">
    <h1>Compléter une donnée importée</h1>
    <a href="<?= e(lien('mes-imports')) ?>">Retour à mes imports</a>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>" novalidate>
    <?= champCsrf() ?>
    <p class="aide">Type : <?= e($activite['type_libelle']) ?>. Corrigez ou complétez ce que l'import a apporté,
        puis soumettez l'activité depuis « Mon dossier ». Un nouvel import de la même donnée remplacerait ces valeurs.</p>
    <div class="champ">
        <label for="titre">Titre <span class="requis">*</span></label>
        <input type="text" id="titre" name="titre" maxlength="255" value="<?= e($valeurs['titre']) ?>">
        <?= $erreurChamp('titre') ?>
    </div>
    <div class="champ">
        <label for="date_activite">Date <span class="requis">*</span></label>
        <input type="date" id="date_activite" name="date_activite" value="<?= e($valeurs['date_activite']) ?>">
        <?= $erreurChamp('date_activite') ?>
    </div>
    <div class="champ champ-large">
        <label for="description">Description</label>
        <textarea id="description" name="description" rows="8"><?= e($valeurs['description']) ?></textarea>
        <?= $erreurChamp('description') ?>
    </div>
    <div class="actions-formulaire">
        <button type="submit" class="bouton">Enregistrer</button>
        <a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>">Voir l'activité</a>
    </div>
</form>

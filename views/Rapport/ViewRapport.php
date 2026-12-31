<?php
// views/Rapport/ViewRapport.php
// formulaire du rapport avec la période le gabarit et le format

// message d'erreur d'un champ
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};

// gabarits rangés en deux groupes dans le menu
$groupes = [
    'rapport' => array_filter($gabarits, fn (array $g): bool => empty($g['annexe'])),
    'annexes' => array_filter($gabarits, fn (array $g): bool => !empty($g['annexe'])),
];
?>
<div class="titre-page">
    <h1><?= e(t('rapport.titre')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php // aucun gabarit pour ce statut donc le bouton est grisé ?>
<?php if (!$gabarits): ?>
    <div class="message message-erreur" role="alert">
        <p><?= e(t('rapport.aucun_gabarit', ['%statut%' => moi()['statut'] ?? ''])) ?></p>
    </div>
<?php endif; ?>

<form class="carte" method="post" action="<?= e(lien('generer_rapport')) ?>" novalidate>
    <?= champCsrf() ?>

    <div class="grille-champs">
        <div class="champ">
            <label for="date_debut"><?= e(t('rapport.champ.date_debut')) ?> <span class="requis">*</span></label>
            <input type="date" id="date_debut" name="date_debut" value="<?= e($valeurs['date_debut']) ?>">
            <?= $erreurChamp('date_debut') ?>
        </div>

        <div class="champ">
            <label for="date_fin"><?= e(t('rapport.champ.date_fin')) ?> <span class="requis">*</span></label>
            <input type="date" id="date_fin" name="date_fin" value="<?= e($valeurs['date_fin']) ?>">
            <?= $erreurChamp('date_fin') ?>
        </div>
    </div>

    <div class="champ">
        <?php // rétroactif veut dire gabarit d'un ancien statut ?>
        <label for="gabarit"><?= e(t('rapport.champ.gabarit')) ?> <span class="requis">*</span></label>
        <select id="gabarit" name="gabarit">
            <option value=""><?= e(t('rapport.choisir_gabarit')) ?></option>
            <?php foreach ($groupes as $cleGroupe => $gabaritsDuGroupe): ?>
                <?php if ($gabaritsDuGroupe): ?>
                    <optgroup label="<?= e(t('rapport.groupe.' . $cleGroupe)) ?>">
                        <?php foreach ($gabaritsDuGroupe as $gabarit): ?>
                            <option value="<?= e($gabarit['code']) ?>"<?= $valeurs['gabarit'] === $gabarit['code'] ? ' selected' : '' ?>>
                                <?= e($gabarit['libelle']) ?> - <?= e($gabarit['statut_requis']) ?><?= $gabarit['retroactif'] ? ' ' . e(t('rapport.retroactif')) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endif; ?>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('gabarit') ?>
        <p class="aide"><?= e(t('rapport.aide_gabarit')) ?></p>
    </div>

    <div class="champ">
        <label for="format"><?= e(t('rapport.champ.format')) ?> <span class="requis">*</span></label>
        <select id="format" name="format">
            <?php foreach (FORMATS_EXPORT as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $valeurs['format'] === $code ? ' selected' : '' ?>><?= e(t('rapport.format.' . $code)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('format') ?>
        <p class="aide"><?= e(t('rapport.aide_formats')) ?></p>
    </div>

    <p class="aide"><?= e(t('rapport.aide_contenu')) ?></p>

    <div class="actions-formulaire">
        <button type="submit" class="bouton"<?= !$gabarits ? ' disabled' : '' ?>><?= e(t('rapport.bouton_generer')) ?></button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('activites')) ?>"><?= e(t('rapport.retour_dossier')) ?></a>
    </div>
</form>

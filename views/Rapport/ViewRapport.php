<?php
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};

// Les gabarits de rapport et les annexes de carrière sont présentés en deux groupes.
$groupes = [
        "Rapport d'activités" => array_filter($gabarits, fn (array $g): bool => empty($g['annexe'])),
        'Annexes des dossiers de carrière' => array_filter($gabarits, fn (array $g): bool => !empty($g['annexe'])),
];
?>
<div class="titre-page">
    <h1>Générer mon rapport d'activités</h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php if (!$gabarits): ?>
    <div class="message message-erreur" role="alert">
        <p>
            Aucun gabarit ne correspond à votre statut (<?= e(moi()['statut'] ?? '') ?>).
            Contactez un administrateur fonctionnel pour vérifier les gabarits disponibles.
        </p>
    </div>
<?php endif; ?>

<form class="carte" method="post" action="<?= e(lien('generer_rapport')) ?>" novalidate>
    <?= champCsrf() ?>

    <div class="grille-champs">
        <div class="champ">
            <label for="date_debut">Date de début <span class="requis">*</span></label>
            <input type="date" id="date_debut" name="date_debut" value="<?= e($valeurs['date_debut']) ?>">
            <?= $erreurChamp('date_debut') ?>
        </div>

        <div class="champ">
            <label for="date_fin">Date de fin <span class="requis">*</span></label>
            <input type="date" id="date_fin" name="date_fin" value="<?= e($valeurs['date_fin']) ?>">
            <?= $erreurChamp('date_fin') ?>
        </div>
    </div>

    <div class="champ">
        <label for="gabarit">Gabarit et annexes <span class="requis">*</span></label>
        <select id="gabarit" name="gabarit">
            <option value="">Choisir un gabarit</option>
            <?php foreach ($groupes as $libelleGroupe => $gabaritsDuGroupe): ?>
                <?php if ($gabaritsDuGroupe): ?>
                    <optgroup label="<?= e($libelleGroupe) ?>">
                        <?php foreach ($gabaritsDuGroupe as $gabarit): ?>
                            <option value="<?= e($gabarit['code']) ?>"<?= $valeurs['gabarit'] === $gabarit['code'] ? ' selected' : '' ?>>
                                <?= e($gabarit['libelle']) ?> — <?= e($gabarit['statut_requis']) ?><?= $gabarit['retroactif'] ? ' (statut antérieur, rétroactif)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endif; ?>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('gabarit') ?>
        <p class="aide">
            Seuls les gabarits et l'annexe liés à votre statut sont proposés. Un gabarit de statut antérieur
            reste sélectionnable si la période choisie correspond à ce statut.
        </p>
    </div>

    <div class="champ">
        <label for="format">Format d'export <span class="requis">*</span></label>
        <select id="format" name="format">
            <?php foreach (FORMATS_EXPORT as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $valeurs['format'] === $code ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $erreurChamp('format') ?>
        <p class="aide">
            Le fichier Word reprend le rapport avec un graphique des activités par rubrique, le tableur
            donne une ligne par activité et le fichier LaTeX est prêt à compiler.
        </p>
    </div>

    <p class="aide">
        Le rapport contient vos activités soumises et les activités collectives où votre participation
        est confirmée : les brouillons et les participations en attente ou refusées sont exclus.
    </p>

    <div class="actions-formulaire">
        <button type="submit" class="bouton"<?= !$gabarits ? ' disabled' : '' ?>>Générer et télécharger</button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('activites')) ?>">Retour à mon dossier</a>
    </div>
</form>

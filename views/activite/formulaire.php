<?php
// views/activite/formulaire.php
// formulaire de déclaration individuelle ou collective

// message d'erreur d'un champ
$erreurChamp = function (string $nom) use ($erreurs): string {
    return isset($erreurs[$nom]) ? '<p class="erreur-champ">' . e($erreurs[$nom]) . '</p>' : '';
};

// si l'erreur est seulement sur les co-participants on ouvre leur onglet
$erreursAutres = array_filter(array_keys($erreurs), function ($cle) {
    return strpos($cle, 'participant') !== 0;
});
$ouvrirCoParticipants = $valeurs['mode'] === 'collective' && $erreurs && !$erreursAutres;

// noms des catégories traduits seulement à l'affichage
$categoriesTraduites = [
    'Activités individuelles' => 'activites_individuelles',
    'Publications' => 'publications',
    'Encadrement doctoral' => 'encadrement_doctoral',
    'Contrats et financements' => 'contrats_et_financements',
    'Production technique' => 'production_technique',
    'Rayonnement' => 'rayonnement',
    'Responsabilités' => 'responsabilites',
];
$libelleCategorie = function (string $categorie) use ($categoriesTraduites): string {
    return isset($categoriesTraduites[$categorie])
        ? t('activite.categorie.' . $categoriesTraduites[$categorie])
        : $categorie;
};
?>
<div class="titre-page">
    <h1><?= e(t('activite.formulaire.titre')) ?></h1>
</div>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form id="form-activite" class="carte" method="post" action="<?= e(lien('declarer')) ?>" novalidate
      data-onglet="<?= $ouvrirCoParticipants ? 'co' : 'infos' ?>">
    <?= champCsrf() ?>

    <?php if ($doublons): ?>
        <?php // alerte de doublon
              // un seul bouton valider pour que Entrée ne fusionne pas par erreur ?>
        <div class="message message-attention" role="alert" id="alerte-doublon">
            <p><strong><?= e(t('activite.doublon.titre')) ?></strong></p>
            <p><?= e(t('activite.doublon.explication', ['%jours%' => ECART_JOURS_DOUBLON])) ?></p>
            <fieldset class="choix-doublon">
                <legend><?= e(t('activite.doublon.question')) ?></legend>
                <?php foreach ($doublons as $doublon): ?>
                    <?php if ($doublon['participation_id'] !== null): ?>
                        <p><?= e(t('activite.doublon.deja_participe', ['%titre%' => $doublon['titre'], '%date%' => dateFr($doublon['date_activite']), '%nom%' => nomComplet($doublon)])) ?>
                            <em><?= e(t('activite.doublon.deja_participe_em')) ?></em></p>
                    <?php else: ?>
                        <label>
                            <input type="radio" name="choix_doublon" value="<?= (int) $doublon['id'] ?>">
                            <?= e(t('activite.doublon.rejoindre', ['%titre%' => $doublon['titre'], '%date%' => dateFr($doublon['date_activite']), '%nom%' => nomComplet($doublon)])) ?>
                        </label>
                    <?php endif; ?>
                <?php endforeach; ?>
                <label>
                    <input type="radio" name="choix_doublon" value="creer">
                    <?= e(t('activite.doublon.creer')) ?>
                </label>
            </fieldset>
            <div class="champ">
                <label for="role_fusion"><?= e(t('activite.doublon.role')) ?></label>
                <select id="role_fusion" name="role_fusion">
                    <?php foreach (ROLES_PARTICIPATION as $role): ?>
                        <option value="<?= e($role) ?>"<?= $roleFusion === $role ? ' selected' : '' ?>><?= e($role) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <p class="aide"><?= e(t('activite.doublon.aide')) ?></p>
            <button type="submit" class="bouton"><?= e(t('activite.doublon.valider')) ?></button>
        </div>
    <?php endif; ?>

    <?php // choix individuelle ou collective puis les onglets ?>
    <fieldset class="choix-nature">
        <legend><?= e(t('activite.formulaire.nature_legend')) ?></legend>
        <label><input type="radio" name="mode" value="individuelle"<?= $valeurs['mode'] === 'individuelle' ? ' checked' : '' ?>> <?= e(t('activite.nature.individuelle')) ?></label>
        <label><input type="radio" name="mode" value="collective"<?= $valeurs['mode'] === 'collective' ? ' checked' : '' ?>> <?= e(t('activite.nature.collective')) ?></label>
    </fieldset>

    <div class="onglets" role="tablist" aria-label="<?= e(t('activite.formulaire.sections')) ?>">
        <button type="button" role="tab" id="onglet-infos" aria-controls="panneau-infos" aria-selected="true"><?= e(t('activite.formulaire.onglet_infos')) ?></button>
        <button type="button" role="tab" id="onglet-co" aria-controls="panneau-co" aria-selected="false"
                <?= $valeurs['mode'] === 'collective' ? '' : 'disabled' ?>><?= e(t('activite.formulaire.onglet_co')) ?></button>
    </div>

    <?php // onglet des infos de l'activité ?>
    <div id="panneau-infos" role="tabpanel" aria-labelledby="onglet-infos">
        <div class="champ">
            <label for="type_activite_id"><?= e(t('activite.formulaire.type_activite')) ?> <span class="requis">*</span></label>
            <select id="type_activite_id" name="type_activite_id">
                <option value=""><?= e(t('activite.formulaire.choisir_catalogue')) ?></option>
                <?php // data-collectif sert à app.js pour filtrer les types en mode collective ?>
                <?php foreach (typesParCategorie($types) as $categorie => $typesDeLaCategorie): ?>
                    <optgroup label="<?= e($libelleCategorie($categorie)) ?>">
                        <?php foreach ($typesDeLaCategorie as $type): ?>
                            <option value="<?= (int) $type['id'] ?>"<?= !empty($type['est_collectif']) ? ' data-collectif="1"' : '' ?><?= $valeurs['type_activite_id'] === (int) $type['id'] ? ' selected' : '' ?>><?= e($type['libelle']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
            <?= $erreurChamp('type_activite_id') ?>
        </div>

        <div class="champ">
            <label for="titre"><?= e(t('activite.colonne.titre')) ?> <span class="requis">*</span></label>
            <input type="text" id="titre" name="titre" maxlength="255" value="<?= e($valeurs['titre']) ?>">
            <?= $erreurChamp('titre') ?>
        </div>

        <div class="champ">
            <label for="date_activite"><?= e(t('activite.colonne.date')) ?> <span class="requis">*</span></label>
            <input type="date" id="date_activite" name="date_activite" value="<?= e($valeurs['date_activite']) ?>">
            <?= $erreurChamp('date_activite') ?>
        </div>

        <div class="champ">
            <label for="structure_id"><?= e(t('activite.detail.structure')) ?></label>
            <select id="structure_id" name="structure_id">
                <option value=""><?= e(t('activite.commun.aucune')) ?></option>
                <?php foreach ($structures as $structure): ?>
                    <option value="<?= (int) $structure['id'] ?>"<?= $valeurs['structure_id'] === (int) $structure['id'] ? ' selected' : '' ?>><?= e($structure['nom']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $erreurChamp('structure_id') ?>
        </div>

        <?php
        // on affiche seulement les champs du type choisi
        // les autres sont désactivés donc pas envoyés
        $typesInput = ['texte' => 'text', 'nombre' => 'number', 'date' => 'date'];
        ?>
        <?php foreach ($types as $type): ?>
            <?php $champs = champsDuType($type); ?>
            <?php $choisi = $valeurs['type_activite_id'] === (int) $type['id']; ?>
            <?php if ($champs): ?>
                <div class="champs-type" data-champs-type="<?= (int) $type['id'] ?>"<?= $choisi ? '' : ' hidden' ?>>
                    <?php foreach ($champs as $nom => $champ): ?>
                        <?php $id = 'specifique-' . (int) $type['id'] . '-' . $nom; ?>
                        <div class="champ">
                            <label for="<?= e($id) ?>">
                                <?= e(libelleChampType($type['code'], $nom, $champ)) ?>
                                <?php if ($champ['obligatoire']): ?><span class="requis">*</span><?php endif; ?>
                            </label>
                            <input id="<?= e($id) ?>" name="specifiques[<?= e($nom) ?>]"
                                   type="<?= $typesInput[$champ['format']] ?? 'text' ?>"
                                   <?= $champ['format'] === 'nombre' ? 'min="0" step="any"' : ($champ['format'] === 'texte' ? 'maxlength="500"' : '') ?>
                                   value="<?= e($choisi ? ($valeurs['specifiques'][$nom] ?? '') : '') ?>"<?= $choisi ? '' : ' disabled' ?>>
                            <?php if ($choisi): ?><?= $erreurChamp('specifique_' . $nom) ?><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="champ">
            <label for="description"><?= e(t('activite.detail.description')) ?></label>
            <textarea id="description" name="description" rows="4"><?= e($valeurs['description']) ?></textarea>
        </div>
    </div>

    <?php // onglet des co-participants ?>
    <div id="panneau-co" role="tabpanel" aria-labelledby="onglet-co" hidden>
        <p class="aide"><?= e(t('activite.formulaire.aide_participants')) ?></p>
        <?= $erreurChamp('participants') ?>

        <div id="liste-participants">
            <?php foreach ($valeurs['participants'] as $index => $ligne): ?>
                <?php $erreurLigne = $erreurs['participant_' . $index] ?? ''; ?>
                <?php require __DIR__ . '/_ligne_participant.php'; ?>
            <?php endforeach; ?>
        </div>
        <button type="button" id="ajouter-participant" class="bouton bouton-secondaire"
                data-prochain="<?= count($valeurs['participants']) ?>"><?= e(t('activite.formulaire.ajouter_participant')) ?></button>

        <?php // ligne vide que app.js copie ?>
        <template id="modele-participant">
            <?php
            $index = '__i__';
            $ligne = ['personnel_id' => 0, 'role' => ''];
            $erreurLigne = '';
            require __DIR__ . '/_ligne_participant.php';
            ?>
        </template>
    </div>

    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= e(t('activite.formulaire.enregistrer')) ?></button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('activites')) ?>"><?= e(t('activite.formulaire.annuler')) ?></a>
    </div>
</form>

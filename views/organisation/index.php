<?php
// views/organisation/index.php
// organigramme du labo avec les responsables
?>
<div class="titre-page">
    <h1><?= e(t('organisation.titre')) ?></h1>
</div>

<section class="carte" aria-labelledby="titre-arbre">
    <h2 id="titre-arbre"><?= e(t('organisation.arbre_titre')) ?></h2>
    <?php if (!$arbre): ?>
        <p class="aide"><?= e(t('organisation.arbre_vide')) ?></p>
    <?php else: ?>
        <?php // organigramme avec le labo en haut puis les départements puis les groupes ?>
        <div class="organigramme">
            <ul>
                <?php foreach ($arbre as $laboratoire): ?>
                    <li>
                        <?php $entite = $laboratoire; require __DIR__ . '/entite.php'; ?>
                        <?php if ($laboratoire['enfants']): ?>
                            <ul>
                                <?php foreach ($laboratoire['enfants'] as $departement): ?>
                                    <li>
                                        <?php $entite = $departement; require __DIR__ . '/entite.php'; ?>
                                        <?php if ($departement['enfants']): ?>
                                            <ul>
                                                <?php foreach ($departement['enfants'] as $groupe): ?>
                                                    <li><?php $entite = $groupe; require __DIR__ . '/entite.php'; ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <p class="aide"><?= e(t('organisation.aide_profils')) ?></p>
</section>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php // ajout d'une entité ?>
<form class="carte" method="post" action="<?= e(lien('organisation')) ?>" novalidate>
    <?= champCsrf() ?>
    <h2><?= e(t('organisation.ajouter_titre')) ?></h2>
    <div class="champ">
        <label for="nom"><?= e(t('organisation.champ_nom')) ?> <span class="requis">*</span></label>
        <input type="text" id="nom" name="nom" maxlength="150" value="<?= e($valeurs['nom']) ?>">
        <?php if (isset($erreurs['nom'])): ?><p class="erreur-champ"><?= e($erreurs['nom']) ?></p><?php endif; ?>
    </div>
    <div class="champ">
        <label for="type_entite"><?= e(t('organisation.champ_type')) ?> <span class="requis">*</span></label>
        <select id="type_entite" name="type_entite">
            <?php foreach (array_keys(TYPES_ENTITE) as $code): ?>
                <option value="<?= e($code) ?>"<?= $valeurs['type_entite'] === $code ? ' selected' : '' ?>><?= e(t('organisation.type.' . $code)) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($erreurs['type_entite'])): ?><p class="erreur-champ"><?= e($erreurs['type_entite']) ?></p><?php endif; ?>
    </div>
    <div class="champ">
        <label for="parent_id"><?= e(t('organisation.champ_parent')) ?></label>
        <select id="parent_id" name="parent_id">
            <option value="0"><?= e(t('organisation.aucun_parent')) ?></option>
            <?php foreach ($parents as $parent): ?>
                <option value="<?= (int) $parent['id'] ?>"<?= $valeurs['parent_id'] === (int) $parent['id'] ? ' selected' : '' ?>>
                    <?= e(t('organisation.entite_format', [
                        '%type%' => t('organisation.type.' . $parent['type_entite']),
                        '%nom%' => $parent['nom'],
                    ])) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="aide"><?= e(t('organisation.aide_parent')) ?></p>
        <?php if (isset($erreurs['parent_id'])): ?><p class="erreur-champ"><?= e($erreurs['parent_id']) ?></p><?php endif; ?>
    </div>
    <div class="actions-formulaire">
        <button type="submit" class="bouton"><?= e(t('organisation.ajouter')) ?></button>
    </div>
</form>

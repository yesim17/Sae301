<?php
// US-04 : organisation du laboratoire, affichée en arbre (laboratoire > départements > groupes),
// avec les responsables en cours de chaque entité. Chaque ligne de l'arbre est affichée par la petite vue entite.php.
?>
<div class="titre-page">
    <h1>Organisation du laboratoire</h1>
</div>

<section class="carte" aria-labelledby="titre-arbre">
    <h2 id="titre-arbre">Laboratoire, départements et groupes</h2>
    <?php if (!$arbre): ?>
        <p class="aide">L'organisation n'est pas encore créée : commencez par le laboratoire.</p>
    <?php else: ?>
        <?php // Trois niveaux : le laboratoire, ses départements, puis les groupes de chaque département. ?>
        <ul class="arbre">
            <?php foreach ($arbre as $laboratoire): ?>
                <li><?php $entite = $laboratoire; require __DIR__ . '/entite.php'; ?>
                    <?php if ($laboratoire['enfants']): ?>
                        <ul class="arbre">
                            <?php foreach ($laboratoire['enfants'] as $departement): ?>
                                <li><?php $entite = $departement; require __DIR__ . '/entite.php'; ?>
                                    <?php if ($departement['enfants']): ?>
                                        <ul class="arbre">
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
    <?php endif; ?>
    <p class="aide">Les personnels sont rattachés aux groupes, et reçoivent leurs responsabilités, depuis leur fiche (page « Profils »).</p>
</section>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form class="carte" method="post" action="<?= e(lien('organisation')) ?>" novalidate>
    <?= champCsrf() ?>
    <h2>Ajouter une entité</h2>
    <div class="champ">
        <label for="nom">Nom <span class="requis">*</span></label>
        <input type="text" id="nom" name="nom" maxlength="150" value="<?= e($valeurs['nom']) ?>">
        <?php if (isset($erreurs['nom'])): ?><p class="erreur-champ"><?= e($erreurs['nom']) ?></p><?php endif; ?>
    </div>
    <div class="champ">
        <label for="type_entite">Type <span class="requis">*</span></label>
        <select id="type_entite" name="type_entite">
            <?php foreach (TYPES_ENTITE as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $valeurs['type_entite'] === $code ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($erreurs['type_entite'])): ?><p class="erreur-champ"><?= e($erreurs['type_entite']) ?></p><?php endif; ?>
    </div>
    <div class="champ">
        <label for="parent_id">Rattachée à</label>
        <select id="parent_id" name="parent_id">
            <option value="0">Aucune (pour le laboratoire)</option>
            <?php foreach ($parents as $parent): ?>
                <option value="<?= (int) $parent['id'] ?>"<?= $valeurs['parent_id'] === (int) $parent['id'] ? ' selected' : '' ?>>
                    <?= e(TYPES_ENTITE[$parent['type_entite']] . ' : ' . $parent['nom']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="aide">Un département se place sous le laboratoire, un groupe sous un département.</p>
        <?php if (isset($erreurs['parent_id'])): ?><p class="erreur-champ"><?= e($erreurs['parent_id']) ?></p><?php endif; ?>
    </div>
    <div class="actions-formulaire">
        <button type="submit" class="bouton">Ajouter</button>
    </div>
</form>

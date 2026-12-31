<?php
// views/tableau/index.php
// tableau de bord du responsable
$entite = $tableau['entite'];
// type du périmètre avec et sans majuscule
$typeEntiteMaj = t('tableau.type.' . $entite['type_entite']);
$typeEntite = mb_strtolower($typeEntiteMaj, 'UTF-8');
// ce qu'est une ligne du tableau
$cleLigne = ['LABORATOIRE' => 'departement', 'DEPARTEMENT' => 'groupe', 'GROUPE' => 'personnel'][$entite['type_entite']];
$libelleLignes = t('tableau.ligne.' . $cleLigne);
$lignesAuPluriel = t('tableau.lignes.' . $cleLigne);
// écart entre la somme des lignes et le total
// une activité partagée compte deux fois dans la somme mais une fois dans le total
$ecartActivites = $tableau['somme']['total'] - $tableau['total']['total'];
$ecartEffectif = $tableau['somme']['effectif'] - $tableau['total']['effectif'];
$vide = $tableau['total']['effectif'] === 0;

// position de chaque colonne dans le formulaire
$positions = [];
foreach ($reglages['colonnes'] as $rang => $colonne) {
    $positions[$colonne] = $rang + 1;
}
$suivante = count($positions);
foreach (array_keys(COLONNES_TABLEAU_BORD) as $colonne) {
    if (!isset($positions[$colonne])) {
        $suivante++;
        $positions[$colonne] = $suivante;
    }
}
asort($positions);

// en-tête qui trie la colonne
$enTete = function (string $cle, string $libelle) use ($reglages): string {
    $active = $reglages['tri'] === $cle;
    $triAria = $active ? ($reglages['sens'] === 'ASC' ? 'ascending' : 'descending') : 'none';
    $fleche = $active ? ($reglages['sens'] === 'ASC' ? ' ▲' : ' ▼') : '';
    $classe = $cle === 'nom' ? '' : ' class="colonne-nombre"';
    return '<th scope="col"' . $classe . ' aria-sort="' . $triAria . '">'
        . '<button type="submit" class="bouton-tri" name="tri" value="' . e($cle) . '">'
        . e($libelle) . '<span aria-hidden="true">' . $fleche . '</span></button></th>';
};
?>
<div class="titre-page">
    <h1><?= e(t('tableau.titre')) ?></h1>
</div>
<p class="aide"><?= e(t('tableau.aide')) ?></p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<?php // tout est dans un seul formulaire ?>
<form method="post" action="<?= e(lien('tableau-de-bord')) ?>" novalidate>
    <?= champCsrf() ?>

    <section class="carte" aria-labelledby="titre-filtres">
        <h2 id="titre-filtres"><?= e(t('tableau.filtres_titre')) ?></h2>
        <div class="grille-champs">
            <div class="champ">
                <label for="debut"><?= e(t('tableau.du')) ?></label>
                <input type="date" id="debut" name="debut" value="<?= e($reglages['debut']) ?>"
                       <?= isset($erreurs['periode']) ? 'aria-invalid="true"' : '' ?>>
            </div>
            <div class="champ">
                <label for="fin"><?= e(t('tableau.au')) ?></label>
                <input type="date" id="fin" name="fin" value="<?= e($reglages['fin']) ?>"
                       <?= isset($erreurs['periode']) ? 'aria-invalid="true"' : '' ?>>
            </div>
            <div class="champ">
                <label for="entite"><?= e(t('tableau.perimetre')) ?></label>
                <select id="entite" name="entite">
                    <?php foreach ($entites as $choix): ?>
                        <option value="<?= (int) $choix['id'] ?>"<?= (int) $choix['id'] === (int) $reglages['entite_id'] ? ' selected' : '' ?>>
                            <?= e(t('tableau.type.' . $choix['type_entite']) . ' - ' . $choix['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if (isset($erreurs['periode'])): ?><p class="erreur-champ"><?= e($erreurs['periode']) ?></p><?php endif; ?>
        <button type="submit" class="bouton"><?= e(t('tableau.afficher')) ?></button>
    </section>

    <?php // les quatre chiffres principaux ?>
    <ul class="indicateurs" aria-label="<?= e(t('tableau.indicateurs_aria', ['%type%' => $typeEntite, '%nom%' => $entite['nom']])) ?>">
        <li class="indicateur"><span class="chiffre"><?= $tableau['total']['effectif'] ?></span> <?= e(t('tableau.effectif')) ?></li>
        <li class="indicateur"><span class="chiffre"><?= count($tableau['entrees']) ?></span> <?= e(t('tableau.entrees_nb')) ?></li>
        <li class="indicateur"><span class="chiffre"><?= count($tableau['sorties']) ?></span> <?= e(t('tableau.sorties_nb')) ?></li>
        <li class="indicateur"><span class="chiffre"><?= $tableau['total']['total'] ?></span> <?= e(t('tableau.activites_nb')) ?></li>
    </ul>

    <?php if ($vide): ?>
        <div class="message message-attention" role="status">
            <p><?= e(t('tableau.vide')) ?></p>
        </div>
    <?php endif; ?>

    <?php // tableau des volumes avec la somme et le total ?>
    <section class="carte" aria-labelledby="titre-volumes">
        <h2 id="titre-volumes"><?= e(t('tableau.volumes_titre')) ?> - <?= e($entite['nom']) ?></h2>
        <p class="aide"><?= e(t('tableau.volumes_aide', [
            '%lignes%' => mb_strtolower($libelleLignes, 'UTF-8'),
            '%debut%' => dateFr($reglages['debut']),
            '%fin%' => dateFr($reglages['fin']),
        ])) ?></p>
        <div class="tableau-defilant">
            <table class="tableau-bord">
                <thead>
                <tr>
                    <?= $enTete('nom', $libelleLignes) ?>
                    <?php foreach ($reglages['colonnes'] as $colonne): ?>
                        <?= $enTete($colonne, t('tableau.colonne_nom.' . $colonne)) ?>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php if (!$lignes): ?>
                    <tr><td colspan="<?= count($reglages['colonnes']) + 1 ?>"><?= e(t('tableau.aucune_ligne')) ?></td></tr>
                <?php endif; ?>
                <?php foreach ($lignes as $ligne): ?>
                    <tr>
                        <th scope="row"><?= e($ligne['nom']) ?></th>
                        <?php foreach ($reglages['colonnes'] as $colonne): ?>
                            <td class="colonne-nombre"><?= (int) $ligne[$colonne] ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <?php if ($ecartActivites > 0 || $ecartEffectif > 0): ?>
                    <tr class="ligne-somme">
                        <th scope="row"><?= e(t('tableau.somme_sous_totaux')) ?></th>
                        <?php foreach ($reglages['colonnes'] as $colonne): ?>
                            <td class="colonne-nombre"><?= (int) $tableau['somme'][$colonne] ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endif; ?>
                <tr class="ligne-total">
                    <th scope="row"><?= e(t('tableau.total_perimetre', ['%type%' => $typeEntite])) ?> <span class="precision">(<?= e(t('tableau.comptage_unique')) ?>)</span></th>
                    <?php foreach ($reglages['colonnes'] as $colonne): ?>
                        <td class="colonne-nombre"><?= (int) $tableau['total'][$colonne] ?></td>
                    <?php endforeach; ?>
                </tr>
                </tfoot>
            </table>
        </div>

        <?php // explication de l'écart ?>
        <h3><?= e(t('tableau.pourquoi')) ?></h3>
        <?php if ($ecartActivites === 0 && $ecartEffectif === 0): ?>
            <p><?= e(t('tableau.ecart_nul', ['%lignes%' => $lignesAuPluriel])) ?></p>
        <?php endif; ?>
        <?php if ($ecartActivites > 0): ?>
            <p><?= e(t('tableau.ecart_activites', [
                '%somme%' => (int) $tableau['somme']['total'],
                '%total%' => (int) $tableau['total']['total'],
                '%nb%' => count($tableau['activites_partagees']),
                '%lignes%' => $lignesAuPluriel,
            ])) ?></p>
            <ul>
                <?php foreach ($tableau['activites_partagees'] as $partagee): ?>
                    <li><a href="<?= e(lien('activite', ['id' => $partagee['id']])) ?>"><?= e($partagee['titre']) ?></a>
                        (<?= e(dateFr($partagee['date_activite'])) ?>) : <?= e(implode(', ', $partagee['lignes'])) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($ecartEffectif > 0): ?>
            <p><?= e(t('tableau.ecart_personnes', [
                '%nb%' => count($tableau['personnes_partagees']),
                '%lignes%' => $lignesAuPluriel,
            ])) ?></p>
        <?php endif; ?>
    </section>

    <div class="grille-deux">
        <section class="carte" aria-labelledby="titre-statuts">
            <h2 id="titre-statuts"><?= e(t('tableau.effectifs_statut')) ?></h2>
            <p class="aide"><?= e(t('tableau.statut_au', ['%date%' => dateFr(min($reglages['fin'], date('Y-m-d')))])) ?></p>
            <table>
                <thead><tr><th scope="col"><?= e(t('tableau.statut')) ?></th><th scope="col" class="colonne-nombre"><?= e(t('tableau.personnels')) ?></th></tr></thead>
                <tbody>
                <?php if (!$tableau['statuts']): ?>
                    <tr><td><?= e(t('tableau.aucun_personnel')) ?></td><td class="colonne-nombre">0</td></tr>
                <?php endif; ?>
                <?php foreach ($tableau['statuts'] as $statut => $nombre): ?>
                    <tr><td><?= e($statut) ?></td><td class="colonne-nombre"><?= (int) $nombre ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr class="ligne-total"><th scope="row"><?= e(t('tableau.total')) ?></th><td class="colonne-nombre"><?= $tableau['total']['effectif'] ?></td></tr>
                </tfoot>
            </table>
        </section>

        <section class="carte" aria-labelledby="titre-mouvements">
            <h2 id="titre-mouvements"><?= e(t('tableau.entrees_sorties')) ?></h2>
            <p class="aide"><?= e(t('tableau.entree_sortie_aide')) ?></p>
            <h3><?= e(t('tableau.entrees_titre', ['%nb%' => count($tableau['entrees'])])) ?></h3>
            <?php if (!$tableau['entrees']): ?>
                <p><?= e(t('tableau.aucune_entree')) ?></p>
            <?php else: ?>
                <ul>
                    <?php foreach ($tableau['entrees'] as $entree): ?>
                        <li><?= e($entree['nom']) ?>, <?= e(t('tableau.le', ['%date%' => dateFr($entree['date'])])) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <h3><?= e(t('tableau.sorties_titre', ['%nb%' => count($tableau['sorties'])])) ?></h3>
            <?php if (!$tableau['sorties']): ?>
                <p><?= e(t('tableau.aucune_sortie')) ?></p>
            <?php else: ?>
                <ul>
                    <?php foreach ($tableau['sorties'] as $sortie): ?>
                        <li><?= e($sortie['nom']) ?>, <?= e(t('tableau.le', ['%date%' => dateFr($sortie['date'])])) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <?php // personnalisation des colonnes et des membres pris en compte ?>
    <section class="carte" aria-labelledby="titre-personnaliser">
        <h2 id="titre-personnaliser"><?= e(t('tableau.personnaliser')) ?></h2>
        <div class="grille-deux">
            <fieldset>
                <legend><?= e(t('tableau.colonnes_legend')) ?></legend>
                <?php if (isset($erreurs['colonnes'])): ?><p class="erreur-champ"><?= e($erreurs['colonnes']) ?></p><?php endif; ?>
                <table>
                    <thead><tr><th scope="col"><?= e(t('tableau.colonne')) ?></th><th scope="col"><?= e(t('tableau.afficher_colonne')) ?></th><th scope="col"><?= e(t('tableau.ordre')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($positions as $colonne => $position): ?>
                        <tr>
                            <td><?= e(t('tableau.colonne_nom.' . $colonne)) ?></td>
                            <td><input type="checkbox" name="colonnes[]" value="<?= e($colonne) ?>"
                                       aria-label="<?= e(t('tableau.aria_afficher_colonne', ['%colonne%' => t('tableau.colonne_nom.' . $colonne)])) ?>"
                                       <?= in_array($colonne, $reglages['colonnes'], true) ? 'checked' : '' ?>></td>
                            <td><input type="number" class="champ-ordre" name="ordre[<?= e($colonne) ?>]" min="1" max="99"
                                       value="<?= (int) $position ?>"
                                       aria-label="<?= e(t('tableau.aria_position_colonne', ['%colonne%' => t('tableau.colonne_nom.' . $colonne)])) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </fieldset>
            <fieldset>
                <legend><?= e(t('tableau.inclus_legend')) ?></legend>
                <?php if (!$tableau['membres']): ?>
                    <p><?= e(t('tableau.aucun_membre')) ?></p>
                <?php else: ?>
                    <p class="aide"><?= e(t('tableau.inclus_aide')) ?></p>
                    <ul class="liste-cases">
                        <?php foreach ($tableau['membres'] as $membre): ?>
                            <li>
                                <input type="hidden" name="affiches[]" value="<?= (int) $membre['id'] ?>">
                                <label class="case">
                                    <input type="checkbox" name="inclus[]" value="<?= (int) $membre['id'] ?>"<?= $membre['exclu'] ? '' : ' checked' ?>>
                                    <?= e($membre['nom']) ?>
                                    <?php if ($membre['parti_le'] !== null): ?>
                                        <span class="badge badge-sorti"><?= e(t('tableau.sorti_le', ['%date%' => dateFr($membre['parti_le'])])) ?></span>
                                    <?php endif; ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </fieldset>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton"><?= e(t('tableau.recalculer')) ?></button>
            <button type="submit" class="bouton bouton-secondaire" name="reinitialiser" value="1"><?= e(t('tableau.defaut')) ?></button>
        </div>
    </section>
</form>

<?php // rappel de la règle de calcul ?>
<details class="carte">
    <summary><?= e(t('tableau.regle')) ?></summary>
    <ol>
        <li><?= t('tableau.regle_1') ?></li>
        <li><?= t('tableau.regle_2') ?></li>
        <li><?= t('tableau.regle_3') ?></li>
        <li><?= t('tableau.regle_4') ?></li>
    </ol>
</details>

<?php
// US-15 : tableau de bord consolidé du responsable.
// Variables : $entites (périmètre du responsable), $reglages (période, entité, colonnes, tri, exclus),
// $erreurs, $tableau (résultat de tableauDeBord()), $lignes (lignes du tableau, déjà triées).
$entite = $tableau['entite'];
$typeEntite = mb_strtolower(TYPES_ENTITE[$entite['type_entite']], 'UTF-8');
$libelleLignes = $tableau['libelle_lignes'];
$pluriels = ['Département' => 'départements', 'Groupe' => 'groupes', 'Personnel' => 'personnes'];
$lignesAuPluriel = $pluriels[$libelleLignes];
$ecartActivites = $tableau['somme']['total'] - $tableau['total']['total'];
$ecartEffectif = $tableau['somme']['effectif'] - $tableau['total']['effectif'];
$vide = $tableau['total']['effectif'] === 0;

// Position de chaque colonne dans le formulaire : celles affichées d'abord, dans leur ordre, puis les autres.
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

/** En-tête d'une colonne : un bouton qui trie, et l'indication du tri en cours pour les lecteurs d'écran. */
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
    <h1>Tableau de bord</h1>
</div>
<p class="aide">Vue consolidée de votre périmètre sur la période choisie : effectifs, entrées et sorties,
    volumes d'activité par catégorie. Vos réglages sont gardés pour votre prochaine visite.</p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form method="post" action="<?= e(lien('tableau-de-bord')) ?>" novalidate>
    <?= champCsrf() ?>

    <section class="carte" aria-labelledby="titre-filtres">
        <h2 id="titre-filtres">Période et périmètre</h2>
        <div class="grille-champs">
            <div class="champ">
                <label for="debut">Du</label>
                <input type="date" id="debut" name="debut" value="<?= e($reglages['debut']) ?>"
                       <?= isset($erreurs['periode']) ? 'aria-invalid="true"' : '' ?>>
            </div>
            <div class="champ">
                <label for="fin">Au</label>
                <input type="date" id="fin" name="fin" value="<?= e($reglages['fin']) ?>"
                       <?= isset($erreurs['periode']) ? 'aria-invalid="true"' : '' ?>>
            </div>
            <div class="champ">
                <label for="entite">Périmètre</label>
                <select id="entite" name="entite">
                    <?php foreach ($entites as $choix): ?>
                        <option value="<?= (int) $choix['id'] ?>"<?= (int) $choix['id'] === (int) $reglages['entite_id'] ? ' selected' : '' ?>>
                            <?= e(TYPES_ENTITE[$choix['type_entite']] . ' — ' . $choix['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if (isset($erreurs['periode'])): ?><p class="erreur-champ"><?= e($erreurs['periode']) ?></p><?php endif; ?>
        <button type="submit" class="bouton">Afficher</button>
    </section>

    <ul class="indicateurs" aria-label="Indicateurs du <?= e($typeEntite) ?> <?= e($entite['nom']) ?>">
        <li class="indicateur"><span class="chiffre"><?= $tableau['total']['effectif'] ?></span> personnel(s)</li>
        <li class="indicateur"><span class="chiffre"><?= count($tableau['entrees']) ?></span> entrée(s)</li>
        <li class="indicateur"><span class="chiffre"><?= count($tableau['sorties']) ?></span> sortie(s)</li>
        <li class="indicateur"><span class="chiffre"><?= $tableau['total']['total'] ?></span> activité(s)</li>
    </ul>

    <?php if ($vide): ?>
        <div class="message message-attention" role="status">
            <p>Aucun personnel n'est rattaché à ce périmètre sur la période (ou tous sont exclus) :
                tous les indicateurs sont à zéro.</p>
        </div>
    <?php endif; ?>

    <section class="carte" aria-labelledby="titre-volumes">
        <h2 id="titre-volumes">Volumes d'activité par catégorie — <?= e($entite['nom']) ?></h2>
        <p class="aide">Une ligne par <?= e(mb_strtolower($libelleLignes, 'UTF-8')) ?>, du <?= e(dateFr($reglages['debut'])) ?>
            au <?= e(dateFr($reglages['fin'])) ?>. Cliquez sur le titre d'une colonne pour trier ; un deuxième clic inverse l'ordre.</p>
        <div class="tableau-defilant">
            <table class="tableau-bord">
                <thead>
                <tr>
                    <?= $enTete('nom', $libelleLignes) ?>
                    <?php foreach ($reglages['colonnes'] as $colonne): ?>
                        <?= $enTete($colonne, COLONNES_TABLEAU_BORD[$colonne]) ?>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php if (!$lignes): ?>
                    <tr><td colspan="<?= count($reglages['colonnes']) + 1 ?>">Aucune ligne pour ce périmètre.</td></tr>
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
                        <th scope="row">Somme des sous-totaux</th>
                        <?php foreach ($reglages['colonnes'] as $colonne): ?>
                            <td class="colonne-nombre"><?= (int) $tableau['somme'][$colonne] ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endif; ?>
                <tr class="ligne-total">
                    <th scope="row">Total du <?= e($typeEntite) ?> <span class="precision">(comptage unique)</span></th>
                    <?php foreach ($reglages['colonnes'] as $colonne): ?>
                        <td class="colonne-nombre"><?= (int) $tableau['total'][$colonne] ?></td>
                    <?php endforeach; ?>
                </tr>
                </tfoot>
            </table>
        </div>

        <h3>Pourquoi le total n'est pas toujours la somme des lignes</h3>
        <?php if ($ecartActivites === 0 && $ecartEffectif === 0): ?>
            <p>Aucune activité ni aucune personne n'est partagée entre plusieurs <?= e($lignesAuPluriel) ?> :
                le total est égal à la somme des sous-totaux.</p>
        <?php endif; ?>
        <?php if ($ecartActivites > 0): ?>
            <p>La somme des sous-totaux compte <?= (int) $tableau['somme']['total'] ?> activités, le total
                <?= (int) $tableau['total']['total'] ?> : <?= count($tableau['activites_partagees']) ?> activité(s)
                concernent plusieurs <?= e($lignesAuPluriel) ?>. Elles apparaissent dans chacune de leurs lignes,
                mais ne comptent qu'une fois dans le total.</p>
            <ul>
                <?php foreach ($tableau['activites_partagees'] as $partagee): ?>
                    <li><a href="<?= e(lien('activite', ['id' => $partagee['id']])) ?>"><?= e($partagee['titre']) ?></a>
                        (<?= e(dateFr($partagee['date_activite'])) ?>) : <?= e(implode(', ', $partagee['lignes'])) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($ecartEffectif > 0): ?>
            <p><?= count($tableau['personnes_partagees']) ?> personne(s) ont été rattachées à plusieurs
                <?= e($lignesAuPluriel) ?> pendant la période : elles comptent dans chacune de ces lignes,
                mais une seule fois dans l'effectif total.</p>
        <?php endif; ?>
    </section>

    <div class="grille-deux">
        <section class="carte" aria-labelledby="titre-statuts">
            <h2 id="titre-statuts">Effectifs par statut</h2>
            <p class="aide">Statut au <?= e(dateFr(min($reglages['fin'], date('Y-m-d')))) ?>.</p>
            <table>
                <thead><tr><th scope="col">Statut</th><th scope="col" class="colonne-nombre">Personnels</th></tr></thead>
                <tbody>
                <?php if (!$tableau['statuts']): ?>
                    <tr><td>Aucun personnel</td><td class="colonne-nombre">0</td></tr>
                <?php endif; ?>
                <?php foreach ($tableau['statuts'] as $statut => $nombre): ?>
                    <tr><td><?= e($statut) ?></td><td class="colonne-nombre"><?= (int) $nombre ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr class="ligne-total"><th scope="row">Total</th><td class="colonne-nombre"><?= $tableau['total']['effectif'] ?></td></tr>
                </tfoot>
            </table>
        </section>

        <section class="carte" aria-labelledby="titre-mouvements">
            <h2 id="titre-mouvements">Entrées et sorties</h2>
            <p class="aide">Un changement de groupe à l'intérieur du périmètre n'est ni une entrée ni une sortie.</p>
            <h3>Entrées (<?= count($tableau['entrees']) ?>)</h3>
            <?php if (!$tableau['entrees']): ?>
                <p>Aucune entrée sur la période.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($tableau['entrees'] as $entree): ?>
                        <li><?= e($entree['nom']) ?>, le <?= e(dateFr($entree['date'])) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <h3>Sorties (<?= count($tableau['sorties']) ?>)</h3>
            <?php if (!$tableau['sorties']): ?>
                <p>Aucune sortie sur la période.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($tableau['sorties'] as $sortie): ?>
                        <li><?= e($sortie['nom']) ?>, le <?= e(dateFr($sortie['date'])) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <section class="carte" aria-labelledby="titre-personnaliser">
        <h2 id="titre-personnaliser">Personnaliser l'affichage</h2>
        <div class="grille-deux">
            <fieldset>
                <legend>Colonnes affichées et leur ordre</legend>
                <?php if (isset($erreurs['colonnes'])): ?><p class="erreur-champ"><?= e($erreurs['colonnes']) ?></p><?php endif; ?>
                <table>
                    <thead><tr><th scope="col">Colonne</th><th scope="col">Afficher</th><th scope="col">Ordre</th></tr></thead>
                    <tbody>
                    <?php foreach ($positions as $colonne => $position): ?>
                        <tr>
                            <td><?= e(COLONNES_TABLEAU_BORD[$colonne]) ?></td>
                            <td><input type="checkbox" name="colonnes[]" value="<?= e($colonne) ?>"
                                       aria-label="Afficher la colonne <?= e(COLONNES_TABLEAU_BORD[$colonne]) ?>"
                                       <?= in_array($colonne, $reglages['colonnes'], true) ? 'checked' : '' ?>></td>
                            <td><input type="number" class="champ-ordre" name="ordre[<?= e($colonne) ?>]" min="1" max="99"
                                       value="<?= (int) $position ?>"
                                       aria-label="Position de la colonne <?= e(COLONNES_TABLEAU_BORD[$colonne]) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </fieldset>
            <fieldset>
                <legend>Personnels inclus dans les calculs</legend>
                <?php if (!$tableau['membres']): ?>
                    <p>Aucun personnel dans ce périmètre sur la période.</p>
                <?php else: ?>
                    <p class="aide">Décochez une personne pour la retirer des effectifs et des volumes.</p>
                    <ul class="liste-cases">
                        <?php foreach ($tableau['membres'] as $membre): ?>
                            <li>
                                <input type="hidden" name="affiches[]" value="<?= (int) $membre['id'] ?>">
                                <label class="case">
                                    <input type="checkbox" name="inclus[]" value="<?= (int) $membre['id'] ?>"<?= $membre['exclu'] ? '' : ' checked' ?>>
                                    <?= e($membre['nom']) ?>
                                    <?php if ($membre['parti_le'] !== null): ?>
                                        <span class="badge badge-sorti">sorti le <?= e(dateFr($membre['parti_le'])) ?></span>
                                    <?php endif; ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </fieldset>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton">Recalculer et enregistrer</button>
            <button type="submit" class="bouton bouton-secondaire" name="reinitialiser" value="1">Revenir à l'affichage par défaut</button>
        </div>
    </section>
</form>

<details class="carte">
    <summary>Règle de comptage</summary>
    <ol>
        <li>Une personne fait partie d'un groupe pendant les dates de son rattachement (profil du personnel).</li>
        <li>Une activité compte pour un groupe si elle est <strong>soumise</strong>, datée dans la période, et si son
            déclarant ou un participant <strong>qui a confirmé</strong> était rattaché à ce groupe le jour de l'activité.
            Une personne partie garde ainsi ses activités dans le bilan de la période où elle était là.</li>
        <li>Chaque ligne compte chacune de ses activités une fois. Une activité qui concerne plusieurs lignes apparaît
            dans chacune, mais le total du périmètre ne la compte <strong>qu'une seule fois</strong>.
            C'est la même chose pour les personnes rattachées à plusieurs groupes.</li>
        <li>Les brouillons, les participations en attente ou refusées et les personnels décochés ne sont pas comptés.</li>
    </ol>
</details>

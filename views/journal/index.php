

<?php
// Page du journal : qui a fait quoi, quand, et quelle était la valeur précédente.
?>
<div class="titre-page">
    <h1>Journal des actions</h1>
</div>

<p class="aide">
    Chaque création, modification ou suppression est enregistrée automatiquement avec son auteur,
    sa date et la valeur précédente, ainsi que chaque consultation du dossier d'une autre personne.
    Le site ne permet ni de modifier ni de supprimer une entrée : elles sont effacées automatiquement au bout d'un an.
    Seules les <?= (int) LIMITE_AFFICHAGE_JOURNAL ?> entrées les plus récentes sont affichées.
</p>

<form class="filtres carte" method="get" action="index.php">
    <input type="hidden" name="page" value="journal">
    <div class="champ">
        <label for="action">Action</label>
        <select id="action" name="action">
            <option value="">Toutes</option>
            <?php foreach (ACTIONS_JOURNAL as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $filtres['action'] === $code ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label for="objet">Élément</label>
        <select id="objet" name="objet">
            <option value="">Tous</option>
            <?php foreach (OBJETS_JOURNAL as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $filtres['objet'] === $code ? ' selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="actions-filtres">
        <button type="submit" class="bouton">Filtrer</button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('journal')) ?>">Réinitialiser</a>
    </div>
</form>

<?php if (!$entrees): ?>
    <p class="vide carte">Aucune entrée dans le journal.</p>
<?php else: ?>
    <div class="tableau-defilant carte">
        <table>
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Auteur</th>
                    <th scope="col">Action</th>
                    <th scope="col">Élément</th>
                    <th scope="col">Détail</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entrees as $entree): ?>
                    <?php $differences = differencesJournal($entree['valeur_precedente'], $entree['valeur_nouvelle']); ?>
                    <tr>
                        <td class="sans-retour"><?= e(dateHeureFr($entree['date_action'])) ?></td>
                        <td>
                            <?php if ($entree['auteur_id'] === null): ?>
                                <em>Automatique</em>
                            <?php elseif ($entree['prenom'] === null): ?>
                                Profil n° <?= (int) $entree['auteur_id'] ?>
                            <?php else: ?>
                                <?= e(libellePersonnel($entree)) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e(ACTIONS_JOURNAL[$entree['action']] ?? $entree['action']) ?></td>
                        <td>
                            <?= e(OBJETS_JOURNAL[$entree['objet']] ?? $entree['objet']) ?>
                            <?php if ($entree['objet_id'] !== null): ?>
                                <span class="aide">n° <?= (int) $entree['objet_id'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$differences): ?>
                                <span class="aide">—</span>
                            <?php else: ?>
                                <ul class="details-journal">
                                    <?php foreach ($differences as $champ => $valeurs): ?>
                                        <li>
                                            <strong><?= e($champ) ?></strong> :
                                            <?php if ($entree['action'] === 'MODIFICATION'): ?>
                                                <?= e(texteValeurJournal($valeurs['avant'])) ?> → <?= e(texteValeurJournal($valeurs['apres'])) ?>
                                            <?php elseif ($entree['action'] === 'SUPPRESSION'): ?>
                                                <?= e(texteValeurJournal($valeurs['avant'])) ?>
                                            <?php else: ?>
                                                <?= e(texteValeurJournal($valeurs['apres'])) ?>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

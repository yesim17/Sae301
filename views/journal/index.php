<?php
// views/journal/index.php
// journal avec qui a fait quoi et l'ancienne valeur
?>
<div class="titre-page">
    <h1><?= e(t('journal.titre')) ?></h1>
</div>

<p class="aide">
    <?= e(t('journal.aide', ['%limite%' => (int) LIMITE_AFFICHAGE_JOURNAL])) ?>
</p>

<?php // filtres en GET ?>
<form class="filtres carte" method="get" action="index.php">
    <input type="hidden" name="page" value="journal">
    <div class="champ">
        <label for="action"><?= e(t('journal.filtre.action')) ?></label>
        <select id="action" name="action">
            <option value=""><?= e(t('journal.filtre.toutes')) ?></option>
            <?php foreach (ACTIONS_JOURNAL as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $filtres['action'] === $code ? ' selected' : '' ?>><?= e(t('journal.action.' . $code)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label for="objet"><?= e(t('journal.filtre.element')) ?></label>
        <select id="objet" name="objet">
            <option value=""><?= e(t('journal.filtre.tous')) ?></option>
            <?php foreach (OBJETS_JOURNAL as $code => $libelle): ?>
                <option value="<?= e($code) ?>"<?= $filtres['objet'] === $code ? ' selected' : '' ?>><?= e(t('journal.objet.' . $code)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="actions-filtres">
        <button type="submit" class="bouton"><?= e(t('journal.filtre.filtrer')) ?></button>
        <a class="bouton bouton-secondaire" href="<?= e(lien('journal')) ?>"><?= e(t('journal.filtre.reinitialiser')) ?></a>
    </div>
</form>

<?php if (!$entrees): ?>
    <p class="vide carte"><?= e(t('journal.vide')) ?></p>
<?php else: ?>
    <div class="tableau-defilant carte">
        <table>
            <thead>
                <tr>
                    <th scope="col"><?= e(t('journal.colonne.date')) ?></th>
                    <th scope="col"><?= e(t('journal.colonne.auteur')) ?></th>
                    <th scope="col"><?= e(t('journal.colonne.action')) ?></th>
                    <th scope="col"><?= e(t('journal.colonne.element')) ?></th>
                    <th scope="col"><?= e(t('journal.colonne.detail')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entrees as $entree): ?>
                    <?php $differences = differencesJournal($entree['valeur_precedente'], $entree['valeur_nouvelle']); ?>
                    <tr>
                        <td class="sans-retour"><?= e(dateHeureFr($entree['date_action'])) ?></td>
                        <td>
                            <?php // auteur automatique ou supprimé ou son nom ?>
                            <?php if ($entree['auteur_id'] === null): ?>
                                <em><?= e(t('journal.automatique')) ?></em>
                            <?php elseif ($entree['prenom'] === null): ?>
                                <?= e(t('journal.profil_numero', ['%id%' => (int) $entree['auteur_id']])) ?>
                            <?php else: ?>
                                <?= e(libellePersonnel($entree)) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e(t('journal.action.' . $entree['action'])) ?></td>
                        <td>
                            <?= e(t('journal.objet.' . $entree['objet'])) ?>
                            <?php if ($entree['objet_id'] !== null): ?>
                                <span class="aide"><?= e(t('journal.numero', ['%id%' => (int) $entree['objet_id']])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php // champs qui ont changé avec avant et après ?>
                            <?php if (!$differences): ?>
                                <span class="aide">-</span>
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

<div class="titre-page">
    <h1>Correspondance types / rubriques</h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>">Retour au gabarit</a>
</div>

<p class="aide">
    Gabarit : <strong><?= e($gabarit['libelle']) ?></strong> (<?= e($gabarit['code']) ?>).
    Chaque type d'activité est rangé dans une seule rubrique. Un type sans rubrique va dans « <?= e(RUBRIQUE_AUTRES) ?> ».
    Enregistrer crée une nouvelle version, activée tout de suite ; l'ancienne est archivée et reste utilisée pour les bilans
    sur les périodes passées.
</p>

<?php if ($definition === null): ?>
    <section class="carte">
        <p>Ce gabarit n'a pas encore de rubriques. Chargez d'abord un fichier de gabarit depuis la page du gabarit.</p>
    </section>
<?php else: ?>
    <form class="carte" method="post" action="<?= e(lien('gabarit-correspondance', ['id' => $gabarit['id']])) ?>">
        <?= champCsrf() ?>
        <p>
            Version actuelle :
            <?= $definition['version'] !== null ? 'v' . (int) $definition['version'] : "mise en page d'origine" ?>
            (<?= e($definition['titre']) ?>)
        </p>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Type d'activité</th>
                        <th scope="col">Rubrique</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($types as $type): ?>
                    <?php $actuelle = $rubriqueParCode[$type['code']] ?? ''; ?>
                    <tr>
                        <td>
                            <label for="rubrique-<?= (int) $type['id'] ?>"><?= e($type['libelle']) ?></label>
                            <code><?= e($type['code']) ?></code>
                        </td>
                        <td>
                            <select id="rubrique-<?= (int) $type['id'] ?>" name="rubrique[<?= (int) $type['id'] ?>]">
                                <option value=""<?= $actuelle === '' ? ' selected' : '' ?>><?= e(RUBRIQUE_AUTRES) ?> (aucune rubrique)</option>
                                <?php foreach (array_keys($definition['rubriques']) as $libelle): ?>
                                    <option value="<?= e($libelle) ?>"<?= $actuelle === $libelle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="actions-formulaire">
            <button type="submit" class="bouton">Enregistrer (nouvelle version)</button>
        </div>
    </form>
<?php endif; ?>

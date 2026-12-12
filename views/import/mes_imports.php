<div class="titre-page">
    <h1><?= e(t('import.mes_imports_titre')) ?></h1>
</div>
<p class="aide"><?= e(t('import.mes_imports_aide')) ?></p>

<section class="carte">
    <h2><?= e(t('import.identifiants_titre')) ?></h2>
    <p class="aide"><?= e(t('import.identifiants_aide')) ?></p>
    <form method="post" action="<?= e(lien('identifiants-enregistrer')) ?>">
        <?= champCsrf() ?>
        <div class="champ">
            <label for="orcid">ORCID</label>
            <input type="text" id="orcid" name="orcid" value="<?= e($identifiants['orcid'] ?? '') ?>"
                   placeholder="0000-0002-1825-0097">
        </div>
        <div class="champ">
            <label for="idhal">IdHAL</label>
            <input type="text" id="idhal" name="idhal" value="<?= e($identifiants['idhal'] ?? '') ?>"
                   placeholder="jean-dupont">
        </div>
        <div class="champ">
            <label for="idref">IdRef</label>
            <input type="text" id="idref" name="idref" value="<?= e($identifiants['idref'] ?? '') ?>"
                   placeholder="03181589X">
        </div>
        <button type="submit" class="bouton"><?= e(t('import.identifiants_bouton')) ?></button>
    </form>
</section>

<section class="carte">
    <h2><?= e(t('import.bibtex_titre')) ?></h2>
    <p class="aide"><?= e(t('import.bibtex_aide')) ?></p>
    <form method="post" action="<?= e(lien('import-publications')) ?>" enctype="multipart/form-data">
        <?= champCsrf() ?>
        <div class="champ">
            <label for="fichier"><?= e(t('import.fichier_label')) ?></label>
            <input type="file" id="fichier" name="fichier" accept=".bib,.txt,text/plain" required>
        </div>
        <button type="submit" class="bouton"><?= e(t('import.previsualiser_bouton')) ?></button>
    </form>
</section>

<section class="carte">
    <h2><?= e(t('import.hal_titre')) ?></h2>
    <p class="aide"><?= e(t('import.hal_aide')) ?></p>
    <form method="post" action="<?= e(lien('import-hal')) ?>">
        <?= champCsrf() ?>
        <button type="submit" class="bouton bouton-secondaire"><?= e(t('import.hal_bouton')) ?></button>
    </form>
</section>

<section class="carte">
    <h2><?= e(t('import.mes_imports_liste')) ?></h2>
    <?php if (!$imports): ?>
        <p class="aide"><?= e(t('import.aucun_import')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('import.colonne_fichier')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_date')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_statut')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_lignes')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_erreurs')) ?></th>
                        <th scope="col"><span class="visuellement-cache"><?= e(t('import.colonne_actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($imports as $import): ?>
                        <tr>
                            <td><?= e($import['nom_fichier']) ?></td>
                            <td class="sans-retour"><?= e(dateHeureFr($import['cree_le'])) ?></td>
                            <td><span class="badge badge-import-<?= e($import['statut']) ?>"><?= e(t('import.statut.' . $import['statut'])) ?></span></td>
                            <td><?= (int) $import['nb_lignes'] ?></td>
                            <td><?= (int) $import['nb_erreurs'] ?></td>
                            <td><a href="<?= e(lien('import', ['id' => $import['id']])) ?>"><?= e(t('import.action_voir')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="carte">
    <h2><?= e(t('import.activites_importees')) ?></h2>
    <?php if (!$activites): ?>
        <p class="aide"><?= e(t('import.activites_importees_vide')) ?></p>
    <?php else: ?>
        <div class="tableau-defilant">
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('import.colonne_titre')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_date')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_type')) ?></th>
                        <th scope="col"><?= e(t('import.colonne_statut')) ?></th>
                        <th scope="col"><span class="visuellement-cache"><?= e(t('import.colonne_actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activites as $activite): ?>
                        <tr>
                            <td><a href="<?= e(lien('activite', ['id' => $activite['id']])) ?>"><?= e($activite['titre']) ?></a></td>
                            <td class="sans-retour"><?= e(dateFr($activite['date_activite'])) ?></td>
                            <td><?= e($activite['type_libelle'] ?? '') ?></td>
                            <td><span class="badge badge-<?= e($activite['statut']) ?>"><?= e(t('activite.statut.' . $activite['statut'])) ?></span></td>
                            <td>
                                <?php if ($activite['statut'] === 'brouillon'): ?>
                                    <a href="<?= e(lien('import-completer', ['id' => $activite['id']])) ?>"><?= e(t('import.completer_lien')) ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

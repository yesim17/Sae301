<div class="titre-page">
    <h1><?= e(t('import.apercu_titre')) ?> — <?= e($import['nom_fichier']) ?></h1>
</div>

<p class="aide">
    <?= e(t('import.nature.' . $import['nature'])) ?> ·
    <?= e(t('import.apercu_par', ['%nom%' => nomComplet($import), '%date%' => dateHeureFr($import['cree_le'])])) ?>
    <?php if ($import['pour_personnel_id'] !== null): ?>
        · <?= e(t('import.apercu_pour', ['%nom%' => trim($import['pour_prenom'] . ' ' . (($import['pour_nom_usage'] ?? '') ?: $import['pour_nom']))])) ?>
    <?php endif; ?>
    · <?= e(t('import.statut.' . $import['statut'])) ?>
</p>

<section class="carte">
    <h2><?= e(t('import.apercu_resume')) ?></h2>
    <ul class="resume-import">
        <li><?= e(t('import.resume_total', ['%nombre%' => $resume['total']])) ?></li>
        <li><?= e(t('import.resume_creations', ['%nombre%' => $resume['CREATION']])) ?></li>
        <li><?= e(t('import.resume_mises_a_jour', ['%nombre%' => $resume['MISE_A_JOUR']])) ?></li>
        <li><?= e(t('import.resume_identiques', ['%nombre%' => $resume['IDENTIQUE']])) ?></li>
        <li class="resume-avertissements"><?= e(t('import.resume_avertissements', ['%nombre%' => $resume['avertissements']])) ?></li>
        <li class="resume-erreurs"><?= e(t('import.resume_bloquantes', ['%nombre%' => $resume['bloquantes']])) ?></li>
    </ul>
    <p class="aide"><?= e(t('import.apercu_rien_enregistre')) ?></p>

    <?php if ($gerable && $import['statut'] === 'PREVISUALISE'): ?>
        <form method="post" action="<?= e(lien('import-valider', ['id' => $import['id']])) ?>">
            <?= champCsrf() ?>
            <button type="submit" class="bouton"><?= e(t('import.bouton_valider')) ?></button>
        </form>
        <form method="post" action="<?= e(lien('import-abandonner', ['id' => $import['id']])) ?>">
            <?= champCsrf() ?>
            <button type="submit" class="bouton bouton-secondaire"><?= e(t('import.bouton_abandonner')) ?></button>
        </form>
    <?php elseif ($gerable && $import['statut'] === 'VALIDE'): ?>
        <form method="post" action="<?= e(lien('import-annuler', ['id' => $import['id']])) ?>">
            <?= champCsrf() ?>
            <button type="submit" class="bouton bouton-secondaire"><?= e(t('import.bouton_annuler')) ?></button>
        </form>
    <?php endif; ?>
</section>

<section class="carte">
    <h2><?= e(t('import.apercu_lignes')) ?></h2>
    <div class="tableau-defilant">
        <table>
            <thead>
                <tr>
                    <th scope="col"><?= e(t('import.colonne_numero')) ?></th>
                    <th scope="col"><?= e(t('import.colonne_personnel')) ?></th>
                    <th scope="col"><?= e(t('import.colonne_titre')) ?></th>
                    <th scope="col"><?= e(t('import.colonne_date')) ?></th>
                    <th scope="col"><?= e(t('import.colonne_action')) ?></th>
                    <th scope="col"><?= e(t('import.colonne_anomalies')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lignes as $ligne): ?>
                    <?php $classe = $ligne['bloquante'] ? 'ligne-bloquante' : ($ligne['anomalie'] !== null ? 'ligne-avertie' : ''); ?>
                    <tr<?= $classe !== '' ? ' class="' . e($classe) . '"' : '' ?>>
                        <td><?= (int) $ligne['numero'] ?></td>
                        <td>
                            <?php if ($ligne['personnel_id'] !== null): ?>
                                <?= e(nomComplet($ligne)) ?>
                            <?php else: ?>
                                <?= e($ligne['identifiant'] ?? '') ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= e($ligne['titre'] ?? '') ?>
                            <?php if ($ligne['description'] !== null && $ligne['description'] !== ''): ?>
                                <div class="aide"><?= nl2br(e($ligne['description'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="sans-retour"><?= e(dateFr($ligne['date_activite'])) ?></td>
                        <td>
                            <?php if ($ligne['action'] !== null): ?>
                                <span class="badge"><?= e(t('import.action.' . $ligne['action'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ligne['anomalie'] !== null && $ligne['anomalie'] !== ''): ?>
                                <?= nl2br(e($ligne['anomalie'])) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<p class="aide">
    <a href="<?= e(lien($import['nature'] === 'ENSEIGNEMENT' ? 'import-enseignement' : 'mes-imports')) ?>"><?= e(t('import.apercu_retour')) ?></a>
</p>

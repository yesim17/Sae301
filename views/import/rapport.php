<?php
// US-12 : rapport d'un import. Avant validation, c'est la prévisualisation (rien n'est encore enregistré) ;
// ensuite, c'est le compte rendu de ce qui a été fait.
// Variables : $import, $lignes, $resume (nombre de lignes par résultat), $retour (page de la liste des imports).
$statut = $import['statut'];
$resultats = $statut === 'PREVISUALISE'
    ? ['CREATION' => 'Sera ajoutée', 'MISE_A_JOUR' => 'Mettra à jour', 'IDENTIQUE' => 'Déjà à jour']
    : ['CREATION' => 'Ajoutée', 'MISE_A_JOUR' => 'Mise à jour', 'IDENTIQUE' => 'Déjà à jour'];
$aEnregistrer = $resume['CREATION'] + $resume['MISE_A_JOUR'] + $resume['IDENTIQUE'];
?>
<div class="titre-page">
    <h1><?= $statut === 'PREVISUALISE' ? "Prévisualisation de l'import" : "Compte rendu de l'import" ?></h1>
    <a href="<?= e(lien($retour)) ?>">Retour aux imports</a>
</div>

<section class="carte" aria-labelledby="titre-import">
    <h2 id="titre-import"><?= e($import['nom_fichier']) ?></h2>
    <dl class="fiche">
        <div><dt>Nature</dt><dd><?= e(NATURES_IMPORT[$import['nature']]) ?></dd></div>
        <?php if ($import['pour_personnel_id'] !== null): ?>
            <div><dt>Dossier concerné</dt><dd><?= e(trim($import['pour_prenom'] . ' ' . ($import['pour_nom_usage'] ?: $import['pour_nom']))) ?></dd></div>
        <?php endif; ?>
        <div><dt>Importé par</dt><dd><?= e(nomComplet($import)) ?>, le <?= e(dateHeureFr($import['cree_le'])) ?></dd></div>
        <div><dt>Statut</dt><dd><span class="badge badge-import-<?= e($statut) ?>"><?= e(STATUTS_IMPORT[$statut]) ?></span>
            <?php if ($import['valide_le'] !== null): ?> le <?= e(dateHeureFr($import['valide_le'])) ?><?php endif; ?></dd></div>
        <?php if ($import['annule_le'] !== null): ?>
            <div><dt>Annulé le</dt><dd><?= e(dateHeureFr($import['annule_le'])) ?></dd></div>
        <?php endif; ?>
    </dl>

    <ul class="resume-import">
        <li><strong><?= $resume['total'] ?></strong> ligne(s) lue(s)</li>
        <li><strong><?= $resume['CREATION'] ?></strong> <?= $statut === 'PREVISUALISE' ? 'à ajouter' : 'ajoutée(s)' ?></li>
        <li><strong><?= $resume['MISE_A_JOUR'] ?></strong> <?= $statut === 'PREVISUALISE' ? 'à mettre à jour' : 'mise(s) à jour' ?></li>
        <li><strong><?= $resume['IDENTIQUE'] ?></strong> déjà à jour</li>
        <li class="resume-erreurs"><strong><?= $resume['bloquantes'] ?></strong> en erreur (ignorée(s))</li>
        <?php if ($resume['avertissements'] > 0): ?>
            <li class="resume-avertissements"><strong><?= $resume['avertissements'] ?></strong> avec un avertissement</li>
        <?php endif; ?>
    </ul>

    <?php if ($statut === 'PREVISUALISE'): ?>
        <div class="message message-attention" role="status">
            <p>Rien n'est encore enregistré. En validant, seules les lignes sans erreur sont enregistrées, en brouillon,
                dans le dossier du personnel concerné. Les lignes en erreur (en rouge) sont ignorées.</p>
        </div>
        <div class="actions-formulaire">
            <form method="post" action="<?= e(lien('import-valider')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $import['id'] ?>">
                <button type="submit" class="bouton"<?= $aEnregistrer === 0 ? ' disabled' : '' ?>>
                    Valider l'import (<?= $aEnregistrer ?> ligne(s))
                </button>
            </form>
            <form method="post" action="<?= e(lien('import-abandonner')) ?>">
                <?= champCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $import['id'] ?>">
                <button type="submit" class="bouton bouton-secondaire">Abandonner</button>
            </form>
        </div>
    <?php elseif ($statut === 'VALIDE'): ?>
        <form method="post" action="<?= e(lien('import-annuler')) ?>">
            <?= champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $import['id'] ?>">
            <button type="submit" class="bouton bouton-secondaire">Annuler cet import</button>
            <p class="aide">Retire des dossiers les activités ajoutées par cet import et remet les anciennes valeurs
                de celles qu'il a mises à jour. Impossible si la campagne de la période est close.</p>
        </form>
    <?php else: ?>
        <p>Cet import a été annulé : ses données ont été retirées des dossiers.</p>
    <?php endif; ?>
</section>

<section class="carte" aria-labelledby="titre-lignes">
    <h2 id="titre-lignes">Rapport ligne par ligne</h2>
    <p class="aide">N° : numéro de la ligne (CSV) ou de la référence (BibTeX) dans le fichier.</p>
    <div class="tableau-defilant">
        <table>
            <thead>
            <tr>
                <th scope="col">N°</th>
                <th scope="col">Personnel</th>
                <th scope="col">Type</th>
                <th scope="col">Titre</th>
                <th scope="col">Date</th>
                <th scope="col">Résultat</th>
                <th scope="col">Anomalies</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($lignes as $ligne): ?>
                <tr class="<?= $ligne['bloquante'] ? 'ligne-bloquante' : ($ligne['anomalie'] !== null ? 'ligne-avertie' : '') ?>">
                    <td><?= (int) $ligne['numero'] ?></td>
                    <td>
                        <?php if ($ligne['personnel_id'] !== null): ?>
                            <?= e(nomComplet($ligne)) ?>
                        <?php elseif ($ligne['identifiant'] !== null): ?>
                            <?= e($ligne['identifiant']) ?> (inconnu)
                        <?php endif; ?>
                    </td>
                    <td><?= e($ligne['type_libelle']) ?></td>
                    <td><?= e($ligne['titre']) ?></td>
                    <td><?= e(dateFr($ligne['date_activite'])) ?></td>
                    <td>
                        <?php if ($ligne['bloquante']): ?>
                            Ignorée
                        <?php elseif ($ligne['action'] !== null): ?>
                            <?= e($resultats[$ligne['action']]) ?>
                            <?php if ($ligne['activite_id'] !== null && $statut === 'VALIDE'): ?>
                                (<a href="<?= e(lien('activite', ['id' => $ligne['activite_id']])) ?>">voir</a>)
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="texte-libre"><?= e($ligne['anomalie']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

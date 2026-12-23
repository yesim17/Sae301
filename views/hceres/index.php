<h1>Rapport HCERES</h1>

<p>Générez le rapport d'évaluation du laboratoire selon le guide HCERES en vigueur.
    Le rapport est créé en tâche de fond.
    Un lien de téléchargement vous est envoyé par e-mail dès qu'il est prêt.</p>

<?php require __DIR__ . '/../layout/erreurs.php'; ?>

<form method="post" action="<?= e(lien('hceres-demander')) ?>" class="formulaire">
    <?= champCsrf() ?>
    <div class="champ">
        <label for="date_debut">Date de début</label>
        <input type="date" id="date_debut" name="date_debut" value="<?= e($valeurs['date_debut']) ?>" required>
    </div>
    <div class="champ">
        <label for="date_fin">Date de fin</label>
        <input type="date" id="date_fin" name="date_fin" value="<?= e($valeurs['date_fin']) ?>" required>
    </div>
    <button type="submit">Lancer la génération</button>
</form>

<h2>Mes demandes</h2>

<?php if (empty($demandes)): ?>
    <p>Aucune demande pour le moment.</p>
<?php else: ?>
    <table class="tableau">
        <thead>
            <tr>
                <th>Période</th>
                <th>Statut</th>
                <th>Avertissement</th>
                <th>Demandée le</th>
                <th>Téléchargement</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($demandes as $demande): ?>
            <tr>
                <td><?= e(dateFr($demande['date_debut'])) ?> au <?= e(dateFr($demande['date_fin'])) ?></td>
                <td>
                    <?php
                    $libellesStatut = [
                        'en_attente' => 'En attente',
                        'en_cours'   => 'En cours de génération',
                        'pret'       => 'Prêt',
                        'erreur'     => 'Erreur',
                    ];
                    echo e($libellesStatut[$demande['statut']] ?? $demande['statut']);
                    ?>
                </td>
                <td><?= e($demande['avertissement'] ?? '—') ?></td>
                <td><?= e(dateFr($demande['cree_le'])) ?></td>
                <td>
                    <?php if ($demande['statut'] === 'pret'): ?>
                        <a href="<?= e(lien('hceres-telecharger', ['id' => $demande['id']])) ?>">Télécharger</a>
                    <?php elseif ($demande['statut'] === 'erreur'): ?>
                        <span class="erreur"><?= e($demande['message_erreur'] ?? 'Erreur inconnue') ?></span>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

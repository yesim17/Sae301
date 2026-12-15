<div class="titre-page">
    <h1><?= e($gabarit['libelle']) ?>, version <?= (int) $version['numero'] ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>">Retour aux versions</a>
</div>

<section class="carte">
    <p>
        État : <strong><?= e(STATUTS_VERSION_GABARIT[$version['statut']] ?? $version['statut']) ?></strong>.
        Chargée le <?= e(dateHeureFr($version['cree_le'])) ?>.
        <?php if ($version['actif_depuis'] !== null): ?>
            Active depuis le <?= e(dateHeureFr($version['actif_depuis'])) ?><?= $version['archive_le'] !== null ? ', archivée le ' . e(dateHeureFr($version['archive_le'])) : '' ?>.
        <?php endif; ?>
    </p>

    <?php if ($verification !== null): ?>
        <?php if ($verification['erreurs']): ?>
            <div class="message message-erreur" role="alert">
                <p>Cette version est invalide, elle ne peut pas être activée :</p>
                <ul>
                    <?php foreach ($verification['erreurs'] as $texte): ?>
                        <li><?= e($texte) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <div class="message message-succes" role="status">Cette version est valide : elle peut être activée.</div>
        <?php endif; ?>
        <h2>Contenu du fichier</h2>
        <pre><?= e($version['contenu']) ?></pre>
    <?php elseif ($definition !== null): ?>
        <h2><?= e($definition['titre']) ?></h2>
        <p><?= e($definition['objet']) ?></p>
        <ul>
            <?php foreach ($definition['rubriques'] as $libelle => $codes): ?>
                <li><?= e($libelle) ?> : <?= $codes ? e(implode(', ', $codes)) : 'aucun type' ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

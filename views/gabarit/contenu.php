<?php
// views/gabarit/contenu.php
// contenu d'une version en lecture seule
?>
<div class="titre-page">
    <h1><?= e(t('gabarit.contenu.titre', ['%libelle%' => $gabarit['libelle'], '%n%' => (int) $version['numero']])) ?></h1>
    <a class="bouton bouton-secondaire" href="<?= e(lien('gabarit', ['id' => $gabarit['id']])) ?>"><?= e(t('gabarit.contenu.retour')) ?></a>
</div>

<section class="carte">
    <p>
        <?php // état traduit sinon le code de la base
        $etat = isset(STATUTS_VERSION_GABARIT[$version['statut']]) ? t('gabarit.statut.' . $version['statut']) : $version['statut']; ?>
        <?= e(t('gabarit.contenu.etat')) ?> <strong><?= e($etat) ?></strong>.
        <?= e(t('gabarit.contenu.chargee_le', ['%date%' => dateHeureFr($version['cree_le'])])) ?>
        <?php if ($version['actif_depuis'] !== null): ?>
            <?= e(t('gabarit.contenu.active_depuis', ['%date%' => dateHeureFr($version['actif_depuis'])])) ?><?= $version['archive_le'] !== null ? e(t('gabarit.contenu.archivee_le', ['%date%' => dateHeureFr($version['archive_le'])])) : '' ?>.
        <?php endif; ?>
    </p>

    <?php // brouillon donc on montre la vérification et le JSON ?>
    <?php if ($verification !== null): ?>
        <?php if ($verification['erreurs']): ?>
            <div class="message message-erreur" role="alert">
                <p><?= e(t('gabarit.contenu.invalide')) ?></p>
                <ul>
                    <?php foreach ($verification['erreurs'] as $texte): ?>
                        <li><?= e($texte) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <div class="message message-succes" role="status"><?= e(t('gabarit.contenu.valide')) ?></div>
        <?php endif; ?>
        <h2><?= e(t('gabarit.contenu.fichier')) ?></h2>
        <pre><?= e($version['contenu']) ?></pre>
    <?php // version active ou archivée ?>
    <?php elseif ($definition !== null): ?>
        <h2><?= e($definition['titre']) ?></h2>
        <p><?= e($definition['objet']) ?></p>
        <ul>
            <?php foreach ($definition['rubriques'] as $libelle => $codes): ?>
                <li><?= e(t('gabarit.rubrique_format', ['%libelle%' => $libelle, '%codes%' => $codes ? implode(', ', $codes) : t('gabarit.aucun_type')])) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

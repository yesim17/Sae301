<section class="carte erreur-page">
    <p class="code-erreur"><?= e(t('erreur.code', ['%code%' => $code])) ?></p>
    <h1><?= e($code === 403 ? t('erreur.acces_refuse') : t('erreur.action_impossible')) ?></h1>
    <p><?= e($message) ?></p>
    <p><a href="index.php"><?= e(t('erreur.retour_accueil')) ?></a></p>
</section>

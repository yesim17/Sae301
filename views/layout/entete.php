<?php
// Menu : une entrée n'apparaît que si la personne connectée a le droit d'ouvrir la page.
$menu = [
    'activites'   => 'menu.activites',
    'generer_rapport' => 'menu.generer_rapport',
    'hceres'      => 'menu.hceres',
    'declarer'    => 'menu.declarer',
    'mes-imports' => 'menu.mes_imports',
    'tableau-de-bord' => 'menu.tableau_de_bord',
    'bilan'       => 'menu.bilan',
    'alertes'     => 'menu.alertes',
    'delegations' => 'menu.delegations',
    'personnels'  => 'menu.personnels',
    'organisation' => 'menu.organisation',
    'grille'      => 'menu.grille',
    'catalogue'   => 'menu.catalogue',
    'gabarits'    => 'menu.gabarits',
    'journal'     => 'menu.journal',
    'campagnes'   => 'menu.campagnes',
    'comparaison' => 'menu.comparaison',
    'relances'    => 'menu.relances',
    'import-enseignement' => 'menu.import_enseignement',
];
$utilisateurConnecte = moi();
$langue = langueCourante();
// Le bouton propose toujours l'autre langue.
$autreLangue = $langue === 'fr' ? 'en' : 'fr';
?>
<!doctype html>
<html lang="<?= e($langue) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('app.titre')) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="entete">
    <a class="marque" href="index.php">
        <img class="logo" src="assets/img/logo-uphf.png" alt="UPHF">
        <?= e(t('app.titre')) ?>
    </a>
    <?php if ($utilisateurConnecte !== null): ?>
        <nav class="menu" aria-label="<?= e(t('app.menu_principal')) ?>">
            <?php foreach ($menu as $cible => $cleLibelle): ?>
                <?php if (peutAcceder($cible)): ?>
                    <a href="<?= e(lien($cible)) ?>"<?= ($GLOBALS['page'] ?? '') === $cible ? ' aria-current="page"' : '' ?>>
                        <?= e(t($cleLibelle)) ?>
                        <?php if ($cible === 'alertes' && ($GLOBALS['nbAlertes'] ?? 0) > 0): ?>
                            <span class="pastille"><?= (int) $GLOBALS['nbAlertes'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <form class="langue" method="post" action="<?= e(lien('langue')) ?>">
        <?= champCsrf() ?>
        <input type="hidden" name="langue" value="<?= e($autreLangue) ?>">
        <input type="hidden" name="retour" value="<?= e($_SERVER['QUERY_STRING'] ?? '') ?>">
        <button type="submit" class="bouton-lien" lang="<?= e($autreLangue) ?>"
                aria-label="<?= e(t('commun.changer_langue')) ?>"><?= e(LANGUES[$autreLangue]) ?></button>
    </form>
    <?php if ($utilisateurConnecte !== null): ?>
        <form class="session" method="post" action="<?= e(lien('deconnexion')) ?>">
            <?= champCsrf() ?>
            <span><?= e(nomComplet($utilisateurConnecte)) ?></span>
            <button type="submit" class="bouton-lien"><?= e(t('auth.deconnexion')) ?></button>
        </form>
    <?php endif; ?>
</header>
<main class="contenu">
    <?php foreach (lireFlashs() as $flash): ?>
        <div class="message message-<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endforeach; ?>

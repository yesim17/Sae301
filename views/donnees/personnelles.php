<?php
// Page « Données personnelles ».
// Les durées de conservation sont celles appliquées par l'application : le journal est purgé
// automatiquement au bout d'un an (model/journal.php), et un profil n'est jamais supprimé, seulement
// désactivé (règle 4.1 du sujet), pour que les bilans des périodes passées restent exacts.
?>
<div class="titre-page">
    <h1><?= e(t('rgpd.titre')) ?></h1>
</div>

<section class="carte texte-information">
    <h2><?= e(t('rgpd.finalite_titre')) ?></h2>
    <p><?= e(t('rgpd.finalite_intro')) ?></p>
    <ul>
        <li><?= e(t('rgpd.finalite_1')) ?></li>
        <li><?= e(t('rgpd.finalite_2')) ?></li>
        <li><?= e(t('rgpd.finalite_3')) ?></li>
    </ul>
    <p><?= e(t('rgpd.finalite_responsable')) ?></p>
</section>

<section class="carte texte-information">
    <h2><?= e(t('rgpd.donnees_titre')) ?></h2>
    <ul>
        <li><?= e(t('rgpd.donnees_identite')) ?></li>
        <li><?= e(t('rgpd.donnees_identifiants')) ?></li>
        <li><?= e(t('rgpd.donnees_activites')) ?></li>
        <li><?= e(t('rgpd.donnees_enseignement')) ?></li>
        <li><?= e(t('rgpd.donnees_journal')) ?></li>
    </ul>
    <p><?= e(t('rgpd.donnees_mot_de_passe')) ?></p>
</section>

<section class="carte texte-information">
    <h2><?= e(t('rgpd.acces_titre')) ?></h2>
    <ul>
        <li><?= e(t('rgpd.acces_vous')) ?></li>
        <li><?= e(t('rgpd.acces_responsables')) ?></li>
        <li><?= e(t('rgpd.acces_rh')) ?></li>
        <li><?= e(t('rgpd.acces_admin')) ?></li>
        <li><?= e(t('rgpd.acces_hceres')) ?></li>
    </ul>
    <p><?= e(t('rgpd.acces_matrice')) ?></p>
</section>

<section class="carte texte-information">
    <h2><?= e(t('rgpd.duree_titre')) ?></h2>
    <ul>
        <li><strong><?= e(t('rgpd.duree_profil_titre')) ?></strong><?= e(t('rgpd.deux_points')) ?><?= e(t('rgpd.duree_profil_texte')) ?></li>
        <li><strong><?= e(t('rgpd.duree_journal_titre')) ?></strong><?= e(t('rgpd.deux_points')) ?><?= e(t('rgpd.duree_journal_texte')) ?></li>
    </ul>
</section>

<section class="carte texte-information">
    <h2><?= e(t('rgpd.droits_titre')) ?></h2>
    <p><?= e(t('rgpd.droits_intro')) ?></p>
    <ul>
        <li><strong><?= e(t('rgpd.droits_acces_titre')) ?></strong><?= e(t('rgpd.deux_points')) ?><?= e(t('rgpd.droits_acces')) ?></li>
        <li><strong><?= e(t('rgpd.droits_rectification_titre')) ?></strong><?= e(t('rgpd.deux_points')) ?><?= e(t('rgpd.droits_rectification')) ?></li>
        <li><strong><?= e(t('rgpd.droits_autre_titre')) ?></strong><?= e(t('rgpd.deux_points')) ?><?= e(t('rgpd.droits_autre')) ?></li>
    </ul>
    <p><?= e(t('rgpd.reclamation')) ?></p>
</section>

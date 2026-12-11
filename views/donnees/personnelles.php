<?php
// Page « Données personnelles ».
// Les durées de conservation sont celles appliquées par l'application : le journal est purgé
// automatiquement au bout d'un an (model/journal.php), et un profil n'est jamais supprimé, seulement
// désactivé (règle 4.1 du sujet), pour que les bilans des périodes passées restent exacts.
?>
<div class="titre-page">
    <h1>Données personnelles</h1>
</div>

<section class="carte texte-information">
    <h2>À quoi servent vos données</h2>
    <p>Cette application traite des données personnelles pour trois raisons :</p>
    <ul>
        <li>permettre à chaque personnel de tenir à jour ses activités scientifiques et de produire les
            documents dont il a besoin : rapport d'activités et dossiers de carrière (qualification,
            avancement, promotion, primes) ;</li>
        <li>donner aux responsables de groupe, de département et de laboratoire une vue d'ensemble de
            l'activité de leur périmètre, et produire le rapport d'évaluation du laboratoire et ses annexes
            pour le Haut Conseil de l'évaluation de la recherche et de l'enseignement supérieur (HCERES) ;</li>
        <li>assurer la sécurité de l'application, en gardant une trace des actions et des consultations.</li>
    </ul>
    <p>
        Le traitement relève de la mission d'intérêt public de l'établissement dont dépend le laboratoire
        (article 6.1.e du règlement général sur la protection des données, RGPD). L'établissement en est le
        responsable.
    </p>
</section>

<section class="carte texte-information">
    <h2>Les données traitées</h2>
    <ul>
        <li>Identité : nom, nom d'usage, prénom, statut, quotité de recherche, rattachement dans le laboratoire.</li>
        <li>Identifiants scientifiques : ORCID, IdHAL, IdRef.</li>
        <li>Activités déclarées : publications, projets, encadrements, expertises, responsabilités, etc.</li>
        <li>Données d'enseignement transmises par le service de gestion des enseignements de l'établissement.</li>
        <li>Journal : qui a créé, modifié, supprimé ou consulté quoi, et quand.</li>
    </ul>
    <p>Votre mot de passe n'est jamais enregistré en clair : seule une empreinte (hachage) est conservée.</p>
</section>

<section class="carte texte-information">
    <h2>Qui y a accès</h2>
    <ul>
        <li>Vous, pour toutes vos données.</li>
        <li>Les responsables de groupe, de département ou de laboratoire, pour leur périmètre.</li>
        <li>Le gestionnaire administratif RH, pour les données administratives uniquement :
            il n'a jamais accès au contenu scientifique des activités.</li>
        <li>L'administrateur fonctionnel, qui paramètre l'application et consulte le journal.</li>
        <li>Le HCERES, à travers le rapport d'évaluation du laboratoire et ses annexes.</li>
    </ul>
    <p>Chaque page n'est accessible qu'avec les droits prévus par la matrice des droits de l'application.</p>
</section>

<section class="carte texte-information">
    <h2>Combien de temps elles sont conservées</h2>
    <ul>
        <li><strong>Profil et activités</strong> : pendant toute votre présence au laboratoire. Après un départ,
            le compte est désactivé mais pas supprimé, car vos activités restent comptées dans les bilans des
            périodes où vous étiez présent. Elles sont conservées jusqu'à l'évaluation HCERES qui couvre votre
            dernière période de présence (évaluation réalisée tous les cinq ans), puis archivées ou supprimées
            selon les règles d'archivage de l'établissement.</li>
        <li><strong>Journal des actions et des consultations</strong> : un an, puis suppression automatique.</li>
    </ul>
</section>

<section class="carte texte-information">
    <h2>Vos droits et comment les exercer</h2>
    <p>
        Vous disposez d'un droit d'accès et d'un droit de rectification sur vos données, ainsi que, dans les
        conditions prévues par le RGPD, d'un droit à la limitation du traitement et d'un droit d'opposition.
    </p>
    <ul>
        <li><strong>Accès</strong> : vos activités sont visibles dans « Mon dossier », et vous pouvez les
            exporter à tout moment depuis « Mon rapport ».</li>
        <li><strong>Rectification</strong> : pour vos données administratives (nom, nom d'usage, statut,
            quotité de recherche, rattachement), adressez-vous au gestionnaire administratif RH du laboratoire ; pour une activité,
            à l'administrateur fonctionnel.</li>
        <li><strong>Toute autre demande</strong> : écrivez au délégué à la protection des données (DPO) de
            l'établissement.</li>
    </ul>
    <p>
        Si vous estimez que vos droits ne sont pas respectés, vous pouvez adresser une réclamation à la
        Commission nationale de l'informatique et des libertés (CNIL).
    </p>
</section>

<?php
// config/routes.php
// toutes les pages du site avec leur contrôleur leur fonction et le droit demandé
// connecte il faut être connecté
// titulaire:CODE il faut avoir le rôle soi-même
// sinon c'est le code d'une permission

return [
    // connexion langue déconnexion et RGPD
    'connexion'            => ['auth', 'pageConnexion', 'public'],
    'langue'               => ['langue', 'changerLangue', 'public'],
    'deconnexion'          => ['auth', 'deconnexion', 'connecte'],
    // la page RGPD est ouverte à tout le monde
    'donnees-personnelles' => ['donnees', 'pageDonneesPersonnelles', 'public'],

    // activités
    'activites'            => ['activite', 'pageMesActivites', 'connecte'],
    'soumettre'            => ['activite', 'soumettreSelection', 'ACTIVITE_CREATE'],
    'declarer'             => ['activite', 'pageDeclarer', 'ACTIVITE_CREATE'],
    'activite'             => ['activite', 'pageDetail', 'connecte'],
    'participant-ajouter'  => ['activite', 'ajouterCoParticipant', 'ACTIVITE_CREATE'],
    'participant-retirer'  => ['activite', 'retirerCoParticipant', 'ACTIVITE_CREATE'],
    // annuler une fusion
    'fusion-annuler'       => ['activite', 'annulerFusionDeclaration', 'ACTIVITE_CREATE'],
    'bilan'                => ['activite', 'pageBilanEquipe', 'connecte'],

    // alertes
    'alertes'              => ['alerte', 'pageAlertes', 'connecte'],
    'alerte-repondre'      => ['alerte', 'repondreAlerte', 'connecte'],

    // personnels
    'personnels'           => ['personnel', 'pageListePersonnels', 'PROFIL_DISABLE'],
    'personnel-form'       => ['personnel', 'pageFormulairePersonnel', 'PROFIL_DISABLE'],
    'personnel-activation' => ['personnel', 'changerActivation', 'PROFIL_DISABLE'],
    // organisation du labo
    'organisation'         => ['organisation', 'pageOrganisation', 'PROFIL_DISABLE'],
    'rattachement-ajouter' => ['personnel', 'ajouterRattachementDuProfil', 'PROFIL_DISABLE'],
    'rattachement-terminer'=> ['personnel', 'terminerRattachementDuProfil', 'PROFIL_DISABLE'],
    // responsabilités
    'responsabilite-ajouter' => ['personnel', 'ajouterResponsabiliteDuProfil', 'PROFIL_DISABLE'],
    'responsabilite-terminer'=> ['personnel', 'terminerResponsabiliteDuProfil', 'PROFIL_DISABLE'],

    // droits et délégations
    'delegations'          => ['droits', 'pageDelegations', 'connecte'],
    'delegation-revoquer'  => ['droits', 'annulerDelegation', 'connecte'],
    'grille'               => ['droits', 'pageGrille', 'titulaire:ADMIN_FONCTIONNEL'],
    // le gestionnaire RH ne voit jamais le journal
    'journal'              => ['journal', 'pageJournal', 'JOURNAL_VIEW'],

    // campagnes
    'campagnes'            => ['campagne', 'pageCampagnes', 'CAMPAGNE_CREATE'],
    // le gestionnaire RH ne voit pas le contenu scientifique
    'comparaison'          => ['comparaison', 'pageComparaison', 'ACTIVITE_COMPARE'],
    'campagne-cloturer'    => ['campagne', 'cloturerCampagne', 'CAMPAGNE_CREATE'],
    // seul l'admin titulaire peut rouvrir une campagne
    'campagne-rouvrir'     => ['campagne', 'rouvrirCampagne', 'titulaire:ADMIN_FONCTIONNEL'],
    'campagne-regeler'     => ['campagne', 'regelerCampagne', 'titulaire:ADMIN_FONCTIONNEL'],

    // imports
    'mes-imports'          => ['import', 'pageMesImports', 'ACTIVITE_CREATE'],
    'identifiants-enregistrer' => ['import', 'enregistrerMesIdentifiants', 'ACTIVITE_CREATE'],
    'import-publications'  => ['import', 'importerPublications', 'ACTIVITE_CREATE'],
    'import-hal'           => ['import', 'importerDepuisHal', 'ACTIVITE_CREATE'],
    'import-enseignement'  => ['import', 'pageImportEnseignement', 'IMPORT_ENSEIGNEMENT'],
    'import'               => ['import', 'pageImport', 'connecte'],
    'import-valider'       => ['import', 'validerImportDepuisRapport', 'connecte'],
    'import-annuler'       => ['import', 'annulerImportDepuisRapport', 'connecte'],
    'import-abandonner'    => ['import', 'abandonnerImportDepuisRapport', 'connecte'],
    'import-completer'     => ['import', 'pageCompleterActivite', 'ACTIVITE_CREATE'],

    // catalogue et gabarits pour l'admin fonctionnel
    'catalogue'               => ['catalogue', 'pageCatalogue', 'CATALOGUE_ADMIN'],
    'categorie-enregistrer'   => ['catalogue', 'enregistrerCategorieCatalogue', 'CATALOGUE_ADMIN'],
    'type-activite'           => ['catalogue', 'pageTypeActivite', 'CATALOGUE_ADMIN'],
    'type-activite-activation' => ['catalogue', 'changerEtatType', 'CATALOGUE_ADMIN'],
    'type-activite-supprimer' => ['catalogue', 'supprimerType', 'CATALOGUE_ADMIN'],
    'champ-enregistrer'       => ['catalogue', 'enregistrerChamp', 'CATALOGUE_ADMIN'],
    'champ-activation'        => ['catalogue', 'changerEtatChamp', 'CATALOGUE_ADMIN'],
    'gabarits'                => ['gabarit', 'pageGabarits', 'CATALOGUE_ADMIN'],
    'gabarit'                 => ['gabarit', 'pageGabarit', 'CATALOGUE_ADMIN'],
    'gabarit-charger'         => ['gabarit', 'chargerFichierGabarit', 'CATALOGUE_ADMIN'],
    'gabarit-activer'         => ['gabarit', 'activerGabarit', 'CATALOGUE_ADMIN'],
    'gabarit-abandonner'      => ['gabarit', 'abandonnerGabarit', 'CATALOGUE_ADMIN'],
    'gabarit-version'         => ['gabarit', 'pageVersionGabarit', 'CATALOGUE_ADMIN'],
    'gabarit-correspondance'  => ['gabarit', 'pageCorrespondanceGabarit', 'CATALOGUE_ADMIN'],

    // tableau de bord du responsable
    'tableau-de-bord'      => ['tableau', 'pageTableauDeBord', 'TABLEAU_BORD_VIEW'],

    // relances et rapport
    'relances'             => ['relance', 'pageRelances', 'RELANCE_SEND'],
    'relances-envoyer'     => ['relance', 'envoyerRelances', 'RELANCE_SEND'],
    'relances-reglages'    => ['relance', 'enregistrerReglagesRelances', 'RELANCE_SEND'],
    'appel-projets-ajouter' => ['relance', 'ajouterAppelProjets', 'RELANCE_SEND'],
    'appel-projets-retirer' => ['relance', 'retirerAppelProjetsPage', 'RELANCE_SEND'],
    'generer_rapport' => ['Gestionrapport', 'afficherRapport', 'RAPPORT_EXPORT'],

    // rapport HCERES pour les responsables
    'hceres'               => ['hceres', 'pageHceres', 'titulaire:RESPONSABLE'],
    'hceres-demander'      => ['hceres', 'demanderRapportHceres', 'titulaire:RESPONSABLE'],
    'hceres-telecharger'   => ['hceres', 'telechargerRapportHceres', 'titulaire:RESPONSABLE'],
];

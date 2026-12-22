<?php
// config/routes.php
// page => [fichier du contrôleur, fonction à appeler, droit requis]
//
// Droit requis :
//   'public'             : accessible sans connexion
//   'connecte'           : tout personnel connecté
//   'titulaire:CODE'     : rôle détenu en propre (une délégation ne suffit pas)
//   'CODE_PERMISSION'    : permission de la table "permission" (rôle propre ou délégué)
//
// Cette table sert aussi à construire le menu : une page non autorisée n'y apparaît pas.

return [
    'connexion'            => ['auth', 'pageConnexion', 'public'],
    // Changement de langue de l'interface (bouton Français / English).
    'langue'               => ['langue', 'changerLangue', 'public'],
    'deconnexion'          => ['auth', 'deconnexion', 'connecte'],
    // Information RGPD : lisible par tous, même sans être connecté.
    'donnees-personnelles' => ['donnees', 'pageDonneesPersonnelles', 'public'],

    'activites'            => ['activite', 'pageMesActivites', 'connecte'],
    'soumettre'            => ['activite', 'soumettreSelection', 'ACTIVITE_CREATE'],
    'declarer'             => ['activite', 'pageDeclarer', 'ACTIVITE_CREATE'],
    'activite'             => ['activite', 'pageDetail', 'connecte'],
    'participant-ajouter'  => ['activite', 'ajouterCoParticipant', 'ACTIVITE_CREATE'],
    'participant-retirer'  => ['activite', 'retirerCoParticipant', 'ACTIVITE_CREATE'],
    // US-08 : annuler la fusion d'une déclaration avec une activité collective existante.
    'fusion-annuler'       => ['activite', 'annulerFusionDeclaration', 'ACTIVITE_CREATE'],
    'bilan'                => ['activite', 'pageBilanEquipe', 'connecte'],

    'alertes'              => ['alerte', 'pageAlertes', 'connecte'],
    'alerte-repondre'      => ['alerte', 'repondreAlerte', 'connecte'],

    'personnels'           => ['personnel', 'pageListePersonnels', 'PROFIL_DISABLE'],
    'personnel-form'       => ['personnel', 'pageFormulairePersonnel', 'PROFIL_DISABLE'],
    'personnel-activation' => ['personnel', 'changerActivation', 'PROFIL_DISABLE'],
    // US-04 : organisation du laboratoire et rattachement des personnels aux groupes (gestionnaire RH).
    'organisation'         => ['organisation', 'pageOrganisation', 'PROFIL_DISABLE'],
    'rattachement-ajouter' => ['personnel', 'ajouterRattachementDuProfil', 'PROFIL_DISABLE'],
    'rattachement-terminer'=> ['personnel', 'terminerRattachementDuProfil', 'PROFIL_DISABLE'],
    // US-04 : responsabilités (fonctions de gestion) sur une entité, avec fin de mandat.
    'responsabilite-ajouter' => ['personnel', 'ajouterResponsabiliteDuProfil', 'PROFIL_DISABLE'],
    'responsabilite-terminer'=> ['personnel', 'terminerResponsabiliteDuProfil', 'PROFIL_DISABLE'],

    'delegations'          => ['droits', 'pageDelegations', 'connecte'],
    'delegation-revoquer'  => ['droits', 'annulerDelegation', 'connecte'],
    'grille'               => ['droits', 'pageGrille', 'titulaire:ADMIN_FONCTIONNEL'],
    // Contient d'anciennes valeurs d'activités : jamais accordé au gestionnaire RH (voir model/droits.php).
    'journal'              => ['journal', 'pageJournal', 'JOURNAL_VIEW'],

    'campagnes'            => ['campagne', 'pageCampagnes', 'CAMPAGNE_CREATE'],
    // Contenu scientifique : jamais accordé au gestionnaire RH (voir model/droits.php).
    'comparaison'          => ['comparaison', 'pageComparaison', 'ACTIVITE_COMPARE'],
    'campagne-cloturer'    => ['campagne', 'cloturerCampagne', 'CAMPAGNE_CREATE'],
    // US-14 : la réouverture d'une campagne gelée est réservée aux administrateurs fonctionnels titulaires.
    'campagne-rouvrir'     => ['campagne', 'rouvrirCampagne', 'titulaire:ADMIN_FONCTIONNEL'],
    'campagne-regeler'     => ['campagne', 'regelerCampagne', 'titulaire:ADMIN_FONCTIONNEL'],

    // US-12 : imports. Le personnel importe ses publications (fichier BibTeX ou HAL) ; l'administrateur
    // fonctionnel importe les données d'enseignement. Les pages d'un import vérifient elles-mêmes qui peut le gérer.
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

    // US-23 : catalogue d'activités et gabarits documentaires, réservés à l'administrateur fonctionnel.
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

    // US-15 : tableau de bord du responsable. La page vérifie aussi que le périmètre choisi est le sien.
    'tableau-de-bord'      => ['tableau', 'pageTableauDeBord', 'TABLEAU_BORD_VIEW'],

    'relances'             => ['relance', 'pageRelances', 'RELANCE_SEND'],
    'relances-envoyer'     => ['relance', 'envoyerRelances', 'RELANCE_SEND'],
    'relances-reglages'    => ['relance', 'enregistrerReglagesRelances', 'RELANCE_SEND'],
    'appel-projets-ajouter' => ['relance', 'ajouterAppelProjets', 'RELANCE_SEND'],
    'appel-projets-retirer' => ['relance', 'retirerAppelProjetsPage', 'RELANCE_SEND'],
    'generer_rapport' => ['Gestionrapport', 'afficherRapport', 'RAPPORT_EXPORT'],

    // US-19 : génération du rapport HCERES, réservée aux responsables (titulaires du rôle Responsable).
    'hceres'               => ['hceres', 'pageHceres', 'titulaire:RESPONSABLE'],
    'hceres-demander'      => ['hceres', 'demanderRapportHceres', 'titulaire:RESPONSABLE'],
    'hceres-telecharger'   => ['hceres', 'telechargerRapportHceres', 'titulaire:RESPONSABLE'],
];

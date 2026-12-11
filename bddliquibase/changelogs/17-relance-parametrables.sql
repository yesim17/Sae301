--liquibase formatted sql

--changeset yesim:create-table-reglage-relance
-- US-22 : les durées des relances se règlent depuis l'application (page « Relances et rappels »).
-- Il n'y a qu'une seule ligne, d'identifiant 1 : le CHECK empêche d'en ajouter une deuxième.
--  - seuil_inactivite_jours : relance d'inactivité après ce nombre de jours sans activité déclarée ;
--  - fenetre_rappel_jours : un rappel part quand l'échéance tombe dans ce nombre de jours ;
--  - delai_entre_relances_jours : pas de seconde relance avant ce nombre de jours ;
--  - envoi_automatique et periodicite_envoi_jours : l'envoi automatique (script scripts/relances_automatiques.php)
--    se fait tous les N jours quand il est activé ; dernier_envoi_auto garde la date du dernier passage.
CREATE TABLE reglage_relance (
    id INT PRIMARY KEY DEFAULT 1,
    seuil_inactivite_jours INT NOT NULL DEFAULT 30,
    fenetre_rappel_jours INT NOT NULL DEFAULT 7,
    delai_entre_relances_jours INT NOT NULL DEFAULT 7,
    envoi_automatique BOOLEAN NOT NULL DEFAULT FALSE,
    periodicite_envoi_jours INT NOT NULL DEFAULT 7,
    dernier_envoi_auto TIMESTAMP,
    CONSTRAINT chk_reglage_relance_unique CHECK (id = 1),
    CONSTRAINT chk_reglage_seuil CHECK (seuil_inactivite_jours BETWEEN 1 AND 365),
    CONSTRAINT chk_reglage_fenetre CHECK (fenetre_rappel_jours BETWEEN 1 AND 365),
    CONSTRAINT chk_reglage_delai CHECK (delai_entre_relances_jours BETWEEN 1 AND 365),
    CONSTRAINT chk_reglage_periodicite CHECK (periodicite_envoi_jours BETWEEN 1 AND 365)
);
INSERT INTO reglage_relance (id) VALUES (1);
--rollback DROP TABLE reglage_relance;

--changeset yesim:create-tables-appel-projets
-- US-22 : un appel à projets a une date de retour. L'administrateur fonctionnel choisit les personnels
-- concernés (table appel_projets_destinataire) : eux seuls reçoivent le rappel quand la date approche.
-- Un appel retiré n'est pas supprimé : est_actif passe à FALSE et ses rappels s'arrêtent.
CREATE TABLE appel_projets (
    id SERIAL PRIMARY KEY,
    titre VARCHAR(255) NOT NULL,
    date_retour DATE NOT NULL,
    est_actif BOOLEAN NOT NULL DEFAULT TRUE,
    cree_par INT REFERENCES personnel(id) ON DELETE SET NULL,
    cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE appel_projets_destinataire (
    appel_projets_id INT NOT NULL REFERENCES appel_projets(id) ON DELETE CASCADE,
    personnel_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    PRIMARY KEY (appel_projets_id, personnel_id)
);
--rollback DROP TABLE appel_projets_destinataire;
--rollback DROP TABLE appel_projets;

--changeset yesim:relance-appel-projets
-- Une relance peut maintenant être le rappel d'un appel à projets : on garde de quel appel il s'agit,
-- pour ne pas envoyer deux fois le même rappel à la même personne.
ALTER TABLE relance ADD COLUMN appel_projets_id INT REFERENCES appel_projets(id) ON DELETE SET NULL;
ALTER TABLE relance DROP CONSTRAINT chk_relance_type;
ALTER TABLE relance ADD CONSTRAINT chk_relance_type
    CHECK (type_relance IN ('INACTIVITE', 'RAPPEL_ECHEANCE', 'RAPPEL_APPEL_PROJETS'));
--rollback DELETE FROM relance WHERE type_relance = 'RAPPEL_APPEL_PROJETS';
--rollback ALTER TABLE relance DROP CONSTRAINT chk_relance_type;
--rollback ALTER TABLE relance ADD CONSTRAINT chk_relance_type CHECK (type_relance IN ('INACTIVITE', 'RAPPEL_ECHEANCE'));
--rollback ALTER TABLE relance DROP COLUMN appel_projets_id;

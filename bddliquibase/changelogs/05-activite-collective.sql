-- liquibase formatted sql
-- US-06 : déclaration d'une activité collective et rattachement des co-participants.

--changeset yessim17:types-activite-collective
-- Une activité collective ne peut être que d'un de ces types : projet de recherche, organisation
-- d'un événement scientifique, gestion d'une plateforme ou encadrement partagé (nouveau type).
-- La colonne est_collectif permet au formulaire de ne proposer qu'eux en mode « collective ».
ALTER TABLE type_activite ADD COLUMN est_collectif BOOLEAN DEFAULT FALSE NOT NULL;

INSERT INTO type_activite (code, libelle, description, est_collectif) VALUES
('ENCADR_PARTAGE', 'Encadrement partagé', 'Co-encadrement d''un doctorant, d''un stagiaire ou d''un projet étudiant', TRUE);

UPDATE type_activite SET est_collectif = TRUE WHERE code IN ('PROJ_RECH', 'ORG_EVENT', 'GEST_PLAT');
--rollback DELETE FROM type_activite WHERE code = 'ENCADR_PARTAGE';
--rollback ALTER TABLE type_activite DROP COLUMN est_collectif;

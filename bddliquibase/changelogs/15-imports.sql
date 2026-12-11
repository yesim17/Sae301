--liquibase formatted sql

--changeset thomas:ajouter-identifiants-chercheur
-- US-12 : identifiants de chercheur du personnel, utilisés pour rattacher les données importées au bon profil.
-- ORCID : 0000-0002-1825-0097 ; IdHAL : jean-dupont ; IdRef : 8 chiffres suivis d'un chiffre ou de X.
-- Le format est vérifié en PHP (model/import.php) avant l'enregistrement. Deux profils ne peuvent pas avoir le même.
ALTER TABLE personnel ADD COLUMN orcid VARCHAR(19) UNIQUE;
ALTER TABLE personnel ADD COLUMN idhal VARCHAR(100) UNIQUE;
ALTER TABLE personnel ADD COLUMN idref VARCHAR(9) UNIQUE;
--rollback ALTER TABLE personnel DROP COLUMN idref;
--rollback ALTER TABLE personnel DROP COLUMN idhal;
--rollback ALTER TABLE personnel DROP COLUMN orcid;

--changeset thomas:ajouter-type-enseignement
-- US-12 : les données d'enseignement de l'établissement deviennent des activités de type « Enseignement ».
-- Les rubriques « Enseignement » des rapports (model/rapport.php) attendent déjà ce code ENS.
INSERT INTO type_activite (code, libelle, description, est_collectif, categorie)
VALUES ('ENS', 'Enseignement', 'Heures d''enseignement transmises par le service de gestion des enseignements', FALSE, 'Activités individuelles');
--rollback DELETE FROM type_activite WHERE code = 'ENS';

--changeset thomas:ajouter-cle-import-activite
-- US-12 : une activité créée par un import garde sa clé (DOI, identifiant HAL, ou enseignement + date).
-- Un nouvel import de la même donnée met alors à jour l'activité au lieu d'en créer une deuxième.
-- Une activité saisie à la main n'a pas de clé (NULL) : la contrainte UNIQUE ne la concerne pas.
ALTER TABLE activite ADD COLUMN cle_import VARCHAR(255);
ALTER TABLE activite ADD CONSTRAINT uk_activite_cle_import UNIQUE (personnel_id, cle_import);
--rollback ALTER TABLE activite DROP CONSTRAINT uk_activite_cle_import;
--rollback ALTER TABLE activite DROP COLUMN cle_import;

--changeset thomas:create-table-import-fichier
-- US-12 : un import (fichier ou interrogation de HAL). Il passe par trois états :
-- PREVISUALISE (rien n'est encore enregistré), VALIDE (les lignes sans erreur bloquante sont enregistrées),
-- ANNULE (les données de l'import ont été retirées).
-- pour_personnel_id : personne dont on importe les publications (vide pour un import d'enseignement).
CREATE TABLE import_fichier (
    id SERIAL PRIMARY KEY,
    nature VARCHAR(20) NOT NULL,
    nom_fichier VARCHAR(255) NOT NULL,
    importe_par INT NOT NULL REFERENCES personnel(id),
    pour_personnel_id INT REFERENCES personnel(id),
    statut VARCHAR(20) NOT NULL DEFAULT 'PREVISUALISE',
    cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    valide_le TIMESTAMP,
    annule_le TIMESTAMP,
    CONSTRAINT chk_import_nature CHECK (nature IN ('PUBLICATION', 'ENSEIGNEMENT')),
    CONSTRAINT chk_import_statut CHECK (statut IN ('PREVISUALISE', 'VALIDE', 'ANNULE'))
);
--rollback DROP TABLE import_fichier;

--changeset thomas:create-table-import-ligne
-- US-12 : chaque ligne (ou référence bibliographique) lue dans le fichier, avec son rapport d'anomalies.
-- bloquante = TRUE : la ligne ne sera pas enregistrée (personnel inexistant, doublon, date invalide...).
-- action : ce qui est prévu (prévisualisation) puis ce qui a été fait (validation).
-- ancien_... : valeurs de l'activité avant une mise à jour, pour pouvoir annuler l'import.
CREATE TABLE import_ligne (
    id SERIAL PRIMARY KEY,
    import_id INT NOT NULL REFERENCES import_fichier(id) ON DELETE CASCADE,
    numero INT NOT NULL,
    identifiant VARCHAR(100),
    personnel_id INT REFERENCES personnel(id),
    type_activite_id INT REFERENCES type_activite(id),
    cle VARCHAR(255),
    titre VARCHAR(255),
    description TEXT,
    date_activite DATE,
    anomalie TEXT,
    bloquante BOOLEAN NOT NULL DEFAULT FALSE,
    action VARCHAR(20),
    activite_id INT REFERENCES activite(id) ON DELETE SET NULL,
    ancien_titre VARCHAR(255),
    ancienne_description TEXT,
    ancienne_date DATE,
    ancien_type_activite_id INT REFERENCES type_activite(id),
    CONSTRAINT chk_import_ligne_action CHECK (action IN ('CREATION', 'MISE_A_JOUR', 'IDENTIQUE'))
);
--rollback DROP TABLE import_ligne;

--changeset thomas:permission-import-enseignement
-- US-12 : l'import des données d'enseignement de l'établissement est réservé à l'administrateur fonctionnel.
-- C'est une permission de la grille : elle peut donc aussi être déléguée.
INSERT INTO permission (code, libelle) VALUES ('IMPORT_ENSEIGNEMENT', 'Importer les données d''enseignement de l''établissement');
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM role r, permission p
WHERE r.code = 'ADMIN_FONCTIONNEL' AND p.code = 'IMPORT_ENSEIGNEMENT';
--rollback DELETE FROM role_permission WHERE permission_id IN (SELECT id FROM permission WHERE code = 'IMPORT_ENSEIGNEMENT');
--rollback DELETE FROM permission WHERE code = 'IMPORT_ENSEIGNEMENT';

--changeset thomas:insert-identifiants-de-test
-- US-12 : identifiants de test. 0000-0002-1825-0097 est l'ORCID d'exemple fourni par ORCID (chercheur fictif).
UPDATE personnel SET orcid = '0000-0002-1825-0097', idhal = 'jean-dupont-sae301' WHERE identifiant_scientifique = 'JDUPONT2026';
UPDATE personnel SET idref = '12345678X' WHERE identifiant_scientifique = 'MLEROY2026';
--rollback UPDATE personnel SET orcid = NULL, idhal = NULL, idref = NULL WHERE identifiant_scientifique IN ('JDUPONT2026', 'MLEROY2026');

-- liquibase formatted sql

--changeset yesim:create-table-activite
CREATE TABLE activite (
    id SERIAL PRIMARY KEY,
    personnel_id INT NOT NULL,
    titre VARCHAR(255) NOT NULL,
    description TEXT,
    date_activite DATE NOT NULL,
    est_collective BOOLEAN DEFAULT FALSE NOT NULL,
    statut VARCHAR(50) DEFAULT 'brouillon' NOT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    mis_a_jour_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
--rollback DROP TABLE activite;

--changeset jordi:create-table-structure-et-type-activite
CREATE TABLE structure (
    id SERIAL PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    nom VARCHAR(255) NOT NULL,
    est_actif BOOLEAN DEFAULT TRUE NOT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE type_activite (
    id SERIAL PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    libelle VARCHAR(255) NOT NULL,
    description TEXT,
    est_actif BOOLEAN DEFAULT TRUE NOT NULL
);
--rollback DROP TABLE type_activite;
--rollback DROP TABLE structure;

--changeset baptiste:create-table-personnel
CREATE TABLE personnel (
    id SERIAL PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    nom_usage VARCHAR(100),
    prenom VARCHAR(100) NOT NULL,
    statut VARCHAR(50) NOT NULL,
    identifiant_scientifique VARCHAR(100) UNIQUE,
    est_actif BOOLEAN DEFAULT TRUE NOT NULL,
    structure_id INT REFERENCES structure(id) ON DELETE SET NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    mis_a_jour_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
--rollback DROP TABLE personnel;

--changeset noa:link-activite-type-et-structure
ALTER TABLE activite ADD COLUMN type_activite_id INT REFERENCES type_activite(id);
ALTER TABLE activite ADD COLUMN structure_id INT REFERENCES structure(id) ON DELETE SET NULL;
--rollback ALTER TABLE activite DROP COLUMN structure_id;
--rollback ALTER TABLE activite DROP COLUMN type_activite_id;

--changeset yesim:create-table-activite-participant
CREATE TABLE activite_participant (
    id SERIAL PRIMARY KEY,
    activite_id INT NOT NULL REFERENCES activite(id) ON DELETE CASCADE,
    personnel_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    role VARCHAR(100) NOT NULL,
    est_confirme BOOLEAN DEFAULT FALSE NOT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uk_activite_personnel UNIQUE (activite_id, personnel_id)
);
--rollback DROP TABLE activite_participant;

--changeset jordi:update-activite-participant-and-create-notification
ALTER TABLE activite_participant
    ADD COLUMN statut VARCHAR(20) DEFAULT 'EN_ATTENTE' NOT NULL 
    CONSTRAINT chk_participant_statut CHECK (statut IN ('EN_ATTENTE', 'CONFIRME', 'REFUSE'));
CREATE TABLE notification (
    id SERIAL PRIMARY KEY,
    personnel_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    titre VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    est_lue BOOLEAN DEFAULT FALSE NOT NULL,
    type_notification VARCHAR(50) NOT NULL,
    activite_participant_id INT REFERENCES activite_participant(id) ON DELETE CASCADE,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
--rollback DROP TABLE notification;
--rollback ALTER TABLE activite_participant DROP COLUMN statut;

--changeset baptiste:create-table-rbac-and-delegation
CREATE TABLE role (
    id SERIAL PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    libelle VARCHAR(100) NOT NULL
);
CREATE TABLE permission (
    id SERIAL PRIMARY KEY,
    code VARCHAR(100) NOT NULL UNIQUE,
    libelle VARCHAR(255) NOT NULL
);
CREATE TABLE role_permission (
    role_id INT NOT NULL REFERENCES role(id) ON DELETE CASCADE,
    permission_id INT NOT NULL REFERENCES permission(id) ON DELETE CASCADE,
    PRIMARY KEY (role_id, permission_id)
);
CREATE TABLE personnel_role (
    personnel_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    role_id INT NOT NULL REFERENCES role(id) ON DELETE CASCADE,
    PRIMARY KEY (personnel_id, role_id)
);
CREATE TABLE delegation_droit (
    id SERIAL PRIMARY KEY,
    donneur_ordre_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    delegataire_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    role_id INT NOT NULL REFERENCES role(id) ON DELETE CASCADE,
    date_debut TIMESTAMP NOT NULL,
    date_fin TIMESTAMP NOT NULL,
    est_actif BOOLEAN DEFAULT TRUE NOT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_delegation_dates CHECK (date_fin > date_debut),
    CONSTRAINT chk_delegation_auto_ref CHECK (donneur_ordre_id <> delegataire_id)
);
--rollback DROP TABLE delegation_droit;
--rollback DROP TABLE personnel_role;
--rollback DROP TABLE role_permission;
--rollback DROP TABLE permission;
--rollback DROP TABLE role;

--changeset noa:create-table-campagne
CREATE TABLE campagne (
    id SERIAL PRIMARY KEY,
    titre VARCHAR(255) NOT NULL,
    description TEXT,
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    est_actif BOOLEAN DEFAULT TRUE NOT NULL,
    cree_par INT REFERENCES personnel(id) ON DELETE SET NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    mis_a_jour_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_campagne_dates CHECK (date_fin >= date_debut)
);
--rollback DROP TABLE campagne;

--changeset yesim:alter-table-campagne-ajout-colonnes
ALTER TABLE campagne 
ADD COLUMN periode_reference VARCHAR(50) NOT NULL,
ADD COLUMN nature VARCHAR(100) NOT NULL;

--changeset jordi:ajouter-colonne-password-simple
-- Ajout de la colonne avec un mot de passe par défaut à '1234' pour tous
ALTER TABLE personnel ADD COLUMN IF NOT EXISTS password_hash VARCHAR(255) DEFAULT '1234';
--rollback ALTER TABLE personnel DROP COLUMN IF EXISTS password_hash;


--changeset baptiste:creer-table-gabarit
CREATE TABLE IF NOT EXISTS gabarit (
    id SERIAL PRIMARY KEY,
    code VARCHAR(50) UNIQUE NOT NULL,
    libelle VARCHAR(100) NOT NULL,
    statut_requis VARCHAR(100) NOT NULL,
    description TEXT
);
 
--rollback DROP TABLE gabarit;

--changeset noa:modif-table-gabarit
UPDATE gabarit 
SET statut_requis = 'Maître de conférences' 
WHERE code = 'GABARIT_ENS';

--rollback UPDATE gabarit SET statut_requis = 'Enseignant-cherche
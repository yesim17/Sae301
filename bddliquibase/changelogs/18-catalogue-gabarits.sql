--liquibase formatted sql
-- US-23 : paramétrage du catalogue d'activités et des gabarits documentaires, avec versions.

--changeset yesim:us23-categories-activite
-- Les catégories du catalogue deviennent une table : l'administrateur fonctionnel peut en ajouter ou les renommer.
-- La contrainte chk_type_activite_categorie (liste fixe, changelog 09) est remplacée par une clé étrangère.
CREATE TABLE categorie_activite (
    id SERIAL PRIMARY KEY,
    libelle VARCHAR(50) NOT NULL UNIQUE,
    ordre INT NOT NULL DEFAULT 0,
    est_active BOOLEAN NOT NULL DEFAULT TRUE
);
INSERT INTO categorie_activite (libelle, ordre) VALUES
('Activités individuelles', 1),
('Publications', 2),
('Encadrement doctoral', 3),
('Contrats et financements', 4),
('Production technique', 5),
('Rayonnement', 6),
('Responsabilités', 7);
ALTER TABLE type_activite DROP CONSTRAINT chk_type_activite_categorie;
ALTER TABLE type_activite ADD CONSTRAINT fk_type_activite_categorie
    FOREIGN KEY (categorie) REFERENCES categorie_activite (libelle) ON UPDATE CASCADE;
--rollback ALTER TABLE type_activite DROP CONSTRAINT fk_type_activite_categorie;
--rollback ALTER TABLE type_activite ADD CONSTRAINT chk_type_activite_categorie CHECK (categorie IN ('Activités individuelles', 'Publications', 'Encadrement doctoral', 'Contrats et financements', 'Production technique', 'Rayonnement', 'Responsabilités'));
--rollback DROP TABLE categorie_activite;

--changeset yesim:us23-champs-types-activite
-- Champs ajoutés par l'administrateur à un type d'activité, en plus des champs de base du code (CHAMPS_PAR_TYPE).
-- date_effet : un champ obligatoire ne s'impose qu'aux déclarations créées à partir de cette date, donc les
-- déclarations déjà enregistrées restent valides. Un champ n'est jamais supprimé : il est désactivé.
CREATE TABLE type_activite_champ (
    id SERIAL PRIMARY KEY,
    type_activite_id INT NOT NULL REFERENCES type_activite(id),
    nom VARCHAR(40) NOT NULL,
    libelle VARCHAR(255) NOT NULL,
    format VARCHAR(10) NOT NULL DEFAULT 'texte',
    obligatoire BOOLEAN NOT NULL DEFAULT FALSE,
    ordre INT NOT NULL DEFAULT 0,
    date_effet DATE NOT NULL DEFAULT CURRENT_DATE,
    est_actif BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT uk_type_activite_champ UNIQUE (type_activite_id, nom),
    CONSTRAINT chk_type_activite_champ_format CHECK (format IN ('texte', 'nombre', 'date'))
);
--rollback DROP TABLE type_activite_champ;

--changeset yesim:us23-versions-catalogue
-- Historique du catalogue : chaque modification d'un type ou de ses champs crée une nouvelle version,
-- qui garde une copie du type et de ses champs (au format JSON). Les anciennes versions restent consultables.
ALTER TABLE type_activite ADD COLUMN version INT NOT NULL DEFAULT 1;
CREATE TABLE catalogue_version (
    id SERIAL PRIMARY KEY,
    type_activite_id INT NOT NULL REFERENCES type_activite(id) ON DELETE CASCADE,
    numero INT NOT NULL,
    contenu TEXT NOT NULL,
    motif VARCHAR(255),
    auteur_id INT REFERENCES personnel(id),
    cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uk_catalogue_version UNIQUE (type_activite_id, numero)
);
-- Version 1 de chaque type déjà en base.
INSERT INTO catalogue_version (type_activite_id, numero, contenu, motif)
SELECT id, 1,
       json_build_object('code', code, 'libelle', libelle, 'description', description, 'categorie', categorie,
                         'est_collectif', est_collectif, 'est_actif', est_actif, 'champs', json_build_array())::text,
       'Version initiale du catalogue'
FROM type_activite;
--rollback DROP TABLE catalogue_version;
--rollback ALTER TABLE type_activite DROP COLUMN version;

--changeset yesim:us23-versions-gabarits
-- Un gabarit documentaire peut avoir plusieurs versions : une seule est ACTIF, les anciennes passent en ARCHIVE
-- (elles servent aux bilans rétroactifs), un fichier chargé reste en BROUILLON tant qu'il n'est pas activé.
-- Tant qu'un gabarit n'a aucune version, c'est sa mise en page d'origine (ANNEXES_CARRIERE dans le code) qui sert.
CREATE TABLE gabarit_version (
    id SERIAL PRIMARY KEY,
    gabarit_id INT NOT NULL REFERENCES gabarit(id),
    numero INT NOT NULL,
    nom_fichier VARCHAR(255),
    contenu TEXT NOT NULL,
    titre VARCHAR(255),
    objet TEXT,
    statut VARCHAR(10) NOT NULL DEFAULT 'BROUILLON',
    cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cree_par INT REFERENCES personnel(id),
    actif_depuis TIMESTAMP,
    archive_le TIMESTAMP,
    CONSTRAINT uk_gabarit_version UNIQUE (gabarit_id, numero),
    CONSTRAINT chk_gabarit_version_statut CHECK (statut IN ('BROUILLON', 'ACTIF', 'ARCHIVE'))
);
CREATE UNIQUE INDEX uk_gabarit_version_actif ON gabarit_version (gabarit_id) WHERE statut = 'ACTIF';

CREATE TABLE gabarit_rubrique (
    id SERIAL PRIMARY KEY,
    gabarit_version_id INT NOT NULL REFERENCES gabarit_version(id) ON DELETE CASCADE,
    ordre INT NOT NULL,
    libelle VARCHAR(255) NOT NULL,
    CONSTRAINT uk_gabarit_rubrique UNIQUE (gabarit_version_id, libelle)
);

-- Correspondance type d'activité / rubrique : un type est rangé dans une seule rubrique par version.
CREATE TABLE gabarit_rubrique_type (
    rubrique_id INT NOT NULL REFERENCES gabarit_rubrique(id) ON DELETE CASCADE,
    gabarit_version_id INT NOT NULL REFERENCES gabarit_version(id) ON DELETE CASCADE,
    type_activite_id INT NOT NULL REFERENCES type_activite(id),
    PRIMARY KEY (rubrique_id, type_activite_id),
    CONSTRAINT uk_gabarit_rubrique_type UNIQUE (gabarit_version_id, type_activite_id)
);
--rollback DROP TABLE gabarit_rubrique_type;
--rollback DROP TABLE gabarit_rubrique;
--rollback DROP TABLE gabarit_version;

--changeset yesim:us23-permission-catalogue
-- Réservé à l'administrateur fonctionnel. C'est une permission de la grille : elle peut aussi être déléguée.
INSERT INTO permission (code, libelle) VALUES ('CATALOGUE_ADMIN', 'Administrer le catalogue d''activités et les gabarits documentaires');
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM role r, permission p
WHERE r.code = 'ADMIN_FONCTIONNEL' AND p.code = 'CATALOGUE_ADMIN';
--rollback DELETE FROM role_permission WHERE permission_id IN (SELECT id FROM permission WHERE code = 'CATALOGUE_ADMIN');
--rollback DELETE FROM permission WHERE code = 'CATALOGUE_ADMIN';

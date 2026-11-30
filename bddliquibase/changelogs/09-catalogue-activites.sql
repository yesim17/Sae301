--liquibase formatted sql
-- US-05 : catalogue complet de la production scientifique, regroupé par catégorie.

--changeset yesim:ajouter-colonne-categorie-type-activite
-- Le menu des types devient long : chaque type est rangé dans une catégorie pour regrouper le menu.
ALTER TABLE type_activite ADD COLUMN categorie VARCHAR(50) DEFAULT 'Activités individuelles' NOT NULL;
ALTER TABLE type_activite ADD CONSTRAINT chk_type_activite_categorie
    CHECK (categorie IN ('Activités individuelles', 'Publications', 'Encadrement doctoral',
                         'Contrats et financements', 'Production technique', 'Rayonnement', 'Responsabilités'));
--rollback ALTER TABLE type_activite DROP CONSTRAINT chk_type_activite_categorie;
--rollback ALTER TABLE type_activite DROP COLUMN categorie;

--changeset jordi:classer-types-activite-existants
-- Les types déjà en base gardent leur code (des activités les utilisent), seule leur catégorie change.
-- Conférence invitée, présidence de session, relecture, comité de sélection et expertise restent
-- dans « Activités individuelles » (valeur par défaut).
UPDATE type_activite SET categorie = 'Contrats et financements' WHERE code = 'PROJ_RECH';
UPDATE type_activite SET categorie = 'Rayonnement' WHERE code = 'ORG_EVENT';
UPDATE type_activite SET categorie = 'Production technique' WHERE code = 'GEST_PLAT';
UPDATE type_activite SET categorie = 'Encadrement doctoral' WHERE code = 'ENCADR_PARTAGE';
--rollback UPDATE type_activite SET categorie = 'Activités individuelles' WHERE code IN ('PROJ_RECH', 'ORG_EVENT', 'GEST_PLAT', 'ENCADR_PARTAGE');

--changeset baptiste:ajouter-types-production-scientifique
-- Toute la production du sujet. Ces types sont individuels ; leurs champs propres sont dans CHAMPS_PAR_TYPE (model/activite.php).
INSERT INTO type_activite (code, libelle, description, est_collectif, categorie) VALUES
('MANDAT', 'Mandat national ou institutionnel', 'Mandat électif ou nominatif dans une instance nationale ou de l''établissement', FALSE, 'Activités individuelles'),
('PUBLI_ARTICLE', 'Article dans une revue', 'Article publié dans une revue scientifique', FALSE, 'Publications'),
('PUBLI_COMM_ACTES', 'Communication avec comité de lecture', 'Communication publiée dans les actes d''une conférence avec comité de lecture', FALSE, 'Publications'),
('PUBLI_OUVRAGE', 'Ouvrage', 'Ouvrage scientifique ou direction d''ouvrage', FALSE, 'Publications'),
('PUBLI_CHAPITRE', 'Chapitre d''ouvrage', 'Chapitre publié dans un ouvrage collectif', FALSE, 'Publications'),
('PUBLI_PREPRINT', 'Prépublication', 'Article déposé dans une archive ouverte avant publication', FALSE, 'Publications'),
('PUBLI_COMM_SANS_ACTES', 'Communication sans actes', 'Communication orale ou poster sans publication dans des actes', FALSE, 'Publications'),
('THESE_ENCADREMENT', 'Encadrement de thèse', 'Direction, co-direction ou co-encadrement d''une thèse', FALSE, 'Encadrement doctoral'),
('SOUTENANCE', 'Soutenance de thèse ou d''HDR', 'Soutenance de thèse ou d''habilitation à diriger des recherches', FALSE, 'Encadrement doctoral'),
('CONTRAT', 'Contrat ou financement', 'Contrat de recherche ou financement obtenu sur appel à projets', FALSE, 'Contrats et financements'),
('LOGICIEL', 'Logiciel', 'Logiciel développé et diffusé', FALSE, 'Production technique'),
('JEU_DONNEES', 'Jeu de données', 'Jeu de données produit et diffusé', FALSE, 'Production technique'),
('BREVET', 'Brevet', 'Brevet déposé', FALSE, 'Production technique'),
('EDITORIAL', 'Activité éditoriale', 'Comité de rédaction d''une revue ou édition d''un numéro spécial', FALSE, 'Rayonnement'),
('INVITE_MOBILITE', 'Chercheur invité ou mobilité', 'Accueil d''un chercheur invité ou séjour dans un autre établissement', FALSE, 'Rayonnement'),
('VULGARISATION', 'Diffusion et vulgarisation', 'Diffusion de la culture scientifique auprès du grand public', FALSE, 'Rayonnement'),
('RESP_COLLECTIVE', 'Responsabilité collective', 'Responsabilité au laboratoire ou à l''université', FALSE, 'Responsabilités'),
('RESP_PEDAGOGIQUE', 'Responsabilité pédagogique', 'Responsabilité d''une formation, d''un diplôme ou d''une année', FALSE, 'Responsabilités');
--rollback DELETE FROM type_activite WHERE code IN ('MANDAT', 'PUBLI_ARTICLE', 'PUBLI_COMM_ACTES', 'PUBLI_OUVRAGE', 'PUBLI_CHAPITRE', 'PUBLI_PREPRINT', 'PUBLI_COMM_SANS_ACTES', 'THESE_ENCADREMENT', 'SOUTENANCE', 'CONTRAT', 'LOGICIEL', 'JEU_DONNEES', 'BREVET', 'EDITORIAL', 'INVITE_MOBILITE', 'VULGARISATION', 'RESP_COLLECTIVE', 'RESP_PEDAGOGIQUE');

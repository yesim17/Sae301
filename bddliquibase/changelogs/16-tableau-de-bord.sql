--liquibase formatted sql

--changeset baptiste:permission-tableau-de-bord
-- US-15 : le tableau de bord consolidé est réservé aux responsables (direction, direction adjointe,
-- responsable ou co-responsable d'une entité). Le rôle RESPONSABLE est donné automatiquement à qui a une
-- responsabilité en cours (13-responsabilites.sql) : la permission suit donc les mandats.
-- Le contrôleur vérifie en plus que l'entité choisie est bien dans le périmètre du responsable.
INSERT INTO permission (code, libelle) VALUES ('TABLEAU_BORD_VIEW', 'Consulter le tableau de bord de son périmètre');
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM role r, permission p
WHERE r.code = 'RESPONSABLE' AND p.code = 'TABLEAU_BORD_VIEW';
--rollback DELETE FROM role_permission WHERE permission_id IN (SELECT id FROM permission WHERE code = 'TABLEAU_BORD_VIEW');
--rollback DELETE FROM permission WHERE code = 'TABLEAU_BORD_VIEW';

--changeset baptiste:create-table-preference-tableau-bord
-- US-15 : réglages du tableau de bord de chaque responsable, retrouvés à sa visite suivante :
-- dernier périmètre et dernière période choisis, colonne de tri et sens du tri.
CREATE TABLE preference_tableau_bord (
    personnel_id INT PRIMARY KEY REFERENCES personnel(id) ON DELETE CASCADE,
    entite_id INT REFERENCES entite(id) ON DELETE SET NULL,
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    tri VARCHAR(30) NOT NULL DEFAULT 'nom',
    sens VARCHAR(4) NOT NULL DEFAULT 'ASC',
    mis_a_jour_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_preference_periode CHECK (date_fin >= date_debut),
    CONSTRAINT chk_preference_sens CHECK (sens IN ('ASC', 'DESC'))
);
--rollback DROP TABLE preference_tableau_bord;

--changeset baptiste:create-table-preference-colonne
-- US-15 : colonnes affichées par le responsable, dans l'ordre qu'il a choisi (position 1, 2, 3...).
-- Une colonne absente de la table est masquée.
CREATE TABLE preference_colonne (
    personnel_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    colonne VARCHAR(30) NOT NULL,
    position INT NOT NULL,
    PRIMARY KEY (personnel_id, colonne)
);
--rollback DROP TABLE preference_colonne;

--changeset baptiste:create-table-preference-exclusion
-- US-15 : personnels que le responsable a retirés des calculs de son tableau de bord.
CREATE TABLE preference_exclusion (
    personnel_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    exclu_id INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    PRIMARY KEY (personnel_id, exclu_id)
);
--rollback DROP TABLE preference_exclusion;

--changeset baptiste:insert-tableau-de-bord-de-test
-- US-15 : données de test pour voir le tableau de bord se remplir.
-- - Yesim Sehil dirige le laboratoire : elle voit tout le laboratoire, département par département.
-- - Jean Dupont est dans deux groupes : son article compte dans les deux sous-totaux, une seule fois au total.
-- - Le projet ANR de Thomas Petit (Automatique) a une participante d'Informatique : partagé entre départements.
-- - Nadia Haddad a changé de groupe le 01/09/2025 : chaque activité compte pour le groupe où elle était ce jour-là.
-- - Un brouillon et une participation en attente ne sont pas comptés.
INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
SELECT p.id, e.id, 'DIRECTION', '2024-09-01'
FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'YSEHIL2026' AND e.type_entite = 'LABORATOIRE';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Apprentissage frugal pour les systèmes embarqués', '2026-02-10', FALSE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'JDUPONT2026' AND t.code = 'PUBLI_ARTICLE';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Organisation des journées Réseaux et sécurité 2026', '2026-03-12', TRUE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'MLEROY2026' AND t.code = 'ORG_EVENT';

INSERT INTO activite_participant (activite_id, personnel_id, role, est_confirme, statut)
SELECT a.id, p.id, 'Co-organisateur', TRUE, 'CONFIRME'
FROM activite a, personnel p
WHERE a.titre = 'Organisation des journées Réseaux et sécurité 2026' AND p.identifiant_scientifique = 'JDUPONT2026';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Projet ANR robotique coopérative', '2026-01-15', TRUE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'TPETIT2026' AND t.code = 'PROJ_RECH';

INSERT INTO activite_participant (activite_id, personnel_id, role, est_confirme, statut)
SELECT a.id, p.id, 'Partenaire', TRUE, 'CONFIRME'
FROM activite a, personnel p
WHERE a.titre = 'Projet ANR robotique coopérative' AND p.identifiant_scientifique = 'CDUBOIS2026';

INSERT INTO activite_participant (activite_id, personnel_id, role, est_confirme, statut)
SELECT a.id, p.id, 'Technicien du projet', FALSE, 'EN_ATTENTE'
FROM activite a, personnel p
WHERE a.titre = 'Projet ANR robotique coopérative' AND p.identifiant_scientifique = 'LMOREAU2026';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Protocoles de routage sécurisés', '2025-06-12', FALSE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'NHADDAD2026' AND t.code = 'PUBLI_COMM_ACTES';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Encadrement de la thèse de M. Garnier', '2026-03-01', FALSE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'NHADDAD2026' AND t.code = 'THESE_ENCADREMENT';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Banc de test pour drones', '2026-02-20', FALSE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'LMOREAU2026' AND t.code = 'LOGICIEL';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Atelier pour la Fête de la science', '2025-10-08', FALSE, 'soumise', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'CDUBOIS2026' AND t.code = 'VULGARISATION';

INSERT INTO activite (personnel_id, titre, date_activite, est_collective, statut, type_activite_id, structure_id)
SELECT p.id, 'Article en préparation', '2026-04-01', FALSE, 'brouillon', t.id, p.structure_id
FROM personnel p, type_activite t WHERE p.identifiant_scientifique = 'MLEROY2026' AND t.code = 'PUBLI_ARTICLE';
--rollback DELETE FROM activite_participant WHERE activite_id IN (SELECT id FROM activite WHERE titre IN ('Organisation des journées Réseaux et sécurité 2026', 'Projet ANR robotique coopérative'));
--rollback DELETE FROM activite WHERE titre IN ('Apprentissage frugal pour les systèmes embarqués', 'Organisation des journées Réseaux et sécurité 2026', 'Projet ANR robotique coopérative', 'Protocoles de routage sécurisés', 'Encadrement de la thèse de M. Garnier', 'Banc de test pour drones', 'Atelier pour la Fête de la science', 'Article en préparation');
--rollback DELETE FROM responsabilite WHERE fonction = 'DIRECTION' AND date_debut = '2024-09-01' AND entite_id IN (SELECT id FROM entite WHERE type_entite = 'LABORATOIRE');

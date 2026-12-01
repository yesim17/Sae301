--liquibase formatted sql

--changeset baptiste:create-table-entite
-- US-04 : organisation du laboratoire en trois niveaux : laboratoire > départements > groupes.
-- Chaque entité pointe vers son parent (parent_id) : un département vers le laboratoire, un groupe vers son département.
-- Le laboratoire est le seul à ne pas avoir de parent. Les autres règles (bon type de parent) sont vérifiées en PHP.
CREATE TABLE entite (
    id SERIAL PRIMARY KEY,
    nom VARCHAR(150) NOT NULL,
    type_entite VARCHAR(20) NOT NULL CHECK (type_entite IN ('LABORATOIRE', 'DEPARTEMENT', 'GROUPE')),
    parent_id INT REFERENCES entite(id),
    est_actif BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (type_entite = 'LABORATOIRE' OR parent_id IS NOT NULL)
);
--rollback DROP TABLE entite;

--changeset baptiste:insert-organisation-de-test
-- Jeu de test : un laboratoire, deux départements et trois groupes.
INSERT INTO entite (nom, type_entite) VALUES ('Laboratoire de recherche', 'LABORATOIRE');
INSERT INTO entite (nom, type_entite, parent_id)
SELECT 'Département Informatique', 'DEPARTEMENT', id FROM entite WHERE type_entite = 'LABORATOIRE';
INSERT INTO entite (nom, type_entite, parent_id)
SELECT 'Département Automatique', 'DEPARTEMENT', id FROM entite WHERE type_entite = 'LABORATOIRE';
INSERT INTO entite (nom, type_entite, parent_id)
SELECT 'Groupe Systèmes intelligents', 'GROUPE', id FROM entite WHERE nom = 'Département Informatique';
INSERT INTO entite (nom, type_entite, parent_id)
SELECT 'Groupe Réseaux et sécurité', 'GROUPE', id FROM entite WHERE nom = 'Département Informatique';
INSERT INTO entite (nom, type_entite, parent_id)
SELECT 'Groupe Commande et contrôle', 'GROUPE', id FROM entite WHERE nom = 'Département Automatique';
--rollback DELETE FROM entite WHERE type_entite = 'GROUPE';
--rollback DELETE FROM entite WHERE type_entite = 'DEPARTEMENT';
--rollback DELETE FROM entite WHERE type_entite = 'LABORATOIRE';

--changeset baptiste:create-table-personnel-rattachement
-- US-04 : rattachement d'un personnel à un groupe, avec ses dates.
-- Un personnel peut avoir plusieurs rattachements en cours en même temps (date_fin vide).
-- Quand un rattachement se termine, on remplit date_fin : la ligne reste, l'historique n'est jamais perdu.
CREATE TABLE personnel_rattachement (
    id SERIAL PRIMARY KEY,
    personnel_id INT NOT NULL REFERENCES personnel(id),
    entite_id INT NOT NULL REFERENCES entite(id),
    date_debut DATE NOT NULL,
    date_fin DATE
);
--rollback DROP TABLE personnel_rattachement;

--changeset baptiste:insert-rattachements-de-test
-- Jeu de test : Jean est rattaché à deux groupes en même temps ;
-- Nadia a changé de groupe (son ancien rattachement est terminé mais reste dans l'historique).
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'JDUPONT2026' AND e.nom = 'Groupe Systèmes intelligents';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'JDUPONT2026' AND e.nom = 'Groupe Réseaux et sécurité';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'MLEROY2026' AND e.nom = 'Groupe Réseaux et sécurité';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'TPETIT2026' AND e.nom = 'Groupe Commande et contrôle';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-10-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'CDUBOIS2026' AND e.nom = 'Groupe Systèmes intelligents';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'LMOREAU2026' AND e.nom = 'Groupe Commande et contrôle';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut, date_fin)
SELECT p.id, e.id, '2023-09-01', '2025-08-31' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'NHADDAD2026' AND e.nom = 'Groupe Réseaux et sécurité';
INSERT INTO personnel_rattachement (personnel_id, entite_id, date_debut)
SELECT p.id, e.id, '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'NHADDAD2026' AND e.nom = 'Groupe Commande et contrôle';
--rollback DELETE FROM personnel_rattachement;

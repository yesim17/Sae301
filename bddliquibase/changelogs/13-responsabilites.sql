--liquibase formatted sql

--changeset yesim:create-table-responsabilite
-- US-04 : responsabilité (fonction de gestion) d'un personnel sur une entité du laboratoire :
-- le laboratoire, un département ou un groupe, avec les dates du mandat.
-- À la fin du mandat, on remplit date_fin : la ligne reste, l'historique n'est jamais perdu.
CREATE TABLE responsabilite (
    id SERIAL PRIMARY KEY,
    personnel_id INT NOT NULL REFERENCES personnel(id),
    entite_id INT NOT NULL REFERENCES entite(id),
    fonction VARCHAR(30) NOT NULL CHECK (fonction IN ('DIRECTION', 'DIRECTION_ADJOINTE', 'RESPONSABLE', 'CO_RESPONSABLE')),
    date_debut DATE NOT NULL,
    date_fin DATE,
    CHECK (date_fin IS NULL OR date_fin >= date_debut)
);
--rollback DROP TABLE responsabilite;

--changeset yesim:create-role-responsable
-- Rôle « Responsable » : il ne se coche pas à la main sur un profil.
-- Un personnel le détient tant qu'il a une responsabilité en cours (voir chargerUtilisateur dans model/droits.php),
-- et le perd automatiquement le lendemain de la fin de son mandat.
-- Il donne accès à la comparaison de périodes (US-17) ; l'administrateur peut le modifier dans la grille des droits.
INSERT INTO role (code, libelle) VALUES ('RESPONSABLE', 'Responsable d''une entité du laboratoire');

INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM role r, permission p
WHERE r.code = 'RESPONSABLE' AND p.code = 'ACTIVITE_COMPARE';
--rollback DELETE FROM role_permission WHERE role_id IN (SELECT id FROM role WHERE code = 'RESPONSABLE');
--rollback DELETE FROM role WHERE code = 'RESPONSABLE';

--changeset yesim:insert-responsabilites-de-test
-- Jeu de test : Thomas Petit dirige le département Automatique ;
-- Marie Leroy est responsable du groupe Réseaux et sécurité depuis septembre 2025 ;
-- Nadia Haddad l'était avant elle : son mandat est terminé mais reste dans l'historique.
INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
SELECT p.id, e.id, 'DIRECTION', '2024-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'TPETIT2026' AND e.nom = 'Département Automatique';
INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut)
SELECT p.id, e.id, 'RESPONSABLE', '2025-09-01' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'MLEROY2026' AND e.nom = 'Groupe Réseaux et sécurité';
INSERT INTO responsabilite (personnel_id, entite_id, fonction, date_debut, date_fin)
SELECT p.id, e.id, 'RESPONSABLE', '2023-09-01', '2025-08-31' FROM personnel p, entite e
WHERE p.identifiant_scientifique = 'NHADDAD2026' AND e.nom = 'Groupe Réseaux et sécurité';
--rollback DELETE FROM responsabilite;

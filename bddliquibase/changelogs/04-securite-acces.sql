-- liquibase formatted sql
-- US-01 : connexion sécurisée par identifiant et mot de passe, matrice de droits et délégation temporaire.

--changeset yessim17:hacher-mots-de-passe
-- Aucun mot de passe ne reste en clair : les mots de passe existants sont hachés en bcrypt
-- (compatible avec password_verify() de PHP), et la valeur par défaut '1234' est supprimée.
-- Ce changement est irréversible : un hachage ne peut pas être ramené au texte d'origine.
CREATE EXTENSION IF NOT EXISTS pgcrypto;
ALTER TABLE personnel ALTER COLUMN password_hash DROP DEFAULT;
UPDATE personnel
SET password_hash = crypt(password_hash, gen_salt('bf', 10))
WHERE password_hash IS NOT NULL AND password_hash NOT LIKE '$2_$%';

--changeset yessim17:matrice-consulter-exporter
-- La comparaison de périodes expose le contenu scientifique des activités : elle a sa propre
-- permission, qui n'est pas accordée au gestionnaire RH (auparavant via ACTIVITE_VALIDATE).
INSERT INTO permission (code, libelle) VALUES
('ACTIVITE_COMPARE', 'Consulter le contenu scientifique (comparaison de périodes)'),
('RAPPORT_EXPORT', 'Exporter son rapport d''activités (PDF, CSV)');

INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM role r, permission p
WHERE r.code = 'ADMIN_FONCTIONNEL' AND p.code = 'ACTIVITE_COMPARE';

-- L'export du rapport restait ouvert à tout personnel connecté : on conserve ce comportement.
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM role r, permission p
WHERE r.code IN ('ADMIN_FONCTIONNEL', 'RESPONSABLE_RH', 'PERSONNEL') AND p.code = 'RAPPORT_EXPORT';

-- Le libellé décrit tout ce que la permission ouvre (liste, création, modification, désactivation).
UPDATE permission SET libelle = 'Gérer les profils (créer, modifier, désactiver)' WHERE code = 'PROFIL_DISABLE';
--rollback UPDATE permission SET libelle = 'Désactiver un profil utilisateur' WHERE code = 'PROFIL_DISABLE';
--rollback DELETE FROM role_permission WHERE permission_id IN (SELECT id FROM permission WHERE code IN ('ACTIVITE_COMPARE', 'RAPPORT_EXPORT'));
--rollback DELETE FROM permission WHERE code IN ('ACTIVITE_COMPARE', 'RAPPORT_EXPORT');

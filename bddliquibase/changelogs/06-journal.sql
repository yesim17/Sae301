-- liquibase formatted sql
-- US-01 : traçabilité des données (§5.11 du sujet).
-- Chaque création, modification ou suppression faite par l'application est enregistrée dans « journal »,
-- avec son auteur, sa date et la valeur précédente. C'est le code PHP qui remplit cette table
-- (model/journal.php), de même que les consultations de dossiers individuels.

--changeset baptiste:creer-table-journal
-- Pas de clé étrangère vers personnel : une trace doit rester lisible quoi qu'il arrive au profil.
-- valeur_precedente et valeur_nouvelle contiennent la ligne concernée, écrite au format JSON par PHP.
CREATE TABLE journal (
    id SERIAL PRIMARY KEY,
    date_action TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    auteur_id INT,
    action VARCHAR(20) NOT NULL,
    objet VARCHAR(50) NOT NULL,
    objet_id INT,
    valeur_precedente TEXT,
    valeur_nouvelle TEXT,
    CONSTRAINT chk_journal_action CHECK (action IN ('CREATION', 'MODIFICATION', 'SUPPRESSION', 'CONSULTATION'))
);
--rollback DROP TABLE journal;

--changeset noa:permission-consulter-journal
-- Le journal contient les anciennes valeurs des activités (contenu scientifique) :
-- cette permission n'est jamais accordée au gestionnaire RH (voir model/droits.php).
INSERT INTO permission (code, libelle) VALUES ('JOURNAL_VIEW', 'Consulter le journal des actions');
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM role r, permission p
WHERE r.code = 'ADMIN_FONCTIONNEL' AND p.code = 'JOURNAL_VIEW';
--rollback DELETE FROM role_permission WHERE permission_id IN (SELECT id FROM permission WHERE code = 'JOURNAL_VIEW');
--rollback DELETE FROM permission WHERE code = 'JOURNAL_VIEW';

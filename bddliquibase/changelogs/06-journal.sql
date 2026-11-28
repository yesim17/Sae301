-- liquibase formatted sql
-- US-01 : traçabilité des données (§5.11 du sujet).
-- Toute création, modification ou suppression dans les tables métier est enregistrée dans « journal »,
-- avec son auteur, sa date et la valeur précédente. Les consultations de dossiers individuels y sont
-- ajoutées par l'application (model/journal.php).

--changeset sae301:creer-table-journal
-- Pas de clé étrangère vers personnel : une trace doit rester lisible quoi qu'il arrive au profil.
CREATE TABLE journal (
    id BIGSERIAL PRIMARY KEY,
    date_action TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    auteur_id INT,
    action VARCHAR(20) NOT NULL,
    objet VARCHAR(50) NOT NULL,
    objet_id INT,
    valeur_precedente JSONB,
    valeur_nouvelle JSONB,
    CONSTRAINT chk_journal_action CHECK (action IN ('CREATION', 'MODIFICATION', 'SUPPRESSION', 'CONSULTATION'))
);
CREATE INDEX idx_journal_date ON journal (date_action);
CREATE INDEX idx_journal_objet ON journal (objet, objet_id);
CREATE INDEX idx_journal_auteur ON journal (auteur_id);
--rollback DROP TABLE journal;

--changeset sae301:fonction-journal splitStatements:false
-- Fonction appelée par les déclencheurs après chaque INSERT, UPDATE ou DELETE.
-- L'auteur est lu dans le paramètre de session « sae.personnel_id », que l'application
-- renseigne au début de chaque requête (definirAuteurJournal). Vide = action automatique.
-- Le hachage du mot de passe n'est jamais recopié dans le journal.
CREATE OR REPLACE FUNCTION journaliser_modification() RETURNS trigger AS $$
DECLARE
    avant JSONB;
    apres JSONB;
BEGIN
    IF TG_OP IN ('UPDATE', 'DELETE') THEN
        avant := to_jsonb(OLD) - 'password_hash';
    END IF;
    IF TG_OP IN ('INSERT', 'UPDATE') THEN
        apres := to_jsonb(NEW) - 'password_hash';
    END IF;

    -- Une mise à jour qui ne change rien de visible (par exemple la remise à niveau
    -- du hachage d'un mot de passe) ne crée pas de ligne.
    IF TG_OP = 'UPDATE' AND avant = apres THEN
        RETURN NULL;
    END IF;

    INSERT INTO journal (auteur_id, action, objet, objet_id, valeur_precedente, valeur_nouvelle)
    VALUES (
        NULLIF(current_setting('sae.personnel_id', TRUE), '')::INT,
        CASE TG_OP WHEN 'INSERT' THEN 'CREATION' WHEN 'UPDATE' THEN 'MODIFICATION' ELSE 'SUPPRESSION' END,
        TG_TABLE_NAME,
        (COALESCE(apres, avant) ->> 'id')::INT,
        avant,
        apres
    );
    RETURN NULL; -- déclencheur AFTER : la valeur renvoyée est ignorée
END;
$$ LANGUAGE plpgsql;
--rollback DROP FUNCTION journaliser_modification();

--changeset sae301:proteger-journal splitStatements:false
-- Le journal ne se modifie pas : une trace ne peut être ni corrigée, ni effacée par l'application.
-- Seule exception : les lignes de plus d'un an, supprimées par la purge (durée de conservation
-- annoncée sur la page « Données personnelles »).
CREATE OR REPLACE FUNCTION proteger_journal() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' AND OLD.date_action < NOW() - INTERVAL '1 year' THEN
        RETURN OLD;
    END IF;
    RAISE EXCEPTION 'Le journal ne peut pas être modifié (seules les entrées de plus d''un an peuvent être purgées).';
END;
$$ LANGUAGE plpgsql;
--rollback DROP FUNCTION proteger_journal();

--changeset sae301:declencheur-proteger-journal
CREATE TRIGGER trg_proteger_journal BEFORE UPDATE OR DELETE ON journal
    FOR EACH ROW EXECUTE FUNCTION proteger_journal();
--rollback DROP TRIGGER trg_proteger_journal ON journal;

--changeset sae301:declencheurs-journal
-- Tables métier suivies. Les alertes (notification) et l'historique des relances (relance)
-- ne sont pas suivis : ce sont déjà des messages techniques générés par l'application.
CREATE TRIGGER trg_journal_personnel AFTER INSERT OR UPDATE OR DELETE ON personnel
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_personnel_role AFTER INSERT OR UPDATE OR DELETE ON personnel_role
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_personnel_statut_historique AFTER INSERT OR UPDATE OR DELETE ON personnel_statut_historique
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_role AFTER INSERT OR UPDATE OR DELETE ON role
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_permission AFTER INSERT OR UPDATE OR DELETE ON permission
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_role_permission AFTER INSERT OR UPDATE OR DELETE ON role_permission
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_delegation_droit AFTER INSERT OR UPDATE OR DELETE ON delegation_droit
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_activite AFTER INSERT OR UPDATE OR DELETE ON activite
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_activite_participant AFTER INSERT OR UPDATE OR DELETE ON activite_participant
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_campagne AFTER INSERT OR UPDATE OR DELETE ON campagne
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_structure AFTER INSERT OR UPDATE OR DELETE ON structure
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_type_activite AFTER INSERT OR UPDATE OR DELETE ON type_activite
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
CREATE TRIGGER trg_journal_gabarit AFTER INSERT OR UPDATE OR DELETE ON gabarit
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
--rollback DROP TRIGGER trg_journal_gabarit ON gabarit;
--rollback DROP TRIGGER trg_journal_type_activite ON type_activite;
--rollback DROP TRIGGER trg_journal_structure ON structure;
--rollback DROP TRIGGER trg_journal_campagne ON campagne;
--rollback DROP TRIGGER trg_journal_activite_participant ON activite_participant;
--rollback DROP TRIGGER trg_journal_activite ON activite;
--rollback DROP TRIGGER trg_journal_delegation_droit ON delegation_droit;
--rollback DROP TRIGGER trg_journal_role_permission ON role_permission;
--rollback DROP TRIGGER trg_journal_permission ON permission;
--rollback DROP TRIGGER trg_journal_role ON role;
--rollback DROP TRIGGER trg_journal_personnel_statut_historique ON personnel_statut_historique;
--rollback DROP TRIGGER trg_journal_personnel_role ON personnel_role;
--rollback DROP TRIGGER trg_journal_personnel ON personnel;

--changeset sae301:permission-consulter-journal
-- Le journal contient les anciennes valeurs des activités (contenu scientifique) :
-- cette permission n'est jamais accordée au gestionnaire RH (voir model/droits.php).
INSERT INTO permission (code, libelle) VALUES ('JOURNAL_VIEW', 'Consulter le journal des actions');
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM role r, permission p
WHERE r.code = 'ADMIN_FONCTIONNEL' AND p.code = 'JOURNAL_VIEW';
--rollback DELETE FROM role_permission WHERE permission_id IN (SELECT id FROM permission WHERE code = 'JOURNAL_VIEW');
--rollback DELETE FROM permission WHERE code = 'JOURNAL_VIEW';

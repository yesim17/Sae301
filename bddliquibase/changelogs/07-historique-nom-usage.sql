-- liquibase formatted sql
-- US-02 : historique des noms d'usage.
-- Changer le nom d'usage d'un profil ne doit pas faire disparaître l'ancien : chaque nom d'usage
-- est conservé avec sa période (date de début, date de fin), comme les statuts dans
-- personnel_statut_historique.

--changeset noa:creer-historique-nom-usage
-- nom_usage peut être vide : la personne utilise alors son nom de naissance sur cette période.
-- Pas de suppression en cascade : un profil n'est jamais supprimé (règle 4.1 du sujet),
-- et la base refuse de supprimer un profil qui a un historique.
CREATE TABLE personnel_nom_usage_historique (
    id SERIAL PRIMARY KEY,
    personnel_id INT NOT NULL REFERENCES personnel(id),
    nom_usage VARCHAR(100),
    date_debut DATE NOT NULL,
    date_fin DATE,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_nom_usage_periode CHECK (date_fin IS NULL OR date_fin >= date_debut)
);
CREATE INDEX idx_historique_nom_usage_personnel
    ON personnel_nom_usage_historique (personnel_id, date_debut);
--rollback DROP TABLE personnel_nom_usage_historique;

--changeset noa:initialiser-historique-nom-usage
-- Les profils existants n'ont pas encore d'historique : on ouvre une période avec leur nom d'usage actuel.
INSERT INTO personnel_nom_usage_historique (personnel_id, nom_usage, date_debut)
SELECT p.id, p.nom_usage, COALESCE(p.cree_le::date, CURRENT_DATE)
FROM personnel p
WHERE NOT EXISTS (
    SELECT 1 FROM personnel_nom_usage_historique h WHERE h.personnel_id = p.id
);
--rollback DELETE FROM personnel_nom_usage_historique;

--changeset noa:journaliser-historique-nom-usage
-- Comme les autres tables métier, l'historique est suivi par le journal (fonction créée dans 06-journal.sql).
CREATE TRIGGER trg_journal_personnel_nom_usage_historique AFTER INSERT OR UPDATE OR DELETE ON personnel_nom_usage_historique
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
--rollback DROP TRIGGER trg_journal_personnel_nom_usage_historique ON personnel_nom_usage_historique;

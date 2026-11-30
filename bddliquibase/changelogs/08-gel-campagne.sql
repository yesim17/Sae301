-- liquibase formatted sql
-- US-14 : gel automatique des données d'une campagne clôturée, et réouverture exceptionnelle tracée.
-- Le gel est appliqué par PostgreSQL (déclencheurs) : il vaut pour toute écriture dans la base,
-- que ce soit une page de l'application ou une API ajoutée plus tard.

--changeset sae301:create-table-campagne-reouverture
-- Une ligne = une réouverture exceptionnelle (en cours tant que ferme_le est vide).
-- personnel_cible_id vide = réouverture pour tout le monde ; sinon, pour cette seule personne.
CREATE TABLE campagne_reouverture (
    id SERIAL PRIMARY KEY,
    campagne_id INT NOT NULL REFERENCES campagne(id) ON DELETE CASCADE,
    personnel_cible_id INT REFERENCES personnel(id) ON DELETE CASCADE,
    motif TEXT NOT NULL CONSTRAINT chk_reouverture_motif CHECK (length(trim(motif)) > 0),
    ouvert_par INT REFERENCES personnel(id) ON DELETE SET NULL,
    ouvert_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ferme_par INT REFERENCES personnel(id) ON DELETE SET NULL,
    ferme_le TIMESTAMP
);
CREATE INDEX idx_reouverture_campagne ON campagne_reouverture (campagne_id) WHERE ferme_le IS NULL;
-- Chaque ouverture et chaque nouveau gel sont aussi inscrits dans le journal (auteur, date, valeurs).
CREATE TRIGGER trg_journal_campagne_reouverture AFTER INSERT OR UPDATE OR DELETE ON campagne_reouverture
    FOR EACH ROW EXECUTE FUNCTION journaliser_modification();
--rollback DROP TRIGGER trg_journal_campagne_reouverture ON campagne_reouverture;
--rollback DROP INDEX idx_reouverture_campagne;
--rollback DROP TABLE campagne_reouverture;

--changeset sae301:fonctions-gel-campagne splitStatements:false
-- Renvoie l'identifiant de la campagne qui gèle cette date pour cette personne, ou NULL.
-- Une période est gelée quand une campagne qui la couvre est clôturée (avant terme ou arrivée à échéance),
-- sauf si une réouverture en cours concerne tout le monde ou cette personne.
CREATE OR REPLACE FUNCTION campagne_gelant(p_date DATE, p_personnel INT) RETURNS INT AS $$
    SELECT c.id
    FROM campagne c
    WHERE p_date BETWEEN c.date_debut AND c.date_fin
      AND (NOT c.est_actif OR c.date_fin < CURRENT_DATE)
      AND NOT EXISTS (
          SELECT 1 FROM campagne_reouverture r
          WHERE r.campagne_id = c.id AND r.ferme_le IS NULL
            AND (r.personnel_cible_id IS NULL OR r.personnel_cible_id = p_personnel)
      )
    ORDER BY c.date_fin DESC, c.id DESC
    LIMIT 1;
$$ LANGUAGE sql STABLE;

CREATE OR REPLACE FUNCTION periode_gelee(p_date DATE, p_personnel INT) RETURNS BOOLEAN AS $$
    SELECT campagne_gelant(p_date, p_personnel) IS NOT NULL;
$$ LANGUAGE sql STABLE;
--rollback DROP FUNCTION periode_gelee(DATE, INT);
--rollback DROP FUNCTION campagne_gelant(DATE, INT);

--changeset sae301:declencheurs-gel-campagne splitStatements:false
-- Activité : création, modification et suppression refusées dans une période gelée.
-- Le code d'erreur GEL01 est reconnu par index.php, qui affiche alors un message clair.
CREATE OR REPLACE FUNCTION bloquer_periode_gelee_activite() RETURNS trigger AS $$
DECLARE
    v_id INT;
    v_titre TEXT;
BEGIN
    IF TG_OP IN ('UPDATE', 'DELETE') THEN
        v_id := campagne_gelant(OLD.date_activite, OLD.personnel_id);
    END IF;
    IF v_id IS NULL AND TG_OP IN ('INSERT', 'UPDATE') THEN
        v_id := campagne_gelant(NEW.date_activite, NEW.personnel_id);
    END IF;
    IF v_id IS NOT NULL THEN
        SELECT titre INTO v_titre FROM campagne WHERE id = v_id;
        RAISE EXCEPTION 'La période de la campagne « % » est gelée : aucune modification n''est possible. Seul un administrateur fonctionnel peut la rouvrir.', v_titre
            USING ERRCODE = 'GEL01';
    END IF;
    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Participation : bloquée si la période est gelée à la fois pour le déclarant et pour le participant
-- (une réouverture ciblée sur l'un des deux suffit à autoriser la correction).
CREATE OR REPLACE FUNCTION bloquer_periode_gelee_participation() RETURNS trigger AS $$
DECLARE
    v_participation activite_participant%ROWTYPE;
    v_activite activite%ROWTYPE;
    v_id INT;
    v_titre TEXT;
BEGIN
    IF TG_OP = 'DELETE' THEN
        v_participation := OLD;
    ELSE
        v_participation := NEW;
    END IF;

    SELECT * INTO v_activite FROM activite WHERE id = v_participation.activite_id;
    IF FOUND THEN
        v_id := campagne_gelant(v_activite.date_activite, v_activite.personnel_id);
        IF v_id IS NOT NULL
           AND campagne_gelant(v_activite.date_activite, v_participation.personnel_id) IS NOT NULL THEN
            SELECT titre INTO v_titre FROM campagne WHERE id = v_id;
            RAISE EXCEPTION 'La période de la campagne « % » est gelée : aucune modification n''est possible. Seul un administrateur fonctionnel peut la rouvrir.', v_titre
                USING ERRCODE = 'GEL01';
        END IF;
    END IF;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_gel_activite BEFORE INSERT OR UPDATE OR DELETE ON activite
    FOR EACH ROW EXECUTE FUNCTION bloquer_periode_gelee_activite();
CREATE TRIGGER trg_gel_activite_participant BEFORE INSERT OR UPDATE OR DELETE ON activite_participant
    FOR EACH ROW EXECUTE FUNCTION bloquer_periode_gelee_participation();
--rollback DROP TRIGGER trg_gel_activite_participant ON activite_participant;
--rollback DROP TRIGGER trg_gel_activite ON activite;
--rollback DROP FUNCTION bloquer_periode_gelee_participation();
--rollback DROP FUNCTION bloquer_periode_gelee_activite();

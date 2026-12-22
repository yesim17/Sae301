--liquibase formatted sql

--changeset yesim:create-table-rapport-hceres
CREATE TABLE rapport_hceres (
    id SERIAL PRIMARY KEY,
    demande_par INT NOT NULL REFERENCES personnel(id) ON DELETE CASCADE,
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'en_attente',
    avertissement TEXT,
    chemin_fichier VARCHAR(255),
    message_erreur TEXT,
    cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    traite_le TIMESTAMP,
    CONSTRAINT chk_rapport_hceres_statut CHECK (statut IN ('en_attente', 'en_cours', 'pret', 'erreur')),
    CONSTRAINT chk_rapport_hceres_dates CHECK (date_debut <= date_fin)
);
CREATE INDEX idx_rapport_hceres_statut ON rapport_hceres(statut);
CREATE INDEX idx_rapport_hceres_demande_par ON rapport_hceres(demande_par);
--rollback DROP TABLE rapport_hceres;

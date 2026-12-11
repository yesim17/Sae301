--liquibase formatted sql

--changeset jordi:create-table-campagne-reouverture
-- US-14 : réouverture exceptionnelle d'une campagne gelée (clôturée avant terme ou arrivée à échéance).
-- Une ligne = une réouverture, en cours tant que ferme_le est vide.
-- personnel_cible_id vide = réouverture pour tout le monde ; sinon, pour cette seule personne.
-- Le blocage des périodes gelées est fait en PHP (model/gel.php), et chaque réouverture va dans le journal.
CREATE TABLE campagne_reouverture (
    id SERIAL PRIMARY KEY,
    campagne_id INT NOT NULL REFERENCES campagne(id) ON DELETE CASCADE,
    personnel_cible_id INT REFERENCES personnel(id),
    motif TEXT NOT NULL,
    ouvert_par INT REFERENCES personnel(id),
    ouvert_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ferme_par INT REFERENCES personnel(id),
    ferme_le TIMESTAMP
);
--rollback DROP TABLE campagne_reouverture;

--liquibase formatted sql

--changeset yesim:create-table-fusion-activite
-- US-08 : fusion d'une déclaration avec une activité collective déjà déclarée par un collègue.
-- La déclaration n'est pas enregistrée en double : la personne devient co-participante de l'activité existante,
-- et on garde ici ce que contenait sa déclaration pour pouvoir annuler la fusion et rétablir les deux activités.
-- annule_le reste vide tant que la fusion est en place ; activite_retablie_id pointe vers l'activité recréée à l'annulation.
CREATE TABLE fusion_activite (
    id SERIAL PRIMARY KEY,
    activite_id INT NOT NULL REFERENCES activite(id) ON DELETE CASCADE,
    personnel_id INT NOT NULL REFERENCES personnel(id),
    titre VARCHAR(255) NOT NULL,
    description TEXT,
    date_activite DATE NOT NULL,
    type_activite_id INT REFERENCES type_activite(id),
    structure_id INT REFERENCES structure(id),
    role VARCHAR(100) NOT NULL,
    fusionne_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    annule_le TIMESTAMP,
    activite_retablie_id INT REFERENCES activite(id)
);
--rollback DROP TABLE fusion_activite;

--changeset yesim:create-table-fusion-participant
-- US-08 : co-participants que la personne avait indiqués dans sa déclaration fusionnée.
-- Ils sont remis sur l'activité rétablie si la fusion est annulée.
CREATE TABLE fusion_participant (
    id SERIAL PRIMARY KEY,
    fusion_id INT NOT NULL REFERENCES fusion_activite(id) ON DELETE CASCADE,
    personnel_id INT NOT NULL REFERENCES personnel(id),
    role VARCHAR(100) NOT NULL
);
--rollback DROP TABLE fusion_participant;

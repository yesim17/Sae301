--liquibase formatted sql

--changeset noa:creer-historique-quotite
-- US-04 : quotité de recherche d'un personnel (en %), avec ses dates.
-- Quand la quotité change, on ferme l'ancienne ligne (date_fin) et on en ajoute une nouvelle :
-- l'ancienne valeur reste dans l'historique.
CREATE TABLE personnel_quotite_historique (
    id SERIAL PRIMARY KEY,
    personnel_id INT NOT NULL REFERENCES personnel(id),
    quotite INT NOT NULL CHECK (quotite >= 0 AND quotite <= 100),
    date_debut DATE NOT NULL,
    date_fin DATE
);
--rollback DROP TABLE personnel_quotite_historique;

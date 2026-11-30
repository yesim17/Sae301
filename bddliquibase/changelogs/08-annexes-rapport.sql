--liquibase formatted sql
-- US-18 : annexes des dossiers de carrière, produites avec le rapport individuel.

--changeset baptiste:ajouter-colonne-annexe-gabarit
-- Un gabarit peut être une annexe de carrière : la colonne dit laquelle (vide pour un gabarit de rapport simple).
ALTER TABLE gabarit ADD COLUMN annexe VARCHAR(30);
ALTER TABLE gabarit ADD CONSTRAINT chk_gabarit_annexe
    CHECK (annexe IN ('QUALIFICATION_MCF', 'AVANCEMENT', 'INDEMNITAIRE'));
--rollback ALTER TABLE gabarit DROP CONSTRAINT chk_gabarit_annexe;
--rollback ALTER TABLE gabarit DROP COLUMN annexe;

--changeset noa:inserer-gabarits-annexes-carriere
-- Une ligne par statut : doctorant (qualification MCF), personnels techniques (avancement),
-- enseignants-chercheurs (dispositifs indemnitaires). Les variantes féminines sont reconnues par l'application.
INSERT INTO gabarit (code, libelle, statut_requis, description, annexe) VALUES
('ANNEXE_QUALIF_MCF', 'Annexe : qualification aux fonctions de maître de conférences', 'Doctorant', 'Annexe au dossier de qualification aux fonctions de maître de conférences', 'QUALIFICATION_MCF'),
('ANNEXE_AVANC_TECH', 'Annexe : dossier d''avancement', 'Technicien', 'Annexe au dossier d''avancement des personnels techniques', 'AVANCEMENT'),
('ANNEXE_AVANC_IGE', 'Annexe : dossier d''avancement', 'Ingénieur d''études', 'Annexe au dossier d''avancement des personnels techniques', 'AVANCEMENT'),
('ANNEXE_AVANC_IGR', 'Annexe : dossier d''avancement', 'Ingénieur de recherche', 'Annexe au dossier d''avancement des personnels techniques', 'AVANCEMENT'),
('ANNEXE_INDEM_MCF', 'Annexe : dispositifs indemnitaires', 'Maître de conférences', 'Annexe à la demande de prime des enseignants-chercheurs', 'INDEMNITAIRE'),
('ANNEXE_INDEM_PU', 'Annexe : dispositifs indemnitaires', 'Professeur des universités', 'Annexe à la demande de prime des enseignants-chercheurs', 'INDEMNITAIRE'),
('ANNEXE_INDEM_EC', 'Annexe : dispositifs indemnitaires', 'Enseignant-chercheur', 'Annexe à la demande de prime des enseignants-chercheurs', 'INDEMNITAIRE');
--rollback DELETE FROM gabarit WHERE code IN ('ANNEXE_QUALIF_MCF', 'ANNEXE_AVANC_TECH', 'ANNEXE_AVANC_IGE', 'ANNEXE_AVANC_IGR', 'ANNEXE_INDEM_MCF', 'ANNEXE_INDEM_PU', 'ANNEXE_INDEM_EC');

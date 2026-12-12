<!-- views/campagne/creer.php -->
<div class="container">
    <h2><?= e(t('campagne.creer.titre_page')) ?></h2>
    
    <!-- L'affichage des messages flash (succès/erreur) est géré par ta fonction habituelle -->

    <form method="POST" action="index.php?page=creer-campagne">
        <!-- Ton index.php vérifie la fonction csrfValide(), il faut donc envoyer le token -->
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
        
        <div class="form-group">
            <label for="titre"><?= e(t('campagne.creer.titre')) ?></label>
            <input type="text" id="titre" name="titre" required>
        </div>

        <div class="form-group">
            <label for="periode_reference"><?= e(t('campagne.creer.periode')) ?></label>
            <input type="text" id="periode_reference" name="periode_reference" required>
        </div>

        <div class="form-group">
            <label for="nature"><?= e(t('campagne.creer.nature')) ?></label>
            <select id="nature" name="nature" required>
                <option value=""><?= e(t('campagne.form.selectionner')) ?></option>
                <option value="Saisie des activités"><?= e(t('campagne.nature.saisie')) ?></option>
                <option value="Validation annuelle"><?= e(t('campagne.nature.validation')) ?></option>
                <option value="Autre"><?= e(t('campagne.nature.autre')) ?></option>
            </select>
        </div>

        <div class="form-group">
            <label for="date_debut"><?= e(t('campagne.creer.date_debut')) ?></label>
            <input type="date" id="date_debut" name="date_debut" required>
        </div>

        <div class="form-group">
            <label for="date_fin"><?= e(t('campagne.creer.date_fin')) ?></label>
            <input type="date" id="date_fin" name="date_fin" required>
        </div>

        <div class="form-group">
            <label for="description"><?= e(t('campagne.creer.description')) ?></label>
            <textarea id="description" name="description" rows="4"></textarea>
        </div>

        <button type="submit" class="btn btn-primary"><?= e(t('campagne.creer.enregistrer')) ?></button>
    </form>
</div>

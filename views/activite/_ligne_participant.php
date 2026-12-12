<?php
// Une ligne de co-participant. Variables : $index, $ligne, $collegues, $erreurLigne.
// Sert aux lignes déjà saisies et au modèle que le JavaScript recopie pour en ajouter.
?>
<div class="ligne-participant">
    <div class="champ">
        <label for="participant-<?= e($index) ?>-personnel"><?= e(t('activite.detail.membre_personnel')) ?></label>
        <select id="participant-<?= e($index) ?>-personnel" name="participants[<?= e($index) ?>][personnel_id]">
            <option value=""><?= e(t('activite.detail.choisir_personne')) ?></option>
            <?php foreach ($collegues as $collegue): ?>
                <option value="<?= (int) $collegue['id'] ?>"<?= (int) $ligne['personnel_id'] === (int) $collegue['id'] ? ' selected' : '' ?>><?= e(libellePersonnel($collegue)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label for="participant-<?= e($index) ?>-role"><?= e(t('activite.detail.role')) ?> <span class="requis">*</span></label>
        <select id="participant-<?= e($index) ?>-role" name="participants[<?= e($index) ?>][role]">
            <option value=""><?= e(t('activite.detail.choisir_role')) ?></option>
            <?php foreach (ROLES_PARTICIPATION as $role): ?>
                <option value="<?= e($role) ?>"<?= ($ligne['role'] ?? '') === $role ? ' selected' : '' ?>><?= e($role) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="button" class="bouton bouton-secondaire retirer-ligne"><?= e(t('activite.detail.retirer')) ?></button>
    <?php if ($erreurLigne !== ''): ?>
        <p class="erreur-champ"><?= e($erreurLigne) ?></p>
    <?php endif; ?>
</div>

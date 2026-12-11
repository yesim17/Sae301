<section class="carte connexion">
    <h1>Connexion</h1>

    <?php if ($erreur !== ''): ?>
        <div class="message message-erreur" role="alert"><?= e($erreur) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(lien('connexion')) ?>">
        <?= champCsrf() ?>
        <div class="champ">
            <label for="identifiant">Identifiant <span class="requis">*</span></label>
            <input type="text" id="identifiant" name="identifiant" autocomplete="username" required
                   value="<?= e($identifiant) ?>">
        </div>
        <div class="champ">
            <label for="password">Mot de passe <span class="requis">*</span></label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="bouton">Se connecter</button>
    </form>
</section>

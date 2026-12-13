// assets/app.js
// Comportements de la page : les contrôles qui font foi restent côté serveur, en PHP.

(function () {
    // ---------- Formulaire de déclaration d'activité ----------
    const formulaire = document.getElementById('form-activite');
    if (formulaire) {
        // Changer de type n'affiche ou ne masque que les champs propres au type :
        // les champs communs ne sont jamais touchés et gardent donc leur saisie.
        // Les champs des blocs masqués sont désactivés, donc non envoyés avec le formulaire.
        const selectType = document.getElementById('type_activite_id');
        const blocsType = formulaire.querySelectorAll('[data-champs-type]');
        function afficherChampsDuType() {
            blocsType.forEach(function (bloc) {
                const visible = bloc.dataset.champsType === selectType.value;
                bloc.hidden = !visible;
                bloc.querySelectorAll('input').forEach(function (champ) {
                    champ.disabled = !visible;
                });
            });
        }
        selectType.addEventListener('change', afficherChampsDuType);
        afficherChampsDuType();

        // Onglets : "Co-participants" n'est accessible que pour une activité collective.
        const ongletInfos = document.getElementById('onglet-infos');
        const ongletCo = document.getElementById('onglet-co');
        const panneauInfos = document.getElementById('panneau-infos');
        const panneauCo = document.getElementById('panneau-co');
        function ouvrirOnglet(nom) {
            const co = nom === 'co';
            panneauInfos.hidden = co;
            panneauCo.hidden = !co;
            ongletInfos.setAttribute('aria-selected', String(!co));
            ongletCo.setAttribute('aria-selected', String(co));
        }
        ongletInfos.addEventListener('click', function () { ouvrirOnglet('infos'); });
        ongletCo.addEventListener('click', function () { ouvrirOnglet('co'); });

        // Lignes de co-participants.
        const liste = document.getElementById('liste-participants');
        const boutonAjouter = document.getElementById('ajouter-participant');
        const modele = document.getElementById('modele-participant');
        let prochain = Number(boutonAjouter.dataset.prochain);
        function ajouterLigne() {
            const html = modele.innerHTML.replaceAll('__i__', String(prochain));
            prochain += 1;
            liste.insertAdjacentHTML('beforeend', html);
        }
        boutonAjouter.addEventListener('click', ajouterLigne);
        liste.addEventListener('click', function (evenement) {
            if (evenement.target.classList.contains('retirer-ligne')) {
                evenement.target.closest('.ligne-participant').remove();
            }
        });

        // En mode "collective", seuls les types collectifs (data-collectif) restent proposés :
        // projet de recherche, événement scientifique, plateforme, encadrement partagé.
        // Un type devenu indisponible est désélectionné. Le serveur refait ce contrôle.
        function filtrerTypes(collective) {
            Array.from(selectType.options).forEach(function (option) {
                const proposee = option.value === '' || !collective || option.dataset.collectif === '1';
                option.hidden = !proposee;
                option.disabled = !proposee;
            });
            // Une catégorie dont aucun type n'est proposé est masquée.
            selectType.querySelectorAll('optgroup').forEach(function (groupe) {
                groupe.hidden = !Array.from(groupe.children).some(function (option) { return !option.disabled; });
            });
            if (selectType.selectedOptions.length > 0 && selectType.selectedOptions[0].disabled) {
                selectType.value = '';
                afficherChampsDuType();
            }
        }
        const modeCoche = formulaire.querySelector('input[name="mode"]:checked');
        filtrerTypes(modeCoche !== null && modeCoche.value === 'collective');

        // Passer de "individuelle" à "collective" active l'onglet des co-participants.
        formulaire.querySelectorAll('input[name="mode"]').forEach(function (bouton) {
            bouton.addEventListener('change', function () {
                const collective = bouton.value === 'collective' && bouton.checked;
                ongletCo.disabled = !collective;
                filtrerTypes(collective);
                if (collective) {
                    if (liste.children.length === 0) {
                        ajouterLigne();
                    }
                    ouvrirOnglet('co');
                } else {
                    ouvrirOnglet('infos');
                }
            });
        });

        ouvrirOnglet(formulaire.dataset.onglet);
    }

    // ---------- Sélection multiple dans le dossier ----------
    const toutSelectionner = document.getElementById('tout-selectionner');
    if (toutSelectionner) {
        const cases = document.querySelectorAll('.case-activite');
        toutSelectionner.addEventListener('change', function () {
            cases.forEach(function (caseActivite) {
                caseActivite.checked = toutSelectionner.checked;
            });
        });
    }

    // ---------- US-12 : envoi d'un fichier d'import avec barre de progression ----------
    // Un gros fichier met du temps à partir : la barre montre l'avancement de l'envoi, puis l'analyse des lignes.
    // Sans JavaScript, le formulaire est envoyé normalement. Le serveur répond par l'adresse de la page à ouvrir
    // (en-tête X-Envoi-Progression, voir controller/import.php).
    document.querySelectorAll('form[data-progression]').forEach(function (formulaireImport) {
        formulaireImport.addEventListener('submit', function (evenement) {
            const barre = formulaireImport.querySelector('progress');
            const etat = formulaireImport.querySelector('[data-etat]');
            const bouton = formulaireImport.querySelector('button[type="submit"]');
            if (!barre || !window.FormData || !formulaireImport.checkValidity()) {
                return;
            }
            evenement.preventDefault();
            barre.hidden = false;
            bouton.disabled = true;
            const requete = new XMLHttpRequest();
            requete.open('POST', formulaireImport.action);
            requete.setRequestHeader('X-Envoi-Progression', '1');
            requete.upload.addEventListener('progress', function (avancement) {
                if (avancement.lengthComputable) {
                    barre.value = Math.round(avancement.loaded * 100 / avancement.total);
                    etat.textContent = 'Envoi du fichier : ' + barre.value + ' %';
                }
            });
            requete.upload.addEventListener('load', function () {
                barre.removeAttribute('value');
                etat.textContent = 'Fichier reçu : lecture et contrôle des lignes en cours…';
            });
            requete.addEventListener('load', function () {
                const reponse = requete.responseText.trim();
                if (requete.status === 200 && reponse.indexOf('index.php?') === 0) {
                    window.location.href = reponse;
                } else {
                    // Page complète (formulaire avec erreurs, page d'erreur) : on l'affiche telle quelle.
                    document.open();
                    document.write(requete.responseText);
                    document.close();
                }
            });
            requete.addEventListener('error', function () {
                etat.textContent = "L'envoi a échoué. Vérifiez votre connexion puis réessayez.";
                bouton.disabled = false;
            });
            requete.send(new FormData(formulaireImport));
        });
    });
})();

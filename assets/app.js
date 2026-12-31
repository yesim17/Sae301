// assets/app.js
// le js du site mais les vraies vérifications sont faites en PHP

// tout est dans une fonction pour ne pas avoir de variables globales
(function () {
    // formulaire de déclaration
    const formulaire = document.getElementById('form-activite');
    if (formulaire) {
        // changer de type affiche seulement les champs de ce type
        // les champs cachés sont désactivés donc pas envoyés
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

        // onglets et co-participants seulement en collective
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

        // lignes de co-participants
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
        // bouton retirer d'une ligne
        liste.addEventListener('click', function (evenement) {
            if (evenement.target.classList.contains('retirer-ligne')) {
                evenement.target.closest('.ligne-participant').remove();
            }
        });

        // en mode collective on garde seulement les types collectifs
        // le serveur vérifie aussi
        function filtrerTypes(collective) {
            Array.from(selectType.options).forEach(function (option) {
                const proposee = option.value === '' || !collective || option.dataset.collectif === '1';
                option.hidden = !proposee;
                option.disabled = !proposee;
            });
            // on cache une catégorie qui n'a plus de type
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

        // passer en collective ouvre l'onglet des co-participants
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

        // on ouvre l'onglet choisi par PHP
        ouvrirOnglet(formulaire.dataset.onglet);
    }

    // tout sélectionner dans le dossier
    const toutSelectionner = document.getElementById('tout-selectionner');
    if (toutSelectionner) {
        const cases = document.querySelectorAll('.case-activite');
        toutSelectionner.addEventListener('change', function () {
            cases.forEach(function (caseActivite) {
                caseActivite.checked = toutSelectionner.checked;
            });
        });
    }

    // barre de progression pour l'envoi d'un fichier d'import
    // sans js le formulaire part normalement
    document.querySelectorAll('form[data-progression]').forEach(function (formulaireImport) {
        formulaireImport.addEventListener('submit', function (evenement) {
            const barre = formulaireImport.querySelector('progress');
            const etat = formulaireImport.querySelector('[data-etat]');
            const bouton = formulaireImport.querySelector('button[type="submit"]');
            // les textes sont dans la vue dans la bonne langue
            // sinon on laisse l'envoi normal
            if (!barre || !window.FormData || !formulaireImport.checkValidity()) {
                return;
            }
            evenement.preventDefault();
            barre.hidden = false;
            bouton.disabled = true;
            // on envoie nous-mêmes pour suivre l'avancement
            const requete = new XMLHttpRequest();
            requete.open('POST', formulaireImport.action);
            requete.setRequestHeader('X-Envoi-Progression', '1');
            requete.upload.addEventListener('progress', function (avancement) {
                if (avancement.lengthComputable) {
                    barre.value = Math.round(avancement.loaded * 100 / avancement.total);
                    etat.textContent = etat.dataset.envoi.replace('%pourcent%', barre.value);
                }
            });
            requete.upload.addEventListener('load', function () {
                barre.removeAttribute('value');
                etat.textContent = etat.dataset.recu;
            });
            requete.addEventListener('load', function () {
                const reponse = requete.responseText.trim();
                // le serveur renvoie une adresse donc on y va
                if (requete.status === 200 && reponse.indexOf('index.php?') === 0) {
                    window.location.href = reponse;
                } else {
                    // sinon on affiche la page reçue
                    document.open();
                    document.write(requete.responseText);
                    document.close();
                }
            });
            requete.addEventListener('error', function () {
                etat.textContent = etat.dataset.echec;
                bouton.disabled = false;
            });
            requete.send(new FormData(formulaireImport));
        });
    });
})();

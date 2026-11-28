<?php
// controller/donnees.php
// Page d'information sur les données personnelles (US-01, §5.11 du sujet) :
// finalité du traitement, durées de conservation, et manière d'exercer ses droits.
// Elle est publique : on doit pouvoir la lire avant même de se connecter.

function pageDonneesPersonnelles(PDO $pdo): void
{
    afficher('donnees/personnelles');
}

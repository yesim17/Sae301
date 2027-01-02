<?php
// controller/donnees.php
// page RGPD sur les données personnelles

function pageDonneesPersonnelles(PDO $pdo): void
{
    afficher('donnees/personnelles');
}

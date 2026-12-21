<?php
// tests/Catalogue/GabaritTest.php
// US-23, gabarits documentaires : chargement, vérification avant activation, archivage, versions utilisées pour
// les bilans rétroactifs, correspondance types / rubriques (base SQLite en mémoire).

declare(strict_types=1);

require_once __DIR__ . '/CatalogueTestCase.php';

final class GabaritTest extends CatalogueTestCase
{
    /** Charge un contenu en brouillon et renvoie l'id de la version. */
    private function charger(PDO $pdo, string $contenu, int $gabaritId = 2, string $nom = 'gabarit.json'): int
    {
        $resultat = chargerVersionGabarit($pdo, $gabaritId, $nom, $contenu, '2026-01-01 08:00:00');
        self::assertNull($resultat['erreur'], 'chargement refusé');
        return (int) $resultat['version_id'];
    }

    // ----- Chargement -----

    public function testUnFichierChargeResteEnBrouillon(): void
    {
        $pdo = $this->baseDeTest();

        $id = $this->charger($pdo, $this->jsonGabarit());
        $version = versionGabaritParId($pdo, $id);

        self::assertSame('BROUILLON', $version['statut']);
        self::assertSame(1, (int) $version['numero']);
        self::assertSame('Bilan du laboratoire', $version['titre']);
        self::assertNull($version['actif_depuis']);
        self::assertNull(versionActiveGabarit($pdo, 2), 'un brouillon ne doit pas être actif');
        self::assertSame(0, $this->compter($pdo, 'gabarit_rubrique'), 'des rubriques existent avant activation');
        self::assertSame(2, (int) versionGabaritParId($pdo, $this->charger($pdo, $this->jsonGabarit()))['numero'], 'numérotation des versions');
        self::assertSame(2, $this->compter($pdo, 'journal', "objet = 'gabarit_version' AND action = 'CREATION'"));
    }

    public function testChargementRefuseDUnFichierVideTropGrosOuCorrompu(): void
    {
        $pdo = $this->baseDeTest();

        $vide = chargerVersionGabarit($pdo, 2, 'a.json', "  \n");
        $gros = chargerVersionGabarit($pdo, 2, 'a.json', str_repeat('x', TAILLE_MAX_GABARIT + 1));
        $mauvaisEncodage = chargerVersionGabarit($pdo, 2, 'a.json', "{\"titre\": \"caf\xE9\"}");
        $octetsNuls = chargerVersionGabarit($pdo, 2, 'a.json', "{\"titre\": \"a\0b\"}");
        $inconnu = chargerVersionGabarit($pdo, 99, 'a.json', $this->jsonGabarit());

        foreach ([$vide, $gros, $mauvaisEncodage, $octetsNuls, $inconnu] as $resultat) {
            self::assertNotNull($resultat['erreur']);
            self::assertNull($resultat['version_id']);
        }
        self::assertStringContainsString('vide', $vide['erreur']);
        self::assertStringContainsString('trop gros', $gros['erreur']);
        self::assertStringContainsString('UTF-8', $mauvaisEncodage['erreur']);
        self::assertSame(0, $this->compter($pdo, 'gabarit_version'), 'un fichier refusé a été gardé');
    }

    public function testLeNomDuFichierEstNettoye(): void
    {
        $pdo = $this->baseDeTest();
        $id = $this->charger($pdo, $this->jsonGabarit(), 2, '../../etc/<passwd>.json');

        self::assertSame('_passwd_.json', versionGabaritParId($pdo, $id)['nom_fichier']);
    }

    // ----- Vérification avant activation -----

    /** Contenus invalides et un morceau du message attendu. */
    public static function contenusInvalides(): array
    {
        $rubrique = ['libelle' => 'Recherche', 'types' => ['RECH']];
        return [
            'JSON cassé' => ['{"titre": "Bilan", "objet": "x", "rubriques": [', 'JSON valide'],
            'pas du JSON' => ['ceci est un texte', 'JSON valide'],
            'une liste' => ['[1, 2]', 'objet JSON'],
            'titre manquant' => [json_encode(['objet' => 'x', 'rubriques' => [$rubrique]]), 'titre'],
            'titre vide' => [json_encode(['titre' => '  ', 'objet' => 'x', 'rubriques' => [$rubrique]]), 'titre'],
            'objet manquant' => [json_encode(['titre' => 'T', 'rubriques' => [$rubrique]]), 'objet'],
            'aucune rubrique' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => []]), 'au moins une rubrique'],
            'rubriques absentes' => [json_encode(['titre' => 'T', 'objet' => 'x']), 'au moins une rubrique'],
            'libellé vide' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => [['libelle' => '', 'types' => []]]]), 'libellé'],
            'libellé en double' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => [$rubrique, $rubrique]]), 'déjà utilisé'],
            'rubrique réservée' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => [['libelle' => 'Autres activités', 'types' => []]]]), 'réservée'],
            'types absents' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => [['libelle' => 'R']]]), 'types'],
            'type inconnu' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => [['libelle' => 'R', 'types' => ['N_EXISTE_PAS']]]]), 'N_EXISTE_PAS'],
            'type dans deux rubriques' => [json_encode(['titre' => 'T', 'objet' => 'x', 'rubriques' => [
                ['libelle' => 'A', 'types' => ['RECH']], ['libelle' => 'B', 'types' => ['RECH']],
            ]]), 'deux rubriques'],
        ];
    }

    public function testUnGabaritInvalideNEstJamaisActive(): void
    {
        $pdo = $this->baseDeTest();

        foreach (self::contenusInvalides() as $nom => [$contenu, $attendu]) {
            $id = $this->charger($pdo, $contenu);

            $erreurs = activerVersionGabarit($pdo, $id, '2026-02-01 09:00:00');

            self::assertNotSame([], $erreurs, "$nom : activation acceptée");
            self::assertStringContainsString($attendu, implode(' ', $erreurs), "$nom : message peu explicite");
            self::assertSame('BROUILLON', versionGabaritParId($pdo, $id)['statut'], "$nom : la version n'est plus en brouillon");
        }
        self::assertNull(versionActiveGabarit($pdo, 2), 'une version invalide est devenue active');
        self::assertSame(0, $this->compter($pdo, 'gabarit_rubrique'), 'des rubriques ont été créées pour un gabarit invalide');
    }

    public function testUnGabaritInvalideNArchivePasLaVersionActive(): void
    {
        $pdo = $this->baseDeTest();
        $bonne = $this->charger($pdo, $this->jsonGabarit());
        self::assertSame([], activerVersionGabarit($pdo, $bonne, '2026-02-01 09:00:00'));
        $mauvaise = $this->charger($pdo, '{"titre": ');

        self::assertNotSame([], activerVersionGabarit($pdo, $mauvaise, '2026-03-01 09:00:00'));

        self::assertSame('ACTIF', versionGabaritParId($pdo, $bonne)['statut'], 'la version valide a été archivée par erreur');
        self::assertNull(versionGabaritParId($pdo, $bonne)['archive_le']);
    }

    public function testLaVerificationRenvoieLaDefinitionDUnGabaritValide(): void
    {
        $pdo = $this->baseDeTest();

        $verification = verifierContenuGabarit($pdo, $this->jsonGabarit());

        self::assertSame([], $verification['erreurs']);
        self::assertSame(
            ['Recherche' => ['RECH', 'PUBLI_ARTICLE'], 'Enseignement' => ['ENS']],
            $verification['definition']['rubriques']
        );
        self::assertSame('Bilan du laboratoire', $verification['definition']['titre']);
    }

    // ----- Activation et archivage -----

    public function testActiverCreeLesRubriquesEtLaCorrespondance(): void
    {
        $pdo = $this->baseDeTest();
        $id = $this->charger($pdo, $this->jsonGabarit());

        self::assertSame([], activerVersionGabarit($pdo, $id, '2026-02-01 09:00:00'));

        $version = versionGabaritParId($pdo, $id);
        self::assertSame('ACTIF', $version['statut']);
        self::assertSame('2026-02-01 09:00:00', $version['actif_depuis']);
        self::assertSame(2, $this->compter($pdo, 'gabarit_rubrique'));
        self::assertSame(3, $this->compter($pdo, 'gabarit_rubrique_type'));
        $definition = definitionVersion($pdo, $version, 'ENS_COURS_MCF');
        self::assertSame(['Recherche' => ['PUBLI_ARTICLE', 'RECH'], 'Enseignement' => ['ENS']], $definition['rubriques']);
        self::assertSame('ens_cours_mcf_v1', $definition['fichier']);
    }

    public function testActiverUneNouvelleVersionArchiveLAncienne(): void
    {
        $pdo = $this->baseDeTest();
        $v1 = $this->charger($pdo, $this->jsonGabarit());
        activerVersionGabarit($pdo, $v1, '2026-02-01 09:00:00');
        $v2 = $this->charger($pdo, $this->jsonGabarit(['titre' => 'Bilan 2027']));

        self::assertSame([], activerVersionGabarit($pdo, $v2, '2026-09-01 09:00:00'));

        $ancienne = versionGabaritParId($pdo, $v1);
        self::assertSame('ARCHIVE', $ancienne['statut']);
        self::assertSame('2026-09-01 09:00:00', $ancienne['archive_le']);
        self::assertSame('ACTIF', versionGabaritParId($pdo, $v2)['statut']);
        self::assertSame(1, $this->compter($pdo, 'gabarit_version', "gabarit_id = 2 AND statut = 'ACTIF'"), 'plusieurs versions actives');
        self::assertSame('Bilan du laboratoire', $ancienne['titre'], "l'ancienne version doit rester consultable telle quelle");
        // Les rubriques de l'ancienne version sont gardées : elle reste utilisable.
        self::assertSame(2, $this->compter($pdo, 'gabarit_rubrique', "gabarit_version_id = $v1"));
    }

    public function testSeuleUneVersionEnBrouillonSActive(): void
    {
        $pdo = $this->baseDeTest();
        $id = $this->charger($pdo, $this->jsonGabarit());
        activerVersionGabarit($pdo, $id, '2026-02-01 09:00:00');

        $erreurs = activerVersionGabarit($pdo, $id, '2026-03-01 09:00:00');

        self::assertNotSame([], $erreurs);
        self::assertStringContainsString('brouillon', implode(' ', $erreurs));
        self::assertNotSame([], activerVersionGabarit($pdo, 999));
    }

    public function testAbandonnerUnBrouillon(): void
    {
        $pdo = $this->baseDeTest();
        $brouillon = $this->charger($pdo, $this->jsonGabarit());
        $actif = $this->charger($pdo, $this->jsonGabarit());
        activerVersionGabarit($pdo, $actif, '2026-02-01 09:00:00');

        self::assertNull(abandonnerVersionGabarit($pdo, $brouillon));
        self::assertNotNull(abandonnerVersionGabarit($pdo, $actif), 'une version active a été supprimée');
        self::assertNotNull(abandonnerVersionGabarit($pdo, 999));

        self::assertNull(versionGabaritParId($pdo, $brouillon));
        self::assertNotNull(versionGabaritParId($pdo, $actif));
    }

    // ----- Versions utilisées pour un bilan -----

    /** Deux versions : v1 active du 01/03/2026, v2 active du 01/09/2026 (v1 archivée à cette date). */
    private function baseDeuxVersions(): PDO
    {
        $pdo = $this->baseDeTest();
        $v1 = $this->charger($pdo, $this->jsonGabarit(['titre' => 'Titre version 1']));
        activerVersionGabarit($pdo, $v1, '2026-03-01 10:00:00');
        $v2 = $this->charger($pdo, $this->jsonGabarit(['titre' => 'Titre version 2']));
        activerVersionGabarit($pdo, $v2, '2026-09-01 10:00:00');
        return $pdo;
    }

    public function testUnBilanRetroactifUtiliseLaVersionActiveALaFinDeLaPeriode(): void
    {
        $pdo = $this->baseDeuxVersions();
        $gabarit = gabaritParId($pdo, 2);

        self::assertSame('Titre version 1', definitionGabaritPourDate($pdo, $gabarit, '2026-06-30')['titre']);
        self::assertSame('Titre version 1', definitionGabaritPourDate($pdo, $gabarit, '2026-03-01')['titre'], 'le jour de l\'activation');
        self::assertSame('Titre version 1', definitionGabaritPourDate($pdo, $gabarit, '2026-08-31')['titre']);
        self::assertSame('Titre version 2', definitionGabaritPourDate($pdo, $gabarit, '2026-09-01')['titre'], 'le jour de la nouvelle version');
        self::assertSame('Titre version 2', definitionGabaritPourDate($pdo, $gabarit, '2027-12-31')['titre']);
        self::assertNull(definitionGabaritPourDate($pdo, $gabarit, '2026-02-28'), 'avant la première version');
    }

    public function testAppliquerVersionGabaritRemplaceLaMiseEnPage(): void
    {
        $pdo = $this->baseDeuxVersions();

        $ancien = appliquerVersionGabarit($pdo, gabaritParId($pdo, 2), '2026-06-30');
        $recent = appliquerVersionGabarit($pdo, gabaritParId($pdo, 2), '2026-12-31');

        self::assertSame(1, $ancien['version_gabarit']);
        self::assertSame('Titre version 1', annexeDuGabarit($ancien)['titre']);
        self::assertSame(2, $recent['version_gabarit']);
        self::assertSame('Titre version 2', annexeDuGabarit($recent)['titre']);
        self::assertSame('ens_cours_mcf_v2', annexeDuGabarit($recent)['fichier']);
        // Les activités sont rangées selon les rubriques de la version utilisée.
        $rubriques = rubriquesAnnexe(annexeDuGabarit($recent), [['type_code' => 'ENS', 'titre' => 'Cours'], ['type_code' => 'ADM', 'titre' => 'Comité']]);
        self::assertCount(1, $rubriques['Enseignement']);
        self::assertCount(1, $rubriques[RUBRIQUE_AUTRES], 'un type non rangé doit aller dans « Autres activités »');
    }

    public function testSansVersionLaMiseEnPageDOrigineSert(): void
    {
        $pdo = $this->baseDeTest();

        // Gabarit avec annexe d'origine : la constante du code reste utilisée.
        $avancement = appliquerVersionGabarit($pdo, gabaritParId($pdo, 1), '2026-06-30');
        self::assertArrayNotHasKey('annexe_definition', $avancement);
        self::assertSame(ANNEXES_CARRIERE['AVANCEMENT']['titre'], annexeDuGabarit($avancement)['titre']);

        // Gabarit de rapport simple, sans version : pas de mise en page.
        $simple = appliquerVersionGabarit($pdo, gabaritParId($pdo, 2), '2026-06-30');
        self::assertNull(annexeDuGabarit($simple));
        self::assertNull(appliquerVersionGabarit($pdo, null, '2026-06-30'));
        // Une date mal formée ne change rien.
        self::assertArrayNotHasKey('annexe_definition', appliquerVersionGabarit($pdo, gabaritParId($pdo, 2), 'demain'));
    }

    public function testUneVersionChargeeSurUnGabaritAvecAnnexeRemplaceLAnnexeDOrigine(): void
    {
        $pdo = $this->baseDeTest();
        $id = $this->charger($pdo, $this->jsonGabarit(['titre' => 'Avancement version 1']), 1);
        activerVersionGabarit($pdo, $id, '2026-03-01 10:00:00');

        $apres = appliquerVersionGabarit($pdo, gabaritParId($pdo, 1), '2026-06-30');
        $avant = appliquerVersionGabarit($pdo, gabaritParId($pdo, 1), '2026-01-31');

        self::assertSame('Avancement version 1', annexeDuGabarit($apres)['titre']);
        self::assertSame(ANNEXES_CARRIERE['AVANCEMENT']['titre'], annexeDuGabarit($avant)['titre'], 'bilan rétroactif : mise en page d\'origine');
    }

    // ----- Correspondance types / rubriques -----

    public function testModifierLaCorrespondanceCreeUneNouvelleVersionActive(): void
    {
        $pdo = $this->baseDeTest();
        $v1 = $this->charger($pdo, $this->jsonGabarit());
        activerVersionGabarit($pdo, $v1, '2026-03-01 10:00:00');

        // PUBLI_ARTICLE (3) passe dans « Enseignement », ADM (4) entre dans « Recherche », RECH (2) n'a plus de rubrique.
        $erreurs = enregistrerCorrespondance(
            $pdo, 2, [1 => 'Enseignement', 2 => '', 3 => 'Enseignement', 4 => 'Recherche', 5 => '', 6 => ''], '2026-09-01 10:00:00'
        );

        self::assertSame([], $erreurs);
        $courante = definitionCourante($pdo, gabaritParId($pdo, 2));
        self::assertSame(2, $courante['version']);
        self::assertSame(['Recherche' => ['ADM'], 'Enseignement' => ['ENS', 'PUBLI_ARTICLE']], $courante['rubriques']);
        self::assertSame('Bilan du laboratoire', $courante['titre'], 'titre et objet doivent être conservés');
        self::assertSame('ARCHIVE', versionGabaritParId($pdo, $v1)['statut']);
        self::assertSame(1, $this->compter($pdo, 'gabarit_version', "gabarit_id = 2 AND statut = 'ACTIF'"));
        // Le bilan d'une période passée garde l'ancienne correspondance.
        $ancienne = definitionGabaritPourDate($pdo, gabaritParId($pdo, 2), '2026-06-30');
        self::assertSame(['Recherche' => ['PUBLI_ARTICLE', 'RECH'], 'Enseignement' => ['ENS']], $ancienne['rubriques']);
    }

    public function testCorrespondanceAPartirDeLaMiseEnPageDOrigine(): void
    {
        $pdo = $this->baseDeTest();

        // Mise en page d'origine « AVANCEMENT » : GEST_PLAT et ADM sont dans « Gestion de plateformes et appui technique ».
        $courante = definitionCourante($pdo, gabaritParId($pdo, 1));
        self::assertNull($courante['version']);
        self::assertSame('Gestion de plateformes et appui technique', rubriqueParCode($courante)['GEST_PLAT']);

        $erreurs = enregistrerCorrespondance($pdo, 1, [5 => "Organisation d'événements"], '2026-09-01 10:00:00');

        self::assertSame([], $erreurs);
        $apres = definitionCourante($pdo, gabaritParId($pdo, 1));
        self::assertSame(1, $apres['version']);
        self::assertSame(ANNEXES_CARRIERE['AVANCEMENT']['titre'], $apres['titre']);
        self::assertSame("Organisation d'événements", rubriqueParCode($apres)['GEST_PLAT']);
        self::assertArrayNotHasKey('ADM', rubriqueParCode($apres), 'un type absent du formulaire doit tomber dans « Autres activités »');
        self::assertSame(array_keys(ANNEXES_CARRIERE['AVANCEMENT']['rubriques']), array_keys($apres['rubriques']), 'les rubriques ne changent pas');
    }

    public function testCorrespondanceRefusee(): void
    {
        $pdo = $this->baseDeTest();
        $id = $this->charger($pdo, $this->jsonGabarit());
        activerVersionGabarit($pdo, $id, '2026-03-01 10:00:00');

        self::assertNotSame([], enregistrerCorrespondance($pdo, 2, [1 => 'Rubrique inventée']), 'rubrique inconnue acceptée');
        self::assertNotSame([], enregistrerCorrespondance($pdo, 2, [999 => 'Recherche']), 'type inconnu accepté');
        self::assertNotSame([], enregistrerCorrespondance($pdo, 99, [1 => 'Recherche']), 'gabarit inconnu accepté');
        // Gabarit de rapport simple, sans rubriques : il faut d'abord charger un fichier.
        $pdo->exec("INSERT INTO gabarit (id, code, libelle, statut_requis) VALUES (3, 'SIMPLE', 'Rapport simple', 'Doctorant')");
        self::assertStringContainsString('chargez', mb_strtolower(implode(' ', enregistrerCorrespondance($pdo, 3, [1 => 'Recherche']))));
        self::assertSame(1, $this->compter($pdo, 'gabarit_version'), 'une correspondance refusée a créé une version');
    }

    // ----- Création d'un gabarit -----

    public function testCreationDUnGabarit(): void
    {
        $pdo = $this->baseDeTest();
        $valeurs = ['code' => 'BILAN_LABO', 'libelle' => 'Bilan du laboratoire', 'statut_requis' => 'Doctorant', 'description' => ''];

        self::assertSame([], erreursNouveauGabarit($pdo, $valeurs));
        $id = creerGabarit($pdo, $valeurs);

        self::assertSame('BILAN_LABO', gabaritParId($pdo, $id)['code']);
        self::assertSame(1, $this->compter($pdo, 'journal', "objet = 'gabarit' AND action = 'CREATION'"));
        self::assertArrayHasKey('code', erreursNouveauGabarit($pdo, $valeurs), 'code en double accepté');
        self::assertArrayHasKey('code', erreursNouveauGabarit($pdo, ['code' => 'mauvais code'] + $valeurs));
        self::assertArrayHasKey('libelle', erreursNouveauGabarit($pdo, ['libelle' => '', 'code' => 'AUTRE'] + $valeurs));
        self::assertArrayHasKey('statut_requis', erreursNouveauGabarit($pdo, ['statut_requis' => '', 'code' => 'AUTRE'] + $valeurs));
    }

    public function testListeDesGabaritsPourLAdministrateur(): void
    {
        $pdo = $this->baseDeTest();
        $id = $this->charger($pdo, $this->jsonGabarit());
        activerVersionGabarit($pdo, $id, '2026-03-01 10:00:00');
        $this->charger($pdo, $this->jsonGabarit());

        $parCode = array_column(gabaritsPourAdmin($pdo), null, 'code');

        self::assertSame(1, (int) $parCode['ENS_COURS_MCF']['version_active']);
        self::assertSame(2, (int) $parCode['ENS_COURS_MCF']['nb_versions']);
        self::assertSame(1, (int) $parCode['ENS_COURS_MCF']['nb_brouillons']);
        self::assertNull($parCode['ANNEXE_AVANC_TECH']['version_active']);
    }
}

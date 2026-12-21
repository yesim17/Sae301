<?php
// tests/Catalogue/CatalogueTest.php
// US-23, catalogue d'activités : types et champs paramétrables, suppression refusée si le type est utilisé,
// anciens formulaires toujours valides, versions du catalogue (base SQLite en mémoire).

declare(strict_types=1);

require_once __DIR__ . '/CatalogueTestCase.php';

final class CatalogueTest extends CatalogueTestCase
{
    // ----- Suppression et désactivation d'un type -----

    public function testUnTypeUtiliseNePeutPasEtreSupprime(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec("INSERT INTO activite (id, titre, type_activite_id) VALUES (1, 'Cours', 1)");

        $erreur = supprimerTypeActivite($pdo, 1);

        self::assertNotNull($erreur, 'un type utilisé a été supprimé');
        self::assertStringContainsString('désactivé', $erreur);
        self::assertSame(1, $this->compter($pdo, 'type_activite', 'id = 1'), 'le type a disparu malgré le refus');
        self::assertSame(1, $this->compter($pdo, 'activite', 'type_activite_id = 1'), "l'activité a perdu son type");
    }

    public function testUnTypeUtiliseParUneFusionOuUnImportNePeutPasEtreSupprime(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec('INSERT INTO fusion_activite (id, type_activite_id) VALUES (1, 2)');
        $pdo->exec('INSERT INTO import_ligne (id, type_activite_id, ancien_type_activite_id) VALUES (1, NULL, 3)');

        self::assertNotNull(supprimerTypeActivite($pdo, 2), 'type utilisé par une fusion supprimé');
        self::assertNotNull(supprimerTypeActivite($pdo, 3), 'ancien type d\'une ligne d\'import supprimé');
        self::assertSame(1, usagesTypeActivite($pdo, 2));
        self::assertSame(1, usagesTypeActivite($pdo, 3));
    }

    public function testUnTypeUtiliseSeDesactiveSansToucherAuxDeclarations(): void
    {
        $pdo = $this->baseDeTest();
        $pdo->exec("INSERT INTO activite (id, titre, type_activite_id) VALUES (1, 'Cours', 1)");

        self::assertNull(changerEtatTypeActivite($pdo, 1, false));

        self::assertSame(0, $this->compter($pdo, 'type_activite', 'id = 1 AND est_actif = 1'), 'type toujours actif');
        self::assertSame(1, $this->compter($pdo, 'activite', 'type_activite_id = 1'), 'la déclaration a perdu son type');
        self::assertSame(2, typeParId($pdo, 1)['version'], 'la désactivation doit créer une version');
        self::assertCount(5, typesActiviteActifs($pdo), 'le type désactivé est encore proposé');
    }

    public function testUnTypeJamaisUtiliseSeSupprimeAvecSesVersions(): void
    {
        $pdo = $this->baseDeTest();

        self::assertNull(supprimerTypeActivite($pdo, 6));

        self::assertNull(typeParId($pdo, 6));
        self::assertSame(0, $this->compter($pdo, 'catalogue_version', 'type_activite_id = 6'));
        self::assertSame(1, $this->compter($pdo, 'journal', "objet = 'type_activite' AND action = 'SUPPRESSION'"), 'suppression non journalisée');
    }

    // ----- Création, modification et versions -----

    public function testCreationDUnTypeDonneLaVersion1(): void
    {
        $pdo = $this->baseDeTest();
        self::assertSame([], erreursType($pdo, $this->valeursType(), null));

        $id = creerTypeActivite($pdo, $this->valeursType(), '2026-12-01 10:00:00');

        $type = typeParId($pdo, $id);
        self::assertSame('NOUVEAU_TYPE', $type['code']);
        self::assertSame(1, (int) $type['version']);
        $versions = versionsType($pdo, $id);
        self::assertCount(1, $versions);
        self::assertSame('NOUVEAU_TYPE', $versions[0]['donnees']['code']);
        self::assertSame(1, $this->compter($pdo, 'journal', "objet = 'type_activite' AND action = 'CREATION'"));
    }

    public function testChaqueModificationCreeUneVersionEtGardeLAncienne(): void
    {
        $pdo = $this->baseDeTest();
        $id = creerTypeActivite($pdo, $this->valeursType(), '2026-12-01 10:00:00');

        $numero = modifierTypeActivite($pdo, $id, $this->valeursType(['libelle' => 'Type renommé']), 'Renommage', '2026-12-02 10:00:00');
        $sansChangement = modifierTypeActivite($pdo, $id, $this->valeursType(['libelle' => 'Type renommé']), '', '2026-12-03 10:00:00');
        ajouterChampType($pdo, $id, $this->valeursChamp(), '2026-12-04 10:00:00');

        self::assertSame(2, $numero);
        self::assertNull($sansChangement, 'une modification identique a créé une version');
        self::assertSame(3, (int) typeParId($pdo, $id)['version']);
        $versions = versionsType($pdo, $id);
        self::assertCount(3, $versions);
        // De la plus récente à la plus ancienne : v3 (avec le champ), v2 (renommé), v1 (nom d'origine).
        self::assertSame(3, (int) $versions[0]['numero']);
        self::assertCount(1, $versions[0]['donnees']['champs']);
        self::assertSame('Type renommé', $versions[1]['donnees']['libelle']);
        self::assertSame('Renommage', $versions[1]['motif']);
        self::assertSame('Nouveau type', $versions[2]['donnees']['libelle'], "l'ancienne version doit rester consultable");
        self::assertSame([], $versions[2]['donnees']['champs']);
    }

    public function testControleDesValeursDUnType(): void
    {
        $pdo = $this->baseDeTest();

        self::assertArrayHasKey('code', erreursType($pdo, $this->valeursType(['code' => 'minuscule']), null));
        self::assertArrayHasKey('code', erreursType($pdo, $this->valeursType(['code' => '']), null));
        self::assertArrayHasKey('code', erreursType($pdo, $this->valeursType(['code' => 'ENS']), null), 'code déjà pris accepté');
        self::assertArrayHasKey('libelle', erreursType($pdo, $this->valeursType(['libelle' => '']), null));
        self::assertArrayHasKey('libelle', erreursType($pdo, $this->valeursType(['libelle' => str_repeat('a', 256)]), null));
        self::assertArrayHasKey('categorie', erreursType($pdo, $this->valeursType(['categorie' => 'Inconnue']), null));
        // Le code n'est pas contrôlé à la modification : il ne change pas.
        self::assertSame([], erreursType($pdo, $this->valeursType(['code' => 'ENS', 'categorie' => 'Publications']), typeParId($pdo, 1)));
    }

    public function testUneCategorieDesactiveeNEstPasProposeAUnNouveauType(): void
    {
        $pdo = $this->baseDeTest();
        self::assertNull(enregistrerCategorie($pdo, 3, 'Responsabilités', false));

        self::assertArrayHasKey('categorie', erreursType($pdo, $this->valeursType(['categorie' => 'Responsabilités']), null));
        // Un type déjà rangé dans cette catégorie peut être modifié sans changer de catégorie.
        self::assertSame([], erreursType($pdo, $this->valeursType(['code' => 'ADM', 'categorie' => 'Responsabilités']), typeParId($pdo, 4)));
        $types = filtrerCategoriesActives($pdo, typesActiviteActifs($pdo));
        self::assertNotContains('ADM', array_column($types, 'code'), 'type d\'une catégorie désactivée encore proposé');
        self::assertContains('ENS', array_column($types, 'code'));
    }

    // ----- Catégories -----

    public function testAjoutEtRenommageDUneCategorie(): void
    {
        $pdo = $this->baseDeTest();

        self::assertNull(enregistrerCategorie($pdo, 0, 'Partenariats', true));
        self::assertNotNull(enregistrerCategorie($pdo, 0, 'partenariats', true), 'nom en double accepté');
        self::assertNotNull(enregistrerCategorie($pdo, 0, '', true), 'nom vide accepté');
        self::assertNotNull(enregistrerCategorie($pdo, 0, str_repeat('a', 51), true), 'nom trop long accepté');
        self::assertNull(enregistrerCategorie($pdo, 2, 'Publications scientifiques', true));

        $libelles = array_column(categoriesCatalogue($pdo), 'libelle');
        self::assertSame(['Activités individuelles', 'Publications scientifiques', 'Responsabilités', 'Partenariats'], $libelles);
        self::assertSame(1, $this->compter($pdo, 'journal', "objet = 'categorie_activite' AND action = 'CREATION'"));
        self::assertSame(1, $this->compter($pdo, 'journal', "objet = 'categorie_activite' AND action = 'MODIFICATION'"));
    }

    // ----- Champs ajoutés, anciens formulaires -----

    /** Type de la liste portant ce code. */
    private function typeDuCode(array $types, string $code): array
    {
        foreach ($types as $type) {
            if ($type['code'] === $code) {
                return $type;
            }
        }
        self::fail("Type $code introuvable");
    }

    private function valeursChamp(array $remplace = []): array
    {
        return $remplace + [
            'nom' => 'nb_pages', 'libelle' => 'Nombre de pages', 'format' => 'nombre',
            'obligatoire' => true, 'ordre' => 1, 'date_effet' => '2026-09-01',
        ];
    }

    public function testControleDesValeursDUnChamp(): void
    {
        $pdo = $this->baseDeTest();
        $type = typeParId($pdo, 1);   // ENS : champ de base « volume_horaire »

        self::assertSame([], erreursChamp($pdo, $type, $this->valeursChamp(), null));
        self::assertArrayHasKey('nom', erreursChamp($pdo, $type, $this->valeursChamp(['nom' => 'Nb Pages']), null));
        self::assertArrayHasKey('nom', erreursChamp($pdo, $type, $this->valeursChamp(['nom' => 'volume_horaire']), null), 'champ de base écrasé');
        self::assertArrayHasKey('libelle', erreursChamp($pdo, $type, $this->valeursChamp(['libelle' => '']), null));
        self::assertArrayHasKey('format', erreursChamp($pdo, $type, $this->valeursChamp(['format' => 'liste']), null));
        self::assertArrayHasKey('date_effet', erreursChamp($pdo, $type, $this->valeursChamp(['date_effet' => '31/12/2026']), null));
        self::assertArrayHasKey('ordre', erreursChamp($pdo, $type, $this->valeursChamp(['ordre' => -1]), null));

        ajouterChampType($pdo, 1, $this->valeursChamp());
        self::assertArrayHasKey('nom', erreursChamp($pdo, $type, $this->valeursChamp(), null), 'nom de champ en double accepté');
    }

    public function testLeChampAjouteApparaitDansLeFormulaireDuType(): void
    {
        $pdo = $this->baseDeTest();
        ajouterChampType($pdo, 1, $this->valeursChamp(['date_effet' => '2026-01-01']));

        $types = chargerChampsCatalogue($pdo, typesActiviteActifs($pdo));
        $ens = $this->typeDuCode($types, 'ENS');

        self::assertSame('ENS', $ens['code']);
        self::assertSame(['volume_horaire', 'formation', 'nb_pages'], array_keys(champsDuType($ens, '2026-12-01')));
        self::assertTrue(champsDuType($ens, '2026-12-01')['nb_pages']['obligatoire']);
        self::assertSame('nombre', champsDuType($ens, '2026-12-01')['nb_pages']['format']);
        // Un type sans champ ajouté garde exactement ses champs de base.
        self::assertSame(array_keys(CHAMPS_PAR_TYPE['RECH']), array_keys(champsDuType($this->typeDuCode($types, 'RECH'), '2026-12-01')));
    }

    public function testUnNouveauChampObligatoireNeBloquePasLesDeclarationsDejaCreees(): void
    {
        $pdo = $this->baseDeTest();
        ajouterChampType($pdo, 1, $this->valeursChamp(['date_effet' => '2026-09-01']));
        $types = chargerChampsCatalogue($pdo, typesActiviteActifs($pdo));

        $declaration = [
            'mode' => 'individuelle', 'type_activite_id' => 1, 'titre' => 'Cours', 'date_activite' => '2026-03-10',
            'description' => '', 'structure_id' => 0, 'participants' => [],
            'specifiques' => ['volume_horaire' => '20'],
        ];
        $structures = [];

        // Créée avant la date d'effet : le nouveau champ obligatoire n'est pas exigé.
        $avant = validerActivite($declaration + ['date_creation' => '2026-08-31'], $types, $structures, []);
        self::assertSame([], $avant, 'une déclaration ancienne est devenue invalide');

        // Créée à partir de la date d'effet : le champ est exigé.
        $apres = validerActivite($declaration + ['date_creation' => '2026-09-01'], $types, $structures, []);
        self::assertArrayHasKey('specifique_nb_pages', $apres);
        self::assertStringContainsString('obligatoire', $apres['specifique_nb_pages']);

        // Une fois rempli, la déclaration récente est valide.
        $rempli = $declaration + ['date_creation' => '2026-09-01'];
        $rempli['specifiques']['nb_pages'] = '12';
        self::assertSame([], validerActivite($rempli, $types, $structures, []));

        // Format contrôlé comme pour un champ de base.
        $rempli['specifiques']['nb_pages'] = 'beaucoup';
        self::assertArrayHasKey('specifique_nb_pages', validerActivite($rempli, $types, $structures, []));
    }

    public function testUnChampDesactiveNEstPlusDemandeMaisResteDansLHistorique(): void
    {
        $pdo = $this->baseDeTest();
        $champId = ajouterChampType($pdo, 1, $this->valeursChamp(['date_effet' => '2026-01-01']));

        self::assertNull(changerEtatChampType($pdo, $champId, false));

        $types = chargerChampsCatalogue($pdo, typesActiviteActifs($pdo));
        self::assertArrayNotHasKey('nb_pages', champsDuType($this->typeDuCode($types, 'ENS'), '2026-12-01'));
        self::assertSame(1, $this->compter($pdo, 'type_activite_champ', "id = $champId"), 'le champ ne doit pas être supprimé');
        self::assertSame(3, (int) typeParId($pdo, 1)['version'], 'ajout puis désactivation : deux nouvelles versions');
        $versions = versionsType($pdo, 1);
        self::assertFalse($versions[0]['donnees']['champs'][0]['est_actif']);
        self::assertTrue($versions[1]['donnees']['champs'][0]['est_actif'], "la version d'avant garde le champ actif");
    }

    public function testModifierUnChampCreeUneVersion(): void
    {
        $pdo = $this->baseDeTest();
        $champId = ajouterChampType($pdo, 1, $this->valeursChamp());

        modifierChampType($pdo, $champId, $this->valeursChamp(['libelle' => 'Pages', 'obligatoire' => false, 'date_effet' => '2027-01-01']));

        $champ = champParId($pdo, $champId);
        self::assertSame('Pages', $champ['libelle']);
        self::assertSame('nb_pages', $champ['nom'], 'le nom technique ne change pas');
        self::assertSame(3, (int) typeParId($pdo, 1)['version']);
    }

    public function testSupprimerUnTypeVideEgalementSesChamps(): void
    {
        $pdo = $this->baseDeTest();
        ajouterChampType($pdo, 6, $this->valeursChamp());

        self::assertNull(supprimerTypeActivite($pdo, 6));

        self::assertSame(0, $this->compter($pdo, 'type_activite_champ', 'type_activite_id = 6'));
    }
}

/** Types actifs, comme la déclaration d'activité les lit (même SQL que typesActivite() dans model/reference.php). */
function typesActiviteActifs(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, code, libelle, description, est_collectif, categorie FROM type_activite WHERE est_actif ORDER BY libelle'
    )->fetchAll();
}

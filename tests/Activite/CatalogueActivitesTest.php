<?php
// tests/Activite/CatalogueActivitesTest.php
// US-05 : catalogue complet de la production scientifique. Chaque type n'affiche que ses champs propres,
// un champ obligatoire manquant bloque l'enregistrement et est signalé, les champs communs sont gardés
// quand on change de type, et le menu est regroupé par catégorie.
// Le catalogue de test est construit avec le SQL des changelogs Liquibase 02, 05 et 09 (base SQLite).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../controller/activite.php';
require_once __DIR__ . '/../../model/rapport.php';

final class CatalogueActivitesTest extends TestCase
{
    /** Types ajoutés par la US-05 et leur catégorie attendue. */
    private const NOUVEAUX_TYPES = [
        'MANDAT' => 'Activités individuelles',
        'PUBLI_ARTICLE' => 'Publications',
        'PUBLI_COMM_ACTES' => 'Publications',
        'PUBLI_OUVRAGE' => 'Publications',
        'PUBLI_CHAPITRE' => 'Publications',
        'PUBLI_PREPRINT' => 'Publications',
        'PUBLI_COMM_SANS_ACTES' => 'Publications',
        'THESE_ENCADREMENT' => 'Encadrement doctoral',
        'SOUTENANCE' => 'Encadrement doctoral',
        'CONTRAT' => 'Contrats et financements',
        'LOGICIEL' => 'Production technique',
        'JEU_DONNEES' => 'Production technique',
        'BREVET' => 'Production technique',
        'EDITORIAL' => 'Rayonnement',
        'INVITE_MOBILITE' => 'Rayonnement',
        'VULGARISATION' => 'Rayonnement',
        'RESP_COLLECTIVE' => 'Responsabilités',
        'RESP_PEDAGOGIQUE' => 'Responsabilités',
    ];

    /** Types qui existaient avant la US-05 : leur code ne doit pas changer. */
    private const TYPES_EXISTANTS = [
        'PROJ_RECH', 'CONF_INVITE', 'PRES_SESSION', 'RELECTURE_ART', 'ORG_EVENT',
        'GEST_PLAT', 'COMITE_SELECT', 'EXP_DOSSIER', 'ENCADR_PARTAGE',
    ];

    private array $types;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->types = typesActivite($this->catalogueDepuisLiquibase());
    }

    /** Table type_activite remplie avec les INSERT et UPDATE des changelogs (même ordre que Liquibase). */
    private function catalogueDepuisLiquibase(): PDO
    {
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            "CREATE TABLE type_activite (
                id INTEGER PRIMARY KEY,
                code TEXT NOT NULL UNIQUE,
                libelle TEXT NOT NULL,
                description TEXT,
                est_actif INTEGER NOT NULL DEFAULT 1,
                est_collectif INTEGER NOT NULL DEFAULT 0,
                categorie TEXT NOT NULL DEFAULT 'Activités individuelles'
            )"
        );
        foreach (['02-insert-donnees.sql', '05-activite-collective.sql', '09-catalogue-activites.sql'] as $fichier) {
            $sql = (string) file_get_contents(__DIR__ . '/../../bddliquibase/changelogs/' . $fichier);
            // Une requête va jusqu'au premier « ; » (aucune valeur du catalogue n'en contient).
            preg_match_all('/^(?:INSERT INTO|UPDATE) type_activite\b[^;]*;/m', $sql, $requetes);
            foreach ($requetes[0] as $requete) {
                $pdo->exec($requete);
            }
        }
        return $pdo;
    }

    private function idDuType(string $code): int
    {
        foreach ($this->types as $type) {
            if ($type['code'] === $code) {
                return (int) $type['id'];
            }
        }
        self::fail("type $code absent du catalogue");
    }

    /** Valeurs du formulaire : déclaration individuelle vide, modifiée par $modifications. */
    private function valeurs(array $modifications = []): array
    {
        return array_merge([
            'mode' => 'individuelle',
            'type_activite_id' => 0,
            'titre' => '',
            'date_activite' => '',
            'description' => '',
            'structure_id' => 0,
            'specifiques' => [],
            'participants' => [],
        ], $modifications);
    }

    /** Déclaration complète et valide d'un type : tous ses champs propres sont remplis. */
    private function declarationComplete(string $code): array
    {
        $exemples = ['texte' => 'Valeur de test', 'nombre' => '12', 'date' => '2026-03-15'];
        $specifiques = [];
        foreach (CHAMPS_PAR_TYPE[$code] as $nom => $champ) {
            $specifiques[$nom] = $exemples[$champ['format']];
        }
        return $this->valeurs([
            'type_activite_id' => $this->idDuType($code),
            'titre' => 'Activité de test',
            'date_activite' => '2026-03-20',
            'specifiques' => $specifiques,
        ]);
    }

    private function erreurs(array $valeurs): array
    {
        return validerActivite($valeurs, $this->types, [], []);
    }

    /** Rend la vue du formulaire de déclaration et renvoie le document HTML analysé. */
    private function formulaire(array $valeurs, array $erreurs = []): \Dom\HTMLDocument
    {
        $types = $this->types;
        $structures = [];
        $collegues = [];
        $doublons = [];
        $roleFusion = 'Contributeur';
        ob_start();
        require __DIR__ . '/../../views/activite/formulaire.php';
        $html = (string) ob_get_clean();
        return \Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
    }

    // ---------- Catalogue ----------

    public function testLeCatalogueProposeTouteLaProductionDuSujet(): void
    {
        $categories = array_column($this->types, 'categorie', 'code');

        foreach (self::NOUVEAUX_TYPES as $code => $categorie) {
            self::assertSame($categorie, $categories[$code] ?? null, "type $code absent ou mal classé");
        }
        foreach (self::TYPES_EXISTANTS as $code) {
            self::assertArrayHasKey($code, $categories, "le code existant $code a disparu");
        }
        self::assertCount(count(self::NOUVEAUX_TYPES) + count(self::TYPES_EXISTANTS), $this->types, 'taille du catalogue');
    }

    public function testChaqueTypeEstDansUneCategorieConnueEtADesChampsPropres(): void
    {
        foreach ($this->types as $type) {
            self::assertContains($type['categorie'], CATEGORIES_ACTIVITE, "catégorie inconnue pour {$type['code']}");
            self::assertArrayHasKey($type['code'], CHAMPS_PAR_TYPE, "aucun champ propre pour {$type['code']}");
            $obligatoires = array_filter(CHAMPS_PAR_TYPE[$type['code']], fn (array $champ): bool => $champ['obligatoire']);
            self::assertNotEmpty($obligatoires, "aucun champ obligatoire pour {$type['code']}");
        }
    }

    public function testLesNouveauxTypesSontIndividuels(): void
    {
        $collectifs = array_column(array_filter($this->types, fn (array $t): bool => (bool) $t['est_collectif']), 'code');

        self::assertEqualsCanonicalizing(['PROJ_RECH', 'ORG_EVENT', 'GEST_PLAT', 'ENCADR_PARTAGE'], $collectifs, 'types collectifs');
    }

    // ---------- Menu regroupé par catégorie ----------

    public function testLeMenuDesTypesEstRegroupeParCategorie(): void
    {
        $menu = $this->formulaire($this->valeurs())->getElementById('type_activite_id');
        $categorieDuType = array_column($this->types, 'categorie', 'id');

        $libelles = [];
        $nombreOptions = 0;
        foreach ($menu->querySelectorAll('optgroup') as $groupe) {
            $libelles[] = $groupe->getAttribute('label');
            foreach ($groupe->querySelectorAll('option') as $option) {
                $nombreOptions++;
                self::assertSame(
                    $groupe->getAttribute('label'),
                    $categorieDuType[(int) $option->getAttribute('value')] ?? null,
                    "« {$option->textContent} » est dans le mauvais groupe"
                );
            }
        }

        self::assertSame(CATEGORIES_ACTIVITE, $libelles, 'groupes du menu, dans l\'ordre');
        self::assertSame(count($this->types), $nombreOptions, 'tous les types sont dans un groupe');
    }

    // ---------- Champs propres à chaque type ----------

    public function testChaqueNouveauTypeNAfficheQueSesChampsPropres(): void
    {
        $formatsAttendus = ['texte' => 'text', 'nombre' => 'number', 'date' => 'date'];

        foreach (array_keys(self::NOUVEAUX_TYPES) as $code) {
            $id = $this->idDuType($code);
            $document = $this->formulaire($this->valeurs(['type_activite_id' => $id]));

            foreach ($document->querySelectorAll('[data-champs-type]') as $bloc) {
                $estLeBloc = (int) $bloc->getAttribute('data-champs-type') === $id;
                self::assertSame(!$estLeBloc, $bloc->hasAttribute('hidden'), "$code : visibilité du bloc " . $bloc->getAttribute('data-champs-type'));

                foreach ($bloc->querySelectorAll('input') as $champ) {
                    self::assertSame(!$estLeBloc, $champ->hasAttribute('disabled'), "$code : champ {$champ->getAttribute('name')} actif à tort");
                }
                if ($estLeBloc) {
                    $noms = [];
                    foreach ($bloc->querySelectorAll('input') as $champ) {
                        $noms[] = $champ->getAttribute('name');
                        $nom = substr($champ->getAttribute('name'), strlen('specifiques['), -1);
                        self::assertSame($formatsAttendus[CHAMPS_PAR_TYPE[$code][$nom]['format']], $champ->getAttribute('type'), "$code : type HTML de $nom");
                    }
                    $attendus = array_map(fn (string $nom): string => "specifiques[$nom]", array_keys(CHAMPS_PAR_TYPE[$code]));
                    self::assertSame($attendus, $noms, "$code : champs affichés");
                }
            }
        }
    }

    public function testDeuxTypesAvecUnChampDuMemeNomNEnvoientQueCeluiDuTypeChoisi(): void
    {
        // « auteurs » existe dans les six types de publication : un seul champ doit partir avec le formulaire.
        $document = $this->formulaire($this->valeurs(['type_activite_id' => $this->idDuType('PUBLI_OUVRAGE')]));

        $actifs = array_filter(
            iterator_to_array($document->querySelectorAll('input[name="specifiques[auteurs]"]')),
            fn ($champ): bool => !$champ->hasAttribute('disabled')
        );
        self::assertCount(1, $actifs, 'nombre de champs « auteurs » envoyés');

        $ids = [];
        foreach ($document->querySelectorAll('[id]') as $element) {
            $ids[] = $element->getAttribute('id');
        }
        self::assertSame($ids, array_unique($ids), 'identifiants HTML en double');
    }

    // ---------- Contrôle des champs obligatoires ----------

    public function testUnTypeCompletEstAccepte(): void
    {
        foreach (array_keys(self::NOUVEAUX_TYPES) as $code) {
            self::assertSame([], $this->erreurs($this->declarationComplete($code)), "$code : déclaration complète refusée");
        }
    }

    public function testUnChampObligatoireManquantBloqueLEnregistrementEtEstSignale(): void
    {
        foreach (array_keys(self::NOUVEAUX_TYPES) as $code) {
            foreach (CHAMPS_PAR_TYPE[$code] as $nom => $champ) {
                if (!$champ['obligatoire']) {
                    continue;
                }
                $valeurs = $this->declarationComplete($code);
                $valeurs['specifiques'][$nom] = '';
                $erreurs = $this->erreurs($valeurs);

                self::assertSame(['specifique_' . $nom], array_keys($erreurs), "$code : $nom manquant non bloqué");
                self::assertStringContainsString($champ['libelle'], $erreurs['specifique_' . $nom], "$code : champ non nommé");

                // Le message est affiché juste sous le champ manquant, dans le bloc du type.
                $champHtml = $this->formulaire($valeurs, $erreurs)->getElementById('specifique-' . $this->idDuType($code) . '-' . $nom);
                $message = $champHtml->parentElement->querySelector('.erreur-champ');
                self::assertNotNull($message, "$code : message absent sous $nom");
                self::assertSame($erreurs['specifique_' . $nom], $message->textContent, "$code : message affiché");
            }
        }
    }

    public function testSansTypeTitreNiDateLEnregistrementEstBloqueEtLesChampsSontSignales(): void
    {
        $erreurs = $this->erreurs($this->valeurs());

        self::assertEqualsCanonicalizing(['type_activite_id', 'titre', 'date_activite'], array_keys($erreurs), 'erreurs');

        $document = $this->formulaire($this->valeurs(), $erreurs);
        foreach (['type_activite_id', 'titre', 'date_activite'] as $champ) {
            $message = $document->getElementById($champ)->parentElement->querySelector('.erreur-champ');
            self::assertSame($erreurs[$champ], $message?->textContent, "message absent sous $champ");
        }
    }

    public function testUneDateDeChampPropreInvalideEstRefusee(): void
    {
        foreach (['2026-02-30', '15/03/2026', 'demain'] as $dateInvalide) {
            $valeurs = $this->declarationComplete('MANDAT');
            $valeurs['specifiques']['debut_mandat'] = $dateInvalide;

            $erreurs = $this->erreurs($valeurs);
            self::assertArrayHasKey('specifique_debut_mandat', $erreurs, "date « $dateInvalide » acceptée");
            self::assertStringContainsString('date valide', $erreurs['specifique_debut_mandat']);
        }
    }

    public function testUneDateFacultativeVideEstAcceptee(): void
    {
        $valeurs = $this->declarationComplete('CONTRAT');
        $valeurs['specifiques']['fin_contrat'] = '';

        self::assertSame([], $this->erreurs($valeurs), 'date de fin facultative');
    }

    public function testLesChampsPropresSontEnregistresEnTeteDeLaDescription(): void
    {
        $description = composerDescription(
            CHAMPS_PAR_TYPE['CONTRAT'],
            ['appel_projets' => 'ANR JCJC', 'financeur' => 'ANR', 'debut_contrat' => '2026-01-15', 'montant' => '250000'],
            'Projet sur trois ans.'
        );

        self::assertSame(
            "Appel à projets : ANR JCJC\nFinanceur : ANR\nDate de début : 15/01/2026\nMontant global (euros) : 250000\n\nProjet sur trois ans.",
            $description
        );
    }

    // ---------- Changement de type ----------

    public function testLesChampsCommunsSontGardesQuandOnChangeDeType(): void
    {
        // La personne avait commencé un article, puis a choisi « Ouvrage » : l'éditeur manque.
        $valeurs = $this->valeurs([
            'type_activite_id' => $this->idDuType('PUBLI_OUVRAGE'),
            'titre' => 'Bases de données relationnelles',
            'date_activite' => '2026-04-02',
            'description' => 'Manuel pour la licence.',
            'specifiques' => ['auteurs' => 'J. Dupont', 'revue' => 'Revue saisie pour l\'article'],
        ]);
        $erreurs = $this->erreurs($valeurs);

        self::assertSame(['specifique_editeur'], array_keys($erreurs), 'seul le champ manquant du nouveau type est signalé');

        $document = $this->formulaire($valeurs, $erreurs);
        self::assertSame('Bases de données relationnelles', $document->getElementById('titre')->getAttribute('value'), 'titre');
        self::assertSame('2026-04-02', $document->getElementById('date_activite')->getAttribute('value'), 'date');
        self::assertSame('Manuel pour la licence.', $document->getElementById('description')->textContent, 'description');

        // Les champs communs sont hors des blocs propres aux types : changer de type ne les touche pas.
        foreach (['titre', 'date_activite', 'description', 'structure_id'] as $champ) {
            self::assertNull($document->getElementById($champ)->closest('[data-champs-type]'), "$champ est dans un bloc de type");
        }

        // Les champs de l'ancien type ne sont pas enregistrés.
        $description = composerDescription(CHAMPS_PAR_TYPE['PUBLI_OUVRAGE'], $valeurs['specifiques'], $valeurs['description']);
        self::assertStringNotContainsString('Revue saisie', (string) $description, 'champ de l\'ancien type enregistré');
    }

    // ---------- Annexes de carrière (model/rapport.php) ----------

    public function testLesNouveauxTypesSontRangesDansLesRubriquesDesAnnexes(): void
    {
        $activites = array_map(fn (string $code): array => ['id' => $code, 'type_code' => $code], array_keys(CHAMPS_PAR_TYPE));

        // Qualification MCF et dispositifs indemnitaires : aucun type du catalogue dans « Autres activités ».
        foreach (['QUALIFICATION_MCF', 'INDEMNITAIRE'] as $annexe) {
            $rubriques = rubriquesAnnexe(ANNEXES_CARRIERE[$annexe], $activites);
            self::assertArrayNotHasKey(RUBRIQUE_AUTRES, $rubriques, "$annexe : types non rangés");
        }

        $rangement = function (string $annexe, string $code): ?string {
            foreach (rubriquesAnnexe(ANNEXES_CARRIERE[$annexe], [['id' => $code, 'type_code' => $code]]) as $rubrique => $liste) {
                if ($liste) {
                    return $rubrique;
                }
            }
            return null;
        };
        self::assertSame('Travaux de recherche', $rangement('QUALIFICATION_MCF', 'PUBLI_ARTICLE'));
        self::assertSame('Diffusion scientifique', $rangement('QUALIFICATION_MCF', 'PUBLI_COMM_ACTES'));
        self::assertSame('Encadrement', $rangement('INDEMNITAIRE', 'THESE_ENCADREMENT'));
        self::assertSame('Responsabilités collectives et administratives', $rangement('INDEMNITAIRE', 'RESP_PEDAGOGIQUE'));
        self::assertSame('Participation aux projets de recherche', $rangement('AVANCEMENT', 'PUBLI_OUVRAGE'));
        self::assertSame('Gestion de plateformes et appui technique', $rangement('AVANCEMENT', 'LOGICIEL'));
        self::assertSame('Responsabilités collectives', $rangement('AVANCEMENT', 'MANDAT'));
    }
}

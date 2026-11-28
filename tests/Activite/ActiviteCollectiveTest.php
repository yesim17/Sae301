<?php
// tests/Activite/ActiviteCollectiveTest.php
// US-06 : déclaration d'une activité collective et rattachement des co-participants.
// La validation du formulaire (validerActivite) ne touche pas la base : les catalogues sont fournis en tableau.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../controller/activite.php';

final class ActiviteCollectiveTest extends TestCase
{
    private const TYPES = [
        ['id' => 1, 'code' => 'PROJ_RECH', 'libelle' => 'Projet de recherche', 'est_collectif' => true],
        ['id' => 2, 'code' => 'ORG_EVENT', 'libelle' => "Organisation d'événement scientifique", 'est_collectif' => true],
        ['id' => 3, 'code' => 'GEST_PLAT', 'libelle' => 'Gestion de plateforme', 'est_collectif' => true],
        ['id' => 4, 'code' => 'ENCADR_PARTAGE', 'libelle' => 'Encadrement partagé', 'est_collectif' => true],
        ['id' => 5, 'code' => 'CONF_INVITE', 'libelle' => 'Conférence invitée', 'est_collectif' => false],
    ];
    private const STRUCTURES = [['id' => 1, 'code' => 'IUT', 'nom' => 'IUT']];
    private const COLLEGUES = [['id' => 20, 'nom' => 'Martin'], ['id' => 21, 'nom' => 'Leroy']];

    /** Déclaration collective valide : encadrement partagé avec un co-participant et son rôle. */
    private function declarationCollective(array $modifications = []): array
    {
        return array_merge([
            'mode' => 'collective',
            'type_activite_id' => 4,
            'titre' => 'Co-encadrement de la thèse de L. Moreau',
            'date_activite' => '2026-10-15',
            'description' => '',
            'structure_id' => 1,
            'specifiques' => ['personne_encadree' => 'L. Moreau'],
            'participants' => [['personnel_id' => 20, 'role' => 'Co-encadrant']],
        ], $modifications);
    }

    private function erreurs(array $valeurs): array
    {
        return validerActivite($valeurs, self::TYPES, self::STRUCTURES, self::COLLEGUES);
    }

    public function testAccepteUnEncadrementPartageAvecSesCoParticipants(): void
    {
        self::assertSame([], $this->erreurs($this->declarationCollective()));
    }

    public function testAccepteLesQuatreTypesCollectifs(): void
    {
        $specifiques = [
            'intitule_projet' => 'Projet ANR', 'nom_evenement' => 'Colloque', 'nom_plateforme' => 'Calcul',
            'personne_encadree' => 'L. Moreau',
        ];
        foreach ([1, 2, 3, 4] as $typeId) {
            $erreurs = $this->erreurs($this->declarationCollective(['type_activite_id' => $typeId, 'specifiques' => $specifiques]));
            self::assertSame([], $erreurs, "type $typeId refusé");
        }
    }

    public function testRefuseUnTypeNonCollectifPourUneActiviteCollective(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective(['type_activite_id' => 5]));

        self::assertArrayHasKey('type_activite_id', $erreurs);
        self::assertStringContainsString('Encadrement partagé', $erreurs['type_activite_id']);
    }

    public function testLeMemeTypeResteAutoriseEnIndividuel(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective([
            'mode' => 'individuelle',
            'type_activite_id' => 5,
            'specifiques' => ['nom_conference' => 'JDEV', 'lieu' => 'Lille'],
        ]));

        self::assertSame([], $erreurs);
    }

    public function testRefuseUneDeclarationCollectiveSansTitre(): void
    {
        self::assertArrayHasKey('titre', $this->erreurs($this->declarationCollective(['titre' => ''])));
    }

    public function testRefuseUneDeclarationCollectiveSansCoParticipant(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective(['participants' => []]));

        self::assertArrayHasKey('participants', $erreurs);
    }

    public function testRefuseUnCoParticipantSansRole(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective([
            'participants' => [['personnel_id' => 20, 'role' => 'Co-encadrant'], ['personnel_id' => 21, 'role' => '']],
        ]));

        self::assertSame(['participant_1' => 'Co-participant 2 : le rôle est obligatoire.'], $erreurs);
    }

    public function testRefuseUnRoleHorsDeLaListe(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective([
            'participants' => [['personnel_id' => 20, 'role' => 'Chef suprême']],
        ]));

        self::assertArrayHasKey('participant_0', $erreurs);
    }

    public function testRefuseUnCoParticipantQuiNEstPasUnCollegue(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective([
            'participants' => [['personnel_id' => 999, 'role' => 'Contributeur']],
        ]));

        self::assertArrayHasKey('participant_0', $erreurs);
    }

    public function testRefuseDeuxFoisLaMemePersonne(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective([
            'participants' => [['personnel_id' => 20, 'role' => 'Contributeur'], ['personnel_id' => 20, 'role' => 'Co-encadrant']],
        ]));

        self::assertArrayHasKey('participant_1', $erreurs);
    }

    public function testLEncadrementPartageExigeLaPersonneEncadree(): void
    {
        $erreurs = $this->erreurs($this->declarationCollective(['specifiques' => []]));

        self::assertArrayHasKey('specifique_personne_encadree', $erreurs);
    }
}

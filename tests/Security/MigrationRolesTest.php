<?php

namespace App\Tests\Security;

use App\Command\MigrerRolesCommand;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\MigrationRoles;
use App\Security\PermissionRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use FinanceBundle\Security\FinancePermissionProvider;
use PHPUnit\Framework\TestCase;
use QuestionnaireBundle\Security\QuestionnairePermissionProvider;
use StageBundle\Security\StagePermissionProvider;
use Symfony\Component\Console\Tester\CommandTester;

/** Passage des habilitations stockées au catalogue des rôles (MigrationRoles, app:roles:migrer). */
final class MigrationRolesTest extends TestCase
{
    private MigrationRoles $migration;
    private Etablissement $etablissement;
    private StructureDepartement $departement;

    protected function setUp(): void
    {
        $this->migration = new MigrationRoles(new PermissionRegistry([
            new CorePermissionProvider(), new StagePermissionProvider(), new QuestionnairePermissionProvider(), new FinancePermissionProvider(),
        ]));
        $this->etablissement = new Etablissement();
        (new \ReflectionProperty($this->etablissement, 'id'))->setValue($this->etablissement, 1);
        $this->departement = (new StructureDepartement())->setEtablissement($this->etablissement);
    }

    private function nouveauRattachement(): callable
    {
        return static function (Personnel $personnel, Etablissement $etablissement): PersonnelEtablissement {
            $rattachement = (new PersonnelEtablissement())->setPersonnel($personnel)->setEtablissement($etablissement);
            $personnel->addEtablissementPersonnel($rattachement);
            return $rattachement;
        };
    }

    /** @param list<string> $roles */
    private function personnel(array $roles, array $instance = []): Personnel
    {
        return (new Personnel())->setInstancePermissions($instance)->addDepartementPersonnel(
            (new StructureDepartementPersonnel())->setDepartement($this->departement)->setPermissions($roles)->setPackages(['intranet'])
        );
    }

    private function affectation(Personnel $personnel): StructureDepartementPersonnel
    {
        return $personnel->getDepartementsPersonnel()->first();
    }

    public function testAnciensNomsRemplacesEtRolesSansEquivalentRetires(): void
    {
        $personnel = $this->personnel(['ROLE_ADMIN', 'ROLE_CHEF_DEPT', 'ROLE_NOTE', 'ROLE_STAGE', 'ROLE_QUALITE', 'ROLE_DIRECTION', 'ROLE_INFORMATIQUE', 'ROLE_TEACHER', 'ROLE_EDT']);
        $resultat = $this->migration->migrer($personnel, $this->nouveauRattachement());

        $affectation = $this->affectation($personnel);
        self::assertSame(['ROLE_CHEF_DEPARTEMENT', 'ROLE_NOTES_MANAGER', 'ROLE_STAGE_MANAGER', 'ROLE_QUESTIONNAIRE_MANAGER', 'ROLE_EDT'], $affectation->getPermissions());
        self::assertSame(['intranet', 'stages', 'questionnaire'], $affectation->getPackages(), 'Le module du rôle est ajouté.');
        self::assertEqualsCanonicalizing(['ROLE_DIRECTION', 'ROLE_INFORMATIQUE', 'ROLE_TEACHER'], array_column($resultat['retires'], 'role'));
    }

    public function testRolesDeplacesAuNiveauQuIlsDeclarent(): void
    {
        $personnel = $this->personnel(['ROLE_DIRECTEUR_IUT', 'ROLE_SUPER_ADMIN', 'ROLE_COMPTA', 'ROLE_SCOLARITE', 'ROLE_RELAI_COMM', 'ROLE_PERMANENT', 'ROLE_ASSISTANT']);
        $resultat = $this->migration->migrer($personnel, $this->nouveauRattachement());

        self::assertSame(['ROLE_ASSISTANT'], $this->affectation($personnel)->getPermissions());
        self::assertSame(['SUPER_ADMIN'], $personnel->getInstancePermissions());
        self::assertSame(1, $resultat['rattachementsCrees']);
        $rattachement = $personnel->getEtablissementsPersonnel()->first();
        self::assertSame($this->etablissement, $rattachement->getEtablissement());
        self::assertSame(['ROLE_DIRECTEUR_IUT', 'ROLE_SCOLARITE', 'ROLE_RELAI_COMM'], $rattachement->getPermissions());
        // Scolarité et communication passent à l'établissement : élargissement signalé à part.
        self::assertSame([['role' => 'ROLE_SCOLARITE', 'niveau' => 'département '], ['role' => 'ROLE_RELAI_COMM', 'niveau' => 'département ']], $resultat['elargis']);
        // ROLE_PREVISIONNEL_HRS ne s'attribue qu'à l'établissement : le déplacer étendrait le périmètre, il est retiré et signalé ;
        // ROLE_PERMANENT est supprimé sans équivalent.
        self::assertEqualsCanonicalizing([
            ['role' => 'ROLE_PERMANENT', 'niveau' => 'département ', 'motif' => 'sans équivalent'],
            ['role' => 'ROLE_PREVISIONNEL_HRS', 'niveau' => 'département ', 'motif' => 'niveau non autorisé (etablissement)'],
        ], $resultat['retires']);
    }

    public function testRoleDeServiceHorsNiveauRetire(): void
    {
        $rattachement = (new PersonnelEtablissement())->setEtablissement($this->etablissement)->setPermissions(['ROLE_RESP_SERVICE']);
        $service = (new PersonnelService())->setRattachement($rattachement)
            ->setService((new StructureService())->setEtablissement($this->etablissement))->setPermissions(['ROLE_SCOLARITE', 'ROLE_RESP_SERVICE']);
        $rattachement->addService($service);
        $personnel = (new Personnel())->addEtablissementPersonnel($rattachement);

        $resultat = $this->migration->migrer($personnel, $this->nouveauRattachement());
        self::assertSame(['ROLE_RESP_SERVICE'], $service->getPermissions());
        self::assertSame(['ROLE_SCOLARITE'], $rattachement->getPermissions(), 'ROLE_RESP_SERVICE ne vaut qu’au niveau service ; SCOLARITE passe à l’établissement.');
        self::assertSame(['ROLE_RESP_SERVICE'], array_column($resultat['retires'], 'role'));
        self::assertSame(['ROLE_SCOLARITE'], array_column($resultat['elargis'], 'role'));
    }

    public function testRoleDeDepartementStockeALEtablissementRetireSansEclatement(): void
    {
        $rattachement = (new PersonnelEtablissement())->setEtablissement($this->etablissement)
            ->setPermissions(['ROLE_CHEF_DEPARTEMENT', 'ROLE_NOTES_MANAGER', 'ROLE_SCOLARITE']);
        $personnel = (new Personnel())->addEtablissementPersonnel($rattachement);

        $resultat = $this->migration->migrer($personnel, $this->nouveauRattachement());
        self::assertSame(['ROLE_SCOLARITE'], $rattachement->getPermissions());
        self::assertCount(0, $personnel->getDepartementsPersonnel(), 'Aucune affectation de département n’est créée.');
        self::assertEqualsCanonicalizing(['ROLE_CHEF_DEPARTEMENT', 'ROLE_NOTES_MANAGER'], array_column($resultat['retires'], 'role'));
        self::assertSame([], $resultat['elargis']);
    }

    public function testUneSecondePasseNeChangeRien(): void
    {
        $personnel = $this->personnel(['ROLE_ADMIN', 'ROLE_DIRECTEUR_IUT', 'ROLE_SUPER_ADMIN', 'ROLE_TEACHER', 'ROLE_NOTE', 'ROLE_SCOLARITE', 'ROLE_PERMANENT'], ['ROLE_CHEF_DEPARTEMENT']);
        $premiere = $this->migration->migrer($personnel, $this->nouveauRattachement());
        self::assertNotSame([], $premiere['changements']);
        $etat = [$personnel->getInstancePermissions(), $this->affectation($personnel)->getPermissions(), $this->affectation($personnel)->getPackages(), $personnel->getEtablissementsPersonnel()->first()->getPermissions()];

        $seconde = $this->migration->migrer($personnel, $this->nouveauRattachement());
        self::assertSame(['changements' => [], 'retires' => [], 'elargis' => [], 'rattachementsCrees' => 0], $seconde);
        self::assertSame($etat, [$personnel->getInstancePermissions(), $this->affectation($personnel)->getPermissions(), $this->affectation($personnel)->getPackages(), $personnel->getEtablissementsPersonnel()->first()->getPermissions()]);
        self::assertCount(1, $personnel->getEtablissementsPersonnel());
    }

    private function commande(Personnel $personnel, bool $enregistre): CommandTester
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findBy')->willReturn([$personnel]);
        $connexion = $this->createMock(Connection::class);
        $connexion->method('fetchAllAssociative')->willReturn([['id' => 7, 'roles' => '["ROLE_ETUDIANT"]']]);
        $connexion->expects($enregistre ? self::once() : self::never())->method('update')->with('etudiant', ['roles' => '[]'], ['id' => 7]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('getConnection')->willReturn($connexion);
        $em->expects($enregistre ? self::once() : self::never())->method('flush');
        $em->expects($enregistre ? self::once() : self::never())->method('persist');
        return new CommandTester(new MigrerRolesCommand($em, $this->migration));
    }

    public function testLaSimulationNEnregistreRien(): void
    {
        $tester = $this->commande($this->personnel(['ROLE_DIRECTEUR_IUT']), false);
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 rattachement(s)', $tester->getDisplay());
        self::assertStringContainsString('Simulation', $tester->getDisplay());
    }

    public function testExecuteEnregistre(): void
    {
        $tester = $this->commande($this->personnel(['ROLE_DIRECTEUR_IUT']), true);
        self::assertSame(0, $tester->execute(['--execute' => true]));
        self::assertStringContainsString('1 étudiant(s)', $tester->getDisplay());
    }

    public function testDryRunEtExecuteIncompatibles(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        $tester = new CommandTester(new MigrerRolesCommand($em, $this->migration));
        self::assertSame(2, $tester->execute(['--execute' => true, '--dry-run' => true]));
    }
}

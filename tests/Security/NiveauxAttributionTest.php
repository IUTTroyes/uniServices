<?php

namespace App\Tests\Security;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionDefinition;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use App\State\Processor\Structure\AffectationDepartementWriteProcessor;
use IntranetBundle\Security\Voter\PrevisionnelVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Niveaux d'attribution déclarés par les rôles (PermissionDefinition::niveaux) et rôle ROLE_PREVISIONNEL_HRS. */
final class NiveauxAttributionTest extends TestCase
{
    private PermissionRegistry $registry;
    private UserEffectivePermissionService $permissions;

    protected function setUp(): void
    {
        $this->registry = new PermissionRegistry([new CorePermissionProvider()]);
        $this->permissions = new UserEffectivePermissionService(new PermissionResolver($this->registry));
    }

    public function testUnRoleNeSAttribueQuAuxNiveauxQuIlDeclare(): void
    {
        self::assertSame(['ROLE_EDT'], $this->registry->rolesAttribuables(['ROLE_EDT', 'ROLE_TEACHER'], PermissionDefinition::DEPARTEMENT), 'Les rôles calculés sont retirés.');
        self::assertSame(['SUPER_ADMIN'], $this->registry->rolesAttribuables(['SUPER_ADMIN'], PermissionDefinition::INSTANCE));
        foreach ([
            ['SUPER_ADMIN', PermissionDefinition::DEPARTEMENT],
            ['ROLE_SCOLARITE', PermissionDefinition::INSTANCE],
            ['ROLE_PREVISIONNEL_HRS', PermissionDefinition::DEPARTEMENT],
            ['ROLE_DIRECTEUR_IUT', PermissionDefinition::DEPARTEMENT],
            ['ROLE_RESP_SERVICE', PermissionDefinition::ETABLISSEMENT],
            ['ROLE_RESP_PARCOURS', PermissionDefinition::ETABLISSEMENT],
            ['ROLE_ADMIN', PermissionDefinition::DEPARTEMENT],
        ] as [$role, $niveau]) {
            try {
                $this->registry->rolesAttribuables([$role], $niveau);
                self::fail($role.' ne doit pas s’attribuer au niveau '.$niveau);
            } catch (BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
    }

    public function testLAccesDeBaseDUnModuleSeDonneParLeModuleEtNonParUnRole(): void
    {
        $registry = new PermissionRegistry([new CorePermissionProvider(), new \FinanceBundle\Security\FinancePermissionProvider(), new \StageBundle\Security\StagePermissionProvider()]);
        foreach (['ROLE_FINANCE_VIEW', 'ROLE_STAGE_VIEW', 'ROLE_PARCAUTO_VIEW'] as $role) {
            self::assertSame([], $registry->getPermissionByRole($role)->getNiveaux(), $role.' ne s’attribue à aucun niveau.');
        }
        // Une liste enregistrée qui le contient encore reste acceptée : le rôle en est retiré.
        self::assertSame(['ROLE_FINANCE_DEMANDEUR'], $registry->rolesAttribuables(['ROLE_FINANCE_DEMANDEUR', 'ROLE_FINANCE_VIEW'], PermissionDefinition::DEPARTEMENT));
        self::assertSame([], $registry->rolesAttribuables(['ROLE_PARCAUTO_VIEW'], PermissionDefinition::ETABLISSEMENT));
        // Le module suffit à l'accorder, à tous les niveaux ; sans le module, rien.
        $resolver = new PermissionResolver($registry);
        self::assertContains('ROLE_FINANCE_VIEW', $resolver->resolve([], ['finance'], PermissionDefinition::DEPARTEMENT));
        self::assertContains('ROLE_PARCAUTO_VIEW', $resolver->resolve([], ['parcauto'], PermissionDefinition::ETABLISSEMENT));
        self::assertNotContains('ROLE_FINANCE_VIEW', $resolver->resolve(['ROLE_FINANCE_VIEW'], ['intranet'], PermissionDefinition::DEPARTEMENT));
    }

    public function testUnNiveauInconnuOuUnRoleCalculeAvecNiveauxEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new PermissionDefinition('test.x', 'ROLE_X', 'X', 'intranet', niveaux: ['diplome']);
    }

    public function testUnRoleEnregistreAUnNiveauNonDeclareEstIgnoreALaLecture(): void
    {
        $etablissement = new Etablissement();
        $departement = (new StructureDepartement())->setEtablissement($etablissement);
        $personnel = (new Personnel())->setInstancePermissions(['ROLE_CHEF_DEPARTEMENT'])->setInstancePackages(['intranet']);
        $personnel->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($departement)
            ->setPermissions(['SUPER_ADMIN', 'ROLE_DIRECTEUR_IUT'])->setPackages(['intranet'])->setDefaut(true));
        self::assertFalse($this->permissions->isSuperAdmin($personnel));
        self::assertFalse($this->permissions->hasAnyPermissionInDepartment($personnel, ['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_IUT', 'ROLE_ETAB_ADMIN'], $departement));
        self::assertSame([], array_intersect(['SUPER_ADMIN', 'ROLE_DIRECTEUR_IUT', 'ROLE_CHEF_DEPARTEMENT'], $this->permissions->getEffectivePermissions($personnel)));
    }

    public function testLaGestionDesAccesRefuseUnRoleHorsNiveauDepartement(): void
    {
        $persist = $this->createMock(ProcessorInterface::class);
        $persist->expects(self::once())->method('process')->willReturnArgument(0);
        $processeur = new AffectationDepartementWriteProcessor($this->registry, $persist, $this->createMock(\Symfony\Bundle\SecurityBundle\Security::class), $this->permissions, new \App\Organisation\ModuleCatalog(array_fill_keys(array_keys(\App\Organisation\ModuleCatalog::MODULES), true)));
        $affectation = (new StructureDepartementPersonnel())->setPermissions(['ROLE_EDT', 'ROLE_TEACHER']);
        $processeur->process($affectation, new Patch());
        self::assertSame(['ROLE_EDT'], $affectation->getPermissions());

        foreach (['ROLE_PREVISIONNEL_HRS', 'ROLE_DIRECTEUR_IUT', 'SUPER_ADMIN'] as $role) {
            try {
                $processeur->process((new StructureDepartementPersonnel())->setPermissions([$role]), new Patch());
                self::fail($role.' doit être refusé sur une affectation de département.');
            } catch (BadRequestHttpException) {
                self::assertTrue(true);
            }
        }

        // Packages : seuls les modules installés, comme pour les membres d'une structure.
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Module invalide.');
        $processeur->process((new StructureDepartementPersonnel())->setPackages(['intranet', 'inconnu']), new Patch());
    }

    public function testHeuresDuPrevisionnelSurLeRattachementDEtablissement(): void
    {
        $voter = new PrevisionnelVoter($this->permissions);
        $vote = fn (Personnel $p, string $a) => $voter->vote(new UsernamePasswordToken($p, 'main', []), null, [$a]) === VoterInterface::ACCESS_GRANTED;

        $etablissement = new Etablissement();
        (new \ReflectionProperty($etablissement, 'id'))->setValue($etablissement, 1);
        $hrs = (new Personnel())->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($etablissement)
            ->setPermissions(['ROLE_PREVISIONNEL_HRS'])->setPackages(['intranet']));
        self::assertTrue($vote($hrs, PrevisionnelVoter::CAN_VIEW_HRS));
        self::assertTrue($vote($hrs, PrevisionnelVoter::CAN_EDIT_HRS));
        self::assertFalse($vote($hrs, PrevisionnelVoter::CAN_DELETE_HRS), 'La suppression reste au chef de département.');

        // Enregistré sur une affectation de département (ancienne donnée non migrée), le rôle est ignoré.
        $departemental = (new Personnel())->addDepartementPersonnel((new StructureDepartementPersonnel())
            ->setDepartement((new StructureDepartement())->setEtablissement(new Etablissement()))
            ->setPermissions(['ROLE_PREVISIONNEL_HRS'])->setPackages(['intranet'])->setDefaut(true));
        self::assertFalse($vote($departemental, PrevisionnelVoter::CAN_VIEW_HRS));
        self::assertFalse($vote($departemental, PrevisionnelVoter::CAN_EDIT_HRS));
    }
}

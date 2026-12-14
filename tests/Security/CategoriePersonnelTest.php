<?php

namespace App\Tests\Security;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Enum\CategoriePersonnelEnum;
use App\Enum\StatutEnum;
use App\Repository\PersonnelRepository;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use PHPUnit\Framework\TestCase;

/** Rôles calculés ROLE_TEACHER / ROLE_BIATSS depuis la catégorie et le prévisionnel de l'année active. */
final class CategoriePersonnelTest extends TestCase
{
    private function permissions(bool $previsionnel, ?int &$requetes = null): UserEffectivePermissionService
    {
        $requetes = 0;
        $repository = $this->createMock(PersonnelRepository::class);
        $repository->method('aActiviteEnseignement')->willReturnCallback(function () use ($previsionnel, &$requetes): bool {
            ++$requetes;

            return $previsionnel;
        });

        return new UserEffectivePermissionService(
            new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])),
            personnels: $repository,
        );
    }

    /** @param string[] $roles */
    private function personnel(?CategoriePersonnelEnum $categorie, array $roles = []): Personnel
    {
        $personnel = (new Personnel())->setCategorie($categorie);
        $personnel->addDepartementPersonnel((new StructureDepartementPersonnel())
            ->setDepartement(new StructureDepartement())
            ->setDefaut(true)
            ->setPackages(['intranet'])
            ->setPermissions($roles));

        return $personnel;
    }

    public function testCategorieBiatssDonneRoleBiatss(): void
    {
        $permissions = $this->permissions(false);
        $personnel = $this->personnel(CategoriePersonnelEnum::BIATSS);

        self::assertTrue($permissions->isBiatss($personnel));
        self::assertFalse($permissions->isTeacher($personnel));
        self::assertContains('ROLE_BIATSS', $permissions->getEffectivePermissions($personnel));
    }

    public function testCategorieEnseignantDonneRoleTeacherSansRequete(): void
    {
        $permissions = $this->permissions(false, $requetes);
        $personnel = $this->personnel(CategoriePersonnelEnum::ENSEIGNANT);

        self::assertTrue($permissions->isTeacher($personnel));
        self::assertFalse($permissions->isBiatss($personnel));
        self::assertSame(0, $requetes);
    }

    public function testBiatssAvecPrevisionnelEstAussiEnseignant(): void
    {
        $permissions = $this->permissions(true);
        $roles = $permissions->getEffectivePermissions($this->personnel(CategoriePersonnelEnum::BIATSS));

        self::assertContains('ROLE_TEACHER', $roles);
        self::assertContains('ROLE_BIATSS', $roles);
    }

    public function testBiatssSansPrevisionnelNEstPasEnseignant(): void
    {
        $permissions = $this->permissions(false);

        self::assertFalse($permissions->isTeacher($this->personnel(CategoriePersonnelEnum::BIATSS)));
    }

    public function testAncienRoleTeacherEnJsonEstIgnore(): void
    {
        $permissions = $this->permissions(false);
        $personnel = $this->personnel(CategoriePersonnelEnum::BIATSS, ['ROLE_TEACHER', 'ROLE_ASSISTANT']);
        $personnel->setInstancePermissions(['ROLE_TEACHER'])->setInstancePackages(['intranet']);

        $roles = $permissions->getEffectivePermissions($personnel);
        self::assertNotContains('ROLE_TEACHER', $roles);
        self::assertContains('ROLE_ASSISTANT', $roles);
        self::assertFalse($permissions->hasAnyPermissionInDepartment($personnel, ['ROLE_TEACHER'], $personnel->getDepartementsPersonnel()->first()->getDepartement()));
    }

    public function testAncienRoleBiatssEnJsonEstIgnoreSansCategorie(): void
    {
        $permissions = $this->permissions(false);

        self::assertFalse($permissions->isBiatss($this->personnel(null, ['ROLE_BIATSS'])));
    }

    public function testRolesCalculesSansModuleIntranet(): void
    {
        $permissions = $this->permissions(false);
        $personnel = (new Personnel())->setCategorie(CategoriePersonnelEnum::ENSEIGNANT);

        self::assertTrue($permissions->isTeacher($personnel));
    }

    public function testActiviteEnseignementMemoiseeParPersonnel(): void
    {
        $permissions = $this->permissions(true, $requetes);
        $personnel = $this->personnel(CategoriePersonnelEnum::BIATSS);

        $permissions->isTeacher($personnel);
        $permissions->hasPermission($personnel, 'ROLE_TEACHER');
        $permissions->getEffectivePermissions($personnel);
        self::assertSame(1, $requetes);

        $permissions->reset();
        $permissions->isTeacher($personnel);
        self::assertSame(2, $requetes);
    }

    public function testRolesCalculesNonAttribuables(): void
    {
        $registry = new PermissionRegistry([new CorePermissionProvider()]);

        self::assertEqualsCanonicalizing(['ROLE_TEACHER', 'ROLE_BIATSS'], $registry->getRolesCalcules());
        self::assertTrue($registry->getPermissionByRole('ROLE_TEACHER')->toArray()['calcule']);
    }

    public function testCategorieDeduiteDuStatut(): void
    {
        self::assertSame(CategoriePersonnelEnum::ENSEIGNANT, CategoriePersonnelEnum::depuisStatut(StatutEnum::VAC));
        self::assertSame(CategoriePersonnelEnum::BIATSS, CategoriePersonnelEnum::depuisStatut(StatutEnum::IE));
        self::assertNull(CategoriePersonnelEnum::depuisStatut(StatutEnum::ASS));
        self::assertNull(CategoriePersonnelEnum::depuisStatut(StatutEnum::CDD));
        self::assertNull(CategoriePersonnelEnum::depuisStatut(null));
    }
}

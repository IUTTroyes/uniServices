<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use PHPUnit\Framework\TestCase;

final class MultiEtablissementTest extends TestCase
{
    private function permissions(): UserEffectivePermissionService
    {
        return new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])));
    }

    public function testRattachementDirectAutoriseLesDepartementsDuSeulEtablissement(): void
    {
        $a = new Etablissement();
        $b = new Etablissement();
        $personnel = new Personnel();
        $personnel->addEtablissementPersonnel((new PersonnelEtablissement())
            ->setEtablissement($a)->setPackages(['intranet'])->setPermissions(['ROLE_SCOLARITE']));
        $permissions = $this->permissions();
        self::assertTrue($personnel->getDepartementsPersonnel()->isEmpty());
        self::assertTrue($permissions->hasAnyPermissionInDepartment($personnel, ['ROLE_SCOLARITE'], (new StructureDepartement())->setEtablissement($a)));
        self::assertFalse($permissions->hasAnyPermissionInDepartment($personnel, ['ROLE_SCOLARITE'], (new StructureDepartement())->setEtablissement($b)));
        self::assertFalse($permissions->hasAnyPermissionInEtablissement($personnel, ['ROLE_ADMIN'], $a));
    }

    public function testHabilitationInstanceSansAffectation(): void
    {
        $personnel = (new Personnel())->setInstancePackages(['intranet'])->setInstancePermissions(['ROLE_SCOLARITE']);
        self::assertTrue($this->permissions()->hasAnyPermissionInDepartment($personnel, ['ROLE_SCOLARITE'], new StructureDepartement()));
        self::assertFalse($this->permissions()->hasAnyPermissionInDepartment($personnel, ['ROLE_ADMIN'], new StructureDepartement()));
    }

    public function testSuperAdminGlobalSansDepartement(): void
    {
        self::assertTrue($this->permissions()->isSuperAdmin((new Personnel())->setInstancePermissions(['ROLE_SUPER_ADMIN'])));
        $personnel = new Personnel();
        $personnel->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement(new Etablissement())->setPackages(['intranet'])->setPermissions(['SUPER_ADMIN']));
        self::assertFalse($this->permissions()->isSuperAdmin($personnel));
    }

    public function testModuleDesactiveEtResponsableParcoursNeSontPasPromus(): void
    {
        $a = new Etablissement();
        $personnel = new Personnel();
        $affectation = (new PersonnelEtablissement())->setEtablissement($a)->setPermissions(['ROLE_SCOLARITE', 'ROLE_RESP_PARCOURS']);
        $personnel->addEtablissementPersonnel($affectation);
        self::assertFalse($this->permissions()->hasAnyPermissionInEtablissement($personnel, ['ROLE_SCOLARITE'], $a));
        $affectation->setPackages(['intranet']);
        self::assertFalse($this->permissions()->hasAnyPermissionInEtablissement($personnel, ['ROLE_RESP_PARCOURS'], $a));
    }
}

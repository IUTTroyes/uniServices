<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use App\Service\Etablissement\EtablissementSettingsService;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Security\FinancePermissionProvider;
use FinanceBundle\Security\FinanceVoter;
use ParcautoBundle\Entity\Vehicule;
use PHPUnit\Framework\TestCase;

final class OrganisationBundlesTest extends TestCase
{
    public function testGestionnaireFinancierNeTraversePasLesEtablissements(): void
    {
        $a = new Etablissement(); $b = new Etablissement();
        $department = (new StructureDepartement())->setEtablissement($a);
        $user = new Personnel();
        $user->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($department)->setPackages(['finance'])->setPermissions(['ROLE_FINANCE_MANAGER']));
        $permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider(), new FinancePermissionProvider()])));
        $voter = new FinanceVoter($permissions);
        $local = (new FinanceBonCommande())->setDepartement($department);
        $voisin = (new FinanceBonCommande())->setDepartement((new StructureDepartement())->setEtablissement($a));
        $other = (new FinanceBonCommande())->setDepartement((new StructureDepartement())->setEtablissement($b));
        self::assertTrue($voter->allows(FinanceVoter::MANAGE, $local, $user));
        self::assertFalse($voter->allows(FinanceVoter::MANAGE, $voisin, $user), 'rôle de département : pas les autres départements');
        foreach ([FinanceVoter::VIEW, FinanceVoter::EDIT, FinanceVoter::MANAGE, FinanceVoter::BC_SUPPRIMER] as $operation) self::assertFalse($voter->allows($operation, $other, $user));
        // Les rôles de module ne s'attribuent plus au niveau instance.
        $user->setInstancePermissions(['ROLE_FINANCE_MANAGER'])->setInstancePackages(['finance']);
        self::assertFalse($voter->allows(FinanceVoter::MANAGE, $other, $user));
        $user->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($b)->setPackages(['finance'])->setPermissions(['ROLE_FINANCE_MANAGER']));
        self::assertTrue($voter->allows(FinanceVoter::MANAGE, $other, $user));
    }

    public function testSurchargePreserveFalseNullEtRemplaceLesListes(): void
    {
        $global = ['integrations' => ['edusign' => ['enabled' => true, 'apiKey' => 'global', 'scope' => ['FI', 'FC']]]];
        $local = ['integrations' => ['edusign' => ['enabled' => false, 'apiKey' => null, 'scope' => ['FC']]]];
        self::assertSame($local, EtablissementSettingsService::merge($global, $local));
        self::assertSame(['x' => []], EtablissementSettingsService::merge(['x' => [1, 2]], ['x' => []]));
        $e = (new Etablissement())->setSettings(['stage' => ['gratification_minimale' => 6]]);
        self::assertSame(['stage' => ['gratification_minimale' => 6]], $e->getSettingsOverrides());
        self::assertFalse((new EtablissementSettingsService())->bundleActif((new Etablissement())->setPedagogique(false), 'intranet'));
    }

    public function testVehiculeMutualiseExigeUneAutorisationExplicite(): void
    {
        $a = new Etablissement(); $b = new Etablissement(); $c = new Etablissement();
        $vehicule = new Vehicule('AA-001-AA', 'Véhicule', 'Site', 'essence', 0);
        $vehicule->etablissement = $a;
        self::assertTrue($vehicule->autorise($a));
        self::assertFalse($vehicule->autorise($b));
        $vehicule->etablissementsAutorises->add($b);
        self::assertTrue($vehicule->autorise($b));
        self::assertFalse($vehicule->autorise($c));
    }
}

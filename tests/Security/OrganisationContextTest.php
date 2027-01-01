<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use HelpdeskBundle\Security\HelpdeskPermissionProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class OrganisationContextTest extends TestCase
{
    private function permissions(): UserEffectivePermissionService
    {
        return new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider(), new HelpdeskPermissionProvider()])));
    }

    public function testUnHeaderNeDonnePasAccesAUnAutreEtablissement(): void
    {
        $e = new Etablissement();
        (new \ReflectionProperty($e, 'id'))->setValue($e, 1);
        $p = new Personnel(); $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($e));
        $security = $this->createMock(Security::class); $security->method('getUser')->willReturn($p);
        $requests = new RequestStack(); $requests->push(new Request(server: ['HTTP_X_ETABLISSEMENT' => '999']));
        $context = new ContexteEtablissement($security, $requests, $this->createMock(EntityManagerInterface::class), $this->permissions());
        $this->expectException(AccessDeniedHttpException::class);
        $context->courant();
    }

    public function testSelectionAutomatiqueSansDepartement(): void
    {
        $e = new Etablissement(); (new \ReflectionProperty($e, 'id'))->setValue($e, 1);
        $p = new Personnel(); $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($e));
        $security = $this->createMock(Security::class); $security->method('getUser')->willReturn($p);
        $requests = new RequestStack(); $requests->push(new Request());
        $context = new ContexteEtablissement($security, $requests, $this->createMock(EntityManagerInterface::class), $this->permissions());
        self::assertSame($e, $context->courant());
        $e->setActif(false);
        self::assertNull($context->courant());
    }

    public function testSansHeaderLeContexteEtLesPermissionsRestentDansLeMemeEtablissement(): void
    {
        $a = new Etablissement(); (new \ReflectionProperty($a, 'id'))->setValue($a, 1);
        $b = new Etablissement(); (new \ReflectionProperty($b, 'id'))->setValue($b, 2);
        $p = new Personnel();
        $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($a)->setPackages(['intranet'])->setPermissions(['ROLE_RELAI_COMM']));
        $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($b));
        $p->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement((new StructureDepartement())->setEtablissement($b))->setDefaut(true)->setPackages(['intranet'])->setPermissions(['ROLE_CHEF_DEPARTEMENT']));
        $security = $this->createMock(Security::class); $security->method('getUser')->willReturn($p);
        $requests = new RequestStack(); $requests->push(new Request());
        $permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])), $requests);
        $context = new ContexteEtablissement($security, $requests, $this->createMock(EntityManagerInterface::class), $permissions);
        self::assertSame($a, $context->courant());
        self::assertTrue($permissions->hasPermission($p, 'ROLE_RELAI_COMM'));
        self::assertFalse($permissions->hasPermission($p, 'ROLE_CHEF_DEPARTEMENT'));
        self::assertNull($permissions->getActiveDepartment($p));

        $a->setActif(false);
        self::assertSame($b, $context->courant());
        self::assertFalse($permissions->hasPermission($p, 'ROLE_RELAI_COMM'));
        self::assertTrue($permissions->hasPermission($p, 'ROLE_CHEF_DEPARTEMENT'));
    }

    public function testRattachementsMultiplesSansDepartementEtSelectionExplicite(): void
    {
        $a = new Etablissement(); (new \ReflectionProperty($a, 'id'))->setValue($a, 1);
        $b = new Etablissement(); (new \ReflectionProperty($b, 'id'))->setValue($b, 2);
        $p = new Personnel();
        $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($a)->setPackages(['intranet'])->setPermissions(['ROLE_SCOLARITE']));
        $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($b)->setPackages(['intranet'])->setPermissions(['ROLE_RELAI_COMM']));
        $security = $this->createMock(Security::class); $security->method('getUser')->willReturn($p);
        $requests = new RequestStack(); $requests->push(new Request());
        $permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])), $requests);
        $context = new ContexteEtablissement($security, $requests, $this->createMock(EntityManagerInterface::class), $permissions);
        self::assertSame($a, $context->courant());
        self::assertTrue($permissions->hasPermission($p, 'ROLE_SCOLARITE'));
        self::assertFalse($permissions->hasPermission($p, 'ROLE_RELAI_COMM'));
        $requests->getCurrentRequest()->headers->set('X-Etablissement', '2');
        self::assertSame($b, $context->courant());
        self::assertFalse($permissions->hasPermission($p, 'ROLE_SCOLARITE'));
        self::assertTrue($permissions->hasPermission($p, 'ROLE_RELAI_COMM'));
    }

    public function testHabilitationDeServiceNeVautPasPourLeServiceVoisin(): void
    {
        $e = new Etablissement(); $other = new Etablissement();
        $a = (new StructureService())->setEtablissement($e);
        $b = (new StructureService())->setEtablissement($e);
        $p = new Personnel(); $membership = (new PersonnelEtablissement())->setEtablissement($e);
        $assignment = (new PersonnelService())->setService($a)->setPackages(['helpdesk'])->setPermissions(['ROLE_HELPDESK_AGENT']);
        $membership->addService($assignment); $p->addEtablissementPersonnel($membership);
        self::assertTrue($this->permissions()->hasAnyPermissionInService($p, ['ROLE_HELPDESK_AGENT'], $a));
        self::assertFalse($this->permissions()->hasAnyPermissionInService($p, ['ROLE_HELPDESK_AGENT'], $b));
        $a->setEtablissement($other);
        self::assertFalse($assignment->coherent());
        self::assertFalse($this->permissions()->hasAnyPermissionInService($p, ['ROLE_HELPDESK_AGENT'], $a));
    }

    public function testApiPersonnelNePeutModifierLesHabilitationsInstance(): void
    {
        $classe = new \ReflectionClass(Personnel::class);
        $resource = $classe->getAttributes(\ApiPlatform\Metadata\ApiResource::class)[0]->newInstance();
        foreach ($resource->getOperations() as $operation) {
            if ($operation instanceof \ApiPlatform\Metadata\Post || $operation instanceof \ApiPlatform\Metadata\Patch) {
                self::assertSame(['personnel:write'], $operation->getDenormalizationContext()['groups'] ?? null);
            }
        }
        foreach ([
            'instancePermissions', 'instancePackages', 'etablissementsPersonnel', 'departementsPersonnel', 'structureServices',
            'responsableDiplome', 'assistantDiplome', 'evaluations', 'password',
        ] as $champ) {
            $groupes = $classe->getProperty($champ)->getAttributes(\Symfony\Component\Serializer\Attribute\Groups::class)[0] ?? null;
            self::assertNotContains('personnel:write', $groupes?->newInstance()->groups ?? [], $champ);
        }
    }
}

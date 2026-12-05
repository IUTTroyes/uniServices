<?php

namespace App\Tests\Security;

use App\Controller\OrganisationController;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\EtablissementLifecycle;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class OrganisationControllerTest extends TestCase
{
    public function testConfigurationInvalideRetourneUneErreurClient(): void
    {
        $controller = new OrganisationController($this->createMock(EntityManagerInterface::class));
        $this->expectException(BadRequestHttpException::class);
        $controller->instance(Request::create('/', 'PUT', content: json_encode(['settings' => ['option_inconnue' => true], 'bundles' => []])));
    }

    public function testSuppressionServiceRetireEgalementAssociationHistorique(): void
    {
        $personnel = new Personnel(); $etablissement = new Etablissement();
        $service = (new StructureService())->setEtablissement($etablissement)->addPersonnel($personnel);
        $membership = (new PersonnelEtablissement())->setPersonnel($personnel)->setEtablissement($etablissement);
        $assignment = (new PersonnelService())->setRattachement($membership)->setService($service);
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->willReturnMap([
            [['personnel' => $personnel, 'etablissement' => $etablissement], null, $membership],
            [['rattachement' => $membership, 'service' => $service], null, $assignment],
        ]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn ($class) => match ($class) { Personnel::class => $personnel, Etablissement::class => $etablissement, StructureService::class => $service, default => null });
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::once())->method('remove')->with($assignment);
        $em->expects(self::once())->method('flush');
        $controller = new OrganisationController($em);
        $controller->setContainer(new Container());
        $controller->supprimerHabilitation(1, Request::create('/?etablissement=2&service=3', 'DELETE'));
        self::assertFalse($service->getPersonnel()->contains($personnel));
    }

    public function testConfigurationEtablissementInvalideRetourneUneErreurClient(): void
    {
        $controller = new OrganisationController($this->createMock(EntityManagerInterface::class));
        $request = Request::create('/', 'POST', content: json_encode(['libelle' => 'Test', 'actif' => true, 'pedagogique' => true, 'settings' => ['emails' => 'invalide'], 'bundles' => []]));
        $this->expectException(BadRequestHttpException::class);
        $controller->enregistrer($request, new EtablissementLifecycle($this->createMock(EntityManagerInterface::class)));
    }

    public function testSuppressionDepartement(): void
    {
        $personnel = new Personnel(); $etablissement = new Etablissement();
        $department = (new StructureDepartement())->setEtablissement($etablissement);
        $assignment = (new StructureDepartementPersonnel())->setPersonnel($personnel)->setDepartement($department);
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($assignment);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn ($class) => match ($class) { Personnel::class => $personnel, Etablissement::class => $etablissement, StructureDepartement::class => $department, default => null });
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::once())->method('remove')->with($assignment);
        $em->expects(self::once())->method('flush');
        $controller = new OrganisationController($em); $controller->setContainer(new Container());
        $controller->supprimerHabilitation(1, Request::create('/?etablissement=2&departement=3', 'DELETE'));
    }

    public function testRattachementAvecServiceNePeutPasEtreSupprime(): void
    {
        $personnel = new Personnel(); $etablissement = new Etablissement();
        $membership = (new PersonnelEtablissement())->setPersonnel($personnel)->setEtablissement($etablissement);
        $membership->addService(new PersonnelService());
        $repository = $this->createMock(EntityRepository::class); $repository->method('findOneBy')->willReturn($membership);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn ($class) => match ($class) { Personnel::class => $personnel, Etablissement::class => $etablissement, default => null });
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::never())->method('remove');
        $this->expectException(ConflictHttpException::class);
        (new OrganisationController($em))->supprimerHabilitation(1, Request::create('/?etablissement=2', 'DELETE'));
    }
}
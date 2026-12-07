<?php

namespace App\Tests\Security;

use App\Controller\OrganisationStructuresController;
use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OrganisationStructuresTest extends TestCase
{
    private function request(array $data): Request
    {
        return new Request(content: json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testCreationDepartementEtService(): void
    {
        foreach (['services' => StructureService::class, 'departements' => StructureDepartement::class] as $type => $class) {
            $e = new Etablissement();
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('findOneBy')->willReturn(null);
            $em = $this->createMock(EntityManagerInterface::class);
            $em->method('find')->willReturn($e);
            $em->method('getRepository')->willReturn($repo);
            $em->expects(self::once())->method('persist')->with(self::callback(function ($s) use ($class, $e) {
                self::assertInstanceOf($class, $s);
                self::assertSame($e, $s->getEtablissement());
                self::assertSame('Test', $s->getLibelle());
                if ($s instanceof StructureDepartement) self::assertTrue($s->isActif());
                return true;
            }));
            $response = (new OrganisationStructuresController($em))->enregistrer($type, $this->request(['libelle' => ' Test ', 'etablissement' => 1]));
            self::assertSame(201, $response->getStatusCode());
        }
    }

    public function testRefuseLeTransfertEntreEtablissements(): void
    {
        $e = new Etablissement();
        $other = new Etablissement();
        (new \ReflectionProperty($other, 'id'))->setValue($other, 2);
        $s = (new StructureService())->setEtablissement($other)->setLibelle('Original');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn ($class) => $class === Etablissement::class ? $e : $s);
        $em->expects(self::never())->method('flush');
        try {
            (new OrganisationStructuresController($em))->enregistrer('services', $this->request(['libelle' => 'Nouveau', 'etablissement' => 1]), 3);
            self::fail('Le transfert doit être refusé.');
        } catch (BadRequestHttpException) {
            self::assertSame('Original', $s->getLibelle());
            self::assertSame($other, $s->getEtablissement());
        }
    }

    public function testValidationEtProtection(): void
    {
        $attributes = (new \ReflectionClass(OrganisationStructuresController::class))->getAttributes(IsGranted::class);
        self::assertContains('SUPER_ADMIN', array_map(fn ($a) => $a->newInstance()->attribute, $attributes));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        foreach ([['libelle' => '   ', 'etablissement' => 1], ['libelle' => str_repeat('a', 51), 'etablissement' => 1], ['libelle' => 'ok', 'etablissement' => '1'], ['libelle' => 'ok', 'etablissement' => 1, 'actif' => 'non'], ['libelle' => 'ok', 'etablissement' => 1, 'direction' => ['1']], ['libelle' => 'ok', 'etablissement' => 1, 'inconnu' => true]] as $data) {
            try {
                (new OrganisationStructuresController($em))->enregistrer('services', $this->request($data));
                self::fail('Les données doivent être refusées.');
            } catch (BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
    }
}
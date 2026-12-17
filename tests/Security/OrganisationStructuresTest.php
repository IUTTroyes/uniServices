<?php

namespace App\Tests\Security;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Controller\OrganisationStructuresController;
use App\Controller\StructureMembresController;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Organisation\ModuleCatalog;
use App\Organisation\StructureMembres;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\UserEffectivePermissionService;
use App\State\Processor\Structure\StructureDeleteProcessor;
use App\State\Processor\Structure\StructureWriteProcessor;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Structures d'un établissement : écriture par les opérations API Platform, direction par la route dédiée. */
final class OrganisationStructuresTest extends TestCase
{
    use ConteneurSecuriteTrait;

    private function processeur(ProcessorInterface $persist, ?ConstraintViolationList $erreurs = null): StructureWriteProcessor
    {
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->willReturn($erreurs ?? new ConstraintViolationList());
        $em = $this->createMock(EntityManagerInterface::class);
        $contexte = new ContexteEtablissement($this->createMock(Security::class), new RequestStack(), $em, $this->createMock(UserEffectivePermissionService::class));
        return new StructureWriteProcessor($contexte, $validator, $persist);
    }

    public function testCreationDepartementEtService(): void
    {
        foreach ([new StructureService(), new StructureDepartement()] as $structure) {
            $e = new Etablissement();
            $structure->setEtablissement($e)->setLibelle(' Test ');
            $persist = $this->createMock(ProcessorInterface::class);
            $persist->expects(self::once())->method('process')->willReturnArgument(0);
            $this->processeur($persist)->process($structure, new Post());
            self::assertSame('Test', $structure->getLibelle());
            self::assertSame($e, $structure->getEtablissement());
            if ($structure instanceof StructureDepartement) self::assertTrue($structure->isActif());
        }
    }

    public function testRefuseLeTransfertEntreEtablissements(): void
    {
        foreach ([new StructureService(), new StructureDepartement()] as $structure) {
            $origine = new Etablissement();
            $structure->setEtablissement($origine)->setLibelle('Original');
            $precedent = clone $structure;
            $structure->setEtablissement(new Etablissement());
            $persist = $this->createMock(ProcessorInterface::class);
            $persist->expects(self::never())->method('process');
            try {
                $this->processeur($persist)->process($structure, new Patch(), [], ['previous_data' => $precedent]);
                self::fail('Le transfert doit être refusé.');
            } catch (BadRequestHttpException) {
                self::assertSame($origine, $precedent->getEtablissement());
            }
        }
    }

    public function testLibelleEnDoubleRefuse(): void
    {
        $structure = (new StructureDepartement())->setEtablissement(new Etablissement())->setLibelle('Informatique');
        $persist = $this->createMock(ProcessorInterface::class);
        $persist->expects(self::never())->method('process');
        $erreurs = new ConstraintViolationList([new ConstraintViolation('Ce département existe déjà.', null, [], $structure, 'libelle', 'Informatique')]);
        $this->expectException(ValidationException::class);
        $this->processeur($persist, $erreurs)->process($structure, new Post());
    }

    public function testSuppressionRefuseeSiLaStructureEstUtilisee(): void
    {
        $service = (new StructureService())->addPersonnel(new Personnel());
        $remove = $this->createMock(ProcessorInterface::class);
        $remove->expects(self::never())->method('process');
        try {
            (new StructureDeleteProcessor($remove))->process($service, new Delete());
            self::fail('Un service avec des personnels ne doit pas être supprimé.');
        } catch (ConflictHttpException) {
            self::assertTrue(true);
        }

        $remove = $this->createMock(ProcessorInterface::class);
        $remove->method('process')->willThrowException($this->createMock(ForeignKeyConstraintViolationException::class));
        $this->expectException(ConflictHttpException::class);
        (new StructureDeleteProcessor($remove))->process(new StructureDepartement(), new Delete());
    }

    /** Structures et direction : contrôle ETABLISSEMENT_CONFIGURER sur l'établissement de la structure (voir EtablissementAdminTest). */
    public function testOperationsReserveesALaConfiguration(): void
    {
        $attributes = (new \ReflectionClass(OrganisationStructuresController::class))->getAttributes(IsGranted::class);
        self::assertNotContains('SUPER_ADMIN', array_map(fn ($a) => $a->newInstance()->attribute, $attributes));
        $source = file_get_contents((new \ReflectionClass(StructureMembresController::class))->getFileName());
        self::assertStringContainsString('denyAccessUnlessGranted(\\App\\Security\\EtablissementVoter::CONFIGURER, $structure->getEtablissement())', $source);
        self::assertFalse((new \ReflectionClass(OrganisationStructuresController::class))->hasMethod('enregistrer'));
    }

    /** @param array<int, Personnel> $personnels */
    private function controleur(StructureService $structure, array $personnels, ?EntityManagerInterface &$em = null): StructureMembresController
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('find')->willReturnCallback(fn ($class, $id) => $class === StructureService::class ? $structure : ($personnels[$id] ?? null));
        $modules = new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true));
        $permissions = $this->createMock(UserEffectivePermissionService::class);
        $permissions->method('isSuperAdmin')->willReturn(true);
        $controleur = new StructureMembresController($em, new StructureMembres($em, new PermissionRegistry([new CorePermissionProvider()]), $modules), $permissions, $modules);
        $voter = new class extends \Symfony\Component\Security\Core\Authorization\Voter\Voter {
            protected function supports(string $a, mixed $s): bool { return true; }
            protected function voteOnAttribute(string $a, mixed $s, \Symfony\Component\Security\Core\Authentication\Token\TokenInterface $t, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $v = null): bool { return true; }
        };
        $controleur->setContainer($this->conteneurSecurite((new Personnel())->setInstancePermissions(['SUPER_ADMIN']), [$voter], true));
        return $controleur;
    }

    public function testDirectionValideLaSaisie(): void
    {
        $structure = (new StructureService())->setEtablissement(new Etablissement())->setLibelle('Informatique');
        $controleur = $this->controleur($structure, [], $em);
        $em->expects(self::never())->method('flush');
        foreach ([[], ['direction' => '1'], ['direction' => ['1']], ['direction' => [0]], ['direction' => ['a' => 1]]] as $data) {
            try {
                $controleur->direction('services', 5, new Request(content: json_encode($data, JSON_THROW_ON_ERROR)));
                self::fail('La direction doit être refusée.');
            } catch (BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
    }

    public function testDirectionDesigneLesPersonnels(): void
    {
        $etablissement = new Etablissement();
        $structure = (new StructureService())->setEtablissement($etablissement)->setLibelle('Informatique');
        $chef = (new Personnel())->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($etablissement));
        (new \ReflectionProperty($chef, 'id'))->setValue($chef, 7);
        $controleur = $this->controleur($structure, [7 => $chef], $em);
        $em->expects(self::once())->method('flush');
        $controleur->direction('services', 5, new Request(content: json_encode(['direction' => [7]], JSON_THROW_ON_ERROR)));
        $affectation = $chef->getEtablissementsPersonnel()->first()->getServices()->first();
        self::assertSame($structure, $affectation->getService());
        self::assertContains(StructureMembres::ROLE_DIRECTION_SERVICE, $affectation->getPermissions());
    }
}

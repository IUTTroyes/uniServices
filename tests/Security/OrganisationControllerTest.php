<?php

namespace App\Tests\Security;

use ApiPlatform\Metadata\Patch;
use App\Controller\OrganisationController;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\ModuleCatalog;
use App\Organisation\SaisieConfiguration;
use App\Organisation\SecretCipher;
use App\State\Processor\EtablissementProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class OrganisationControllerTest extends TestCase
{
    use ConteneurSecuriteTrait;

    /** Super administrateur : CONFIGURER accordé par le vérificateur de test. */
    private function superAdmin(OrganisationController $controleur): OrganisationController
    {
        $voter = new class extends \Symfony\Component\Security\Core\Authorization\Voter\Voter {
            protected function supports(string $a, mixed $s): bool { return true; }
            protected function voteOnAttribute(string $a, mixed $s, \Symfony\Component\Security\Core\Authentication\Token\TokenInterface $t, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $v = null): bool { return true; }
        };
        $controleur->setContainer($this->conteneurSecurite((new Personnel())->setInstancePermissions(['SUPER_ADMIN']), [$voter], true));
        return $controleur;
    }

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
        $controller = $this->superAdmin(new OrganisationController($em));
        $controller->supprimerHabilitation(1, Request::create('/?etablissement=2&service=3', 'DELETE'));
        self::assertFalse($service->getPersonnel()->contains($personnel));
    }

    private function processeur(EntityManagerInterface $em): EtablissementProcessor
    {
        return new EtablissementProcessor($em, sys_get_temp_dir(), new SaisieConfiguration(new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true)), new SecretCipher()));
    }

    public function testConfigurationEtablissementInvalideRetourneUneErreurClient(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        foreach ([['settings' => ['emails' => 'invalide']], ['settings' => ['option_inconnue' => true]], ['bundles' => ['inconnu' => true]], ['bundles' => ['intranet' => 'oui']]] as $saisie) {
            $e = (new Etablissement())->setLibelle('Test');
            if (isset($saisie['settings'])) $e->setSettingsSaisis($saisie['settings']);
            if (isset($saisie['bundles'])) $e->setBundles($saisie['bundles']);
            try {
                $this->processeur($em)->process($e, new Patch());
                self::fail('La configuration doit être refusée.');
            } catch (BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
    }

    public function testEnregistrementEtablissementParLePatch(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');
        $e = (new Etablissement())->setLibelle(' IUT ')->setBundles(['intranet' => false]);
        $e->setSettingsSaisis(['emails' => ['couleur' => '#123456']]);
        $this->processeur($em)->process($e, new Patch());
        self::assertSame('IUT', $e->getLibelle());
        self::assertSame('#123456', $e->getSettingsOverrides()['emails']['couleur']);
        self::assertNull($e->getSettingsSaisis(), 'La saisie brute ne reste pas sur l’entité.');
        $attributs = (new \ReflectionProperty(Etablissement::class, 'settingsSaisis'))->getAttributes(\Doctrine\ORM\Mapping\Column::class);
        self::assertSame([], $attributs, 'La saisie brute n’est jamais stockée.');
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
        $controller = $this->superAdmin(new OrganisationController($em));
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
        $this->superAdmin(new OrganisationController($em))->supprimerHabilitation(1, Request::create('/?etablissement=2', 'DELETE'));
    }
}
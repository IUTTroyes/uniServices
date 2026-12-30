<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Controller\Etudiant\CreateEtudiantController;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureGroupe;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Etudiant;
use App\Enum\TypeGroupeEnum;
use App\Repository\EtudiantRepository;
use App\Repository\EtudiantScolariteRepository;
use App\Repository\EtudiantScolariteSemestreRepository;
use App\Repository\Structure\StructureAnneeRepository;
use App\Repository\Structure\StructureAnneeUniversitaireRepository;
use App\Repository\Structure\StructureSemestreRepository;
use App\Service\Etudiant\CompteEtudiant;
use App\Service\Ldap\AnnuaireLdap;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use StageBundle\Tests\Api\StageApiTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Ldap\Exception\ConnectionException;

/** Import CSV d'étudiants : réservé au super administrateur, sans rien enregistrer si l'annuaire est en panne. */
final class ImportEtudiantsApiTest extends StageApiTestCase
{
    /** @return iterable<string, array{string}> */
    public static function adresses(): iterable
    {
        yield 'interface' => ['/api/new/etudiants'];
        yield 'ancienne adresse' => ['/api/etudiants/new'];
    }

    #[DataProvider('adresses')]
    public function testImport(string $adresse): void
    {
        if ($this->service(AnnuaireLdap::class)->isConfigured()) {
            self::markTestSkipped('Annuaire configuré : ce test ne doit pas l’interroger.');
        }
        $dept = $this->departement();
        $semestre = $this->periode($dept)->getSemestreProgramme();
        $semestre->getAnnee()->setApogeeCodeEtape('ETAPE-TEST');
        foreach ([[TypeGroupeEnum::TYPE_GROUPE_TD, 'TD 1'], [TypeGroupeEnum::TYPE_GROUPE_TD, 'TD 2']] as [$type, $libelle]) {
            $groupe = (new StructureGroupe())->setLibelle($libelle)->setType($type);
            $semestre->addGroupe($groupe);
            $this->em->persist($groupe);
        }
        $admin = $this->personnel($dept, ['ROLE_ADMIN_DEPARTEMENT']);
        $super = $this->personnel($dept, ['SUPER_ADMIN']);
        $this->enregistrer();
        $ligne = "\n21700001;Martin;Zoé;ETAPE-TEST";
        $fichier = ['fileContent' => 'numero_etudiant;nom;prenom;annee_code_etape'.$ligne.$ligne];

        self::assertSame(403, $this->requete('POST', $adresse, $admin, $fichier)->getStatusCode());

        $reponse = $this->json($this->requete('POST', $adresse, $super, $fichier));
        self::assertSame(['créé', 'erreur'], array_column($reponse['processedLines'], 'status'));
        self::assertSame(1, $this->em->getRepository(Etudiant::class)->count(['num_etudiant' => '21700001']));

        $this->em->clear();
        self::assertCount(2, $this->em->find(StructureSemestre::class, $semestre->getId())->getGroupes());
        $etudiant = $this->em->getRepository(Etudiant::class)->findOneBy(['num_etudiant' => '21700001']);
        $inscriptions = $etudiant->getScolarites()->first()->getScolariteSemestre();
        self::assertCount(1, $inscriptions, 'inscrit au semestre');
        self::assertCount(0, $inscriptions->first()->getGroupes(), 'sans groupe attribué d’office');
    }

    public function testUnePanneDeLAnnuaireArreteToutLImport(): void
    {
        $annees = $this->createStub(StructureAnneeRepository::class);
        $annees->method('findOneBy')->willReturn(new StructureAnnee());
        $universitaires = $this->createStub(StructureAnneeUniversitaireRepository::class);
        $universitaires->method('findOneBy')->willReturn(new StructureAnneeUniversitaire());
        $comptes = $this->createStub(CompteEtudiant::class);
        $comptes->method('disponible')->willReturn(true);
        $comptes->method('identifier')->willThrowException(new ConnectionException('injoignable'));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');

        $controleur = new CreateEtudiantController(
            $em, $this->createStub(EtudiantRepository::class), $this->createStub(EtudiantScolariteRepository::class),
            $this->createStub(EtudiantScolariteSemestreRepository::class), $annees, $this->createStub(StructureSemestreRepository::class),
            $universitaires, $comptes, new NullLogger(),
        );
        $fichier = "numero_etudiant;nom;prenom;annee_code_etape\n21700001;Martin;Zoé;ETAPE";
        $reponse = $controleur->create(Request::create('/', 'POST', content: json_encode(['fileContent' => $fichier], \JSON_THROW_ON_ERROR)));

        self::assertSame(503, $reponse->getStatusCode());
        self::assertStringContainsString('Aucun étudiant', json_decode((string) $reponse->getContent(), true)['message']);
    }
}

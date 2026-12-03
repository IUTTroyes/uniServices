<?php

namespace App\DataFixtures;

use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Structure\StructureSemestre;
use App\Repository\EtudiantRepository;
use App\Repository\Structure\StructureAnneeUniversitaireRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Uid\Uuid;

class StructureScolariteFixtures extends Fixture implements OrderedFixtureInterface
{
    private EtudiantRepository $etudiantRepository;

    private StructureAnneeUniversitaireRepository $anneeUniversitaireRepository;

    public function __construct(
        EtudiantRepository                    $etudiantRepository,
        StructureAnneeUniversitaireRepository $anneeUniversitaireRepository
    )
    {
        $this->etudiantRepository = $etudiantRepository;
        $this->anneeUniversitaireRepository = $anneeUniversitaireRepository;
    }

    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 8;
    }

    public function load(ObjectManager $manager): void
    {
        $semestre1 = $this->getReference('semestre-s1-2023', StructureSemestre::class);
        $semestre2 = $this->getReference('semestre-s2-2024', StructureSemestre::class);

        $etu1 = $this->etudiantRepository->findOneBy(['username' => 'etudiant']);

        $anneeUniversitaire1 = $this->anneeUniversitaireRepository->findOneBy(['libelle' => '2023/2024']);
        $anneeUniversitaire2 = $this->anneeUniversitaireRepository->findOneBy(['libelle' => '2024/2025']);

        $scolarite1 = new EtudiantScolarite();
        $scolarite1->setEtudiant($etu1)
            ->setOrdre(1)
            ->setNbAbsences(0)
            ->setPublic(true)
            ->setAnneeUniversitaire($anneeUniversitaire1)
            ->setDepartement($semestre1->getAnnee()?->getPn()?->getDiplome()?->getDepartement())
            ->setUuid(Uuid::v4())
            ;

        $scolariteSemestre1 = new EtudiantScolariteSemestre();
        $scolariteSemestre1->setSemestre($semestre1)
            ->setScolarite($scolarite1);

        $scolarite1->addScolariteSemestre($scolariteSemestre1);
        $manager->persist($scolarite1);
        $manager->persist($scolariteSemestre1);

        $scolarite2 = new EtudiantScolarite();
        $scolarite2->setEtudiant($etu1)
            ->setOrdre(1)
            ->setNbAbsences(0)
            ->setPublic(true)
            ->setAnneeUniversitaire($anneeUniversitaire2)
            ->setDepartement($semestre2->getAnnee()?->getPn()?->getDiplome()?->getDepartement())
            ->setUuid(Uuid::v4());
        $scolarite2->setActif(true);

        $scolariteSemestre2 = new EtudiantScolariteSemestre();
        $scolariteSemestre2->setSemestre($semestre2)
            ->setScolarite($scolarite2);

        $scolarite2->addScolariteSemestre($scolariteSemestre2);
        $manager->persist($scolarite2);
        $manager->persist($scolariteSemestre2);

        $manager->flush();
    }
}

<?php

namespace App\DataFixtures;

use App\Entity\Structure\StructureAnneeUniversitaire;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class StructureAnneeUniversitaireFixtures extends Fixture implements OrderedFixtureInterface
{
    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 4;
    }

    public function load(ObjectManager $manager): void
    {
        $anneeUniversitaire1 = new StructureAnneeUniversitaire();
        $anneeUniversitaire1
            ->setLibelle('2023/2024')
            ->setAnnee(2023)
            ->setActif(false)
            ;
        $manager->persist($anneeUniversitaire1);
        $this->addReference('annee-univ-2023', $anneeUniversitaire1);

        $anneeUniversitaire2 = new StructureAnneeUniversitaire();
        $anneeUniversitaire2->setLibelle('2024/2025')
            ->setAnnee(2024)
            ->setActif(true)
            ;
        $manager->persist($anneeUniversitaire2);
        $this->addReference('annee-univ-2024', $anneeUniversitaire2);

        $manager->flush();
    }
}

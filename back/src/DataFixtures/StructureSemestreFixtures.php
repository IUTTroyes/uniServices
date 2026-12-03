<?php

namespace App\DataFixtures;

use App\Entity\Structure\StructureSemestre;
use App\Entity\Structure\StructureAnnee;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class StructureSemestreFixtures extends Fixture implements OrderedFixtureInterface
{
    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 7;
    }

    public function load(ObjectManager $manager): void
    {
        foreach ([2023, 2024] as $anneeUniversitaire) {
            $annee1 = $this->getReference('formation-mmi-'.$anneeUniversitaire, StructureAnnee::class);
            $annee2 = $this->getReference('formation-dweb-'.$anneeUniversitaire, StructureAnnee::class);

            $semestre1 = new StructureSemestre();
            $semestre1->setLibelle('S1')
                ->setOrdreAnnee(1)
                ->setOrdreLmd(1)
                ->setCodeElement('MMI123')
                ->setAnnee($annee1);
            $manager->persist($semestre1);
            $this->addReference('semestre-s1-'.$anneeUniversitaire, $semestre1);

            $semestre2 = new StructureSemestre();
            $semestre2->setLibelle('S2')
                ->setOrdreAnnee(2)
                ->setOrdreLmd(2)
                ->setCodeElement('MMI123')
                ->setAnnee($annee1);
            $manager->persist($semestre2);
            $this->addReference('semestre-s2-'.$anneeUniversitaire, $semestre2);

            $semestre3 = new StructureSemestre();
            $semestre3->setLibelle('S3 - DWeb-DI FC')
                ->setOrdreAnnee(1)
                ->setOrdreLmd(3)
                ->setCodeElement('MMI124')
                ->setAnnee($annee2);
            $manager->persist($semestre3);

            $semestre4 = new StructureSemestre();
            $semestre4->setLibelle('S4 - DWeb-DI FC')
                ->setOrdreAnnee(2)
                ->setOrdreLmd(4)
                ->setCodeElement('MMI124')
                ->setAnnee($annee2);
            $manager->persist($semestre4);
        }

        $manager->flush();
    }
}

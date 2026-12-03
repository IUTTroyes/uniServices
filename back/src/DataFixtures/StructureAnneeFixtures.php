<?php

namespace App\DataFixtures;

use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructurePn;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class StructureAnneeFixtures extends Fixture implements OrderedFixtureInterface
{
    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 6;
    }

    public function load(ObjectManager $manager): void
    {
        foreach ([2023, 2024] as $anneeUniversitaire) {
            $annee1 = new StructureAnnee();
            $annee1->setLibelle('MMI 1')
                ->setApogeeCodeEtape('MMI123')
                ->setApogeeCodeVersion('111')
                ->setOrdre(1)
                ->setLibelleLong('Première année de BUT MMI')
                ->setActif(true)
                ->setCouleur('red')
                ->setPn($this->getReference('pn-mmi-'.$anneeUniversitaire, StructurePn::class));
            $manager->persist($annee1);
            $this->addReference('formation-mmi-'.$anneeUniversitaire, $annee1);

            $annee2 = new StructureAnnee();
            $annee2->setLibelle('MMI - DWeb-DI - 2 FC')
                ->setApogeeCodeEtape('MMI124')
                ->setApogeeCodeVersion('121')
                ->setOrdre(2)
                ->setLibelleLong('Deuxième année de B.U.T. MMI - parcours Développement web et dispositifs interactifs')
                ->setActif(true)
                ->setCouleur('purple')
                ->setPn($this->getReference('pn-dweb-'.$anneeUniversitaire, StructurePn::class));
            $manager->persist($annee2);
            $this->addReference('formation-dweb-'.$anneeUniversitaire, $annee2);
        }

        $manager->flush();
    }
}

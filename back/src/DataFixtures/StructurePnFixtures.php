<?php

namespace App\DataFixtures;

use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Repository\Structure\StructureDiplomeRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class StructurePnFixtures extends Fixture implements OrderedFixtureInterface
{
    private StructureDiplomeRepository $diplomeRepository;

    public function __construct(
        StructureDiplomeRepository $diplomeRepository
    )
    {
        $this->diplomeRepository = $diplomeRepository;
    }

    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 5;
    }

    public function load(ObjectManager $manager): void
    {
        $diplome1 = $this->diplomeRepository->findOneBy(['sigle' => 'MMI']);
        $diplome2 = $this->diplomeRepository->findOneBy(['sigle' => 'MMI DWeb-Di FC']);

        foreach ([2023, 2024] as $annee) {
            $anneeUniversitaire = $this->getReference('annee-univ-'.$annee, StructureAnneeUniversitaire::class);
            foreach ([['mmi', $diplome1, 'PN BUT MMI', 2022], ['dweb', $diplome2, 'PN BUT MMI DWEB', 2024]] as [$cle, $diplome, $libelle, $publication]) {
                $pn = new StructurePn($diplome);
                $pn->setLibelle($libelle)
                    ->setAnneePublication($publication)
                    ->setAnneeUniversitaire($anneeUniversitaire);
                $manager->persist($pn);
                $this->addReference('pn-'.$cle.'-'.$annee, $pn);
            }
        }

        $manager->flush();
    }
}

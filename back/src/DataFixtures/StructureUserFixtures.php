<?php

namespace App\DataFixtures;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Enum\CategoriePersonnelEnum;
use App\Enum\StatutEnum;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class StructureUserFixtures extends Fixture implements OrderedFixtureInterface
{
    public function __construct(
        private readonly UserPasswordHasherInterface $encoder,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 1;
    }

    public function load(ObjectManager $manager): void
    {
        // ----------- PERSONNEL
        $personnel = new Personnel();
        $password = $this->encoder->hashPassword($personnel, 'test');
        $personnel->setUsername('personnel')
            ->setMailUniv('personnel.user@univ-reims.fr')
            ->setPassword($password)
            ->setStatut(StatutEnum::MCF)
            ->setCategorie(CategoriePersonnelEnum::ENSEIGNANT)
            ->setPrenom('John')
            ->setNom('DOE')
            ->setPhotoName('noimage.png');
        $manager->persist($personnel);

        // ----------- SUPERADMIN
        $superadmin = new Personnel();
        $password = $this->encoder->hashPassword($superadmin, 'test');
        $superadmin->setUsername('superadmin')
            ->setMailUniv('superadmin@univ-reims.fr')
            ->setPassword($password)
            ->setStatut(StatutEnum::MCF)
            ->setCategorie(CategoriePersonnelEnum::ENSEIGNANT)
            ->setPrenom('Super')
            ->setNom('ADMIN')
            ->setPhotoName('noimage.png')
        ;
        $manager->persist($superadmin);

        // ----------- PERSONNEL FINANCE
        $finance = new Personnel();
        $passwordFinance = $this->encoder->hashPassword($finance, 'test');
        $finance->setUsername('finance')
            ->setMailUniv('finance@univ-reims.fr')
            ->setPassword($passwordFinance)
            ->setStatut(StatutEnum::BIATSS)
            ->setCategorie(CategoriePersonnelEnum::BIATSS)
            ->setPrenom('Service')
            ->setNom('FINANCE')
            ->setPhotoName('noimage.png');
        $manager->persist($finance);

        // ----------- ASSISTANTE DEPARTEMENT
        $assistante = new Personnel();
        $passwordAssistante = $this->encoder->hashPassword($assistante, 'test');
        $assistante->setUsername('assistante')
            ->setMailUniv('assistante.mmi@univ-reims.fr')
            ->setPassword($passwordAssistante)
            ->setStatut(StatutEnum::BIATSS)
            ->setCategorie(CategoriePersonnelEnum::BIATSS)
            ->setPrenom('Sophie')
            ->setNom('ASSISTANTE')
            ->setPhotoName('noimage.png');
        $manager->persist($assistante);

        // ----------- ETUDIANT
        $etudiant = new Etudiant();
        $password = $this->encoder->hashPassword($etudiant, 'test');
        $etudiant->setUsername('etudiant')
            ->setMailUniv('etudiant.user@etudiant.univ-reims.fr')
            ->setPassword($password)
            ->setPrenom('Jane')
            ->setNom('Doe')
            ->setBoursier(0)
            ->setPhotoName('noimage.png')
        ;
        $manager->persist($etudiant);

        $manager->flush();
    }
}

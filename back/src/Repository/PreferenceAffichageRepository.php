<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PreferenceAffichage;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PreferenceAffichage> */
final class PreferenceAffichageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PreferenceAffichage::class);
    }

    public function deLaPersonne(Personnel|Etudiant $personne): ?PreferenceAffichage
    {
        return $this->findOneBy([$personne instanceof Personnel ? 'personnel' : 'etudiant' => $personne]);
    }
}

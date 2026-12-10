<?php

namespace App\Repository\Dashboard;

use App\Domain\Dashboard\DashboardEspace;
use App\Entity\Dashboard\DashboardLayout;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DashboardLayout>
 */
class DashboardLayoutRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DashboardLayout::class);
    }

    public function findOneForEspace(Personnel|Etudiant $user, DashboardEspace $espace, string $dashboardCode): ?DashboardLayout
    {
        return $this->findOneBy([
            $user instanceof Personnel ? 'personnel' : 'etudiant' => $user,
            'espace' => $espace->cle,
            'dashboardCode' => $dashboardCode,
        ]);
    }
}

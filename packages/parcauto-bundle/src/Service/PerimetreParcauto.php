<?php

namespace ParcautoBundle\Service;

use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use ParcautoBundle\Entity\Vehicule;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class PerimetreParcauto implements \App\Extension\PerimetreGlobalInterface
{
    public function __construct(private ContexteEtablissement $contexte, private Security $security, private UserEffectivePermissionService $permissions, private EntityManagerInterface $em, private RequestStack $requests) {}

    public function module(): string
    {
        return 'parcauto';
    }

    public function global(): bool
    {
        $user = $this->security->getUser();
        return $user instanceof Personnel && ($this->permissions->isSuperAdmin($user)
            || $this->permissions->hasAnyInstancePermission($user, ['ROLE_PARCAUTO_MANAGER']));
    }

    public function vueGlobale(): bool
    {
        if ($this->requests->getCurrentRequest()?->query->get('perimetre') !== 'instance') return false;
        if (!$this->global()) throw new AccessDeniedException('La vue globale requiert une habilitation d’instance.');
        return true;
    }

    public function demandeur(): \App\Entity\Etablissement
    {
        return $this->contexte->courant() ?? throw new AccessDeniedException('Sélectionnez un établissement demandeur.');
    }

    public function vehicules(): array
    {
        $qb = $this->em->getRepository(Vehicule::class)->createQueryBuilder('v')->orderBy('v.site', 'ASC')->addOrderBy('v.libelle', 'ASC');
        if (!$this->vueGlobale()) {
            $qb->andWhere('v.etablissement = :etablissement OR :etablissement MEMBER OF v.etablissementsAutorises')->setParameter('etablissement', $this->demandeur());
        }
        return $qb->getQuery()->getResult();
    }

    public function equipements(array $criteres): array
    {
        $items = $this->em->getRepository(\ParcautoBundle\Entity\Equipement::class)->findBy($criteres, ['libelle' => 'ASC']);
        if ($this->vueGlobale()) return $items;
        $e = $this->demandeur();
        return array_values(array_filter($items, static fn ($item) => $item->vehicule === null || $item->vehicule->autorise($e)));
    }

    public function planning(QueryBuilder $qb): void
    {
        if (!$this->vueGlobale()) $qb->andWhere('(r.etablissementDemandeur = :planningE OR v.etablissement = :planningE OR :planningE MEMBER OF v.etablissementsAutorises)')->setParameter('planningE', $this->demandeur());
    }

    public function exiger(Vehicule $vehicule, bool $gestion = false): void
    {
        if ($this->global()) return;
        $e = $this->demandeur();
        if (!$vehicule->autorise($e) || ($gestion && $vehicule->etablissement !== $e)) throw new AccessDeniedException('Véhicule hors du périmètre autorisé.');
    }

    public function journal(QueryBuilder $qb, string $alias = 'j'): void
    {
        if (!$this->vueGlobale()) {
            $qb->join($alias.'.vehicule', 'coutVehicule')->andWhere('coutVehicule.etablissement = :coutEtablissement')->setParameter('coutEtablissement', $this->demandeur());
        }
    }

    public function imputeCouts(Vehicule $vehicule): bool
    {
        return $this->vueGlobale() || $vehicule->etablissement === $this->demandeur();
    }

    public function reservations(QueryBuilder $qb, string $alias = 'r'): void
    {
        if (!$this->vueGlobale()) $qb->andWhere($alias.'.etablissementDemandeur = :parcautoEtablissement')->setParameter('parcautoEtablissement', $this->demandeur());
    }
}

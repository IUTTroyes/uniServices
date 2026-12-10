<?php

declare(strict_types=1);

namespace HelpdeskBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use HelpdeskBundle\Entity\HelpdeskTicket;
use Symfony\Bundle\SecurityBundle\Security;

/** Visibilité des tickets selon l'établissement, le service et le rôle d'agent. */
final class TicketAccessExtension implements QueryCollectionExtensionInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly UserEffectivePermissionService $permissions,
    ) {}

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if ($resourceClass !== HelpdeskTicket::class) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof Personnel) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        if ($this->permissions->isSuperAdmin($user)
            || $this->permissions->hasAnyInstancePermission($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'])) {
            return;
        }

        // Tickets des services des établissements de la personne ; parmi eux, ceux qu'elle a ouverts ou reçus, et
        // tous ceux des établissements ou services où elle est agent.
        $root = $queryBuilder->getRootAliases()[0];
        $category = $this->join($queryBuilder, $queryNameGenerator, $root, 'helpdeskCategorie');
        $service = $this->join($queryBuilder, $queryNameGenerator, $category, 'service');
        $memberIds = array_values(array_filter(array_map(fn ($a) => $a->getEtablissement()?->getId(), $user->getEtablissementsPersonnel()->toArray())));
        $members = $queryNameGenerator->generateParameterName('ticketMembers');
        $queryBuilder->andWhere(sprintf('IDENTITY(%s.etablissement) IN (:%s)', $service, $members))->setParameter($members, $memberIds ?: [0]);
        $agentIds = $this->permissions->etablissementIdsAvecRoles($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'], true);
        $serviceIds = [];
        foreach ($user->getEtablissementsPersonnel() as $membership) {
            foreach ($membership->getServices() as $assignment) {
                $assignedService = $assignment->getService();
                if ($assignedService?->getId() !== null && $this->permissions->hasAnyPermissionInService($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'], $assignedService)) {
                    $serviceIds[] = $assignedService->getId();
                }
            }
        }
        $servicesParameter = $queryNameGenerator->generateParameterName('ticketServices');
        $agents = $queryNameGenerator->generateParameterName('ticketAgents');
        $owner = $queryNameGenerator->generateParameterName('ticketOwner');
        $queryBuilder->andWhere(sprintf('(%s.auteur = :%s OR %s.assigne = :%s OR IDENTITY(%s.etablissement) IN (:%s) OR %s.id IN (:%s))', $root, $owner, $root, $owner, $service, $agents, $service, $servicesParameter))
            ->setParameter($owner, $user)->setParameter($agents, $agentIds ?: [0])->setParameter($servicesParameter, $serviceIds ?: [0]);
    }

    private function join(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $names, string $owner, string $field): string
    {
        $alias = $names->generateJoinAlias($field);
        $queryBuilder->innerJoin($owner.'.'.$field, $alias);

        return $alias;
    }
}

<?php

declare(strict_types=1);

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Personnel;
use App\Entity\Users\PersonnelJetonMcp;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/** La liste des jetons MCP ne contient que ceux de la personne connectée. */
final readonly class PersonnelJetonMcpExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if ($resourceClass !== PersonnelJetonMcp::class) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof Personnel) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        $parametre = $queryNameGenerator->generateParameterName('proprietaire');
        $queryBuilder->andWhere(sprintf('%s.personnel = :%s', $queryBuilder->getRootAliases()[0], $parametre))
            ->setParameter($parametre, $user->getId());
    }
}

<?php

declare(strict_types=1);

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/** Restreint une collection aux départements où la personne détient l'un des rôles attendus. */
abstract class AbstractVisibiliteDepartementExtension implements QueryCollectionExtensionInterface
{
    public function __construct(
        protected readonly Security $security,
        protected readonly UserEffectivePermissionService $permissions,
    ) {}

    protected function estSuperAdmin(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof Personnel && $this->permissions->isSuperAdmin($user);
    }

    /**
     * Les filtres client et la pagination ne doivent pas élargir le périmètre.
     * Visible : départements où la personne a l'un des rôles, établissements où elle l'a à ce niveau, ou tout
     * si elle l'a au niveau de l'instance. Des conditions propres au package peuvent élargir ce périmètre.
     *
     * @param list<string>                                         $roles
     * @param string                                               $proprietaire alias portant la relation « departement »
     * @param list<array{0: string, 1: array<string, mixed>}>      $complements  [condition DQL, paramètres]
     */
    protected function limiterAuxDepartements(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $names,
        string $proprietaire,
        array $roles,
        array $complements = [],
    ): void {
        $user = $this->security->getUser();
        if (!$user instanceof Personnel) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        if ($this->permissions->hasAnyInstancePermission($user, $roles)) {
            return;
        }

        $departements = [];
        foreach ($user->getDepartementsPersonnel() as $affectation) {
            $departement = $affectation->getDepartement();
            if ($departement?->getId() !== null && $this->permissions->hasAnyPermissionInDepartment($user, $roles, $departement)) {
                $departements[] = $departement->getId();
            }
        }
        $etablissements = $this->permissions->etablissementIdsAvecRoles($user, $roles);
        if ($departements === [] && $etablissements === [] && $complements === []) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $departement = $this->join($queryBuilder, $names, $proprietaire, 'departement');
        $parametre = $names->generateParameterName('visible_departments');
        $parametreEtablissements = $names->generateParameterName('visible_etablissements');
        $conditions = [sprintf('%s.id IN (:%s) OR IDENTITY(%s.etablissement) IN (:%s)', $departement, $parametre, $departement, $parametreEtablissements)];
        foreach ($complements as [$condition, $parametres]) {
            $conditions[] = $condition;
            foreach ($parametres as $nom => $valeur) {
                $queryBuilder->setParameter($nom, $valeur);
            }
        }
        $queryBuilder->andWhere('('.implode(' OR ', $conditions).')')
            ->setParameter($parametre, array_values(array_unique($departements)) ?: [0])
            ->setParameter($parametreEtablissements, $etablissements ?: [0]);
    }

    protected function join(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $names, string $owner, string $field): string
    {
        $alias = $names->generateJoinAlias($field);
        $queryBuilder->innerJoin($owner.'.'.$field, $alias);

        return $alias;
    }
}

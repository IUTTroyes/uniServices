<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

class PermissionRegistry
{
    /**
     * @var PermissionDefinition[]
     */
    private array $permissions = [];

    /**
     * @param iterable<PermissionProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator('app.permission_provider')] iterable $providers
    ) {
        foreach ($providers as $provider) {
            foreach ($provider->getPermissions() as $definition) {
                $this->permissions[$definition->getRole()] = $definition;
            }
        }
    }

    /**
     * @return PermissionDefinition[]
     */
    public function getPermissions(): array
    {
        return $this->permissions;
    }

    public function getPermissionByRole(string $role): ?PermissionDefinition
    {
        return $this->permissions[$role] ?? null;
    }

    /**
     * Rôles prêts à être enregistrés sur une habilitation du niveau donné (PermissionDefinition::NIVEAUX).
     * Un rôle inconnu, ou attribué à un niveau qu'il ne déclare pas, est refusé (400). Les rôles calculés et les accès de
     * base d'un module (`defaultAccess`, accordés avec le module) sont retirés.
     *
     * @param list<string> $roles
     * @return list<string>
     */
    public function rolesAttribuables(array $roles, string $niveau): array
    {
        $retenus = [];
        foreach ($roles as $role) {
            $definition = is_string($role) ? $this->getPermissionByRole($role) : null;
            if ($definition === null) throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Permission inconnue.');
            if ($definition->isCalcule() || $definition->isDefaultAccess()) continue;
            if (!$definition->sAttribueA($niveau)) {
                throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException(sprintf('« %s » ne s’attribue pas à ce niveau (%s).', $definition->getLabel(), implode(', ', $definition->getNiveaux())));
            }
            $retenus[] = $role;
        }
        return array_values(array_unique($retenus));
    }

    /** @return list<string> Rôles calculés, à ignorer dans les listes attribuées. */
    public function getRolesCalcules(): array
    {
        return array_values(array_map(
            static fn (PermissionDefinition $definition): string => $definition->getRole(),
            array_filter($this->permissions, static fn (PermissionDefinition $definition): bool => $definition->isCalcule()),
        ));
    }
}

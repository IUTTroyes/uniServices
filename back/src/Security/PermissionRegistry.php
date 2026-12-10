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

    /** @return list<string> Rôles calculés, à ignorer dans les listes attribuées. */
    public function getRolesCalcules(): array
    {
        return array_values(array_map(
            static fn (PermissionDefinition $definition): string => $definition->getRole(),
            array_filter($this->permissions, static fn (PermissionDefinition $definition): bool => $definition->isCalcule()),
        ));
    }
}

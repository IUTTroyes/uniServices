<?php

namespace App\Security;

use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureDiplome;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class PermissionResolver
{
    /** @param list<string> $paquetsImplicites paquets actifs sur toute affectation, selon la distribution */
    public function __construct(
        private readonly PermissionRegistry $registry,
        #[Autowire('%app.paquets_implicites%')]
        private readonly array $paquetsImplicites = [],
        private readonly ?\App\Service\Etablissement\EtablissementSettingsService $settings = null,
    ) {}

    /**
     * Resolves all effective permissions given a set of directly assigned permissions (roles)
     * and a list of active package names.
     *
     * @param string[] $assignedRoles E.g., ['ROLE_STAGE_MANAGER']
     * @param string[] $activePackages E.g., ['intranet', 'stages']
     * @param ?string $niveau niveau de l'attribution (PermissionDefinition::NIVEAUX) : un rôle attribué à un niveau
     *                        qu'il ne déclare pas est ignoré ; null : pas de contrôle (rôles hérités, simulation)
     * @return string[] Resolved Symfony roles, e.g. ['ROLE_STAGE_MANAGER', 'ROLE_STAGE_VIEW', ...]
     */
    public function resolve(array $assignedRoles, array $activePackages, ?string $niveau = null): array
    {
        $activePackages = array_values(array_unique(array_merge(array_map(
            static fn (string $package): string => $package === 'stage' ? 'stages' : $package,
            array_merge($activePackages, $this->paquetsImplicites)
        ), ['auth']))); // Le socle (auth) est toujours actif, comme dans UserPackageResolver.
        // A scoped role must never be granted by a flat role list or inheritance.
        $assignedRoles = array_values(array_diff($assignedRoles, ['ROLE_RESP_PARCOURS']));
        // Un rôle calculé encore présent dans une affectation historique est ignoré.
        $assignedRoles = array_values(array_diff($assignedRoles, $this->registry->getRolesCalcules()));
        $allPermissions = $this->registry->getPermissions();
        $resolved = [];

        // 1. Add default access permissions for active packages
        foreach ($allPermissions as $role => $definition) {
            if (in_array($definition->getPackage(), $activePackages, true) && $definition->isDefaultAccess()) {
                $resolved[$role] = true;
            }
        }

        // 2. Add direct permissions (only if their package is active)
        foreach ($assignedRoles as $role) {
            $definition = $this->registry->getPermissionByRole($role);
            if ($definition && in_array($definition->getPackage(), $activePackages, true)
                && ($niveau === null || $definition->sAttribueA($niveau))) {
                $resolved[$role] = true;
            }
        }

        // 3. Resolve inheritance recursively
        $toProcess = array_keys($resolved);
        while (!empty($toProcess)) {
            $currentRole = array_pop($toProcess);
            $definition = $this->registry->getPermissionByRole($currentRole);
            if ($definition) {
                foreach ($definition->getInheritedRoles() as $inheritedRole) {
                    if ($inheritedRole !== 'ROLE_RESP_PARCOURS' && !isset($resolved[$inheritedRole])) {
                        $inheritedDef = $this->registry->getPermissionByRole($inheritedRole);
                        if ($inheritedDef && !$inheritedDef->isCalcule() && in_array($inheritedDef->getPackage(), $activePackages, true)) {
                            $resolved[$inheritedRole] = true;
                            $toProcess[] = $inheritedRole;
                        }
                    }
                }
            }
        }

        unset($resolved['ROLE_RESP_PARCOURS']);
        return array_keys($resolved);
    }
    /** @param string $niveau niveau de l'attribution lue : établissement par défaut, département ou service pour leurs affectations. */
    public function resolveForEtablissement(array $roles, array $packages, ?\App\Entity\Etablissement $etablissement, string $niveau = PermissionDefinition::ETABLISSEMENT): array
    {
        if ($etablissement !== null && $this->settings !== null) {
            if (!$etablissement->isActif()) return [];
            $packages = array_values(array_filter($packages, fn ($package) => $this->settings->bundleActif($etablissement, $package)));
        }
        return $this->resolve($roles, $packages, $niveau);
    }

    public function resolveForDepartment(StructureDepartementPersonnel $assignment, ?StructureDiplome $diplome = null): array
    {
        $permissions = $this->resolveForEtablissement($assignment->getPermissions(), $assignment->getPackages(), $assignment->getDepartement()?->getEtablissement(), PermissionDefinition::DEPARTEMENT);
        if ($diplome !== null
            && $assignment->isResponsableParcoursForDiplome($diplome)
            && in_array('intranet', array_merge($assignment->getPackages(), $this->paquetsImplicites), true)
            && in_array('ROLE_RESP_PARCOURS', $assignment->getPermissions(), true)
            && $diplome->getDepartement()?->getId() === $assignment->getDepartement()?->getId()
        ) {
            $permissions[] = 'ROLE_RESP_PARCOURS';
        }
        return $permissions;
    }

}

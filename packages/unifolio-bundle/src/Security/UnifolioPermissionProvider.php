<?php

namespace UnifolioBundle\Security;

use App\Security\PermissionDefinition;
use App\Security\PermissionProviderInterface;

class UnifolioPermissionProvider implements PermissionProviderInterface
{
    public function getPermissions(): array
    {
        return [
            new PermissionDefinition('unifolio.referent', UnifolioRoles::REFERENT, 'Référent Portfolio', 'unifolio', [], niveaux: [PermissionDefinition::DEPARTEMENT, PermissionDefinition::ETABLISSEMENT], groupe: 'portfolio'),
            new PermissionDefinition('unifolio.corrector', UnifolioRoles::CORRECTEUR, 'Correcteur de portfolios', 'unifolio', [], niveaux: [PermissionDefinition::DEPARTEMENT, PermissionDefinition::ETABLISSEMENT], groupe: 'portfolio'),
            new PermissionDefinition('unifolio.publisher', UnifolioRoles::PUBLICATION, 'Responsable publication', 'unifolio', [], niveaux: [PermissionDefinition::DEPARTEMENT, PermissionDefinition::ETABLISSEMENT], groupe: 'portfolio'),
        ];
    }
}

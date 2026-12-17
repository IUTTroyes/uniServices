<?php

namespace IntranetBundle\Services\Dashboard\Provider;

use App\Domain\Dashboard\WidgetDefinition;
use App\Security\CorePermissionProvider;
use App\Domain\Dashboard\WidgetProviderInterface;

class IntranetWidgetProvider implements WidgetProviderInterface
{
    public function getBundleCode(): string
    {
        return 'intranet';
    }

    public function getBundleLabel(): string
    {
        return 'Intranet';
    }

    public function getWidgets(): array
    {
        return [
            new WidgetDefinition('intranet.emploi_du_temps', 'intranet', 'Aujourd\'hui', 'pi pi-calendar', 'EmploiDuTempsWidget', 'large', defaultConfig: ['position' => 1, 'colSpan' => 3, 'rowSpan' => 1]),
            new WidgetDefinition('intranet.listings_etudiants', 'intranet', 'Listings & Émargements étudiants', 'pi pi-file-export', 'ListingsEtudiantsWidget', 'large', allowedProfiles: [WidgetDefinition::PROFILE_PERSONNEL], requiredPermissions: ['ROLE_TEACHER', 'ROLE_SCOLARITE', ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_DIRECTEUR_ETUDES']),
            new WidgetDefinition('intranet.actions_urgentes', 'intranet', 'Actions urgentes', 'pi pi-sparkles', 'ActionsUrgentesWidget', 'medium', defaultConfig: ['position' => 2, 'colSpan' => 1, 'rowSpan' => 1], allowedProfiles: [WidgetDefinition::PROFILE_PERSONNEL], requiredPermissions: ['ROLE_RESP_PARCOURS', ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_DIRECTEUR_ETUDES', 'ROLE_STAGE_MANAGER', 'ROLE_ABSENCE', 'ROLE_NOTES_MANAGER']),
            new WidgetDefinition('intranet.notes', 'intranet', 'Notes', 'pi pi-pencil', 'NotesWidget', 'small', defaultConfig: ['position' => 2, 'colSpan' => 1, 'rowSpan' => 1], allowedProfiles: [WidgetDefinition::PROFILE_ETUDIANT]),
        ];
    }
}

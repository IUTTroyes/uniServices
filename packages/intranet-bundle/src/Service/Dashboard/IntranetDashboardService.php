<?php

namespace IntranetBundle\Service\Dashboard;

use App\Entity\Users\{Etudiant, Personnel};
use App\Security\CorePermissionProvider;
use App\Security\UserEffectivePermissionService;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, NotFoundHttpException};

/** Data for independently mounted dashboard sections. UI visibility never grants data access. */
final class IntranetDashboardService
{
    public function __construct(
        private readonly UserEffectivePermissionService $permissions,
        private readonly IntranetScheduleService $schedule,
        private readonly \App\AnneeUniversitaire\AnneeUniversitaireContext $anneeContext,
        private readonly ?\App\Security\UserPackageResolver $packages = null,
        private readonly ?\App\Organisation\ContexteEtablissement $contexte = null,
        private readonly ?\App\Repository\Structure\StructureDepartementRepository $departements = null,
    ) {}

    public function getSection(Personnel|Etudiant $user, string $section): array
    {
        $assignment = $user instanceof Personnel ? $this->permissions->getActiveDepartementPersonnel($user) : null;
        if (!$user instanceof Personnel || !($this->packages?->hasPackage($user, 'intranet') ?? in_array('intranet', $assignment?->getPackages() ?? [], true))) {
            throw new AccessDeniedHttpException('Accès Intranet non autorisé.');
        }
        $roles = match ($section) {
            'activite' => ['ROLE_TEACHER'],
            'formations' => [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_DIRECTEUR_ETUDES', 'ROLE_SCOLARITE'],
            'iut' => UserEffectivePermissionService::IUT_DIRECTION_ROLES,
            'parcours' => ['ROLE_RESP_PARCOURS'],
            default => throw new NotFoundHttpException('Section inconnue.'),
        };
        $scope = $this->permissions->getScopedPermissions($user)['ROLE_RESP_PARCOURS']['diplomeIds'] ?? [];
        $allowed = $section === 'parcours' ? $scope !== [] : array_intersect($roles, $this->permissions->getEffectivePermissions($user)) !== [];
        if (!$allowed && !$this->permissions->isSuperAdmin($user)) throw new AccessDeniedHttpException('Section non autorisée.');

        if ($section === 'activite') return $this->schedule->getToday($user);
        if ($section === 'formations') return ['diplomes' => $this->departmentDiplomes($user)];
        if ($section === 'parcours') return ['diplomes' => $this->departmentDiplomes($user, $scope)];
        $departements = [];
        $etablissement = $this->contexte?->courant();
        $candidats = $etablissement !== null && $this->departements !== null
            ? $this->departements->findBy(['etablissement' => $etablissement, 'actif' => true])
            : array_map(static fn ($a) => $a->getDepartement(), $user->getDepartementsPersonnel()->toArray());
        foreach ($candidats as $department) {
            if ($department === null || !$department->isActif()
                || (!$this->permissions->isSuperAdmin($user)
                    && !$this->permissions->hasAnyPermissionInDepartment($user, UserEffectivePermissionService::IUT_DIRECTION_ROLES, $department))) continue;
            $departements[$department->getId()] = [
                'id' => $department->getId(), 'libelle' => $department->getLibelle(),
                'formations' => count(array_filter($department->getStructureDiplomes()->toArray(), fn ($d) => $this->dansAnnee($d))),
            ];
        }
        return ['departements' => array_values($departements)];
    }

    private function departmentDiplomes(Personnel $user, ?array $ids = null): array
    {
        $department = $this->permissions->getActiveDepartment($user);
        $diplomes = [];
        foreach ($department?->getStructureDiplomes() ?? [] as $diplome) {
            if (!$this->dansAnnee($diplome) || ($ids !== null && !in_array($diplome->getId(), $ids, true))) continue;
            $diplomes[] = ['id' => $diplome->getId(), 'libelle' => $diplome->getLibelle(), 'sigle' => $diplome->getSigle()];
        }
        return $diplomes;
    }
    private function dansAnnee(\App\Entity\Structure\StructureDiplome $diplome): bool
    {
        foreach ($diplome->getPns() as $pn) if ($pn->getAnneeUniversitaire()?->getId() === $this->anneeContext->requireId()) return true;
        return false;
    }

}

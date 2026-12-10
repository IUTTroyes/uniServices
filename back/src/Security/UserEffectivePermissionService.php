<?php

namespace App\Security;

use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Enum\CategoriePersonnelEnum;
use App\Repository\PersonnelRepository;
use Symfony\Contracts\Service\ResetInterface;

class UserEffectivePermissionService implements ResetInterface
{
    public const IUT_DIRECTION_ROLES = ['ROLE_DIRECTEUR_IUT', 'ROLE_DIRECTEUR_ADJOINT_IUT', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS'];

    /** @var \WeakMap<Personnel, bool> Mémoïsation par personnel pour la requête courante. */
    private \WeakMap $activiteEnseignement;

    public function __construct(
        private readonly PermissionResolver $resolver,
        private readonly ?\Symfony\Component\HttpFoundation\RequestStack $requests = null,
        private readonly ?\App\Repository\Structure\StructureDepartementRepository $departements = null,
        private readonly ?PersonnelRepository $personnels = null,
    ) {
        $this->activiteEnseignement = new \WeakMap();
    }

    public function reset(): void
    {
        $this->activiteEnseignement = new \WeakMap();
    }

    /**
     * @return string[]
     */
    public function getEffectivePermissions(Personnel|Etudiant $user, mixed $subject = null): array
    {
        if ($user instanceof Etudiant) {
            return [];
        }

        $assignment = $this->getActiveDepartementPersonnel($user);
        $permissions = $this->resolver->resolve($user->getInstancePermissions(), $user->getInstancePackages());
        if ($assignment !== null) {
            $permissions = array_merge($permissions, $this->resolver->resolveForDepartment($assignment, DiplomeScope::fromSubject($subject)));
        }
        $etablissementId = $this->requests?->getCurrentRequest()?->headers->get('X-Etablissement');
        $etablissementId ??= $this->getDefaultEtablissement($user)?->getId();
        foreach ($user->getEtablissementsPersonnel() as $affectation) {
            if ($etablissementId !== null && $affectation->getEtablissement()?->getId() === (int) $etablissementId) {
                $permissions = array_merge($permissions, array_diff($this->resolver->resolveForEtablissement($affectation->getPermissions(), $affectation->getPackages(), $affectation->getEtablissement()), ['SUPER_ADMIN', 'ROLE_SUPER_ADMIN']));
            }
        }
        if ($subject === null && !in_array('SUPER_ADMIN', $permissions, true) && $this->isSuperAdmin($user)) {
            $permissions[] = 'SUPER_ADMIN';
        }

        return array_values(array_unique([...$permissions, ...$this->getRolesCalcules($user)]));
    }

    /**
     * Rôles déduits de la personne, indépendants des affectations et des modules :
     * ROLE_BIATSS pour la catégorie BIATSS ; ROLE_TEACHER pour la catégorie Enseignant
     * ou une activité d'enseignement sur l'année universitaire active.
     *
     * @return list<string>
     */
    public function getRolesCalcules(Personnel $user): array
    {
        $roles = [];
        if ($user->getCategorie() === CategoriePersonnelEnum::BIATSS) {
            $roles[] = 'ROLE_BIATSS';
        }
        if ($user->getCategorie() === CategoriePersonnelEnum::ENSEIGNANT || $this->aActiviteEnseignement($user)) {
            $roles[] = 'ROLE_TEACHER';
        }

        return $roles;
    }

    /** Au moins un prévisionnel sur l'année universitaire active ; une requête au plus par personnel. */
    public function aActiviteEnseignement(Personnel $user): bool
    {
        return $this->activiteEnseignement[$user] ??= $this->personnels?->aActiviteEnseignement($user) ?? false;
    }

    public function hasPermission(Personnel|Etudiant $user, string $permission, mixed $subject = null): bool
    {
        return $permission === 'SUPER_ADMIN'
            ? $this->isSuperAdmin($user)
            : in_array($permission, $this->getEffectivePermissions($user, $subject), true);
    }

    /**
     * @param string[] $permissions
     */
    public function hasAnyPermission(Personnel $user, array $permissions, mixed $subject = null): bool
    {
        $effectivePermissions = $this->getEffectivePermissions($user, $subject);

        foreach ($permissions as $permission) {
            if (in_array($permission, $effectivePermissions, true)) {
                return true;
            }
        }

        return false;
    }

    /** Responsibilities are metadata for navigation, never unscoped authorization. */
    public function getScopedPermissions(Personnel|Etudiant $user): array
    {
        if (!$user instanceof Personnel) return [];
        $scoped = [];
        $assignment = $this->getActiveDepartementPersonnel($user);
        if ($assignment !== null && $assignment->hasValidResponsableParcoursDiplomes()
            && in_array('ROLE_RESP_PARCOURS', $assignment->getPermissions(), true)
            && in_array('intranet', $assignment->getPackages(), true)) {
            $scoped['ROLE_RESP_PARCOURS'] = ['diplomeIds' => array_values(array_map(
                static fn ($diplome) => $diplome->getId(),
                $assignment->getResponsableParcoursDiplomes()->toArray()
            ))];
        }
        $services = $this->servicesDiriges($user);
        if ($services !== []) $scoped['ROLE_RESP_SERVICE'] = ['serviceIds' => $services];
        return $scoped;
    }

    /**
     * Services actifs dont le personnel est responsable (affectation directe portant ROLE_RESP_SERVICE).
     * Métadonnée de navigation : l'autorisation reste vérifiée par StructureMembresVoter.
     *
     * @return list<int>
     */
    public function servicesDiriges(Personnel $user): array
    {
        $ids = [];
        foreach ($user->getEtablissementsPersonnel() as $rattachement) {
            if (!$rattachement->getEtablissement()?->isActif()) continue;
            foreach ($rattachement->getServices() as $affectation) {
                $service = $affectation->getService();
                if ($service?->getId() !== null && $service->isActif() && $affectation->coherent()
                    && in_array('ROLE_RESP_SERVICE', $affectation->getPermissions(), true)) {
                    $ids[] = $service->getId();
                }
            }
        }
        return array_values(array_unique($ids));
    }

    public function isTeacher(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $this->hasPermission($user, 'ROLE_TEACHER');
    }

    public function isBiatss(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $this->hasPermission($user, 'ROLE_BIATSS');
    }

    public function isDirectionIut(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $this->hasAnyPermission($user, self::IUT_DIRECTION_ROLES);
    }

    public function isSuperAdmin(Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel) {
            return false;
        }

        if (array_intersect(['SUPER_ADMIN', 'ROLE_SUPER_ADMIN'], $user->getInstancePermissions()) !== []) {
            return true;
        }

        // Une affectation qui donne ce droit l’ouvre dans toute l’application.
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            if (in_array('SUPER_ADMIN', $this->resolver->resolveForDepartment($assignment), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pour une écriture locale, l’affectation doit appartenir au département de la ressource.
     *
     * @param string[] $roles
     */
    public function hasAnyPermissionInDepartment(
        Personnel $user,
        array $roles,
        ?StructureDepartement $department,
        mixed $subject = null,
    ): bool {
        if ($department === null) {
            return false;
        }
        if ($department->getEtablissement() === null && $this->hasAnyInstancePermission($user, $roles)) {
            return true;
        }

        if ($department->getEtablissement() !== null && $this->hasAnyPermissionInEtablissement(
            $user, $roles, $department->getEtablissement(),
        )) {
            return true;
        }

        $diploma = DiplomeScope::fromSubject($subject);
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            $assignedDepartment = $assignment->getDepartement();
            if ($assignedDepartment !== $department
                && ($department->getId() === null || $assignedDepartment?->getId() !== $department->getId())) {
                continue;
            }

            if (array_intersect($roles, $this->resolver->resolveForDepartment($assignment, $diploma)) !== []) {
                return true;
            }
        }

        return false;
    }

    /** @param string[] $roles */
    public function hasAnyPermissionForResource(
        Personnel $user,
        array $roles,
        mixed $subject,
    ): bool {
        $department = DepartmentScope::fromSubject($subject);

        // Une nouvelle entité locale sans rattachement utilise l’affectation active.
        // Une entité persistée sans périmètre reste réservée au super administrateur.
        if ($department === null && is_object($subject) && is_callable([$subject, 'getId']) && $subject->getId() === null) {
            $department = $this->getActiveDepartment($user);
        }

        return $this->hasAnyPermissionInDepartment($user, $roles, $department, $subject);
    }

    /** @param string[] $roles */
    public function hasAnyPermissionForTeaching(Personnel $user, ScolEnseignement $teaching, array $roles): bool
    {
        // getDiplome() sur l’enseignement ne représente que sa première UE.
        $links = $teaching->getEnseignementUes();
        if ($links->isEmpty()) {
            return $teaching->getId() === null && $this->hasAnyPermissionInDepartment(
                $user, $roles, $this->getActiveDepartment($user),
            );
        }

        foreach ($links as $link) {
            if (!$this->hasAnyPermissionInDepartment(
                $user, $roles, DepartmentScope::fromSubject($link), $link,
            )) {
                return false;
            }
        }

        return true;
    }

    public function hasAnyInstancePermission(Personnel $user, array $roles): bool
    {
        return array_intersect($roles, $this->resolver->resolve(
            $user->getInstancePermissions(), $user->getInstancePackages(),
        )) !== [];
    }

    public function hasAnyPermissionInEtablissement(
        Personnel $user,
        array $roles,
        \App\Entity\Etablissement $etablissement,
    ): bool {
        if (array_intersect($roles, $this->resolver->resolveForEtablissement($user->getInstancePermissions(), $user->getInstancePackages(), $etablissement)) !== []) {
            return true;
        }
        foreach ($user->getEtablissementsPersonnel() as $assignment) {
            $assigned = $assignment->getEtablissement();
            if ($assigned !== $etablissement
                && ($etablissement->getId() === null || $assigned?->getId() !== $etablissement->getId())) {
                continue;
            }
            // Le super administrateur n'est jamais attribué par un rattachement d'établissement.
            $permissions = array_diff($this->resolver->resolveForEtablissement(
                $assignment->getPermissions(), $assignment->getPackages(), $etablissement,
            ), ['SUPER_ADMIN', 'ROLE_SUPER_ADMIN']);
            if (array_intersect($roles, $permissions) !== []) {
                return true;
            }
        }
        return false;
    }

    public function hasAnyPermissionInService(Personnel $user, array $roles, \App\Entity\Structure\StructureService $service): bool
    {
        if ($service->getEtablissement() === null) return false;
        if ($this->hasAnyPermissionInEtablissement($user, $roles, $service->getEtablissement())) return true;
        foreach ($user->getEtablissementsPersonnel() as $rattachement) {
            foreach ($rattachement->getServices() as $affectation) {
                $assigned = $affectation->getService();
                if ($affectation->coherent() && ($assigned === $service || ($service->getId() !== null && $assigned?->getId() === $service->getId()))
                    && array_intersect($roles, array_diff($this->resolver->resolveForEtablissement($affectation->getPermissions(), $affectation->getPackages(), $service->getEtablissement()), ['SUPER_ADMIN', 'ROLE_SUPER_ADMIN'])) !== []) return true;
            }
        }
        return false;
    }

    /** Identifiants autorisés pour les requêtes de collection ; aucun contexte client ne peut les élargir. */
    public function etablissementIdsAvecRoles(Personnel $user, array $roles, bool $inclureDepartements = false): array
    {
        $ids = [];
        foreach ($user->getEtablissementsPersonnel() as $affectation) {
            $etablissement = $affectation->getEtablissement();
            if ($etablissement?->getId() !== null && $this->hasAnyPermissionInEtablissement($user, $roles, $etablissement)) {
                $ids[] = $etablissement->getId();
            }
        }
        if ($inclureDepartements) {
            foreach ($user->getDepartementsPersonnel() as $affectation) {
                $department = $affectation->getDepartement();
                if ($department?->getEtablissement()?->getId() !== null
                    && $this->hasAnyPermissionInDepartment($user, $roles, $department)) {
                    $ids[] = $department->getEtablissement()->getId();
                }
            }
        }
        return array_values(array_unique($ids));
    }

    public function getActiveDepartment(Personnel $user): ?StructureDepartement
    {
        $id = $this->requests?->getCurrentRequest()?->headers->get('X-Departement');
        if ($id === null) return $this->getActiveDepartementPersonnel($user)?->getDepartement();
        if (!ctype_digit($id) || (int) $id < 1) throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Département invalide.');
        $department = $this->departements?->find((int) $id);
        $institutionId = $this->requests?->getCurrentRequest()?->headers->get('X-Etablissement');
        if ($department === null || $institutionId === null || $department->getEtablissement()?->getId() !== (int) $institutionId) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Département hors établissement.');
        }
        if ($this->isSuperAdmin($user) || $user->getInstancePermissions() !== [] || $user->appartientAEtablissement($department->getEtablissement())) return $department;
        throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Département inaccessible.');
    }

    public function getDefaultEtablissement(Personnel $user): ?\App\Entity\Etablissement
    {
        foreach ($user->getEtablissementsPersonnel() as $assignment) {
            $etablissement = $assignment->getEtablissement();
            if ($etablissement?->isActif()) return $etablissement;
        }
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            $etablissement = $assignment->getDepartement()?->getEtablissement();
            if ($etablissement?->isActif()) return $etablissement;
        }
        return null;
    }

    public function getActiveDepartementPersonnel(Personnel $user): ?StructureDepartementPersonnel
    {
        $selected = $this->requests?->getCurrentRequest()?->headers->get('X-Etablissement');
        $defaultEtablissement = $selected === null ? $this->getDefaultEtablissement($user) : null;
        $selectedDepartment = $this->requests?->getCurrentRequest()?->headers->get('X-Departement');
        $first = null;
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            if ($selected !== null && $assignment->getDepartement()?->getEtablissement()?->getId() !== (int) $selected) continue;
            $etablissement = $assignment->getDepartement()?->getEtablissement();
            if ($selected === null && $etablissement !== null && !$etablissement->isActif()) continue;
            if ($defaultEtablissement !== null && $etablissement !== $defaultEtablissement && ($defaultEtablissement->getId() === null || $etablissement?->getId() !== $defaultEtablissement->getId())) continue;
            if ($selectedDepartment !== null && $assignment->getDepartement()?->getId() !== (int) $selectedDepartment) continue;
            $first ??= $assignment;
            if ($assignment->isDefaut()) return $assignment;
        }
        return $first;
    }
}

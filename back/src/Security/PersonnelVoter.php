<?php

namespace App\Security;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Voter pour les opérations sur les entités Personnel
 * Gère les droits d'accès pour : Personnel, DepartementPersonnel, HRS
 */
class PersonnelVoter extends Voter
{
    // Permissions Personnel
    public const CAN_VIEW_PERSONNEL = 'CAN_VIEW_PERSONNEL';
    public const CAN_EDIT_PERSONNEL = 'CAN_EDIT_PERSONNEL';
    /** La catégorie ouvre des rôles calculés : un personnel ne la modifie pas sur sa propre fiche. */
    public const CAN_EDIT_PERSONNEL_CATEGORIE = 'CAN_EDIT_PERSONNEL_CATEGORIE';
    public const CAN_DELETE_PERSONNEL = 'CAN_DELETE_PERSONNEL';

    // Permissions Département-Personnel
    public const CAN_VIEW_DEPT_PERSONNEL = 'CAN_VIEW_DEPT_PERSONNEL';
    public const CAN_EDIT_DEPT_PERSONNEL = 'CAN_EDIT_DEPT_PERSONNEL';
    public const CAN_DELETE_DEPT_PERSONNEL = 'CAN_DELETE_DEPT_PERSONNEL';

    // Permissions pour gérer les rôles
    public const CAN_ASSIGN_ROLES = 'CAN_ASSIGN_ROLES';

    private const SUPPORTED_ATTRIBUTES = [
        self::CAN_VIEW_PERSONNEL,
        self::CAN_EDIT_PERSONNEL,
        self::CAN_EDIT_PERSONNEL_CATEGORIE,
        self::CAN_DELETE_PERSONNEL,
        self::CAN_VIEW_DEPT_PERSONNEL,
        self::CAN_EDIT_DEPT_PERSONNEL,
        self::CAN_DELETE_DEPT_PERSONNEL,
        self::CAN_ASSIGN_ROLES,
    ];

    public function __construct(
        private readonly UserEffectivePermissionService $effectivePermissionService
    ) {}

    public function supportsAttribute(string $attribute): bool
    {
        return in_array($attribute, self::SUPPORTED_ATTRIBUTES, true);
    }

    /**
     * @inheritDoc
     */
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute);
    }

    /**
     * @inheritDoc
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        // L'utilisateur doit être connecté
        if (!($user instanceof Etudiant || $user instanceof Personnel)) {
            $vote?->addReason('L\'utilisateur n\'est pas connecté.');
            return false;
        }

        // SUPER_ADMIN a accès à tout
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        return match($attribute) {
            // Personnel
            self::CAN_VIEW_PERSONNEL => $this->canViewPersonnel($subject, $user),
            self::CAN_EDIT_PERSONNEL => $this->canEditPersonnel($subject, $user),
            self::CAN_EDIT_PERSONNEL_CATEGORIE => $user instanceof Personnel && $subject instanceof Personnel
                && $this->hasPersonnelPermissions($user, $subject, ['ROLE_ADMIN', 'ROLE_CHEF_DEPT']),
            self::CAN_DELETE_PERSONNEL => $this->canDeletePersonnel($subject, $user),

            // Département-Personnel
            self::CAN_VIEW_DEPT_PERSONNEL => $this->canViewDeptPersonnel($user),
            self::CAN_EDIT_DEPT_PERSONNEL => $this->canEditDeptPersonnel($user, $subject),
            self::CAN_DELETE_DEPT_PERSONNEL => $this->canDeleteDeptPersonnel($user, $subject),

            // Rôles
            self::CAN_ASSIGN_ROLES => $this->canAssignRoles($user),

            default => false,
        };
    }

    // ========== Helpers ==========

    private function isSuperAdmin(Personnel|Etudiant $user): bool
    {
        return $this->effectivePermissionService->isSuperAdmin($user);
    }

    private function hasAnyRole(Personnel $user, array $roles): bool
    {
        return $this->effectivePermissionService->hasAnyPermission($user, $roles);
    }

    // ========== Personnel ==========

    private function canViewPersonnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        // Le personnel peut voir les autres membres du personnel
        // Un étudiant ne peut pas voir le détail d'un personnel (sauf light)
        return $user instanceof Personnel;
    }

    private function canEditPersonnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $subject instanceof Personnel
            && ($subject === $user || $this->hasPersonnelPermissions($user, $subject, ['ROLE_ADMIN', 'ROLE_CHEF_DEPT']));
    }

    private function canDeletePersonnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $subject instanceof Personnel
            && $this->hasPersonnelPermissions($user, $subject, ['ROLE_ADMIN']);
    }

    /** @param string[] $roles */
    private function hasPersonnelPermissions(Personnel $user, Personnel $target, array $roles): bool
    {
        $assignments = $target->getDepartementsPersonnel();
        if ($assignments->isEmpty()) {
            return $target->getId() === null && $this->effectivePermissionService->hasAnyPermissionInDepartment(
                $user, $roles, $this->effectivePermissionService->getActiveDepartment($user),
            );
        }

        // Une modification du profil a un effet sur chacune de ses affectations.
        foreach ($assignments as $assignment) {
            if (!$this->effectivePermissionService->hasAnyPermissionInDepartment(
                $user, $roles, $assignment->getDepartement(),
            )) {
                return false;
            }
        }

        return true;
    }

    // ========== Département-Personnel ==========

    private function canViewDeptPersonnel(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel;
    }

    private function canEditDeptPersonnel(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            'ROLE_ADMIN',
            'ROLE_CHEF_DEPT'
        ], $subject);
    }

    private function canDeleteDeptPersonnel(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            'ROLE_ADMIN',
            'ROLE_CHEF_DEPT'
        ], $subject);
    }

    // ========== Rôles ==========

    private function canAssignRoles(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $this->hasAnyRole($user, [
            'SUPER_ADMIN',
            'ROLE_ADMIN'
        ]);
    }
}



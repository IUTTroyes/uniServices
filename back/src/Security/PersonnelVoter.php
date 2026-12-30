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
    /** Login et mail universitaire désignent le compte à la connexion : sur une fiche existante, super administrateur seul. */
    public const CAN_EDIT_PERSONNEL_IDENTIFIANTS = 'CAN_EDIT_PERSONNEL_IDENTIFIANTS';
    /** Le mail personnel reçoit le lien de réinitialisation d'un compte qui a un mot de passe local. */
    public const CAN_EDIT_PERSONNEL_MAIL_PERSO = 'CAN_EDIT_PERSONNEL_MAIL_PERSO';
    public const CAN_DELETE_PERSONNEL = 'CAN_DELETE_PERSONNEL';

    // Permissions Département-Personnel
    public const CAN_VIEW_DEPT_PERSONNEL = 'CAN_VIEW_DEPT_PERSONNEL';

    // Permissions pour gérer les rôles

    private const SUPPORTED_ATTRIBUTES = [
        self::CAN_VIEW_PERSONNEL,
        self::CAN_EDIT_PERSONNEL,
        self::CAN_EDIT_PERSONNEL_CATEGORIE,
        self::CAN_EDIT_PERSONNEL_IDENTIFIANTS,
        self::CAN_EDIT_PERSONNEL_MAIL_PERSO,
        self::CAN_DELETE_PERSONNEL,
        self::CAN_VIEW_DEPT_PERSONNEL,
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
                && $this->hasPersonnelPermissions($user, $subject, ['ROLE_ADMIN_DEPARTEMENT']),
            self::CAN_EDIT_PERSONNEL_IDENTIFIANTS => $subject instanceof Personnel && $subject->getId() === null
                && $this->canEditPersonnel($subject, $user),
            self::CAN_EDIT_PERSONNEL_MAIL_PERSO => $this->canEditPersonnel($subject, $user)
                && ($subject === $user || (string) $subject->getPassword() === ''),
            self::CAN_DELETE_PERSONNEL => $this->canDeletePersonnel($subject, $user),

            // Département-Personnel
            self::CAN_VIEW_DEPT_PERSONNEL => $this->canViewDeptPersonnel($user),

            // Rôles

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
            // Fiche du personnel dans ses départements : administration de l'intranet. Catégorie et suppression du
            // compte restent à l'administrateur de département.
            && ($subject === $user || $this->hasPersonnelPermissions($user, $subject, CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET));
    }

    private function canDeletePersonnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $subject instanceof Personnel
            && $this->hasPersonnelPermissions($user, $subject, ['ROLE_ADMIN_DEPARTEMENT']);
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

}


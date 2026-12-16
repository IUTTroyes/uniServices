<?php

namespace IntranetBundle\Security\Voter;

use IntranetBundle\Entity\Previsionnel\Previsionnel;
use App\Security\DepartmentScope;
use App\Entity\Personnel\PersonnelEnseignantHrs;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Voter pour les opérations sur les entités Prévisionnel
 * Gère les droits d'accès pour la gestion des services prévisionnels des enseignants
 */
class PrevisionnelVoter extends Voter
{
    // Permissions Prévisionnel
    public const CAN_VIEW_PREVISIONNEL = 'CAN_VIEW_PREVISIONNEL';
    public const CAN_EDIT_PREVISIONNEL = 'CAN_EDIT_PREVISIONNEL';
    public const CAN_DELETE_PREVISIONNEL = 'CAN_DELETE_PREVISIONNEL';

    // Permissions pour gérer les heures complémentaires (HRS)
    public const CAN_VIEW_HRS = 'CAN_VIEW_HRS';
    public const CAN_EDIT_HRS = 'CAN_EDIT_HRS';
    public const CAN_DELETE_HRS = 'CAN_DELETE_HRS';

    /**
     * Lecture du prévisionnel de tous les enseignants du département (décision du 16/12/2026) : direction
     * (chef et administrateur de département par héritage, directeur des études) et assistant ; le responsable
     * de parcours pour ses diplômes ; le gestionnaire des HRS (établissement). L'administrateur de l'intranet n'y a pas
     * accès ; un enseignant ne lit que le sien.
     */
    public const ROLES_LECTURE = ['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_RESP_PARCOURS', 'ROLE_PREVISIONNEL_HRS'];
    private const ROLES_MODIFICATION = ['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_RESP_PARCOURS'];
    private const ROLES_SUPPRESSION = ['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT'];
    private const ROLES_EDITION_HRS = ['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_PREVISIONNEL_HRS'];
    private const ROLES_SUPPRESSION_HRS = ['ROLE_ADMIN_DEPARTEMENT', 'ROLE_ASSISTANT'];

    private const SUPPORTED_ATTRIBUTES = [
        self::CAN_VIEW_PREVISIONNEL,
        self::CAN_EDIT_PREVISIONNEL,
        self::CAN_DELETE_PREVISIONNEL,
        self::CAN_VIEW_HRS,
        self::CAN_EDIT_HRS,
        self::CAN_DELETE_HRS,
    ];

    public function __construct(
        private readonly UserEffectivePermissionService $effectivePermissionService
    ) {}

    /**
     * @inheritDoc
     */
    public function supportsAttribute(string $attribute): bool
    {
        return in_array($attribute, self::SUPPORTED_ATTRIBUTES, true);
    }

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
            // Prévisionnel
            self::CAN_VIEW_PREVISIONNEL => $this->canViewPrevisionnel($subject, $user),
            self::CAN_EDIT_PREVISIONNEL => $this->canEditPrevisionnel($subject, $user),
            self::CAN_DELETE_PREVISIONNEL => $this->canDeletePrevisionnel($subject, $user),

            // Heures complémentaires
            self::CAN_VIEW_HRS => $this->canAccessHrs($user, self::ROLES_LECTURE, $subject, true),
            self::CAN_EDIT_HRS => $this->canAccessHrs($user, self::ROLES_EDITION_HRS, $subject),
            self::CAN_DELETE_HRS => $this->canAccessHrs($user, self::ROLES_SUPPRESSION_HRS, $subject),

            default => false,
        };
    }

    // ========== Helpers ==========

    private function isSuperAdmin(Personnel|Etudiant $user): bool
    {
        return $this->effectivePermissionService->isSuperAdmin($user);
    }

    private function hasAnyRole(Personnel $user, array $roles, mixed $subject = null): bool
    {
        return $this->effectivePermissionService->hasAnyPermission($user, $roles, $subject);
    }

    // ========== Prévisionnel ==========

    private function canViewPrevisionnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel || !$subject instanceof Previsionnel) {
            return false;
        }

        // Un personnel voit son propre prévisionnel.
        if ($subject->getPersonnel() === $user) {
            return true;
        }

        // Une ligne partagée entre plusieurs départements est visible depuis chacun d'eux.
        foreach ($subject->getEnseignement()?->getEnseignementUes() ?? [] as $link) {
            if ($this->effectivePermissionService->hasAnyPermissionInDepartment(
                $user, self::ROLES_LECTURE, DepartmentScope::fromSubject($link), $link,
            )) {
                return true;
            }
        }

        return false;
    }

    private function canEditPrevisionnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        return $this->hasPrevisionnelPermissions($subject, $user, self::ROLES_MODIFICATION);
    }

    private function canDeletePrevisionnel(mixed $subject, Personnel|Etudiant $user): bool
    {
        return $this->hasPrevisionnelPermissions($subject, $user, self::ROLES_SUPPRESSION);
    }

    /** @param string[] $roles */
    private function hasPrevisionnelPermissions(mixed $subject, Personnel|Etudiant $user, array $roles): bool
    {
        return $user instanceof Personnel && $subject instanceof Previsionnel
            && $subject->getEnseignement() !== null
            && $this->effectivePermissionService->hasAnyPermissionForTeaching($user, $subject->getEnseignement(), $roles);
    }

    // ========== Heures Complémentaires (HRS) ==========

    /**
     * Ligne HRS : rôle dans le département de son diplôme (ou l'établissement) ; une ligne sans diplôme reste au super
     * administrateur. Sans ligne (contrôle d'écran), le rôle suffit.
     *
     * @param string[] $roles
     */
    private function canAccessHrs(Personnel|Etudiant $user, array $roles, mixed $subject, bool $lecture = false): bool
    {
        if (!$user instanceof Personnel) {
            return false;
        }
        if (!$subject instanceof PersonnelEnseignantHrs) {
            return $this->hasAnyRole($user, $roles, $subject);
        }
        if ($lecture && $subject->getPersonnel() === $user) {
            return true;
        }
        $diplome = $subject->getDiplome();

        return $diplome !== null
            && $this->effectivePermissionService->hasAnyPermissionInDepartment($user, $roles, $diplome->getDepartement(), $diplome);
    }
}

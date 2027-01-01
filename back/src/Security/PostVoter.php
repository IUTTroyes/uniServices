<?php

namespace App\Security;

use App\Entity\Etudiant\EtudiantNote;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Service\Enseignement\AffectationsEnseignement;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Voter pour les opérations POST/PATCH/DELETE sur les entités principales
 * Gère les droits d'accès pour : Etudiant, Scolarité, Evaluation, Notes
 */
class PostVoter extends Voter
{
    // Permissions Etudiant
    public const CAN_VIEW_ETUDIANT = 'CAN_VIEW_ETUDIANT';
    /** Coordonnées, naissance, INE, bourse et aménagements : données que la liste des étudiants ne montre pas à tout le personnel. */
    public const CAN_VIEW_ETUDIANT_SENSIBLE = 'CAN_VIEW_ETUDIANT_SENSIBLE';
    public const CAN_EDIT_ETUDIANT = 'CAN_EDIT_ETUDIANT';
    /** Le mail personnel reçoit le lien de réinitialisation d'un compte qui a un mot de passe local : seul l'étudiant le modifie alors. */
    public const CAN_EDIT_ETUDIANT_MAIL_PERSO = 'CAN_EDIT_ETUDIANT_MAIL_PERSO';
    public const CAN_DELETE_ETUDIANT = 'CAN_DELETE_ETUDIANT';

    // Permissions Scolarité (EtudiantScolarite)
    public const CAN_VIEW_ETUDIANT_SCOLARITE = 'CAN_VIEW_ETUDIANT_SCOLARITE';
    public const CAN_EDIT_ETUDIANT_SCOLARITE = 'CAN_EDIT_ETUDIANT_SCOLARITE';
    public const CAN_DELETE_ETUDIANT_SCOLARITE = 'CAN_DELETE_ETUDIANT_SCOLARITE';

    // Permissions Scolarité Semestre
    public const CAN_VIEW_SCOL = 'CAN_VIEW_SCOL';
    public const CAN_EDIT_SCOL = 'CAN_EDIT_SCOL';
    public const CAN_DELETE_SCOL = 'CAN_DELETE_SCOL';

    // Permissions Evaluation
    public const CAN_VIEW_EVAL = 'CAN_VIEW_EVAL';
    public const CAN_EDIT_EVAL = 'CAN_EDIT_EVAL';
    public const CAN_DELETE_EVAL = 'CAN_DELETE_EVAL';
    /** Notes et statistiques portées par la fiche d'une évaluation (toute la promotion). */
    public const CAN_VIEW_EVAL_NOTES = 'CAN_VIEW_EVAL_NOTES';

    // Permissions Notes
    public const CAN_VIEW_NOTES = 'CAN_VIEW_NOTES';
    public const CAN_EDIT_NOTES = 'CAN_EDIT_NOTES';
    public const CAN_DELETE_NOTES = 'CAN_DELETE_NOTES';

    // Permissions Année Universitaire
    public const CAN_VIEW_ANNEE_UNIV = 'CAN_VIEW_ANNEE_UNIV';
    public const CAN_EDIT_ANNEE_UNIV = 'CAN_EDIT_ANNEE_UNIV';

    // Permissions Etablissement
    public const CAN_VIEW_ETABLISSEMENT = 'CAN_VIEW_ETABLISSEMENT';
    public const CAN_DELETE_ETABLISSEMENT = 'CAN_DELETE_ETABLISSEMENT';

    private const SUPPORTED_ATTRIBUTES = [
        self::CAN_VIEW_ETUDIANT,
        self::CAN_VIEW_ETUDIANT_SENSIBLE,
        self::CAN_EDIT_ETUDIANT,
        self::CAN_EDIT_ETUDIANT_MAIL_PERSO,
        self::CAN_DELETE_ETUDIANT,
        self::CAN_VIEW_ETUDIANT_SCOLARITE,
        self::CAN_EDIT_ETUDIANT_SCOLARITE,
        self::CAN_DELETE_ETUDIANT_SCOLARITE,
        self::CAN_VIEW_SCOL,
        self::CAN_EDIT_SCOL,
        self::CAN_DELETE_SCOL,
        self::CAN_VIEW_EVAL,
        self::CAN_EDIT_EVAL,
        self::CAN_DELETE_EVAL,
        self::CAN_VIEW_EVAL_NOTES,
        self::CAN_VIEW_NOTES,
        self::CAN_EDIT_NOTES,
        self::CAN_DELETE_NOTES,
        self::CAN_VIEW_ANNEE_UNIV,
        self::CAN_EDIT_ANNEE_UNIV,
        self::CAN_VIEW_ETABLISSEMENT,
        self::CAN_DELETE_ETABLISSEMENT,
    ];

    public function __construct(
        private readonly UserEffectivePermissionService $effectivePermissionService,
        private readonly AffectationsEnseignement $affectations,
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
            // Etudiant
            self::CAN_VIEW_ETUDIANT => $this->canViewEtudiant($subject, $user),
            self::CAN_VIEW_ETUDIANT_SENSIBLE => $this->canViewEtudiantSensible($subject, $user),
            self::CAN_EDIT_ETUDIANT => $this->canEditEtudiant($subject, $user),
            self::CAN_EDIT_ETUDIANT_MAIL_PERSO => $this->canEditEtudiant($subject, $user)
                && ($subject === $user || (string) $subject->getPassword() === ''),
            self::CAN_DELETE_ETUDIANT => $this->canDeleteEtudiant($user),

            // Scolarité
            self::CAN_VIEW_SCOL => $this->canViewScolarite($subject, $user),
            self::CAN_EDIT_SCOL => $this->canEditScolarite($user, $subject),
            self::CAN_DELETE_SCOL => $this->canDeleteScolarite($user, $subject),

            // Evaluation
            self::CAN_VIEW_EVAL => $this->canViewEvaluation($subject, $user),
            self::CAN_EDIT_EVAL => $this->canEditEvaluation($subject, $user),
            self::CAN_DELETE_EVAL => $this->canDeleteEvaluation($subject, $user),

            self::CAN_VIEW_EVAL_NOTES => $this->canViewEvaluationNotes($subject, $user),

            // Notes
            self::CAN_VIEW_NOTES => $this->canViewNotes($subject, $user),
            self::CAN_EDIT_NOTES => $this->canEditNotes($subject, $user),
            self::CAN_DELETE_NOTES => $this->canDeleteNotes($subject, $user),

            // Scolarité Etudiant
            self::CAN_VIEW_ETUDIANT_SCOLARITE => $this->canViewEtudiantScolarite($subject, $user),
            self::CAN_EDIT_ETUDIANT_SCOLARITE => $this->canEditEtudiantScolarite($user, $subject),
            self::CAN_DELETE_ETUDIANT_SCOLARITE => $this->canDeleteEtudiantScolarite($user, $subject),

            // Année Universitaire
            self::CAN_VIEW_ANNEE_UNIV => $this->canViewAnneeUniv($user),
            self::CAN_EDIT_ANNEE_UNIV => false,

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

    // ========== Etudiant ==========

    private function canViewEtudiant(mixed $subject, Personnel|Etudiant $user): bool
    {
        // Tout personnel connecté peut voir les étudiants
        if ($user instanceof Personnel) {
            return true;
        }

        // Un étudiant peut voir son propre profil
        return $user instanceof Etudiant && $user === $subject;
    }

    /**
     * Données sensibles : l'étudiant lui-même, la scolarité, l'administration de l'intranet et la direction des études
     * d'un département où il a été inscrit, et le responsable de parcours d'un de ses diplômes (décision du 01/01/2027).
     */
    private function canViewEtudiantSensible(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$subject instanceof Etudiant) {
            return false;
        }
        if ($user instanceof Etudiant) {
            return $user === $subject;
        }
        $roles = [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_SCOLARITE', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_RESP_PARCOURS'];
        foreach ($subject->getScolarites() as $scolarite) {
            $departement = $scolarite->getDepartement();
            if ($this->effectivePermissionService->hasAnyPermissionInDepartment($user, $roles, $departement)) {
                return true;
            }
            // Le rôle de responsable de parcours n'existe que rapporté au diplôme du semestre.
            foreach ($scolarite->getScolariteSemestre() as $inscription) {
                if ($this->effectivePermissionService->hasAnyPermissionInDepartment($user, $roles, $departement, $inscription->getSemestre())) {
                    return true;
                }
            }
        }

        return false;
    }

    private function canEditEtudiant(mixed $subject, Personnel|Etudiant $user): bool
    {
        if ($user instanceof Personnel && $subject instanceof Etudiant) {
            $departments = [];
            foreach ($subject->getScolarites() as $scolarite) {
                if ($scolarite->isActif()) {
                    $departments[] = $scolarite->getDepartement();
                }
            }
            if ($departments === []) {
                return false;
            }

            foreach ($departments as $department) {
                if (!$this->effectivePermissionService->hasAnyPermissionInDepartment(
                    $user, [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET], $department,
                )) {
                    return false;
                }
            }

            return true;
        }

        // Un étudiant peut modifier son propre profil (certains champs uniquement)
        return $user instanceof Etudiant && $user === $subject;
    }

    private function canDeleteEtudiant(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $this->hasAnyRole($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET
        ]);
    }

    // ========== Scolarité ==========

    private function canViewScolarite(mixed $subject, Personnel|Etudiant $user): bool
    {
        // Personnel avec rôles scolarité peut voir
        if ($user instanceof Personnel) {
            return $this->effectivePermissionService->hasAnyPermissionInDepartment($user, [
                'SUPER_ADMIN',
                ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
                'ROLE_SCOLARITE',
                'ROLE_DIRECTEUR_ETUDES',
                'ROLE_RESP_PARCOURS'
            ], DepartmentScope::fromSubject($subject), $subject);
        }

        // Un étudiant peut voir sa propre scolarité
        if ($user instanceof Etudiant && $subject instanceof EtudiantScolariteSemestre) {
            $scolarite = $subject->getScolarite();
            return $scolarite?->getEtudiant() === $user;
        }

        return false;
    }

    private function canEditScolarite(Personnel|Etudiant $user, mixed $subject = null): bool
    {
        if ($user instanceof Personnel) {
            return $this->effectivePermissionService->hasAnyPermissionForResource($user, [
                'SUPER_ADMIN',
                ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
                'ROLE_DIRECTEUR_ETUDES',
                'ROLE_RESP_PARCOURS'
            ], $subject);
        }

        return false;
    }

    private function canDeleteScolarite(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET
        ], $subject);
    }

    // ========== Evaluation ==========

    private function canViewEvaluation(mixed $subject, Personnel|Etudiant $user): bool
    {
        // Personnel autorisé ou avec rôles appropriés peut voir
        if ($user instanceof Personnel) {
            if ($this->hasAnyRole($user, [
                'SUPER_ADMIN',
                ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
                'ROLE_RESP_PARCOURS',
                'ROLE_NOTES_MANAGER',
                'ROLE_DIRECTEUR_ETUDES'
            ], $subject)) {
                return true;
            }

            // Vérifier si le personnel est autorisé sur cette évaluation
            if ($subject instanceof ScolEvaluation) {
                return $subject->getPersonnelAutorise()->contains($user);
            }
        }

        // Un étudiant peut voir les évaluations où il est concerné
        if ($user instanceof Etudiant && $subject instanceof ScolEvaluation) {
            return $subject->isVisible() === true;
        }

        return false;
    }

    /**
     * Les étudiants lisent leurs notes par /api/etudiant_notes. Côté personnel : qui peut saisir l'évaluation, ou un
     * rôle de lecture des notes dans le département de l'évaluation (et non dans le département sélectionné).
     */
    private function canViewEvaluationNotes(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel || !$subject instanceof ScolEvaluation) {
            return false;
        }

        $semestre = $subject->getSemestre();

        return $this->effectivePermissionService->hasAnyPermissionInDepartment($user, [
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
            'ROLE_RESP_PARCOURS',
            'ROLE_NOTES_MANAGER',
            'ROLE_DIRECTEUR_ETUDES',
        ], $semestre?->getDepartement(), $semestre)
            || $this->canEditEvaluation($subject, $user);
    }

    private function canEditEvaluation(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel || !$subject instanceof ScolEvaluation) {
            return false;
        }

        if ($subject->getPersonnelAutorise()->contains($user)
            || in_array($user->getId(), $this->affectations->intervenantsPourInitialisation($subject), true)) {
            return true;
        }

        $departmentId = $subject->getDepartementId();
        $activeDepartmentId = $this->effectivePermissionService
            ->getActiveDepartment($user)?->getId();

        return $departmentId !== null && $departmentId === $activeDepartmentId
            && $this->hasAnyRole($user, [
                ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
                'ROLE_RESP_PARCOURS',
                'ROLE_NOTES_MANAGER',
            ], $subject);
    }

    private function canDeleteEvaluation(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel) {
            return false;
        }

        return $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
            'ROLE_NOTES_MANAGER'
        ], $subject);
    }

    // ========== Notes ==========

    private function canViewNotes(mixed $subject, Personnel|Etudiant $user): bool
    {
        if ($user instanceof Personnel) {
            if ($this->effectivePermissionService->hasAnyPermissionInDepartment($user, [
                'SUPER_ADMIN',
                ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
                'ROLE_RESP_PARCOURS',
                'ROLE_NOTES_MANAGER',
                'ROLE_DIRECTEUR_ETUDES'
            ], DepartmentScope::fromSubject($subject), $subject)) {
                return true;
            }

            // Vérifier si le personnel est autorisé sur l'évaluation liée
            if ($subject instanceof EtudiantNote) {
                $evaluation = $subject->getEvaluation();
                if ($evaluation instanceof ScolEvaluation) {
                    return $evaluation->getPersonnelAutorise()->contains($user);
                }
            }
        }

        // Un étudiant peut voir ses propres notes si l'évaluation est visible
        if ($user instanceof Etudiant && $subject instanceof EtudiantNote) {
            $scolariteSemestre = $subject->getScolariteSemestre();
            $evaluation = $subject->getEvaluation();
            if ($scolariteSemestre && $evaluation) {
                $etudiant = $scolariteSemestre->getScolarite()?->getEtudiant();
                return $etudiant === $user && $evaluation->isVisible() === true;
            }
        }

        return false;
    }

    private function canEditNotes(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel) {
            return false;
        }

        // Rôles avec accès complet
        if ($this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
            'ROLE_RESP_PARCOURS',
            'ROLE_NOTES_MANAGER'
        ], $subject)) {
            return true;
        }

        // Vérifier si le personnel est autorisé sur l'évaluation liée
        if ($subject instanceof EtudiantNote) {
            $evaluation = $subject->getEvaluation();
            if ($evaluation instanceof ScolEvaluation) {
                return $evaluation->getPersonnelAutorise()->contains($user);
            }
        }

        return false;
    }

    private function canDeleteNotes(mixed $subject, Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel && $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
            'ROLE_NOTES_MANAGER'
        ], $subject);
    }

    // ========== Scolarité Etudiant ==========

    private function canViewEtudiantScolarite(mixed $subject, Personnel|Etudiant $user): bool
    {
        if ($user instanceof Personnel) {
            return $this->effectivePermissionService->hasAnyPermissionInDepartment($user, [
                'SUPER_ADMIN',
                ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
                'ROLE_SCOLARITE',
                'ROLE_DIRECTEUR_ETUDES',
                'ROLE_RESP_PARCOURS'
            ], DepartmentScope::fromSubject($subject), $subject);
        }

        // Un étudiant peut voir sa propre scolarité
        if ($user instanceof Etudiant && $subject instanceof EtudiantScolarite) {
            return $subject->getEtudiant() === $user;
        }

        return false;
    }

    private function canEditEtudiantScolarite(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET,
        ], $subject);
    }

    private function canDeleteEtudiantScolarite(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $this->effectivePermissionService->hasAnyPermissionForResource($user, [
            'SUPER_ADMIN',
            ...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET
        ], $subject);
    }

    // ========== Année Universitaire ==========

    private function canViewAnneeUniv(Personnel|Etudiant $user): bool
    {
        // Tout le monde peut voir les années universitaires
        return true;
    }

}

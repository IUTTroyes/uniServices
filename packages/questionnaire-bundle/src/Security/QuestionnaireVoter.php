<?php

namespace QuestionnaireBundle\Security;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\StructureMembres;
use App\Security\UserEffectivePermissionService;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireQuestion;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSection;
use QuestionnaireBundle\Services\QuestionnaireReglages;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Voter pour les opérations sur les entités Questionnaire
 * Gère les droits d'accès pour : Questionnaire, Section, Question, Invitation, Réponses
 */
class QuestionnaireVoter extends Voter
{
    /** Consulter le questionnaire, sa structure, ses invitations et ses résultats. */
    public const VIEW = 'QUESTIONNAIRE_VIEW';
    /** Modifier les paramètres et la structure, publier, inviter, relancer. */
    public const MANAGE = 'QUESTIONNAIRE_MANAGE';
    public const DELETE = 'QUESTIONNAIRE_DELETE';
    /** Lire les résultats agrégés (statistiques, exports) : y compris les destinataires de la synthèse partagée. */
    public const SYNTHESE = 'QUESTIONNAIRE_SYNTHESE';
    /** Créer le questionnaire dans son département (ou l'y déplacer). */
    public const CREATE = 'QUESTIONNAIRE_CREATE';

    private const ATTRIBUTS = [self::VIEW, self::MANAGE, self::DELETE, self::CREATE, self::SYNTHESE];

    /** Création, modification, publication et suppression : rôle dédié, dans le département du questionnaire. */
    public const ROLES_GESTION = ['ROLE_QUESTIONNAIRE_MANAGER'];
    /** Direction du département pour les questionnaires : chef de département et directeur des études. */
    public const ROLES_DIRECTION = [...StructureMembres::ROLES_DIRECTION_DEPARTEMENT, 'ROLE_DIRECTEUR_ETUDES'];
    /** Consultation et résultats : gestionnaire et direction du département (l'auteur est ajouté à part). */
    public const ROLES_RESULTATS = ['ROLE_QUESTIONNAIRE_MANAGER', ...self::ROLES_DIRECTION];

    // Permissions Questionnaire
    public const CAN_VIEW_QUESTIONNAIRE = 'CAN_VIEW_QUESTIONNAIRE';
    public const CAN_EDIT_QUESTIONNAIRE = 'CAN_EDIT_QUESTIONNAIRE';
    public const CAN_DELETE_QUESTIONNAIRE = 'CAN_DELETE_QUESTIONNAIRE';
    public const CAN_PUBLISH_QUESTIONNAIRE = 'CAN_PUBLISH_QUESTIONNAIRE';

    // Permissions Section
    public const CAN_VIEW_QUESTION_SECTION = 'CAN_VIEW_QUESTION_SECTION';
    public const CAN_EDIT_QUESTION_SECTION = 'CAN_EDIT_QUESTION_SECTION';
    public const CAN_DELETE_QUESTION_SECTION = 'CAN_DELETE_QUESTION_SECTION';

    // Permissions Question
    public const CAN_VIEW_QUESTION = 'CAN_VIEW_QUESTION';
    public const CAN_EDIT_QUESTION = 'CAN_EDIT_QUESTION';
    public const CAN_DELETE_QUESTION = 'CAN_DELETE_QUESTION';

    // Permissions Invitation
    public const CAN_VIEW_INVITATION = 'CAN_VIEW_INVITATION';
    public const CAN_EDIT_INVITATION = 'CAN_EDIT_INVITATION';
    public const CAN_DELETE_INVITATION = 'CAN_DELETE_INVITATION';

    // Permissions Réponses
    public const CAN_VIEW_ANSWERS = 'CAN_VIEW_ANSWERS';
    public const CAN_SUBMIT_ANSWERS = 'CAN_SUBMIT_ANSWERS';

    private const SUPPORTED_ATTRIBUTES = [
        self::CAN_VIEW_QUESTIONNAIRE,
        self::CAN_EDIT_QUESTIONNAIRE,
        self::CAN_DELETE_QUESTIONNAIRE,
        self::CAN_PUBLISH_QUESTIONNAIRE,
        self::CAN_VIEW_QUESTION_SECTION,
        self::CAN_EDIT_QUESTION_SECTION,
        self::CAN_DELETE_QUESTION_SECTION,
        self::CAN_VIEW_QUESTION,
        self::CAN_EDIT_QUESTION,
        self::CAN_DELETE_QUESTION,
        self::CAN_VIEW_INVITATION,
        self::CAN_EDIT_INVITATION,
        self::CAN_DELETE_INVITATION,
        self::CAN_VIEW_ANSWERS,
        self::CAN_SUBMIT_ANSWERS,
    ];

    public function __construct(
        private readonly UserEffectivePermissionService $effectivePermissionService,
        private readonly ?\App\Security\DepartmentPermissionChecker $departements = null,
    ) {}

    /**
     * @inheritDoc
     */
    public function supportsAttribute(string $attribute): bool
    {
        return in_array($attribute, [...self::SUPPORTED_ATTRIBUTES, ...self::ATTRIBUTS], true);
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
        return $this->allows($attribute, $subject, $token->getUser());
    }

    /** Même décision pour les opérations API et les services métier. */
    public function allows(string $attribute, mixed $subject, mixed $user): bool
    {
        if ($attribute === self::SYNTHESE && $user instanceof Personnel && $subject instanceof Questionnaire) {
            if ($this->isSuperAdmin($user) || $this->canViewQuestionnaire($subject, $user)) return true;
            // Responsable de parcours : résultats des sections qui évaluent un enseignement de ses diplômes.
            if ($this->sectionsResponsableParcours($user, $subject) !== []) return true;
            if (!$subject->resultatsPublies()) return false;
            foreach ($subject->getSectionInstances() as $section) {
                if ($section->estDestinataire($user)) return true;
            }
            return false;
        }
        $attribute = match ($attribute) {
            self::VIEW => $subject instanceof QuestionnaireInvitation ? self::CAN_EDIT_QUESTIONNAIRE : self::CAN_VIEW_QUESTIONNAIRE,
            self::MANAGE => match (true) {
                $subject instanceof QuestionnaireQuestion => self::CAN_EDIT_QUESTION,
                $subject instanceof QuestionnaireSection => self::CAN_EDIT_QUESTION_SECTION,
                default => self::CAN_EDIT_QUESTIONNAIRE,
            },
            self::DELETE => match (true) {
                $subject instanceof QuestionnaireQuestion => self::CAN_DELETE_QUESTION,
                $subject instanceof QuestionnaireSection => self::CAN_DELETE_QUESTION_SECTION,
                default => self::CAN_DELETE_QUESTIONNAIRE,
            },
            self::CREATE, self::SYNTHESE => self::CAN_EDIT_QUESTIONNAIRE,
            default => $attribute,
        };
        if ($subject instanceof QuestionnaireInvitation) $subject = $subject->getQuestionnaire();


        // L'utilisateur doit être connecté
        if (!($user instanceof Etudiant || $user instanceof Personnel)) {
            return false;
        }

        // SUPER_ADMIN a accès à tout
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        return match($attribute) {
            // Questionnaire
            self::CAN_VIEW_QUESTIONNAIRE => $this->canViewQuestionnaire($subject, $user),
            self::CAN_EDIT_QUESTIONNAIRE => $this->canEditQuestionnaire($user, $subject),
            self::CAN_DELETE_QUESTIONNAIRE => $this->canDeleteQuestionnaire($user, $subject),
            self::CAN_PUBLISH_QUESTIONNAIRE => $this->canPublishQuestionnaire($user, $subject),

            // Section
            self::CAN_VIEW_QUESTION_SECTION => $this->canViewSection($user, $subject),
            self::CAN_EDIT_QUESTION_SECTION => $this->canEditSection($user, $subject),
            self::CAN_DELETE_QUESTION_SECTION => $this->canDeleteSection($user, $subject),

            // Question
            self::CAN_VIEW_QUESTION => $this->canViewQuestion($user, $subject),
            self::CAN_EDIT_QUESTION => $this->canEditQuestion($user, $subject),
            self::CAN_DELETE_QUESTION => $this->canDeleteQuestion($user, $subject),

            // Invitation
            self::CAN_VIEW_INVITATION => $this->canEditQuestionnaire($user, $subject),
            self::CAN_EDIT_INVITATION => $this->canEditQuestionnaire($user, $subject),
            self::CAN_DELETE_INVITATION => $this->canDeleteQuestionnaire($user, $subject),

            // Réponses
            self::CAN_VIEW_ANSWERS => $this->canEditQuestionnaire($user, self::questionnaire($subject)),
            self::CAN_SUBMIT_ANSWERS => $this->canSubmitAnswers($subject, $user),

            default => false,
        };
    }

    // ========== Helpers ==========

    private function isSuperAdmin(Personnel|Etudiant $user): bool
    {
        return $this->effectivePermissionService->isSuperAdmin($user);
    }

    // ========== Questionnaire ==========

    private function canViewQuestionnaire(mixed $subject, Personnel|Etudiant $user): bool
    {
        if (!$subject instanceof Questionnaire) return false;
        if ($user instanceof Personnel) {
            return QuestionnaireAccess::memePersonne($subject->getAuthor(), $user)
                || $this->hasQuestionnairePermission($user, $subject, self::ROLES_RESULTATS)
                // Référent qualité du département (réglages) : consultation et résultats, sans gestion.
                || ($user->getId() !== null && QuestionnaireReglages::responsableQualiteId($subject->getDepartement()) === $user->getId())
                // Modèle d'établissement : bibliothèque commune, consultable et réutilisable par tout gestionnaire.
                || ($subject->isEstModele() && $subject->getDepartement() === null && $this->gestionnaireQuelquePart($user));
        }
        if ($subject->getId() === null && $subject->getDepartement() === null) return true;
        $department = $this->departements?->getStudentDepartment($user);
        return $department !== null && $subject->getDepartement()?->getId() === $department->getId();
    }

    private function canEditQuestionnaire(Personnel|Etudiant $user, mixed $subject = null): bool
    {
        return $user instanceof Personnel && $subject instanceof Questionnaire
            && $this->hasQuestionnairePermission($user, $subject, self::ROLES_GESTION);
    }

    private function canDeleteQuestionnaire(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $subject instanceof Questionnaire
            && $this->hasQuestionnairePermission($user, $subject, self::ROLES_GESTION);
    }

    private function canPublishQuestionnaire(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $user instanceof Personnel && $subject instanceof Questionnaire
            && $this->hasQuestionnairePermission($user, $subject, self::ROLES_GESTION);
    }

    /** @param string[] $roles */
    private function hasQuestionnairePermission(Personnel $user, Questionnaire $questionnaire, array $roles): bool
    {
        $department = $questionnaire->getDepartement();

        // Certains questionnaires ont une portée institutionnelle.
        return $this->effectivePermissionService->hasAnyPermissionInDepartment(
            $user, $roles, $department, $questionnaire,
        );
    }

    /** Gestionnaire des questionnaires dans au moins un département (ou au niveau de l'établissement / de l'instance). */
    private function gestionnaireQuelquePart(Personnel $user): bool
    {
        if ($this->effectivePermissionService->hasAnyInstancePermission($user, self::ROLES_GESTION)
            || $this->effectivePermissionService->etablissementIdsAvecRoles($user, self::ROLES_GESTION) !== []) {
            return true;
        }
        foreach ($user->getDepartementsPersonnel() as $affectation) {
            $departement = $affectation->getDepartement();
            if ($departement !== null && $this->effectivePermissionService->hasAnyPermissionInDepartment($user, self::ROLES_GESTION, $departement)) {
                return true;
            }
        }

        return false;
    }

    // ========== Section ==========

    private function canViewSection(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $subject instanceof QuestionnaireSection && $this->canViewQuestionnaire($subject->getQuestionnaire(), $user);
    }

    private function canEditSection(Personnel|Etudiant $user, mixed $subject = null): bool
    {
        $questionnaire = $subject instanceof QuestionnaireSection ? $subject->getQuestionnaire() : null;

        return $user instanceof Personnel && $questionnaire !== null
            && $this->hasQuestionnairePermission($user, $questionnaire, self::ROLES_GESTION);
    }

    private function canDeleteSection(Personnel|Etudiant $user, mixed $subject): bool
    {
        $questionnaire = $subject instanceof QuestionnaireSection ? $subject->getQuestionnaire() : null;

        return $user instanceof Personnel && $questionnaire !== null
            && $this->hasQuestionnairePermission($user, $questionnaire, self::ROLES_GESTION);
    }

    // ========== Question ==========

    private function canViewQuestion(Personnel|Etudiant $user, mixed $subject): bool
    {
        return $subject instanceof QuestionnaireQuestion && $this->canViewQuestionnaire($subject->getSection()?->getQuestionnaire(), $user);
    }

    private function canEditQuestion(Personnel|Etudiant $user, mixed $subject = null): bool
    {
        $questionnaire = $subject instanceof QuestionnaireQuestion ? $subject->getSection()?->getQuestionnaire() : null;

        return $user instanceof Personnel && $questionnaire !== null
            && $this->hasQuestionnairePermission($user, $questionnaire, self::ROLES_GESTION);
    }

    private function canDeleteQuestion(Personnel|Etudiant $user, mixed $subject): bool
    {
        $questionnaire = $subject instanceof QuestionnaireQuestion ? $subject->getSection()?->getQuestionnaire() : null;

        return $user instanceof Personnel && $questionnaire !== null
            && $this->hasQuestionnairePermission($user, $questionnaire, self::ROLES_GESTION);
    }

    // ========== Réponses ==========

    private function canSubmitAnswers(mixed $subject, Personnel|Etudiant $user): bool
    {
        // Les étudiants peuvent soumettre des réponses aux questionnaires auxquels ils sont invités
        if ($user instanceof Etudiant) {
            return true; // La vérification plus fine se fait au niveau de l'invitation
        }

        // Le personnel peut aussi répondre aux questionnaires s'ils y sont invités
        return $user instanceof Personnel;
    }
    /**
     * Sections dont l'enseignement évalué relève d'un diplôme dont la personne est responsable de parcours.
     *
     * @return list<int>
     */
    public function sectionsResponsableParcours(Personnel $user, Questionnaire $questionnaire): array
    {
        $ids = [];
        foreach ($questionnaire->getSectionInstances() as $section) {
            foreach ($section->getEnseignement()?->getEnseignementUes() ?? [] as $lien) {
                if ($this->effectivePermissionService->hasAnyPermissionForResource($user, ['ROLE_RESP_PARCOURS'], $lien)) {
                    $ids[] = (int) $section->getId();
                    break;
                }
            }
        }

        return $ids;
    }

    public static function questionnaire(mixed $subject): ?Questionnaire
    {
        return match (true) {
            $subject instanceof Questionnaire => $subject,
            $subject instanceof QuestionnaireSection => $subject->getQuestionnaire(),
            $subject instanceof QuestionnaireQuestion => $subject->getSection()?->getQuestionnaire(),
            $subject instanceof QuestionnaireInvitation => $subject->getQuestionnaire(),
            default => null,
        };
    }
}

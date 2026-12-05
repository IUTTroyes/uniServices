<?php

namespace HelpdeskBundle\Security;

use HelpdeskBundle\Entity\HelpdeskTicket;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Voter pour les opérations sur les entités diverses
 * Gère les droits d'accès pour : TICKET
 */
class TicketVoter extends Voter
{
    // Permissions TICKET
    public const CAN_VIEW_TICKET = 'CAN_VIEW_TICKET';
    public const CAN_EDIT_TICKET = 'CAN_EDIT_TICKET';
    public const CAN_DELETE_TICKET = 'CAN_DELETE_TICKET';
    public const CAN_CREATE_TICKET= 'CAN_CREATE_TICKET';

    private const SUPPORTED_ATTRIBUTES = [
        self::CAN_VIEW_TICKET,
        self::CAN_EDIT_TICKET,
        self::CAN_DELETE_TICKET,
        self::CAN_CREATE_TICKET,
    ];

    public function __construct(
        private readonly UserEffectivePermissionService $effectivePermissionService
    ) {}

    public function supportsAttribute(string $attribute): bool
    {
        return in_array($attribute, self::SUPPORTED_ATTRIBUTES, true);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute) && ($attribute === self::CAN_CREATE_TICKET || $subject instanceof HelpdeskTicket);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!($user instanceof Etudiant || $user instanceof Personnel)) {
            $vote?->addReason('L\'utilisateur n\'est pas connecté.');
            return false;
        }

        if ($this->isSuperAdmin($user)) {
            return true;
        }

        if ($subject instanceof HelpdeskTicket) {
            $e = $subject->getHelpdeskCategorie()?->getService()?->getEtablissement();
            if (!$user instanceof Personnel || $e === null || (!$user->appartientAEtablissement($e) && !$this->effectivePermissionService->hasAnyInstancePermission($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN']))) return false;
        }

        return match($attribute) {
            self::CAN_VIEW_TICKET => $this->canEditTicket($user, $subject),
            self::CAN_CREATE_TICKET => $this->canCreateTicket($user),
            self::CAN_EDIT_TICKET => $this->canEditTicket($user,$subject),
            self::CAN_DELETE_TICKET => $this->canDeleteTicket($user,$subject),
            default => false,
        };
    }

    private function isSuperAdmin(Personnel|Etudiant $user): bool
    {
        return $this->effectivePermissionService->isSuperAdmin($user);
    }


    private function canCreateTicket(Personnel|Etudiant $user):bool
    {
        return (!$user instanceof Etudiant);
    }

    private function canEditTicket(Personnel|Etudiant $user, HelpdeskTicket $subject): bool
    {
        return $user instanceof Personnel && (
            $subject->getAuteur() === $user
            || $subject->getAssigne() === $user
            || $this->agentPourTicket($user, $subject)
        );
    }

    private function agentPourTicket(Personnel $user, HelpdeskTicket $ticket): bool
    {
        $e = $ticket->getHelpdeskCategorie()?->getService()?->getEtablissement();
        if ($e === null) return false;
        $roles = ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'];
        if ($this->effectivePermissionService->hasAnyPermissionInService($user, $roles, $ticket->getHelpdeskCategorie()->getService())) return true;
        if ($this->effectivePermissionService->hasAnyPermissionInEtablissement($user, $roles, $e)) return true;
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            $department = $assignment->getDepartement();
            if ($department?->getEtablissement() === $e
                && $this->effectivePermissionService->hasAnyPermissionInDepartment($user, $roles, $department)) return true;
        }
        return false;
    }

    private function canDeleteTicket(Personnel|Etudiant $user,HelpdeskTicket $subject): bool
    {
        if($user instanceof Etudiant){
            return false;
        }
        return $user->getId() === $subject->getAuteur()->getId();
    }
}


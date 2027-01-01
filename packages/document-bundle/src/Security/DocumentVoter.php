<?php

namespace DocumentBundle\Security;

use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentCategory;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class DocumentVoter extends Voter
{
    public const VIEW = 'CAN_VIEW_DOCUMENT';

    public const MANAGE = 'CAN_MANAGE_DOCUMENT';

    public function __construct(private readonly UserEffectivePermissionService $permissions, private readonly ?\App\Organisation\ContexteEtablissement $contexte = null) {}

    public function supportsAttribute(string $attribute): bool
    {
        return in_array($attribute, [self::MANAGE, self::VIEW], true);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute)
            && ($subject instanceof Document || $subject instanceof DocumentCategory);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($attribute === self::VIEW) {
            if (!$user instanceof Personnel && !$user instanceof \App\Entity\Users\Etudiant) return false;
            if (!$subject->isPartageInstance() && $subject->getEtablissement() !== $this->contexte?->courant()) return false;
            if ($subject instanceof Document && $subject->getVisibility() === 'DEPARTEMENT' && !$this->estDuDepartement($user, $subject) && !$this->gere($user, $subject)) return false;
            return !$subject instanceof Document || !in_array($subject->getVisibility(), ['PERSONNEL', 'ETUDIANT'], true)
                || ($subject->getVisibility() === 'PERSONNEL' ? $user instanceof Personnel : $user instanceof \App\Entity\Users\Etudiant);
        }
        if (!$user instanceof Personnel) {
            return false;
        }

        if ($this->permissions->isSuperAdmin($user)) {
            return true;
        }

        $global = $this->permissions->hasAnyInstancePermission($user, ['ROLE_DOCUMENT_MANAGER']);
        if ($subject->isPartageInstance()) return $global;
        $etablissement = $subject->getEtablissement() ?? $subject->getDepartement()?->getEtablissement() ?? $this->contexte?->courant();
        if ($etablissement === null) return false;
        if ($global || $this->permissions->hasAnyPermissionInEtablissement($user, ['ROLE_DOCUMENT_MANAGER'], $etablissement)) return true;
        return $subject->getDepartement() !== null && $this->permissions->hasAnyPermissionInDepartment($user, ['ROLE_ADMIN_DEPARTEMENT'], $subject->getDepartement());
    }

    private function estDuDepartement(Personnel|\App\Entity\Users\Etudiant $user, Document $document): bool
    {
        return in_array($document->getDepartement()?->getId(), \DocumentBundle\Doctrine\DocumentScope::departements($user), true);
    }

    private function gere(Personnel|\App\Entity\Users\Etudiant $user, Document $document): bool
    {
        if (!$user instanceof Personnel) return false;
        if ($this->permissions->isSuperAdmin($user) || $this->permissions->hasAnyInstancePermission($user, ['ROLE_DOCUMENT_MANAGER'])) return true;
        $etablissement = $document->getEtablissement();
        return $etablissement !== null && $this->permissions->hasAnyPermissionInEtablissement($user, ['ROLE_DOCUMENT_MANAGER'], $etablissement);
    }
}

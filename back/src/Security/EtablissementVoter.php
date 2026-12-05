<?php

namespace App\Security;

use App\Entity\Etablissement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class EtablissementVoter extends Voter
{
    public function __construct(private UserEffectivePermissionService $permissions, private DepartmentPermissionChecker $departements) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === 'ETABLISSEMENT_VIEW' && $subject instanceof Etablissement;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($user instanceof Personnel) {
            return $this->permissions->isSuperAdmin($user) || ($subject->isActif()
                && ($user->appartientAEtablissement($subject) || $user->getInstancePermissions() !== []));
        }
        return $user instanceof Etudiant && $subject->isActif()
            && $this->departements->getStudentDepartment($user)?->getEtablissement()?->getId() === $subject->getId();
    }
}

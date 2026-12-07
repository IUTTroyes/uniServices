<?php

namespace App\Security;

use App\Entity\Etablissement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\SuppressionEtablissement;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class EtablissementVoter extends Voter
{
    public const VIEW = 'ETABLISSEMENT_VIEW';
    /** Suppression définitive : super administrateur, établissement désactivé et qui n'est pas le dernier. */
    public const SUPPRIMER = 'ETABLISSEMENT_SUPPRIMER';

    public function __construct(
        private UserEffectivePermissionService $permissions,
        private DepartmentPermissionChecker $departements,
        private SuppressionEtablissement $suppression,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::SUPPRIMER], true) && $subject instanceof Etablissement;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($attribute === self::SUPPRIMER) {
            return $user instanceof Personnel && $this->permissions->isSuperAdmin($user) && $this->suppression->raisonRefus($subject) === null;
        }
        if ($user instanceof Personnel) {
            return $this->permissions->isSuperAdmin($user) || ($subject->isActif()
                && ($user->appartientAEtablissement($subject) || $user->getInstancePermissions() !== []));
        }
        return $user instanceof Etudiant && $subject->isActif()
            && $this->departements->getStudentDepartment($user)?->getEtablissement()?->getId() === $subject->getId();
    }
}

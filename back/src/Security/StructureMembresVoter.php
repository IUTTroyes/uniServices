<?php

namespace App\Security;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\StructureMembres;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Gestion des membres d'une structure : super administrateur, administrateur de son établissement (ROLE_ETAB_ADMIN) ou direction de cette structure. */
final class StructureMembresVoter extends Voter
{
    public const GERER_MEMBRES = 'STRUCTURE_GERER_MEMBRES';

    public function __construct(
        private readonly UserEffectivePermissionService $permissions,
        private readonly StructureMembres $membres,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::GERER_MEMBRES && ($subject instanceof StructureDepartement || $subject instanceof StructureService);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Personnel) return false;
        return $this->permissions->administreEtablissement($user, $subject->getEtablissement()) || $this->membres->estDirection($user, $subject)
            || ($subject instanceof StructureDepartement && ($this->membres->gereDepartement($user, $subject)
                || $this->membres->gereIntranetDepartement($user, $subject)));
    }
}

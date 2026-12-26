<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Users\Personnel;
use App\Entity\Users\PersonnelJetonMcp;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Un jeton MCP n'est consulté et révoqué que par son propriétaire. Un super administrateur ne le voit pas, mais peut
 * révoquer d'un coup tous ceux d'une personne (RevocationJetonsMcpProcessor).
 */
final class PersonnelJetonMcpVoter extends Voter
{
    public const GERER = 'JETON_MCP_GERER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::GERER && $subject instanceof PersonnelJetonMcp;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof Personnel && $user->getId() !== null && $subject->getPersonnel()?->getId() === $user->getId();
    }
}

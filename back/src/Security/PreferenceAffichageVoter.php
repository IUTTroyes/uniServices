<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\PreferenceAffichage;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Des préférences d'affichage ne sont lues et modifiées que par leur propriétaire, administrateurs compris. */
final class PreferenceAffichageVoter extends Voter
{
    public const EDIT = 'PREFERENCE_AFFICHAGE_EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::EDIT && $subject instanceof PreferenceAffichage;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $proprietaire = $subject->getProprietaire();

        return ($user instanceof Personnel || $user instanceof Etudiant) && $proprietaire !== null
            && $proprietaire::class === $user::class
            && $proprietaire->getId() === $user->getId();
    }
}

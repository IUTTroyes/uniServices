<?php

namespace App\Security;

use App\Entity\Dashboard\DashboardLayout;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Une disposition de Portail n'est lue et modifiée que par la personne à qui elle appartient. À la création,
 * le processor l'attribue à l'utilisateur connecté et vérifie que l'espace demandé est bien le sien.
 */
final class DashboardLayoutVoter extends Voter
{
    public const EDIT = 'DASHBOARD_LAYOUT_EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::EDIT && $subject instanceof DashboardLayout;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) return false;
        $proprietaire = $user instanceof Personnel ? $subject->getPersonnel() : $subject->getEtudiant();
        if ($subject->getProprietaire() === null) return $subject->getId() === null;
        return $proprietaire !== null
            && ($proprietaire === $user || ($user->getId() !== null && $proprietaire->getId() === $user->getId()));
    }
}

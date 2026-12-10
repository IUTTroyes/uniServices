<?php

namespace UnifolioBundle\Security;

use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use UnifolioBundle\Entity\PortfolioPublication;

/** Modération d'une publication : référents et publicateurs du département de l'étudiant, ou super administrateur. */
class PublicationVoter extends Voter
{
    public const MODERER = 'UNIFOLIO_PUBLICATION_MODERER';

    public function __construct(
        private readonly UserEffectivePermissionService $permissions,
        private readonly ReferentContexte $contexte,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MODERER && $subject instanceof PortfolioPublication;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        \assert($subject instanceof PortfolioPublication);
        $user = $token->getUser();
        if (!$user instanceof Personnel) {
            return false;
        }
        $portfolio = $subject->getPortfolio();
        if ($portfolio->getScolarite() !== null) {
            return $this->autorise($user, $portfolio->getScolarite());
        }

        return $portfolio->getEtudiant()->getScolarites()->exists(fn ($key, $scolarite) => $this->autorise($user, $scolarite));
    }
    private function autorise(Personnel $user, \App\Entity\Etudiant\EtudiantScolarite $scolarite): bool
    {
        return $this->contexte->scolarite($user, $scolarite)
            && ($this->contexte->isSuperAdmin($user) || $this->permissions->hasAnyPermissionInDepartment($user, [UnifolioRoles::REFERENT, UnifolioRoles::PUBLICATION], $scolarite->getDepartement()));
    }

}

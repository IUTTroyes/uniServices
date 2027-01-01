<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Repository\PersonnelJetonMcpRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/** Reconnaît les jetons personnels du serveur MCP. Un jeton de session n'en est pas un. */
final readonly class JetonMcpHandler implements AccessTokenHandlerInterface
{
    public function __construct(private PersonnelJetonMcpRepository $jetons, private ClockInterface $horloge)
    {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $maintenant = $this->horloge->now();
        $jeton = $this->jetons->trouverValide($accessToken, $maintenant) ?? throw new BadCredentialsException('Jeton invalide.');
        if ($jeton->getUtiliseLe() === null || $jeton->getUtiliseLe() < $maintenant->modify('-1 hour')) {
            $this->jetons->noterUtilisation($jeton, $maintenant);
        }
        $personnel = $jeton->getPersonnel();

        return new UserBadge($personnel->getUserIdentifier(), static fn () => $personnel);
    }
}

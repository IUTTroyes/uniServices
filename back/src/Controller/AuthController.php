<?php

namespace App\Controller;

use App\Entity\Users\Etudiant;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class AuthController extends AbstractController
{
    public function __construct(
        private RefreshTokenManagerInterface $refreshTokenManager,
        #[Autowire(env: 'bool:JWT_COOKIE_SECURE')]
        private bool $cookieSecure,
    ) {
    }

    /**
     * Hors pare-feu JWT (firewall « logout » de security.yaml) : un cookie BEARER expiré ne doit pas
     * empêcher la suppression du refresh token et des cookies.
     */
    #[Route('/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $refreshToken = $request->cookies->get('refresh_token');
        if (is_string($refreshToken) && '' !== $refreshToken) {
            $token = $this->refreshTokenManager->get($refreshToken);
            if (null !== $token) {
                $this->refreshTokenManager->delete($token);
            }
        }

        // Mêmes attributs que les cookies posés par lexik_jwt_authentication et gesdinet_jwt_refresh_token.
        $response = new JsonResponse(['message' => 'Logged out successfully']);
        foreach (['BEARER', 'refresh_token'] as $cookie) {
            $response->headers->clearCookie($cookie, '/', null, $this->cookieSecure, true, Cookie::SAMESITE_LAX);
        }

        return $response;
    }

    #[Route('/auth/me', name: 'api_auth_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['authenticated' => false], Response::HTTP_UNAUTHORIZED);
        }

        $type = $user instanceof Etudiant ? 'etudiants' : 'personnels';

        return new JsonResponse([
            'authenticated' => true,
            'userId' => $user->getId(),
            'type' => $type,
            'username' => $user->getUserIdentifier(),
        ]);
    }

    #[Route('/auth/check', name: 'api_auth_check', methods: ['GET'])]
    public function checkAuth(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['authenticated' => false], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse([
            'authenticated' => true,
            'user' => [
                'username' => $user->getUserIdentifier(),
            ]
        ]);
    }
}



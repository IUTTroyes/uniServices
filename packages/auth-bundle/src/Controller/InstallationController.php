<?php

namespace AuthBundle\Controller;

use AuthBundle\Services\Installation\Installateur;
use AuthBundle\Services\Installation\InstallationVerrouilleeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Assistant de première installation, public par nature (aucun compte n'existe encore) :
 * protégé par le jeton INSTALL_TOKEN, limité en tentatives et fermé dès qu'un utilisateur existe.
 */
#[Route('/api/installation')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Installation d’une instance vierge, avant toute année universitaire.')]
final class InstallationController extends AbstractController
{
    public function __construct(
        private readonly Installateur $installateur,
        #[Autowire(service: 'limiter.installation')] private readonly RateLimiterFactory $limiteur,
    ) {}

    /** État lu par la page de connexion : n'expose aucune donnée de l'instance. */
    #[Route('', name: 'api_installation_etat', methods: ['GET'])]
    public function etat(): JsonResponse
    {
        $disponible = $this->installateur->estDisponible();

        return $this->json(['disponible' => $disponible, 'jetonConfigure' => $disponible && $this->installateur->jetonConfigure()]);
    }

    /** Vérifie le jeton, puis renvoie les modules installés et les valeurs proposées. */
    #[Route('/jeton', name: 'api_installation_jeton', methods: ['POST'])]
    public function jeton(Request $request): JsonResponse
    {
        $refus = $this->controler($request, $this->donnees($request)['jeton'] ?? null);

        return $refus ?? $this->json($this->installateur->contexte());
    }

    #[Route('', name: 'api_installation_installer', methods: ['POST'])]
    public function installer(Request $request): JsonResponse
    {
        $donnees = $this->donnees($request);
        if (($refus = $this->controler($request, $donnees['jeton'] ?? null)) !== null) {
            return $refus;
        }
        try {
            $erreurs = $this->installateur->installer($donnees);
        } catch (InstallationVerrouilleeException) {
            return $this->json(['message' => 'L’application est déjà installée.'], Response::HTTP_NOT_FOUND);
        }

        return $erreurs === []
            ? $this->json(['installe' => true], Response::HTTP_CREATED)
            : $this->json(['erreurs' => $erreurs], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** Refus éventuel : instance déjà installée, jeton absent ou invalide, trop d'essais. */
    private function controler(Request $request, mixed $jeton): ?JsonResponse
    {
        if (!$this->installateur->estDisponible()) {
            return $this->json(['message' => 'L’application est déjà installée.'], Response::HTTP_NOT_FOUND);
        }
        if (!$this->installateur->jetonConfigure()) {
            return $this->json(['message' => sprintf('Définissez INSTALL_TOKEN (%d caractères au moins) dans la configuration du serveur.', Installateur::LONGUEUR_MIN_JETON)], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        // Quota épuisé : tout est refusé, jeton juste compris, pour ne pas laisser deviner le jeton au-delà de la limite.
        $limite = $this->limiteur->create('installation-'.$request->getClientIp());
        if ($limite->consume(0)->getRemainingTokens() <= 0) {
            return $this->json(['message' => 'Trop de tentatives. Réessayez plus tard.'], Response::HTTP_TOO_MANY_REQUESTS);
        }
        if (!$this->installateur->jetonValide($jeton)) {
            // Seuls les échecs consomment le quota : une saisie corrigée après une erreur de formulaire reste possible.
            $limite->consume(1);

            return $this->json(['message' => 'Jeton d’installation invalide.'], Response::HTTP_FORBIDDEN);
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function donnees(Request $request): array
    {
        try {
            return $request->toArray();
        } catch (\Throwable) {
            return [];
        }
    }
}

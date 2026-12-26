<?php

declare(strict_types=1);

namespace App\Controller;

use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\AnneeUniversitaire\ContexteAnnuel;
use App\Assistant\AssistantService;
use App\Assistant\Exception\ModeleIndisponibleException;
use App\Assistant\ModeleInterface;
use App\Assistant\RegistreOutils;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Assistant fondé sur le modèle local. Chaque outil contrôle les droits de la personne connectée. */
#[Route('/api/assistant')]
#[IsGranted('IS_PERSONNEL')]
#[ContexteAnnuel('independant', 'Chaque outil déduit l’année de la ressource demandée.')]
final class AssistantController extends AbstractController
{
    private const MESSAGES_MAX = 20;
    private const LONGUEUR_MAX = 4000;

    public function __construct(private readonly ModeleInterface $modele)
    {
    }

    #[Route('', name: 'api_assistant_etat', methods: ['GET'])]
    public function etat(Request $request, RegistreOutils $outils, #[Autowire('%env(bool:MCP_ACTIF)%')] bool $mcpActif): JsonResponse
    {
        return $this->json([
            'actif' => $this->modele->estConfigure(),
            'outils' => array_map(static fn (OutilAssistantInterface $o) => ['nom' => $o->nom(), 'libelle' => $o->libelle()], $outils->tous()),
            'mcp' => ['actif' => $mcpActif, 'adresse' => $mcpActif ? $request->getUriForPath('/mcp') : null],
        ]);
    }

    #[Route('/messages', name: 'api_assistant_message', methods: ['POST'])]
    public function message(
        Request $request,
        AssistantService $assistant,
        AnneeUniversitaireContext $annees,
        EntityManagerInterface $em,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.assistant')] RateLimiterFactoryInterface $limiteur,
    ): JsonResponse {
        if (!$this->modele->estConfigure()) {
            throw new NotFoundHttpException('L’assistant n’est pas activé.');
        }
        $personnel = $this->getUser();
        if (!$personnel instanceof Personnel) {
            throw $this->createAccessDeniedException();
        }
        $messages = $this->messages($request);
        $limite = $limiteur->create('personnel-'.$personnel->getId())->consume();
        if (!$limite->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limite->getRetryAfter()->getTimestamp() - time()), 'Trop de questions envoyées. Réessayez dans quelques minutes.');
        }
        $entete = $request->headers->get(AnneeUniversitaireContext::HEADER);
        $annee = $entete !== null ? $em->find(StructureAnneeUniversitaire::class, $annees->id($entete)) : null;

        try {
            return $this->json($assistant->repondre($personnel, $messages, $annee));
        } catch (ModeleIndisponibleException $e) {
            $logger->error('Assistant indisponible.', ['exception' => $e]);

            return $this->json(['message' => 'L’assistant est momentanément indisponible.'], 503);
        }
    }

    /** @return list<array{role: 'user'|'assistant', content: string}> */
    private function messages(Request $request): array
    {
        $messages = $request->toArray()['messages'] ?? null;
        if (!is_array($messages) || !array_is_list($messages) || $messages === [] || count($messages) > self::MESSAGES_MAX) {
            throw new BadRequestHttpException(sprintf('La conversation doit contenir de 1 à %d messages.', self::MESSAGES_MAX));
        }
        $valides = [];
        foreach ($messages as $message) {
            $role = $message['role'] ?? null;
            $contenu = $message['content'] ?? null;
            // Ni « system » ni « tool » : le client ne fournit pas de consignes ou de faux résultats sous ces rôles.
            if (!in_array($role, ['user', 'assistant'], true) || !is_string($contenu) || trim($contenu) === '' || mb_strlen($contenu) > self::LONGUEUR_MAX) {
                throw new BadRequestHttpException(sprintf('Message invalide : texte de 1 à %d caractères attendu.', self::LONGUEUR_MAX));
            }
            $valides[] = ['role' => $role, 'content' => trim($contenu)];
        }
        if ($valides[array_key_last($valides)]['role'] !== 'user') {
            throw new BadRequestHttpException('Le dernier message doit être une question.');
        }

        return $valides;
    }
}

<?php

namespace FinanceBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use FinanceBundle\Entity\FinanceNotificationReglage;
use FinanceBundle\Enum\TypeNotificationEnum;
use FinanceBundle\Security\FinanceVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Événements notifiés par le package : le service financier en active ou en coupe (cloche et e-mail). Chacun garde
 * ensuite le choix de ses e-mails dans ses préférences de notification.
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class FinanceNotificationController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/api/finance/notifications', name: 'api_finance_notifications', methods: ['GET'])]
    public function liste(): JsonResponse
    {
        $this->denyAccessUnlessGranted(FinanceVoter::ACCES);
        $repository = $this->em->getRepository(FinanceNotificationReglage::class);

        return new JsonResponse(array_map(static fn (TypeNotificationEnum $t): array => [
            'type' => $t->value,
            'libelle' => $t->getLibelle(),
            'description' => $t->getDescription(),
            'rubrique' => $t->getRubrique(),
            'actif' => $repository->find($t->value)?->isActif() ?? true,
        ], TypeNotificationEnum::cases()));
    }

    #[Route('/api/finance/notifications/{type}', name: 'api_finance_notifications_regler', methods: ['PATCH'])]
    public function regler(string $type, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(FinanceVoter::SERVICE_FINANCIER);
        $actif = json_decode((string) $request->getContent(), true)['actif'] ?? null;
        if (TypeNotificationEnum::tryFrom($type) === null) {
            return new JsonResponse(['error' => 'Événement inconnu.'], Response::HTTP_NOT_FOUND);
        }
        if (!\is_bool($actif)) {
            return new JsonResponse(['error' => '{ "actif": true | false } attendu.'], Response::HTTP_BAD_REQUEST);
        }
        $reglage = $this->em->getRepository(FinanceNotificationReglage::class)->find($type) ?? new FinanceNotificationReglage($type);
        $this->em->persist($reglage->setActif($actif));
        $this->em->flush();

        return new JsonResponse(['type' => $type, 'actif' => $actif]);
    }
}

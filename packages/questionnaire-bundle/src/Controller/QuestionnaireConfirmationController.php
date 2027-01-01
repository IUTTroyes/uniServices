<?php

namespace QuestionnaireBundle\Controller;

use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireConfirmation;
use QuestionnaireBundle\Security\QuestionnaireAccess;
use QuestionnaireBundle\Security\QuestionnaireResolver;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\Confirmation\ConfirmationResponsables;
use QuestionnaireBundle\Services\Confirmation\ConfirmationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Confirmation des matières à évaluer.
 *
 * GET  /api/questionnaire/confirmations                  demandes qui me concernent (à confirmer ou en copie)
 * GET  /api/questionnaire/confirmations/{id}             détail et enseignements
 * PUT  /api/questionnaire/confirmations/{id}             {"selection": [ids], "commentaire": "…"}
 * GET  /api/questionnaires/{uuid}/confirmations          suivi (gestionnaire)
 * POST /api/questionnaires/{uuid}/confirmations          {"echeance": "AAAA-MM-JJ"}
 * POST /api/questionnaires/{uuid}/confirmations/relance
 */
class QuestionnaireConfirmationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ConfirmationService $confirmations,
        private readonly ConfirmationResponsables $responsables,
        private readonly QuestionnaireResolver $questionnaires,
        private readonly QuestionnaireAccess $access,
    ) {
    }

    #[Route('/api/questionnaire/confirmations', name: 'api_questionnaire_mes_confirmations', methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('transversal', 'Toutes les demandes en cours de la personne connectée.')]
    public function mesDemandes(): JsonResponse
    {
        $user = $this->personnel();
        $brouillons = $this->em->getRepository(QuestionnaireConfirmation::class)->createQueryBuilder('c')
            ->join('c.questionnaire', 'q')
            ->where('q.status = :brouillon')->setParameter('brouillon', \QuestionnaireBundle\Enum\QuestStatutEnum::DRAFT)
            ->orderBy('c.echeance', 'ASC')
            ->getQuery()->getResult();

        $demandes = [];
        foreach ($brouillons as $confirmation) {
            $peutConfirmer = $this->responsables->peutConfirmer($user, $confirmation->getSemestre());
            if ($peutConfirmer || $this->responsables->estEnCopie($user, $confirmation->getSemestre())) {
                $demandes[] = [...$this->resume($confirmation), 'peutConfirmer' => $peutConfirmer];
            }
        }

        return new JsonResponse($demandes);
    }

    #[Route('/api/questionnaire/confirmations/{id}', name: 'api_questionnaire_confirmation', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Confirmation explicitement identifiée.', QuestionnaireConfirmation::class)]
    public function detail(int $id): JsonResponse
    {
        $confirmation = $this->charger($id);
        $user = $this->personnel();
        $peutConfirmer = $this->peutConfirmer($user, $confirmation);
        if (!$peutConfirmer
            && !$this->responsables->estEnCopie($user, $confirmation->getSemestre())
            && !$this->access->peutGerer($user, $confirmation->getQuestionnaire())) {
            throw new AccessDeniedHttpException('Cette demande ne vous concerne pas.');
        }

        return new JsonResponse([
            ...$this->resume($confirmation),
            'peutConfirmer' => $peutConfirmer && $confirmation->getQuestionnaire()->estBrouillon(),
            'commentaire' => $confirmation->getCommentaire(),
            'enseignements' => $this->confirmations->candidats($confirmation),
        ]);
    }

    #[Route('/api/questionnaire/confirmations/{id}', name: 'api_questionnaire_confirmer', requirements: ['id' => '\d+'], methods: ['PUT'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Confirmation explicitement identifiée.', QuestionnaireConfirmation::class)]
    public function confirmer(int $id, Request $request): JsonResponse
    {
        $confirmation = $this->charger($id);
        $user = $this->personnel();
        if (!$this->peutConfirmer($user, $confirmation)) {
            throw new AccessDeniedHttpException('Seul le responsable du semestre ou le chef de département confirme.');
        }
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps) || !\is_array($corps['selection'] ?? null)) {
            throw new UnprocessableEntityHttpException('Indiquez les enseignements retenus.');
        }
        $this->confirmations->confirmer($confirmation, $corps['selection'], isset($corps['commentaire']) ? mb_substr((string) $corps['commentaire'], 0, 2000) : null, $user);

        return new JsonResponse($this->resume($confirmation));
    }

    #[Route('/api/questionnaires/{uuid}/confirmations', name: 'api_questionnaire_confirmations', methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    public function suivi(string $uuid): JsonResponse
    {
        return $this->etat($this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_EDIT_QUESTIONNAIRE));
    }

    #[Route('/api/questionnaires/{uuid}/confirmations', name: 'api_questionnaire_confirmations_demander', methods: ['POST'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    public function demander(string $uuid, Request $request): JsonResponse
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_EDIT_QUESTIONNAIRE);
        $corps = json_decode($request->getContent(), true);
        $echeance = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) (\is_array($corps) ? $corps['echeance'] ?? '' : ''));
        if ($echeance === false) {
            throw new UnprocessableEntityHttpException('Indiquez une échéance (AAAA-MM-JJ).');
        }
        $this->confirmations->demander($q, $echeance, $this->personnel());

        return $this->etat($q);
    }

    #[Route('/api/questionnaires/{uuid}/confirmations/relance', name: 'api_questionnaire_confirmations_relancer', methods: ['POST'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    public function relancer(string $uuid): JsonResponse
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_EDIT_QUESTIONNAIRE);
        $this->confirmations->relancer($q, $this->personnel());

        return $this->etat($q);
    }

    private function peutConfirmer(Personnel $user, QuestionnaireConfirmation $c): bool
    {
        return $this->access->estSuperAdmin($user) || $this->responsables->peutConfirmer($user, $c->getSemestre());
    }

    private function etat(Questionnaire $q): JsonResponse
    {
        return new JsonResponse([
            'titre' => $q->getTitle(),
            'brouillon' => $q->estBrouillon(),
            'apercu' => $this->confirmations->apercu($q),
            'demandes' => array_map(fn (QuestionnaireConfirmation $c) => [
                ...$this->resume($c),
                'responsables' => array_map(static fn (Personnel $p) => $p->getDisplay(), $this->responsables->responsables($c->getSemestre())),
            ], $this->confirmations->pour($q)),
        ]);
    }

    /** @return array<string, mixed> */
    private function resume(QuestionnaireConfirmation $c): array
    {
        return [
            'id' => $c->getId(),
            'questionnaire' => $c->getQuestionnaire()->getTitle(),
            'semestre' => $c->getSemestre()->getLibelle(),
            'diplome' => $c->getSemestre()->getDiplome()?->getLibelle(),
            'echeance' => $c->getEcheance()->format('Y-m-d'),
            'confirmeeLe' => $c->getConfirmeeLe()?->format(\DateTimeInterface::ATOM),
            'confirmeePar' => $c->getConfirmeePar()?->getDisplay(),
            'forceeLe' => $c->getForceeLe()?->format(\DateTimeInterface::ATOM),
        ];
    }

    private function charger(int $id): QuestionnaireConfirmation
    {
        return $this->em->find(QuestionnaireConfirmation::class, $id) ?? throw new NotFoundHttpException('Demande introuvable.');
    }

    private function personnel(): Personnel
    {
        $user = $this->getUser();

        return $user instanceof Personnel ? $user : throw new AccessDeniedHttpException('Réservé aux personnels.');
    }
}

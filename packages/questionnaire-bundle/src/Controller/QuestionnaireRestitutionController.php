<?php

namespace QuestionnaireBundle\Controller;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireRestitution;
use QuestionnaireBundle\Enum\QuestStatutEnum;
use QuestionnaireBundle\Repository\Questionnaires\QuestionnaireInvitationRepository;
use QuestionnaireBundle\Security\QuestionnaireResolver;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\State\Provider\Questionnaire\Runtime\MesInvitationsProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Vous avez dit, nous avons fait ».
 *
 * GET /api/questionnaires/{uuid}/restitution     équipe qui publie le questionnaire : brouillon ou version publiée
 * PUT /api/questionnaires/{uuid}/restitution     {"points": [{"dit": "…", "fait": "…"}], "publier": bool}
 * GET /api/questionnaire/mes-restitutions        versions publiées des questionnaires auxquels on a été invité
 */
class QuestionnaireRestitutionController extends AbstractController
{
    private const POINTS_MAX = 20;
    private const LONGUEUR_MAX = 2000;

    public function __construct(
        private readonly QuestionnaireResolver $questionnaires,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    #[Route('/api/questionnaires/{uuid}/restitution', name: 'api_questionnaire_restitution', methods: ['GET'])]
    public function etat(string $uuid): JsonResponse
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_PUBLISH_QUESTIONNAIRE);

        return new JsonResponse($this->representation($this->trouver($q)));
    }

    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    #[Route('/api/questionnaires/{uuid}/restitution', name: 'api_questionnaire_restitution_enregistrer', methods: ['PUT'])]
    public function enregistrer(string $uuid, Request $request): JsonResponse
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_PUBLISH_QUESTIONNAIRE);
        if ($q->getStatus() !== QuestStatutEnum::CLOSED) {
            throw new ConflictHttpException('Clôturez le questionnaire avant de rédiger son retour aux répondants.');
        }
        if ($q->getPublieDepartementsLe() === null) {
            throw new ConflictHttpException('Le retour se rédige une fois les résultats publiés aux départements.');
        }
        $donnees = json_decode($request->getContent(), true);
        if (!\is_array($donnees) || !\is_array($donnees['points'] ?? null) || \count($donnees['points']) > self::POINTS_MAX) {
            throw new UnprocessableEntityHttpException(sprintf('Corps attendu : {"points": [{"dit": "…", "fait": "…"}], "publier": bool}, %d points au plus.', self::POINTS_MAX));
        }
        $publier = (bool) ($donnees['publier'] ?? false);

        $points = [];
        foreach ($donnees['points'] as $point) {
            $dit = \is_array($point) && \is_string($point['dit'] ?? null) ? trim($point['dit']) : '';
            $fait = \is_array($point) && \is_string($point['fait'] ?? null) ? trim($point['fait']) : '';
            if (mb_strlen($dit) > self::LONGUEUR_MAX || mb_strlen($fait) > self::LONGUEUR_MAX) {
                throw new UnprocessableEntityHttpException('Texte trop long.');
            }
            if ($dit === '' && $fait === '') {
                continue;
            }
            if ($publier && ($dit === '' || $fait === '')) {
                throw new UnprocessableEntityHttpException('Complétez les deux colonnes de chaque point avant de publier.');
            }
            $points[] = ['dit' => $dit, 'fait' => $fait];
        }
        if ($publier && $points === []) {
            throw new UnprocessableEntityHttpException('Ajoutez au moins un point avant de publier.');
        }

        $restitution = $this->trouver($q) ?? new QuestionnaireRestitution($q);
        $restitution->modifier($points, $publier);
        $this->em->persist($restitution);
        $this->em->flush();

        return new JsonResponse($this->representation($restitution));
    }

    #[\App\AnneeUniversitaire\ContexteAnnuel('transversal', 'Publications destinées aux personnes invitées, toutes années.')]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route('/api/questionnaire/mes-restitutions', name: 'api_questionnaire_mes_restitutions', methods: ['GET'])]
    public function mesRestitutions(QuestionnaireInvitationRepository $invitations): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof Etudiant && !$user instanceof Personnel) {
            return new JsonResponse([]);
        }
        $questionnaires = [];
        foreach ($invitations->findPourAdresses(MesInvitationsProvider::adresses($user)) as $invitation) {
            $q = $invitation->getQuestionnaire();
            $questionnaires[$q->getId()] = $q;
        }
        if ($questionnaires === []) {
            return new JsonResponse([]);
        }
        $restitutions = $this->em->getRepository(QuestionnaireRestitution::class)->createQueryBuilder('r')
            ->where('r.questionnaire IN (:questionnaires)')->setParameter('questionnaires', array_values($questionnaires))
            ->andWhere('r.publieLe IS NOT NULL')
            ->orderBy('r.publieLe', 'DESC')
            ->getQuery()->getResult();

        return new JsonResponse(array_map(static fn (QuestionnaireRestitution $r) => [
            'uuid' => $r->getQuestionnaire()->getUuidString(),
            'title' => $r->getQuestionnaire()->getTitle(),
            'publieLe' => $r->getPublieLe()?->format(\DateTimeInterface::ATOM),
            'points' => $r->getPoints(),
        ], $restitutions));
    }

    private function trouver(Questionnaire $q): ?QuestionnaireRestitution
    {
        return $this->em->getRepository(QuestionnaireRestitution::class)->findOneBy(['questionnaire' => $q]);
    }

    /** @return array{points: list<array{dit: string, fait: string}>, publieLe: ?string} */
    private function representation(?QuestionnaireRestitution $r): array
    {
        return ['points' => $r?->getPoints() ?? [], 'publieLe' => $r?->getPublieLe()?->format(\DateTimeInterface::ATOM)];
    }
}

<?php

namespace QuestionnaireBundle\Controller;

use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireAnswer;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSignalement;
use QuestionnaireBundle\Enum\QuestStatutEnum;
use QuestionnaireBundle\Security\QuestionnaireResolver;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\Moderation\ModerationService;
use QuestionnaireBundle\Services\QuestionnaireReglages;
use QuestionnaireBundle\Services\Analytics\AccesReponses;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Modération des commentaires. Le responsable qualité du département (ou un super administrateur) juge ; à défaut de
 * responsable désigné, les personnes qui publient le questionnaire.
 *
 * GET  /api/questionnaires/{uuid}/moderation                  suivi ; avec les commentaires pour qui modère (?tous=1)
 * POST /api/questionnaires/{uuid}/moderation/analyser         analyse le lot suivant (à répéter tant que restants > 0)
 * PUT  /api/questionnaires/{uuid}/moderation/commentaires/{id} {"decision": "conserve|masque|retire|a_traiter", "texte": "…"}
 * PUT  /api/questionnaires/{uuid}/publication-departements {"publie": true|false}  ouvre ou referme les résultats
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
class QuestionnaireModerationController extends AbstractController
{
    public function __construct(
        private readonly QuestionnaireResolver $questionnaires,
        private readonly ModerationService $moderation,
        private readonly AccesReponses $acces,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    #[Route('/api/questionnaires/{uuid}/moderation', name: 'api_questionnaire_moderation', methods: ['GET'])]
    public function etat(string $uuid, Request $request): JsonResponse
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_VIEW_QUESTIONNAIRE);

        return new JsonResponse($this->representation($q, $request->query->getBoolean('tous')));
    }

    #[Route('/api/questionnaires/{uuid}/moderation/analyser', name: 'api_questionnaire_moderation_analyser', methods: ['POST'])]
    public function analyser(string $uuid): JsonResponse
    {
        $q = $this->aModerer($uuid);
        if (!$this->moderation->estConfiguree()) {
            throw new ConflictHttpException('Aucun service d\'analyse n\'est configuré sur cette installation.');
        }
        $this->moderation->analyserLot($q);

        return new JsonResponse($this->representation($q));
    }

    #[Route('/api/questionnaires/{uuid}/moderation/commentaires/{id}', name: 'api_questionnaire_moderation_decider', requirements: ['id' => '[a-f0-9]{32}'], methods: ['PUT'])]
    public function decider(string $uuid, string $id, Request $request): JsonResponse
    {
        $q = $this->aModerer($uuid);
        $reponse = null;
        foreach ($this->moderation->commentaires($q) as $commentaire) {
            if (hash_equals($this->cle($commentaire), $id)) {
                $reponse = $commentaire;
            }
        }
        if ($reponse === null) {
            throw new NotFoundHttpException('Commentaire inconnu dans ce questionnaire.');
        }
        $donnees = json_decode($request->getContent(), true);
        $decision = \is_array($donnees) ? ($donnees['decision'] ?? null) : null;
        if (!\in_array($decision, [QuestionnaireSignalement::A_TRAITER, QuestionnaireSignalement::CONSERVE, QuestionnaireSignalement::MASQUE, QuestionnaireSignalement::RETIRE], true)) {
            throw new UnprocessableEntityHttpException('Décision attendue : conserve, masque, retire ou a_traiter.');
        }
        $texte = \is_string($donnees['texte'] ?? null) ? trim($donnees['texte']) : '';
        if ($decision === QuestionnaireSignalement::MASQUE && ($texte === '' || mb_strlen($texte) > 10000)) {
            throw new UnprocessableEntityHttpException('Indiquez le texte à afficher à la place du commentaire.');
        }
        $user = $this->getUser();
        $this->moderation->decider($reponse, $decision, $texte, $user instanceof Personnel ? $user : null);

        return new JsonResponse($this->representation($q));
    }

    #[Route('/api/questionnaires/{uuid}/publication-departements', name: 'api_questionnaire_publication_departements', methods: ['PUT'])]
    public function publierAuxDepartements(string $uuid, Request $request): JsonResponse
    {
        $q = $this->aModerer($uuid);
        $donnees = json_decode($request->getContent(), true);
        $publie = \is_array($donnees) ? ($donnees['publie'] ?? null) : null;
        if (!\is_bool($publie)) {
            throw new UnprocessableEntityHttpException('Indiquez « publie » : true ou false.');
        }
        if ($publie && $this->moderation->bloquePublication($q)) {
            throw new ConflictHttpException('Analysez les commentaires et traitez les signalements avant de publier les résultats.');
        }
        $q->publierAuxDepartements($publie);
        $this->em->flush();

        return new JsonResponse($this->representation($q));
    }

    /** Identifiant opaque : les numéros de réponse, consécutifs, regrouperaient les commentaires d'un même auteur. */
    private function cle(QuestionnaireAnswer $reponse): string
    {
        return substr(hash_hmac('sha256', 'moderation-'.$reponse->getId(), $this->secret), 0, 32);
    }

    private function aModerer(string $uuid): Questionnaire
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_VIEW_QUESTIONNAIRE);
        if (!$this->acces->estReferent($q)) {
            throw $this->createAccessDeniedException('La modération revient au responsable qualité.');
        }
        if ($q->getStatus() !== QuestStatutEnum::CLOSED) {
            throw new ConflictHttpException('Clôturez le questionnaire avant de modérer ses commentaires.');
        }

        return $q;
    }

    /** @return array<string, mixed> */
    private function representation(Questionnaire $q, bool $tous = false): array
    {
        $peutModerer = $this->acces->estReferent($q) && $q->getStatus() === QuestStatutEnum::CLOSED;
        $etat = [
            'configuree' => $this->moderation->estConfiguree(),
            'peutModerer' => $peutModerer,
            'cloture' => $q->getStatus() === QuestStatutEnum::CLOSED,
            'referentDesigne' => QuestionnaireReglages::responsableQualiteId($q->getDepartement()) !== null,
            'publieDepartementsLe' => $q->getPublieDepartementsLe()?->format(\DateTimeInterface::ATOM),
        ] + $this->moderation->resume($q);
        if (!$peutModerer) {
            return $etat;
        }
        $signalements = $this->moderation->signalements($q);
        $commentaires = $this->moderation->commentaires($q);
        $auSeuil = $this->moderation->sectionsAuSeuil($q, $commentaires);
        $cas = [];
        foreach ($commentaires as $r) {
            $s = $signalements[$r->getId()] ?? null;
            if ($s === null && (!$tous || !isset($auSeuil[$r->getSection()->getId()]))) {
                continue;
            }
            // Aucune information sur l'auteur : ni invitation, ni date.
            $cas[] = [
                'id' => $this->cle($r),
                'section' => $r->getSection()->getTitleSnapshot(),
                'question' => $r->getQuestion()->getLabel(),
                'original' => $r->getValue(),
                'affiche' => $r->getValeurPubliee(),
                'statut' => $s?->getStatut(),
                'categorie' => $s?->getCategorie(),
                'motif' => $s?->getMotif(),
                'proposition' => ModerationService::proposition((string) $r->getValue(), $s?->getExtraits() ?? []),
                'decidePar' => $s?->getDecidePar()?->getDisplay(),
                'decideLe' => $s?->getDecideLe()?->format(\DateTimeInterface::ATOM),
            ];
        }

        return $etat + ['cas' => $cas];
    }
}

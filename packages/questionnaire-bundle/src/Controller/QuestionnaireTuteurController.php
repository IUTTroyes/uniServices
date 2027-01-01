<?php

namespace QuestionnaireBundle\Controller;

use App\Entity\Structure\StructureSemestre;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireTuteurAcces;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireTuteurSujet;
use QuestionnaireBundle\Security\QuestionnaireResolver;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\Tuteur\TuteurService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Enquêtes aux tuteurs d'entreprise.
 *
 * GET  /api/questionnaires/{uuid}/tuteurs      couples importés (gestionnaire)
 * POST /api/questionnaires/{uuid}/tuteurs      {"semestre": id, "csv": "…"}
 * GET  /api/questionnaire-tuteur/{jeton}       page d'un tuteur : ses étudiants (public, par le lien reçu)
 */
class QuestionnaireTuteurController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TuteurService $tuteurs,
        private readonly QuestionnaireResolver $questionnaires,
        private readonly \QuestionnaireBundle\Services\ContactQualite $contact,
    ) {
    }

    #[Route('/api/questionnaires/{uuid}/tuteurs', name: 'api_questionnaire_tuteurs', methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    public function liste(string $uuid): JsonResponse
    {
        return $this->etat($this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_PUBLISH_QUESTIONNAIRE));
    }

    #[Route('/api/questionnaires/{uuid}/tuteurs', name: 'api_questionnaire_tuteurs_import', methods: ['POST'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', Questionnaire::class, 'uuid', 'uuid')]
    public function importer(string $uuid, Request $request): JsonResponse
    {
        $q = $this->questionnaires->charger($uuid, QuestionnaireVoter::CAN_PUBLISH_QUESTIONNAIRE);
        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $semestre = is_numeric($data['semestre'] ?? null) ? $this->em->find(StructureSemestre::class, (int) $data['semestre']) : null;
        $departement = $semestre?->getAnnee()?->getPn()?->getDiplome()?->getDepartement();
        if ($semestre === null || ($q->getDepartement() !== null && $departement?->getId() !== $q->getDepartement()->getId())) {
            throw new UnprocessableEntityHttpException('Choisissez un semestre du département du questionnaire.');
        }
        $csv = \is_string($data['csv'] ?? null) ? $data['csv'] : '';
        if (\strlen($csv) > 500000) {
            throw new UnprocessableEntityHttpException('Fichier trop volumineux.');
        }

        return $this->etat($q, $this->tuteurs->importer($q, $semestre, $csv));
    }

    #[Route('/api/questionnaire-tuteur/{jeton}', name: 'api_questionnaire_page_tuteur', requirements: ['jeton' => '[a-f0-9]{64}'], methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('transversal', 'Toutes les enquêtes en cours du tuteur désigné par son lien.')]
    public function page(string $jeton): JsonResponse
    {
        $acces = $this->em->getRepository(QuestionnaireTuteurAcces::class)->findOneBy(['jeton' => $jeton]);
        if ($acces === null || $acces->estExpire()) {
            throw new NotFoundHttpException('Ce lien n\'est plus valable.');
        }

        $tuteur = '';
        $demandes = [];
        foreach ($this->em->getRepository(QuestionnaireTuteurSujet::class)->findBy(['tuteurEmail' => $acces->getEmail()], ['etudiantNom' => 'ASC']) as $sujet) {
            $invitation = $sujet->getInvitation();
            if ($invitation === null) {
                continue;
            }
            $q = $sujet->getQuestionnaire();
            $tuteur = $sujet->getTuteur();
            $demandes[] = [
                'etudiant' => $sujet->getEtudiant(),
                'entreprise' => $sujet->getEntreprise(),
                'semestre' => $sujet->getSemestre()->getLibelle(),
                'departement' => $sujet->getSemestre()->getAnnee()?->getPn()?->getDiplome()?->getDepartement()?->getLibelle(),
                'questionnaire' => $q->getTitle(),
                'dateCloture' => $q->getClosingDate()?->format(\DATE_ATOM),
                'statut' => $invitation->isSubmitted() ? 'fait' : ($q->estOuvert() ? 'a_faire' : 'ferme'),
                'jeton' => $invitation->getToken(),
                'contact' => $this->contact->pour($q),
            ];
        }

        return new JsonResponse(['tuteur' => $tuteur, 'demandes' => $demandes]);
    }

    /** @param array<string, int>|null $import */
    private function etat(Questionnaire $q, ?array $import = null): JsonResponse
    {
        $sujets = $this->tuteurs->sujets($q);

        return new JsonResponse([
            'titre' => $q->getTitle(),
            'departement' => $q->getDepartement()?->getId(),
            'brouillon' => $q->estBrouillon(),
            'anonyme' => $q->estAnonyme(),
            'semestre' => $sujets === [] ? null : ['id' => $sujets[0]->getSemestre()->getId(), 'libelle' => $sujets[0]->getSemestre()->getLibelle()],
            'import' => $import,
            'couples' => array_map(static fn (QuestionnaireTuteurSujet $s) => [
                'id' => $s->getId(),
                'tuteur' => $s->getTuteur(),
                'email' => $s->getTuteurEmail(),
                'etudiant' => $s->getEtudiant(),
                'entreprise' => $s->getEntreprise(),
                'statut' => $s->getInvitation() === null ? 'a_inviter' : ($s->getInvitation()->isSubmitted() ? 'fait' : 'invite'),
            ], $sujets),
        ]);
    }
}

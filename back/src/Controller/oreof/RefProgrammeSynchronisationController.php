<?php

namespace App\Controller\oreof;

use App\AnneeUniversitaire\ContexteAnnuel;
use App\Entity\Structure\StructureDiplome;
use App\Repository\Structure\StructureDiplomeRepository;
use App\Service\OReOF\SynchroRefFormation;
use App\Utils\JsonRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;

/**
 * Importe la maquette ORéOF d'un diplôme dans le PN de l'année sélectionnée.
 * Corps : { selectedDiplome: int, oreofId?: int, simulation?: bool }. Réponse : le rapport de synchronisation.
 */
#[Route(path: '/api/oreof/ref-formation/synchronisation', name: 'oreof_programme_synchronisation', methods: ['POST'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[ContexteAnnuel('annuel', 'Travail sur la maquette ou les données de l’année demandée.')]
class RefProgrammeSynchronisationController extends AbstractController
{
    public function __invoke(
        SynchroRefFormation $synchroRefFormation,
        Request $request,
        StructureDiplomeRepository $diplomes,
    ): Response {
        $data = JsonRequest::getValuesFromString($request->getContent());
        $diplome = isset($data['selectedDiplome']) ? $diplomes->find($data['selectedDiplome']) : null;
        if ($diplome === null) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted('CAN_EDIT_DIPLOME', $diplome);

        $anneeId = (int) $request->attributes->get('_annee_universitaire_id');
        if ($anneeId === 0) {
            return new JsonResponse(['message' => 'Aucune année universitaire sélectionnée.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $rapport = $synchroRefFormation->synchroniser(
                $diplome->getId(),
                $anneeId,
                isset($data['oreofId']) && $data['oreofId'] !== '' ? (int) $data['oreofId'] : null,
                filter_var($data['simulation'] ?? false, FILTER_VALIDATE_BOOLEAN),
                // Le tronc commun d'un BUT s'écrit sur un autre diplôme : droit à vérifier à part.
                fn (StructureDiplome $troncCommun): bool => $this->isGranted('CAN_EDIT_DIPLOME', $troncCommun),
            );
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (HttpExceptionInterface $e) {
            $introuvable = $e instanceof ClientException && $e->getResponse()->getStatusCode() === 404;

            return new JsonResponse(
                ['message' => $introuvable ? 'Parcours ORéOF introuvable ou maquette non validée.' : 'ORéOF est injoignable, réessayez plus tard.'],
                $introuvable ? Response::HTTP_NOT_FOUND : Response::HTTP_BAD_GATEWAY,
            );
        }

        return new JsonResponse($rapport->toArray());
    }
}

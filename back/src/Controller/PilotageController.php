<?php

namespace App\Controller;

use App\Pilotage\AlerteRegistry;
use App\Pilotage\Controle\ControleServiceInterface;
use App\Pilotage\EtatDesTaches;
use App\Pilotage\ResultatControle;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Page de pilotage de l'installation : état des services, tâches planifiées et alertes des packages. */
#[\App\AnneeUniversitaire\ContexteAnnuel('transversal', 'Contrôles d’installation, indépendants de l’année sélectionnée.')]
#[IsGranted('SUPER_ADMIN')]
#[Route('/api/pilotage')]
class PilotageController extends AbstractController
{
    /** @param iterable<ControleServiceInterface> $controles */
    public function __construct(
        #[AutowireIterator('app.controle_service')]
        private readonly iterable $controles,
    ) {
    }

    /** Liste des contrôles : chacun est ensuite demandé séparément, pour qu'un service lent ne retarde pas la page. */
    #[Route('/services', name: 'api_pilotage_services', methods: ['GET'])]
    public function services(): JsonResponse
    {
        $services = [];
        foreach ($this->controles as $controle) {
            $services[] = ['cle' => $controle->getCle(), 'libelle' => $controle->getLibelle()];
        }

        return $this->json($services);
    }

    #[Route('/services/{cle}', name: 'api_pilotage_service', methods: ['GET'])]
    public function service(string $cle, LoggerInterface $logger): JsonResponse
    {
        foreach ($this->controles as $controle) {
            if ($controle->getCle() !== $cle) {
                continue;
            }
            try {
                $resultat = $controle->controler();
            } catch (\Throwable $e) {
                // Le détail reste dans les journaux du serveur.
                $logger->error('Contrôle de service en échec : '.$cle, ['exception' => $e]);
                $resultat = ResultatControle::erreur('Le service est injoignable ou le contrôle a échoué. Consultez les journaux du serveur.');
            }

            return $this->json(['cle' => $cle, 'libelle' => $controle->getLibelle(), 'etat' => $resultat->etat, 'message' => $resultat->message]);
        }

        throw $this->createNotFoundException('Contrôle inconnu.');
    }

    #[Route('/taches', name: 'api_pilotage_taches', methods: ['GET'])]
    public function taches(EtatDesTaches $etat): JsonResponse
    {
        return $this->json($etat->lister());
    }

    #[Route('/alertes', name: 'api_pilotage_alertes', methods: ['GET'])]
    public function alertes(AlerteRegistry $registre): JsonResponse
    {
        return $this->json($registre->collecter());
    }
}

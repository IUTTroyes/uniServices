<?php

namespace FinanceBundle\Controller;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use Doctrine\ORM\EntityManagerInterface;
use FinanceBundle\Entity\FinanceBudget;
use FinanceBundle\Security\FinanceAccess;
use FinanceBundle\Security\FinanceVoter;
use FinanceBundle\Service\FinanceBudgetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Suivi des enveloppes de l'établissement courant. Service financier : toutes les structures ; valideur ou gestionnaire
 * d'un département : ses départements ; les autres : rien.
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class FinanceBudgetController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FinanceBudgetService $budgets,
        private readonly FinanceAccess $access,
        private readonly ContexteEtablissement $contexte,
    ) {
    }

    #[Route('/api/finance/budgets', name: 'api_finance_budgets', methods: ['GET'])]
    public function budgets(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(FinanceVoter::ACCES);
        $user = $this->getUser();
        \assert($user instanceof Personnel);
        $annee = $request->query->getInt('annee') ?: (int) date('Y');
        $etablissement = $this->contexte->courant();

        $gerable = $this->budgets->peutGerer($user, $etablissement);
        $visibles = $this->access->departementsVisibles($user);
        $filtre = $etablissement !== null ? ['etablissement' => $etablissement] : [];
        $structures = [];
        foreach ($this->em->getRepository(StructureDepartement::class)->findBy($filtre, ['libelle' => 'ASC']) as $d) {
            if ($gerable || \in_array($d->getId(), $visibles, true)) $structures[] = ['type' => 'departement', 'cle' => 'd'.$d->getId(), 'structure' => $d];
        }
        if ($gerable) {
            foreach ($this->em->getRepository(StructureService::class)->findBy($filtre, ['libelle' => 'ASC']) as $s) {
                $structures[] = ['type' => 'service', 'cle' => 's'.$s->getId(), 'structure' => $s];
            }
        }

        $enveloppes = [];
        foreach ($this->em->getRepository(FinanceBudget::class)->findBy(['annee' => $annee]) as $b) {
            $enveloppes[$b->getDepartement() !== null ? 'd'.$b->getDepartement()->getId() : 's'.$b->getService()?->getId()] = $b;
        }
        $consommations = $this->budgets->consommations($annee);

        return new JsonResponse([
            'annee' => $annee,
            'gerable' => $gerable,
            'lignes' => array_map(static function (array $s) use ($enveloppes, $consommations): array {
                $budget = $enveloppes[$s['cle']] ?? null;
                $c = $consommations[$s['cle']] ?? ['engage' => 0.0, 'instruction' => 0.0];

                return [
                    'type' => $s['type'],
                    'id' => $s['structure']->getId(),
                    'libelle' => $s['structure']->getLibelle(),
                    'couleur' => $s['type'] === 'departement' ? $s['structure']->getCouleur() : null,
                    'budgetId' => $budget?->getId(),
                    'enveloppe' => $budget !== null ? (float) $budget->getMontant() : null,
                    'engage' => round($c['engage'], 2),
                    'instruction' => round($c['instruction'], 2),
                    'reste' => $budget !== null ? round((float) $budget->getMontant() - $c['engage'], 2) : null,
                ];
            }, $structures),
        ]);
    }
}

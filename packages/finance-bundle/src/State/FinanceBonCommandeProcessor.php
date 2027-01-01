<?php

namespace FinanceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Users\Personnel;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Enum\StatutCommandeEnum;
use FinanceBundle\Workflow\FinanceWorkflow;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Création et modification d'une demande d'achat (le circuit lui-même passe par FinanceTransitionController).
 *  - Les clés envoyées sont contrôlées : chaque profil ne peut modifier que les champs permis au statut actuel
 *    (FinanceWorkflow::champsModifiables) ; statut, avis, dates de visa et signataires ne s'écrivent jamais ici.
 *  - Création : le demandeur est la personne connectée, la demande part en brouillon, datée du jour.
 *  - Montants : le montant manquant (HT ou TTC) est calculé à partir du taux de TVA, sans écraser un montant saisi.
 *
 * @implements ProcessorInterface<mixed, mixed>
 */
final class FinanceBonCommandeProcessor implements ProcessorInterface
{
    /** Clés JSON-LD sans effet, tolérées dans le corps. */
    private const CLES_NEUTRES = ['@context', '@id', '@type', 'id'];

    private const LIBELLES = [
        'prestation' => 'type de prestation', 'objetDemande' => 'objet', 'montantHt' => 'montant HT', 'montantTtc' => 'montant TTC',
        'tauxTva' => 'taux de TVA', 'noteExplicative' => 'note explicative', 'centreFinancier' => 'centre financier',
        'fournisseur' => 'fournisseur', 'fournisseurPropose' => 'fournisseur proposé', 'responsable' => 'responsable',
        'commandeSurMarche' => 'commande sur marché', 'numeroBonCommande' => 'n° de bon de commande', 'dateBonCommande' => 'date du bon de commande',
        'dateLivraisonRenseignee' => 'date de livraison', 'pjSurSifac' => 'pièces jointes SIFAC', 'colisAttendu' => 'colis attendu',
        'dateArriveeFacture' => 'date de la facture', 'datePaiement' => 'date du paiement', 'factureFinale' => 'facture finale',
    ];

    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persist,
        private readonly Security $security,
        private readonly FinanceWorkflow $workflow,
        private readonly RequestStack $requests,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof FinanceBonCommande) {
            return $this->persist->process($data, $operation, $uriVariables, $context);
        }
        $user = $this->security->getUser();
        if (!$user instanceof Personnel) {
            throw new AccessDeniedHttpException();
        }

        $creation = $operation instanceof Post;
        $permis = $creation
            ? FinanceWorkflow::champsCreation()
            : $this->workflow->champsModifiables($user, $context['previous_data'] ?? $data);
        $interdits = array_values(array_diff($this->clesEnvoyees($context), $permis, self::CLES_NEUTRES));
        if ($interdits !== []) {
            throw new AccessDeniedHttpException(sprintf(
                'Vous ne pouvez pas modifier %s à ce stade de la demande.',
                implode(', ', array_map(static fn (string $c): string => '« '.$c.' »', $interdits))
            ));
        }

        if ($creation) {
            $data->setDemandeur($user)
                ->setStatut(StatutCommandeEnum::BROUILLON)
                ->setDateDemande(new \DateTime());
        }
        $data->completerMontants();
        if ($creation) {
            $data->tracer($user, 'creation', 'Création de la demande');
        } else {
            $this->controlerFacture($data);
            $modifies = array_intersect_key(self::LIBELLES, array_flip($this->clesEnvoyees($context)));
            if ($modifies !== []) {
                $data->tracer($user, 'modification', 'Modification', implode(', ', $modifies));
            }
        }

        return $this->persist->process($data, $operation, $uriVariables, $context);
    }

    /** Corrections des dates de facture : ni futur, ni paiement antérieur à la facture. */
    private function controlerFacture(FinanceBonCommande $commande): void
    {
        $aujourdhui = date('Y-m-d');
        $arrivee = $commande->getDateArriveeFacture()?->format('Y-m-d');
        $paiement = $commande->getDatePaiement()?->format('Y-m-d');
        if ($commande->getDateBonCommande()?->format('Y-m-d') > $aujourdhui) {
            throw new UnprocessableEntityHttpException('La date du bon de commande ne peut pas être dans le futur.');
        }
        if (($arrivee !== null && $arrivee > $aujourdhui) || ($paiement !== null && $paiement > $aujourdhui)) {
            throw new UnprocessableEntityHttpException('Les dates de facture et de paiement ne peuvent pas être dans le futur.');
        }
        if ($arrivee !== null && $paiement !== null && $paiement < $arrivee) {
            throw new UnprocessableEntityHttpException('Le paiement ne peut pas précéder l\'arrivée de la facture.');
        }
    }

    /** @return list<string> */
    private function clesEnvoyees(array $context): array
    {
        $requete = $context['request'] ?? $this->requests->getCurrentRequest();
        if (!$requete instanceof Request || $requete->getContent() === '') {
            return [];
        }
        $corps = json_decode($requete->getContent(), true);

        return \is_array($corps) ? array_map('strval', array_keys($corps)) : [];
    }
}

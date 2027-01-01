<?php

namespace FinanceBundle\Tests\Api;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Personnel;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Enum\StatutCommandeEnum as Statut;

/** Règles d'avis et de facture, historique, « à traiter », enveloppes et réglage des notifications. */
class FinanceSuiviApiTest extends FinanceApiTestCase
{
    private StructureDepartement $departement;
    private Personnel $demandeur;
    private Personnel $valideur;
    private Personnel $gestionnaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->departement = $this->departement();
        $this->departement->setEtablissement($this->etablissement);
        $this->demandeur = $this->personnel($this->departement, ['ROLE_FINANCE_DEMANDEUR']);
        $this->valideur = $this->personnel($this->departement, ['ROLE_FINANCE_VALIDEUR']);
        $this->gestionnaire = $this->personnel($this->departement, ['ROLE_FINANCE_MANAGER']);
        $this->em->flush();
    }

    private function action(int $id, string $action, Personnel $user, array $donnees = []): int
    {
        return $this->requete('POST', sprintf('/api/finance_bon_commandes/%d/transitions/%s', $id, $action), $user, $donnees)->getStatusCode();
    }

    private function nouvelle(Personnel $demandeur, Statut $statut, ?string $montantTtc = null): int
    {
        $departement = $this->em->find(StructureDepartement::class, $this->departement->getId());
        $commande = $this->commande($departement, $this->em->find(Personnel::class, $demandeur->getId()), $statut)->setMontantTtc($montantTtc);
        $this->em->flush();

        return (int) $commande->getId();
    }

    private function lire(int $id, ?Personnel $user = null): array
    {
        return $this->json($this->requete('GET', $this->iri('finance_bon_commandes', $id), $user ?? $this->gestionnaire));
    }

    public function testUnValideurNeDonnePasDAvisSurSaPropreDemande(): void
    {
        $id = $this->nouvelle($this->valideur, Statut::SOUMIS);
        self::assertSame(403, $this->action($id, 'avis_favorable', $this->valideur));

        $responsable = $this->personnel($this->em->find(StructureDepartement::class, $this->departement->getId()), ['ROLE_FINANCE_VALIDEUR', 'ROLE_FINANCE_MANAGER']);
        $this->em->flush();
        $id = $this->nouvelle($responsable, Statut::SOUMIS);
        self::assertSame(200, $this->action($id, 'avis_favorable', $responsable), 'le responsable financier le peut');
    }

    public function testLeRejetPuisLaReouvertureEffacentLesVisasMaisPasLHistorique(): void
    {
        $id = $this->nouvelle($this->demandeur, Statut::SOUMIS);
        self::assertSame(200, $this->action($id, 'avis_favorable', $this->valideur, ['commentaire' => 'Premier avis']));
        $commande = $this->em->find(FinanceBonCommande::class, $id);
        $commande->setNumeroBonCommande('4500000001')->setFournisseur($this->fournisseur());
        $this->em->flush();
        self::assertSame(200, $this->action($id, 'verifier', $this->gestionnaire));
        self::assertSame(200, $this->action($id, 'rejeter', $this->gestionnaire, ['commentaire' => 'Devis périmé']));
        self::assertSame(200, $this->action($id, 'reouvrir', $this->demandeur));

        $this->em->clear();
        $c = $this->em->find(FinanceBonCommande::class, $id);
        self::assertNull($c->getAvisDirecteur());
        self::assertNull($c->getDateAvisDirecteur());
        self::assertNull($c->getDateVerificationFinanciere());
        self::assertNull($c->getDateSignatureResponsable());

        $historique = $this->lire($id)['historique'];
        self::assertSame(['avis_favorable', 'verifier', 'rejeter', 'reouvrir'], array_column($historique, 'action'));
        self::assertSame('Premier avis', $historique[0]['commentaire']);
        self::assertSame('Devis périmé', $historique[2]['commentaire']);
        self::assertNotEmpty($historique[0]['auteurNom']);
    }

    public function testFactureSuivanteApresUnPaiementPartielEtDatesControlees(): void
    {
        $id = $this->nouvelle($this->demandeur, Statut::SERVICE_FAIT_CERTIFIE);
        $demain = (new \DateTime('+1 day'))->format('Y-m-d');
        self::assertSame(422, $this->action($id, 'recevoir_facture', $this->gestionnaire, ['date' => $demain]));
        self::assertSame(200, $this->action($id, 'recevoir_facture', $this->gestionnaire));
        // Le paiement passe par l'action, pas par une correction de champ.
        self::assertSame(403, $this->requete('PATCH', $this->iri('finance_bon_commandes', $id), $this->gestionnaire, ['datePaiement' => date('Y-m-d')])->getStatusCode());
        self::assertSame(200, $this->action($id, 'payer', $this->gestionnaire, ['factureFinale' => false]));
        self::assertSame(200, $this->action($id, 'recevoir_facture', $this->gestionnaire), 'facture suivante');
        self::assertSame(200, $this->action($id, 'payer', $this->gestionnaire, ['factureFinale' => true]));
        self::assertSame(403, $this->action($id, 'recevoir_facture', $this->gestionnaire), 'commande soldée');
    }

    public function testLeCumulDesReceptionsNeDepassePasLaCommande(): void
    {
        $id = $this->nouvelle($this->demandeur, Statut::COMMANDE_TRANSMISE, '120.00');
        $partielle = ['typeReception' => 'PARTIELLE', 'detailsReceptionPartielle' => 'une partie'];
        self::assertSame(422, $this->constater($id, $this->demandeur, $partielle)->getStatusCode(), 'montant requis');
        self::assertSame(422, $this->constater($id, $this->demandeur, $partielle + ['montantTtcConstate' => '500'])->getStatusCode(), 'au-delà de la commande');
    }

    public function testATraiterSuitLeRoleEtLeStatut(): void
    {
        $brouillon = $this->nouvelle($this->demandeur, Statut::BROUILLON);
        $soumise = $this->nouvelle($this->demandeur, Statut::SOUMIS);
        $aVerifier = $this->nouvelle($this->demandeur, Statut::VERIFICATION_FINANCIERE);
        $this->nouvelle($this->demandeur, Statut::CLOTURE);
        $liste = fn (Personnel $p): array => $this->ids($this->requete('GET', '/api/finance_bon_commandes?perimetre=a_traiter&itemsPerPage=100', $p));

        self::assertSame([$brouillon], $liste($this->demandeur));
        self::assertSame([$soumise], $liste($this->valideur));
        self::assertSame([$aVerifier], $liste($this->gestionnaire));
    }

    public function testEnveloppeReserveeAuServiceFinancierEtAlerte(): void
    {
        $serviceFinancier = $this->serviceFinancier();
        $this->em->flush();
        $corps = ['annee' => (int) date('Y'), 'departement' => $this->iri('structure_departements', $this->departement->getId()), 'montant' => '50.00'];

        self::assertSame(403, $this->requete('POST', '/api/finance_budgets', $this->gestionnaire, $corps)->getStatusCode(), 'gestionnaire de département');
        $reponse = $this->requete('POST', '/api/finance_budgets', $serviceFinancier, $corps);
        self::assertSame(201, $reponse->getStatusCode(), (string) $reponse->getContent());

        $id = $this->nouvelle($this->demandeur, Statut::VISA_ENGAGEMENT);
        $budget = $this->lire($id)['budget'];
        self::assertTrue($budget['depassement']);
        self::assertEquals(50, $budget['reste']);
        self::assertArrayNotHasKey('budget', $this->lire($id, $this->demandeur));

        $lignes = $this->json($this->requete('GET', '/api/finance/budgets', $this->valideur))['lignes'];
        self::assertSame([$this->departement->getId()], array_column($lignes, 'id'));
        self::assertSame([], $this->json($this->requete('GET', '/api/finance/budgets', $this->demandeur))['lignes']);
    }

    public function testLeServiceFinancierCoupeUneNotification(): void
    {
        $serviceFinancier = $this->serviceFinancier();
        $this->em->flush();
        $uri = '/api/finance/notifications/demande_a_viser';

        self::assertSame(403, $this->requete('PATCH', $uri, $this->demandeur, ['actif' => false])->getStatusCode());
        self::assertSame(200, $this->requete('PATCH', $uri, $serviceFinancier, ['actif' => false])->getStatusCode());
        $liste = $this->json($this->requete('GET', '/api/finance/notifications', $this->demandeur));
        self::assertFalse(array_column($liste, 'actif', 'type')['demande_a_viser']);
    }
}

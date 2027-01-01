<?php

namespace FinanceBundle\Tests\Api;

use FinanceBundle\Enum\StatutCommandeEnum;

/** Page d'analyse : agrégats calculés sur les seules demandes visibles. */
final class FinanceAnalyseApiTest extends FinanceApiTestCase
{
    public function testAgregatsRestreintsAuxDemandesVisibles(): void
    {
        $dept = $this->departement();
        $demandeur = $this->personnel($dept, ['ROLE_FINANCE_DEMANDEUR']);
        $autre = $this->personnel($dept, ['ROLE_FINANCE_DEMANDEUR']);
        $fournisseur = $this->fournisseur();
        $this->commande($dept, $demandeur, StatutCommandeEnum::PAYE)->setFournisseur($fournisseur)->setDateDemande(new \DateTime('2026-03-10'));
        $this->commande($dept, $demandeur, StatutCommandeEnum::SOUMIS)->setDateDemande(new \DateTime('2026-04-02'));
        $this->commande($dept, $demandeur, StatutCommandeEnum::REJETE)->setDateDemande(new \DateTime('2026-04-03'));
        $this->commande($dept, $demandeur)->setDateDemande(new \DateTime('2026-05-01'));
        $this->commande($dept, $autre, StatutCommandeEnum::PAYE)->setDateDemande(new \DateTime('2026-03-11'));
        $this->em->flush();

        $analyse = $this->json($this->requete('GET', '/api/finance_bon_commandes/analyse', $demandeur));

        self::assertSame(2026, $analyse['annee']);
        self::assertSame(3, $analyse['synthese']['demandes'], 'ni le brouillon ni la demande d’un autre');
        self::assertEquals(100, $analyse['synthese']['montantEngage']);
        self::assertEquals(100, $analyse['synthese']['montantInstruction']);
        self::assertEquals(100, $analyse['synthese']['montantPaye']);
        self::assertCount(12, $analyse['mensuel']);
        self::assertEquals(200, $analyse['structures'][0]['engage'] + $analyse['structures'][0]['instruction']);
        self::assertCount(2, $analyse['fournisseurs']);
        self::assertSame(401, $this->requete('GET', '/api/finance_bon_commandes/analyse')->getStatusCode());
        self::assertSame(0, $this->json($this->requete('GET', '/api/finance_bon_commandes/analyse?annee=2000', $demandeur))['synthese']['demandes']);
    }
}

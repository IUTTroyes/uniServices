<?php

namespace FinanceBundle\Tests\Api;

use FinanceBundle\Enum\StatutCommandeEnum;

/**
 * Tableau de bord paginé côté serveur : filtres et tris de GET /api/finance_bon_commandes et indicateurs
 * (GET /api/finance_bon_commandes/indicateurs) calculés sur les mêmes demandes, dans le périmètre de visibilité.
 */
final class FinanceTableauApiTest extends FinanceApiTestCase
{
    private const LISTE = '/api/finance_bon_commandes?itemsPerPage=100';

    public function testFiltresRechercheEtTri(): void
    {
        $a = $this->departement('Informatique');
        $b = $this->departement('Chimie');
        $demandeur = $this->personnel($a, ['ROLE_FINANCE_DEMANDEUR']);
        $collegue = $this->personnel($a, ['ROLE_FINANCE_DEMANDEUR']);
        $serviceFinancier = $this->serviceFinancier();
        $ecrans = $this->commande($a, $demandeur, StatutCommandeEnum::SOUMIS)->setObjetDemande('Écrans salle 12')->setMontantHt('300.00');
        $papier = $this->commande($a, $collegue, StatutCommandeEnum::PAYE)->setObjetDemande('Papier')->setMontantHt('50.00');
        $verrerie = $this->commande($b, null, StatutCommandeEnum::COMMANDE_VALIDEE)->setObjetDemande('Verrerie')->setMontantHt('200.00');
        $this->em->flush();
        $ids = [$ecrans->getId(), $papier->getId(), $verrerie->getId()];
        $voit = fn (string $parametres, $user = null): array => array_values(array_intersect(
            $this->ids($this->requete('GET', self::LISTE.$parametres, $user ?? $serviceFinancier)),
            $ids
        ));

        self::assertEqualsCanonicalizing($ids, $voit(''));
        self::assertSame([$ecrans->getId()], $voit('&recherche=ecrans'), 'recherche sans casse');
        self::assertSame([$ecrans->getId()], $voit('&objet=SALLE'));
        self::assertSame([$verrerie->getId()], $voit('&structure=chim'));
        self::assertSame([$papier->getId()], $voit('&statut=PAYE'));
        self::assertSame([$verrerie->getId()], $voit('&departement='.$b->getId()));
        self::assertSame([$ecrans->getId()], $voit('&reference='.$ecrans->getId()), 'numéro de demande');
        self::assertEqualsCanonicalizing([$ecrans->getId(), $verrerie->getId()], $voit('&perimetre=en_cours'));
        self::assertSame([$ecrans->getId()], $voit('&perimetre=miennes', $demandeur));
        self::assertSame([$ecrans->getId(), $verrerie->getId(), $papier->getId()], $voit('&order[montantTtc]=desc'));
        self::assertSame([$verrerie->getId(), $ecrans->getId(), $papier->getId()], $voit('&order[structure]=asc&order[montantTtc]=desc'));

        // La pagination porte sur les demandes filtrées.
        $page = $this->json($this->requete('GET', '/api/finance_bon_commandes?itemsPerPage=1&page=2&perimetre=en_cours&order[id]=asc', $serviceFinancier));
        self::assertSame(2, $page['totalItems']);
        self::assertSame($verrerie->getId(), $page['member'][0]['id']);
    }

    public function testIndicateursSurLesDemandesVisiblesEtFiltrees(): void
    {
        $a = $this->departement('A');
        $b = $this->departement('B');
        $valideurA = $this->personnel($a, ['ROLE_FINANCE_VALIDEUR']);
        $this->commande($a, null, StatutCommandeEnum::SOUMIS)->setMontantHt('100.00');
        $this->commande($a, null, StatutCommandeEnum::COMMANDE_VALIDEE)->setMontantHt('200.00');
        $this->commande($a, null, StatutCommandeEnum::BROUILLON)->setMontantHt('999.00');
        $this->commande($b, null, StatutCommandeEnum::PAYE)->setMontantHt('500.00');
        $this->em->flush();

        $indicateurs = fn (string $parametres = ''): array => $this->json($this->requete('GET', '/api/finance_bon_commandes/indicateurs'.$parametres, $valideurA));
        $tout = $indicateurs();
        self::assertSame(3, $tout['total'], 'le valideur de A ne compte pas les demandes de B');
        self::assertSame(1, $tout['enInstruction']);
        self::assertSame(1, $tout['attenteServiceFait']);
        self::assertEqualsWithDelta(200.0, $tout['montantEngage'], 0.01, 'seule la commande validée est engagée (TTC, à défaut HT)');
        self::assertSame([$a->getId()], array_column($tout['departements'], 'id'));

        self::assertSame(1, $indicateurs('?statut=SOUMIS')['total']);
        self::assertSame(3, $indicateurs('?perimetre=en_cours')['total'], 'brouillon compris, terminées exclues');
        self::assertSame(401, $this->requete('GET', '/api/finance_bon_commandes/indicateurs')->getStatusCode());
    }
}

<?php

namespace FinanceBundle\Tests\Api;

use App\Entity\Structure\StructureService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export Excel du tableau de bord : lignes reçues dans l'ordre, limitées à ce que l'utilisateur peut voir. */
final class FinanceExportApiTest extends FinanceApiTestCase
{
    private const URI = '/api/finance_bon_commandes/export-excel';

    public function testExporteLesLignesDemandeesDansLOrdreAvecLeFournisseur(): void
    {
        $dept = $this->departement();
        $demandeur = $this->personnel($dept, ['ROLE_FINANCE_DEMANDEUR']);
        $avecFournisseur = $this->commande($dept, $demandeur);
        $avecFournisseur->setFournisseur($this->fournisseur('BUREAU'));
        $service = (new StructureService())->setLibelle('Informatique');
        $this->em->persist($service);
        $avecFournisseur->setDepartement(null)->setService($service);
        $propose = $this->commande($dept, $demandeur);
        $propose->setFournisseurPropose('=HYPERLINK("http://exemple.test")');
        $this->em->flush();

        $reponse = $this->requete('POST', self::URI, $demandeur, ['ids' => [$propose->getId(), $avecFournisseur->getId()]]);
        self::assertSame(Response::HTTP_OK, $reponse->getStatusCode());
        $feuille = $this->classeur($reponse)->getActiveSheet();

        self::assertSame('Fournisseur', $feuille->getCell('E1')->getValue());
        self::assertSame($propose->getObjetDemande(), $feuille->getCell('C2')->getValue());
        self::assertSame('=HYPERLINK("http://exemple.test") (proposé)', $feuille->getCell('E2')->getValue(), 'texte saisi jamais interprété comme formule');
        self::assertSame('s', $feuille->getCell('E2')->getDataType());
        self::assertSame($avecFournisseur->getFournisseur()->getNomFournisseur(), $feuille->getCell('E3')->getValue());
        self::assertSame('Imputation', $feuille->getCell('F1')->getValue());
        self::assertSame('Informatique', $feuille->getCell('F3')->getValue());
        self::assertSame('Service', $feuille->getCell('G3')->getValue());
        self::assertSame('Département', $feuille->getCell('G2')->getValue());
        self::assertEquals(100.0, $feuille->getCell('I3')->getValue());
        self::assertNull($feuille->getCell('A4')->getValue());
    }

    public function testNExportePasCeQueLOnNePeutPasVoir(): void
    {
        $a = $this->departement('A');
        $b = $this->departement('B');
        $demandeur = $this->personnel($a, ['ROLE_FINANCE_DEMANDEUR']);
        $mienne = $this->commande($a, $demandeur);
        $autre = $this->commande($b, $this->personnel($b, ['ROLE_FINANCE_DEMANDEUR']));
        $this->em->flush();

        $reponse = $this->requete('POST', self::URI, $demandeur, ['ids' => [$autre->getId(), $mienne->getId(), 999999999]]);
        self::assertSame(Response::HTTP_OK, $reponse->getStatusCode());
        $feuille = $this->classeur($reponse)->getActiveSheet();
        self::assertSame($mienne->getObjetDemande(), $feuille->getCell('C2')->getValue());
        self::assertNull($feuille->getCell('C3')->getValue());
    }

    public function testExportParCriteresToutesPagesDansLePerimetre(): void
    {
        $a = $this->departement('A');
        $b = $this->departement('B');
        $valideur = $this->personnel($a, ['ROLE_FINANCE_VALIDEUR']);
        $petite = $this->commande($a, null)->setObjetDemande('Petite')->setMontantHt('10.00');
        $grande = $this->commande($a, null)->setObjetDemande('Grande')->setMontantHt('900.00');
        $this->commande($a, null)->setObjetDemande('Autre objet');
        $this->commande($b, null)->setObjetDemande('Petite hors périmètre');
        $this->em->flush();

        $reponse = $this->requete('POST', self::URI, $valideur, ['criteres' => ['objet' => 'e', 'order' => ['montantTtc' => 'desc']]]);
        self::assertSame(Response::HTTP_OK, $reponse->getStatusCode());
        $feuille = $this->classeur($reponse)->getActiveSheet();
        self::assertSame($grande->getObjetDemande(), $feuille->getCell('C2')->getValue());
        self::assertSame('Autre objet', $feuille->getCell('C3')->getValue(), '100 € par défaut');
        self::assertSame($petite->getObjetDemande(), $feuille->getCell('C4')->getValue());
        self::assertNull($feuille->getCell('C5')->getValue(), 'rien hors du périmètre du valideur');
    }

    public function testRequeteInvalideOuAnonyme(): void
    {
        $dept = $this->departement();
        $demandeur = $this->personnel($dept, ['ROLE_FINANCE_DEMANDEUR']);
        $this->em->flush();

        self::assertSame(401, $this->requete('POST', self::URI, null, ['ids' => [1]])->getStatusCode());
        self::assertSame(400, $this->requete('POST', self::URI, $demandeur, ['ids' => 'x'])->getStatusCode());
    }

    private function classeur(Response $reponse): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        if ($reponse instanceof StreamedResponse) {
            ob_start();
            $reponse->sendContent();
            $contenu = (string) ob_get_clean();
        } else {
            $contenu = (string) $reponse->getContent();
        }
        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($fichier, $contenu);
        try {
            return IOFactory::load($fichier);
        } finally {
            @unlink($fichier);
        }
    }
}

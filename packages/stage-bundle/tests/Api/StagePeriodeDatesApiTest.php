<?php

namespace StageBundle\Tests\Api;

use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Entity\Stages\StagePeriodeInterruption;

class StagePeriodeDatesApiTest extends StageApiTestCase
{
    public function testLaFinDeLaPeriodeDoitSuivreLeDebut(): void
    {
        [$periode, $responsable] = $this->jeu();
        $url = '/api/stage_periodes/'.$periode->getId();

        $reponse = $this->requete('PATCH', $url, $responsable, ['dateDebut' => '2027-04-05', 'dateFin' => '2027-04-01']);
        self::assertSame(422, $reponse->getStatusCode(), (string) $reponse->getContent());

        $reponse = $this->requete('PATCH', $url, $responsable, ['dateDebut' => '2027-04-05', 'dateFin' => '2027-07-02']);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
    }

    public function testLesInterruptionsNeDoiventPasRendreLaDureeMinimaleImpossible(): void
    {
        // Période du 5 avril au 25 juin 2027 (60 jours ouvrés), durée minimale de 10 semaines (50 jours).
        [$periode, $responsable] = $this->jeu();
        $url = '/api/stage_periodes/'.$periode->getId();
        $interruption = static fn (string $fin): array => ['periodesInterruption' => [['dateDebut' => '2027-05-03', 'dateFin' => $fin, 'motif' => 'Congés']]];

        $reponse = $this->requete('PATCH', $url, $responsable, $interruption('2027-05-18'));
        self::assertSame(422, $reponse->getStatusCode(), (string) $reponse->getContent());

        $reponse = $this->requete('PATCH', $url, $responsable, $interruption('2027-05-14'));
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
    }

    public function testEnregistrementDesInterruptionsEtSoutenances(): void
    {
        [$periode, $responsable] = $this->jeu();
        $id = $periode->getId();
        $url = '/api/stage_periodes/'.$id;
        $interruption = ['dateDebut' => '2027-05-03', 'dateFin' => '2027-05-07', 'motif' => 'Congés'];
        $soutenance = ['dateDebut' => '2027-06-28', 'dateFin' => '2027-06-29', 'dateRenduRapport' => '2027-06-21'];

        $reponse = $this->requete('PATCH', $url, $responsable, ['periodesInterruption' => [$interruption], 'periodesSoutenance' => [$soutenance]]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertSame('Congés', $this->json($reponse)['periodesInterruption'][0]['motif']);

        // Un second enregistrement remplace les lignes, il ne les cumule pas.
        $reponse = $this->requete('PATCH', $url, $responsable, ['periodesInterruption' => [$interruption], 'periodesSoutenance' => []]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $this->em->clear();
        $relue = $this->em->find(StagePeriode::class, $id);
        self::assertCount(1, $relue->getPeriodesInterruption());
        self::assertCount(0, $relue->getPeriodesSoutenance());

        $reponse = $this->requete('PATCH', $url, $responsable, ['periodesInterruption' => [['dateDebut' => '2027-05-07', 'dateFin' => '2027-05-03', 'motif' => '']]]);
        self::assertSame(422, $reponse->getStatusCode(), (string) $reponse->getContent());
    }

    public function testUneLigneDUneAutrePeriodeNEstPasDeplacee(): void
    {
        [$periode, $responsable] = $this->jeu();
        [$autre] = $this->jeu();
        $ligne = (new StagePeriodeInterruption())->setDateDebut(new \DateTime('2027-05-03'))->setDateFin(new \DateTime('2027-05-07'))->setMotif('Autre');
        $autre->addPeriodeInterruption($ligne);
        $this->enregistrer();
        $idLigne = $ligne->getId();
        $idAutre = $autre->getId();

        $reponse = $this->requete('PATCH', '/api/stage_periodes/'.$periode->getId(), $responsable, [
            'periodesInterruption' => [['@id' => '/api/stage_periode_interruptions/'.$idLigne, 'motif' => 'Volée']],
        ]);
        self::assertGreaterThanOrEqual(400, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertLessThan(500, $reponse->getStatusCode(), (string) $reponse->getContent());

        $this->em->clear();
        $relue = $this->em->find(StagePeriodeInterruption::class, $idLigne);
        self::assertSame($idAutre, $relue->getStagePeriode()->getId());
        self::assertSame('Autre', $relue->getMotif());
    }

    private function jeu(): array
    {
        $departement = $this->departement();
        $responsable = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $periode = $this->periode($departement, $responsable);
        $this->enregistrer();

        return [$periode, $responsable];
    }
}

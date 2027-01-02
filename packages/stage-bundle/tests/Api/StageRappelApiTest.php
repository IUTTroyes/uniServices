<?php

namespace StageBundle\Tests\Api;

use StageBundle\Enum\EtatStageEnum;

/** Rappel de recherche de stage envoyé par le responsable. */
class StageRappelApiTest extends StageApiTestCase
{
    public function testSeulLeGestionnaireRelanceUnEtudiantDeSaPeriodeSansDemande(): void
    {
        $departement = $this->departement('A');
        $gestionnaire = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $etranger = $this->personnel($this->departement('B'), ['ROLE_STAGE_MANAGER']);
        $periode = $this->periode($departement);
        $alice = $this->etudiant();
        $bob = $this->etudiant();
        $horsPeriode = $this->etudiant();
        $this->inscrire($alice, $periode);
        $this->dossier($periode, $bob, EtatStageEnum::DEPOSE);
        $this->enregistrer();
        $url = '/api/stage_periodes/'.$periode->getId().'/rappel-recherche';
        $relancer = fn ($auteur, $etudiant) => $this->requete('POST', $url, $auteur, ['etudiant' => $etudiant->getId()]);

        self::assertSame(403, $relancer($alice, $alice)->getStatusCode());
        self::assertSame(403, $relancer($etranger, $alice)->getStatusCode());
        self::assertSame(422, $relancer($gestionnaire, $horsPeriode)->getStatusCode());
        self::assertSame(409, $relancer($gestionnaire, $bob)->getStatusCode());
        $reponse = $relancer($gestionnaire, $alice);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());

        $envoyes = $this->em->getRepository(\App\Entity\Notification\Notification::class)->findBy(['etudiant' => $alice->getId()]);
        self::assertCount(1, $envoyes);
        self::assertStringContainsString('recherche de stage', (string) $envoyes[0]->getTexte());
    }
}

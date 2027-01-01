<?php

namespace StageBundle\Tests\Api;

use StageBundle\Enum\EtatStageEnum;

final class StageSuivisEnseignantsApiTest extends StageApiTestCase
{
    public function testLesSuivisSontCumulesSurLesPeriodesDuDepartementPourSonGestionnaire(): void
    {
        $departement = $this->departement();
        $autre = $this->departement('Autre');
        $s4 = $this->periode($departement);
        $s6 = $this->periode($departement);
        $ailleurs = $this->periode($autre);
        $tuteur = $this->personnel($departement);
        $gestionnaire = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $this->dossier($s4, $this->etudiant(), EtatStageEnum::DEPOSE, $tuteur);
        $this->dossier($s6, $this->etudiant(), EtatStageEnum::CONVENTION_RECUE, $tuteur);
        $this->dossier($s6, $this->etudiant(), EtatStageEnum::REFUS, $tuteur);
        $this->dossier($s4, $this->etudiant(), EtatStageEnum::VALIDE);
        $this->dossier($ailleurs, $this->etudiant(), EtatStageEnum::VALIDE, $tuteur);
        $this->enregistrer();
        $uri = '/api/stage/suivis-enseignants';

        $reponse = $this->requete('GET', $uri.'?departement='.$departement->getId(), $gestionnaire);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $synthese = $this->json($reponse);
        self::assertSame([2], array_column($synthese['enseignants'], 'total'));
        self::assertSame([1, 1], array_column($synthese['enseignants'][0]['periodes'], 'nombre'));
        self::assertSame(1, $synthese['sansTuteur']);

        self::assertSame(403, $this->requete('GET', $uri.'?departement='.$autre->getId(), $gestionnaire)->getStatusCode());
        self::assertSame(403, $this->requete('GET', $uri, $tuteur)->getStatusCode());
    }
}

<?php

namespace StageBundle\Tests\Api;

final class StageDureeApiTest extends StageApiTestCase
{
    public function testLeMemeCalculSertAuxSaisiesEtAuxPeriodesEnregistrees(): void
    {
        $alice = $this->etudiant();
        $this->enregistrer();
        $url = '/api/stage/duree?debut=2027-01-01&fin=2027-05-28';

        $bilan = $this->json($this->requete('GET', $url.'&semaines=16', $alice));
        self::assertSame(106, $bilan['jours']);
        self::assertTrue($bilan['gratificationObligatoire']);
        self::assertNull($bilan['alerteMinimum']);
        self::assertNull($bilan['alerteMaximum']);

        // Une semaine d'interruption saisie, pas encore enregistrée.
        $bilan = $this->json($this->requete('GET', $url.'&semaines=22&interruptions[]=2027-02-01_2027-02-07', $alice));
        self::assertSame(101, $bilan['jours']);
        self::assertNotNull($bilan['alerteMinimum']);

        self::assertNotNull($this->json($this->requete('GET', '/api/stage/duree?debut=2027-01-01&fin=2027-08-31', $alice))['alerteMaximum']);
        self::assertSame(422, $this->requete('GET', '/api/stage/duree?debut=2027-01-01&fin=9999-01-01', $alice)->getStatusCode());
        self::assertContains($this->requete('GET', $url)->getStatusCode(), [401, 403]);
    }
}

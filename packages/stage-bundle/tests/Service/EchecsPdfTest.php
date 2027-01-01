<?php

namespace StageBundle\Tests\Service;

use PHPUnit\Framework\TestCase;
use StageBundle\Pilotage\EchecsPdfAlerte;
use StageBundle\Service\EchecsPdf;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class EchecsPdfTest extends TestCase
{
    public function testUnEchecRemonteAuPilotageSansDetailTechnique(): void
    {
        $echecs = new EchecsPdf(new ArrayAdapter());
        $alerte = new EchecsPdfAlerte($echecs);
        self::assertSame([], iterator_to_array($alerte->getAlertes()));

        $echecs->signaler('Avenant', 12);

        $alertes = iterator_to_array($alerte->getAlertes());
        self::assertCount(1, $alertes);
        self::assertStringContainsString('Avenant, dossier n° 12', $alertes[0]->elements[0]);
    }
}

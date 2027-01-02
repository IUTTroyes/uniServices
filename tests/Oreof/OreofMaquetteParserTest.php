<?php

declare(strict_types=1);

namespace App\Tests\Oreof;

use App\Service\OReOF\OreofMaquetteParser;
use PHPUnit\Framework\TestCase;

final class OreofMaquetteParserTest extends TestCase
{
    private function maquette(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/maquette_but_reduite.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testAplatitSemestresUesEtEnseignements(): void
    {
        $r = OreofMaquetteParser::parse($this->maquette());

        self::assertCount(2, $r['semestres']);
        self::assertSame(1, $r['semestres'][0]['ordre']);
        self::assertCount(2, $r['semestres'][0]['ues']);

        $ue = $r['semestres'][0]['ues'][0];
        self::assertSame('UE 1.1 (Réaliser)', $ue['libelleOrdre']);
        self::assertSame('Réaliser', $ue['competence']);
        self::assertSame(5.0, $ue['ects']);

        $ec = $ue['ecs'][0];
        self::assertSame('R1.01', $ec['sigle']);
        self::assertSame(42.0, $ec['coefficient'], 'le champ « ects » d’un EC ORéOF est son coefficient dans l’UE');
        self::assertSame(['CM' => 2.0, 'TD' => 10.0, 'TP' => 4.5], $ec['volumes']);
        self::assertSame(['AC11.03'], $ec['acs']);
    }

    public function testUnMemeEnseignementPeutServirPlusieursUeAvecDesCoefficientsDifferents(): void
    {
        $r = OreofMaquetteParser::parse($this->maquette());

        self::assertSame(42.0, $r['semestres'][0]['ues'][0]['ecs'][0]['coefficient']);
        self::assertSame(24.0, $r['semestres'][0]['ues'][1]['ecs'][0]['coefficient']);
    }

    public function testSignaleLesElementsInattendusSansEchouer(): void
    {
        $r = OreofMaquetteParser::parse($this->maquette());

        self::assertCount(1, $r['avertissements']);
        self::assertStringContainsString('??', $r['avertissements'][0]);
        self::assertCount(1, $r['semestres'][0]['ues'][1]['ecs']);
    }

    public function testTransmetLesMcccTellesQuellesEtNullSiAbsentes(): void
    {
        $ues = OreofMaquetteParser::parse($this->maquette())['semestres'][0]['ues'];

        self::assertSame(['evaluations' => [['ordre' => 1, 'type' => 'examen', 'poids' => 100]]], $ues[0]['ecs'][0]['mccc']);
        self::assertNull($ues[0]['ecs'][1]['mccc']);
    }

    public function testMaquetteVideDonneAucunSemestre(): void
    {
        self::assertSame([], OreofMaquetteParser::parse([])['semestres']);
    }
}

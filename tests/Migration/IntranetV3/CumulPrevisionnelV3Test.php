<?php

declare(strict_types=1);

namespace Tests\Migration\IntranetV3;

use App\Migration\IntranetV3\Scolarite\CumulPrevisionnelV3;
use PHPUnit\Framework\TestCase;

final class CumulPrevisionnelV3Test extends TestCase
{
    public function testUneLigneStockeLeTotalDeTousSesGroupes(): void
    {
        $cumul = CumulPrevisionnelV3::cumuler([$this->ligne(td: [10, 4])]);

        self::assertSame(40.0, $cumul['heures']['TD']);
        self::assertSame(4, $cumul['groupes']['TD']);
        self::assertFalse($cumul['referent']);
    }

    public function testLesLignesIdentiquesSAdditionnent(): void
    {
        $cumul = CumulPrevisionnelV3::cumuler(array_fill(0, 3, $this->ligne(tp: [5, 3])));

        self::assertSame(45.0, $cumul['heures']['TP']);
        self::assertSame(3, $cumul['groupes']['TP']);
    }

    public function testDesGroupesDifferentsAMemesHeuresSAdditionnent(): void
    {
        $cumul = CumulPrevisionnelV3::cumuler([$this->ligne(td: [10, 2]), $this->ligne(td: [10, 1], referent: true)]);

        self::assertSame(30.0, $cumul['heures']['TD']);
        self::assertSame(3, $cumul['groupes']['TD']);
        self::assertTrue($cumul['referent']);
    }

    public function testDesLignesHeterogenesConserventLeTotal(): void
    {
        $cumul = CumulPrevisionnelV3::cumuler([$this->ligne(tp: [4, 3]), $this->ligne(tp: [2, 1]), $this->ligne(cm: [6, 1])]);

        self::assertSame(14.0, $cumul['heures']['TP']);
        self::assertSame(3, $cumul['groupes']['TP']);
        self::assertSame(6.0, $cumul['heures']['CM']);
        self::assertSame(1, $cumul['groupes']['CM']);
        self::assertSame(0, $cumul['groupes']['TD']);
    }

    /** @return array<string, mixed> */
    private function ligne(array $cm = [0, 0], array $td = [0, 0], array $tp = [0, 0], bool $referent = false): array
    {
        return [
            'referent' => (int) $referent,
            'nb_hcm' => $cm[0], 'nb_gr_cm' => $cm[1],
            'nb_htd' => $td[0], 'nb_gr_td' => $td[1],
            'nb_htp' => $tp[0], 'nb_gr_tp' => $tp[1],
        ];
    }
}

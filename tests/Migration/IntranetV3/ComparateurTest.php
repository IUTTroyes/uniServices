<?php

declare(strict_types=1);

namespace Tests\Migration\IntranetV3;

use App\Migration\IntranetV3\Rapprochement\Comparateur;
use PHPUnit\Framework\TestCase;

final class ComparateurTest extends TestCase
{
    public function testLesAbsencesEtLesValeursDifferentesSontSignalees(): void
    {
        $resultat = Comparateur::comparer(
            'Notes',
            ['1' => ['note' => 12.5, 'statut' => 'present'], '2' => ['note' => 8.0, 'statut' => 'present'], '3' => ['note' => 10.0, 'statut' => 'present']],
            ['1' => ['note' => '12.5000001', 'statut' => 'present'], '2' => ['note' => 9.0, 'statut' => 'present']],
            static fn (string $cle): string => 'motif '.$cle,
        );

        self::assertFalse($resultat->estConforme());
        self::assertSame(1, $resultat->conformes);
        self::assertSame(1, $resultat->nbDifferents());
        self::assertSame([['cle' => '3', 'motif' => 'motif 3']], $resultat->absents);
        self::assertSame([['cle' => '2', 'champ' => 'note', 'v3' => 8.0, 'v4' => 9.0]], $resultat->differences);
    }

    public function testUneValeurNulleNEstPasUnZero(): void
    {
        $resultat = Comparateur::comparer('Notes', ['1' => ['note' => null]], ['1' => ['note' => 0.0]], static fn (): string => '');

        self::assertFalse($resultat->estConforme());
    }
}

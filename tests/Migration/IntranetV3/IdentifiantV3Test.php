<?php

declare(strict_types=1);

namespace Tests\Migration\IntranetV3;

use App\Migration\IntranetV3\IdentifiantV3;
use PHPUnit\Framework\TestCase;

final class IdentifiantV3Test extends TestCase
{
    public function testUnImportRelanceRetrouveLeMemeIdentifiant(): void
    {
        // Valeur figée : la changer dupliquerait les données déjà importées.
        self::assertSame('24866daf-2f3d-5d67-a8a0-095bf5a34892', IdentifiantV3::uuid('absence', 138581)->toRfc4122());
        self::assertTrue(IdentifiantV3::uuid('absence', 138581)->equals(IdentifiantV3::uuid('absence', 138581)));
    }

    public function testDeuxLignesNePartagentJamaisUnIdentifiant(): void
    {
        $identifiants = [
            IdentifiantV3::uuid('absence', 138581),
            IdentifiantV3::uuid('absence', 138612),
            IdentifiantV3::uuid('note', 138581),
        ];

        self::assertCount(3, array_unique(array_map(strval(...), $identifiants)));
    }
}

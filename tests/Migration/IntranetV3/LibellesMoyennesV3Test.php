<?php

declare(strict_types=1);

namespace Tests\Migration\IntranetV3;

use App\Migration\IntranetV3\Scolarite\LibellesMoyennesV3;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class LibellesMoyennesV3Test extends TestCase
{
    private LibellesMoyennesV3 $libelles;

    protected function setUp(): void
    {
        $source = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ([
            'CREATE TABLE matiere (id INTEGER, code_matiere TEXT, code_element TEXT, libelle TEXT)',
            'CREATE TABLE apc_ressource (id INTEGER, code_matiere TEXT, code_element TEXT, libelle TEXT)',
            'CREATE TABLE apc_sae (id INTEGER, code_matiere TEXT, code_element TEXT, libelle TEXT)',
            'CREATE TABLE ue (id INTEGER, code_element TEXT, libelle TEXT, numero_ue INTEGER)',
            "INSERT INTO matiere VALUES (232, 'M1101', NULL, 'Anglais')",
            "INSERT INTO apc_ressource VALUES (725, 'R1.01', 'ELT1', 'Communication')",
            "INSERT INTO apc_sae VALUES (326, '', 'ELT2', 'Portail')",
            "INSERT INTO ue VALUES (547, 'UE11', 'Comprendre', 1)",
        ] as $sql) {
            $source->executeStatement($sql);
        }
        $this->libelles = new LibellesMoyennesV3($source);
    }

    public function testChaqueCleDEnseignementEstNommee(): void
    {
        $moyennes = $this->libelles->enseignements([
            'ressource_725' => ['moyenne' => 18, 'rang' => -1],
            'sae_326' => ['moyenne' => 14.5],
            232 => ['moyenne' => 16],
        ]);

        self::assertSame(
            ['moyenne' => 18, 'rang' => -1, 'type' => 'ressource', 'oldId' => 725, 'code' => 'R1.01', 'libelle' => 'Communication'],
            $moyennes['ressource_725'],
        );
        self::assertSame('ELT2', $moyennes['sae_326']['code']);
        self::assertSame('matiere', $moyennes[232]['type']);
        self::assertSame('Anglais', $moyennes[232]['libelle']);
    }

    public function testUneUeEstNommeeAvecSonNumero(): void
    {
        $moyennes = $this->libelles->ues([547 => ['moyenne' => 14.7, 'decision' => 'V']]);

        self::assertSame(
            ['moyenne' => 14.7, 'decision' => 'V', 'type' => 'ue', 'oldId' => 547, 'code' => 'UE11', 'libelle' => 'Comprendre', 'numero' => 1],
            $moyennes[547],
        );
    }

    public function testUneReferenceDisparueConserveSaMoyenne(): void
    {
        self::assertSame(
            ['sae_999' => ['moyenne' => 12, 'type' => 'sae', 'oldId' => 999]],
            $this->libelles->enseignements(['sae_999' => ['moyenne' => 12]]),
        );
        self::assertNull($this->libelles->ues(null));
    }
}

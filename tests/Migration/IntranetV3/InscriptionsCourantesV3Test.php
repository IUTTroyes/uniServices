<?php

declare(strict_types=1);

namespace Tests\Migration\IntranetV3;

use App\Migration\IntranetV3\Scolarite\InscriptionsCourantesV3;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class InscriptionsCourantesV3Test extends TestCase
{
    private Connection $source;

    protected function setUp(): void
    {
        $this->source = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ([
            'CREATE TABLE annee_universitaire (id INTEGER, annee INTEGER, active INTEGER)',
            'CREATE TABLE semestre (id INTEGER, actif INTEGER)',
            'CREATE TABLE etudiant (id INTEGER, semestre_id INTEGER, annee_sortie INTEGER)',
            'CREATE TABLE etudiant_semestre_annee (etudiant_id INTEGER, semestre_id INTEGER, annee_universitaire_id INTEGER)',
            'CREATE TABLE scolarite (id INTEGER, etudiant_id INTEGER, semestre_id INTEGER, annee_universitaire_id INTEGER, ordre INTEGER, moyenne REAL, nb_absences INTEGER, commentaire TEXT, diffuse INTEGER)',
            'INSERT INTO annee_universitaire VALUES (8, 2025, 0), (9, 2026, 1)',
            'INSERT INTO semestre VALUES (1, 1), (3, 1), (4, 0)',
        ] as $sql) {
            $this->source->executeStatement($sql);
        }
    }

    public function testLaLiaisonDeLAnneePrimeSurLaFicheEtudiant(): void
    {
        $this->source->executeStatement('INSERT INTO etudiant VALUES (10, 1, 0), (11, 1, 0)');
        // L'étudiant 11 n'a qu'une liaison d'une autre année et une sur un semestre inactif.
        $this->source->executeStatement('INSERT INTO etudiant_semestre_annee VALUES (10, 3, 9), (11, 3, 8), (11, 4, 9)');

        self::assertSame(
            [[10, 3, 'etudiant_semestre_annee'], [11, 1, 'etudiant.semestre_id']],
            $this->inscriptions(),
        );
    }

    public function testNiLesSortantsNiLesSemestresInactifsNeSontInscritsDepuisLaFiche(): void
    {
        $this->source->executeStatement('INSERT INTO etudiant VALUES (10, 1, 2025), (11, 4, 0), (12, NULL, 0)');

        self::assertSame([], $this->inscriptions());
    }

    public function testUneLigneScolariteExistanteNEstPasDoublee(): void
    {
        $this->source->executeStatement('INSERT INTO etudiant VALUES (10, 1, 0), (11, 3, 0)');
        $this->source->executeStatement('INSERT INTO scolarite VALUES (100, 10, 1, 9, 2, 12.5, 3, NULL, 1), (101, 11, 1, 8, 4, 11, 0, NULL, 1)');

        $lignes = $this->source->fetchAllAssociative(sprintf(
            'SELECT id, etudiant_id, semestre_id, annee_universitaire_id, ordre, moyenne FROM (%s) l ORDER BY etudiant_id, annee_universitaire_id',
            InscriptionsCourantesV3::lignesScolariteSql(),
        ));

        self::assertSame(
            [[100, 10, 1, 9, 2, 12.5], [101, 11, 1, 8, 4, 11.0], [null, 11, 3, 9, 5, null]],
            array_map(array_values(...), $lignes),
        );
    }

    /** @return list<array{int, int, string}> */
    private function inscriptions(): array
    {
        return array_map(
            static fn (array $ligne): array => [$ligne['etudiant_id'], $ligne['semestre_id'], $ligne['origine']],
            $this->source->fetchAllAssociative(sprintf('SELECT * FROM (%s) i ORDER BY etudiant_id', InscriptionsCourantesV3::SQL)),
        );
    }
}

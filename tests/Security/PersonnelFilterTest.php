<?php

namespace App\Tests\Security;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Entity\Users\Personnel;
use App\Enum\CategoriePersonnelEnum;
use App\Filter\PersonnelFilter;
use App\Service\Enseignement\AffectationsEnseignement;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use IntranetBundle\Service\Previsionnel\AffectationsPrevisionnel;
use PHPUnit\Framework\TestCase;

/** Filtres enseignant / biatss de /api/personnels combinés au filtre departement. */
final class PersonnelFilterTest extends TestCase
{
    /** @param array<string, mixed> $filtres */
    private function filtrer(array $filtres): QueryBuilder
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $queryBuilder = (new QueryBuilder($em))
            ->select('o')
            ->from(Personnel::class, 'o');
        (new PersonnelFilter(new AffectationsEnseignement([new AffectationsPrevisionnel($em)])))->apply($queryBuilder, new QueryNameGenerator(), Personnel::class, null, ['filters' => $filtres]);

        return $queryBuilder;
    }

    private function parametre(QueryBuilder $queryBuilder, string $nom): mixed
    {
        return $queryBuilder->getParameter($nom)?->getValue();
    }

    public function testEnseignantDansUnDepartementResteLimiteAuxMembresDuDepartement(): void
    {
        $queryBuilder = $this->filtrer(['departement' => 7, 'enseignant' => 'true']);
        $dql = $queryBuilder->getDQL();

        // Appartenance au département par StructureDepartementPersonnel.
        self::assertStringContainsString('o.departementsPersonnel', $dql);
        self::assertStringContainsString('.id = :departement', $dql);
        self::assertSame(7, $this->parametre($queryBuilder, 'departement'));
        // Puis la règle du rôle calculé : catégorie Enseignant ou prévisionnel sur l'année active.
        self::assertMatchesRegularExpression('/o\.categorie = :categorie\w* OR o\.id IN \(SELECT .+\.actif = true\)/', $dql);
        self::assertStringContainsString(' AND ', $dql);
    }

    public function testBiatssDansUnDepartementResteLimiteAuxMembresDuDepartement(): void
    {
        $queryBuilder = $this->filtrer(['departement' => 7, 'biatss' => 'true']);
        $dql = $queryBuilder->getDQL();

        self::assertStringContainsString('.id = :departement', $dql);
        self::assertMatchesRegularExpression('/o\.categorie = :categorie\w*/', $dql);
        self::assertStringNotContainsString('EXISTS', $dql);
        self::assertContains(CategoriePersonnelEnum::BIATSS->value, array_map(
            static fn ($parametre) => $parametre->getValue(),
            $queryBuilder->getParameters()->toArray(),
        ));
    }

    public function testFiltreFauxNeRestreintPas(): void
    {
        self::assertStringNotContainsString('categorie', $this->filtrer(['enseignant' => 'false', 'biatss' => '0'])->getDQL());
    }
}

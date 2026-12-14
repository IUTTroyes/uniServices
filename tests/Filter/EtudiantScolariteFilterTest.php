<?php

declare(strict_types=1);

namespace App\Tests\Filter;

use ApiPlatform\Doctrine\Orm\Extension\OrderExtension;
use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Filter\EtudiantScolariteFilter;
use App\State\Provider\Etudiant\EtudiantCountProvider;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

final class EtudiantScolariteFilterTest extends TestCase
{
    private function createQueryBuilder(): QueryBuilder
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getExpressionBuilder')->willReturn(new Expr());

        $qb = new QueryBuilder($em);
        $qb->select('o')->from(EtudiantScolarite::class, 'o');

        return $qb;
    }

    public function testEnFormationTrueFiltreSurAnneeSortieZero(): void
    {
        $filter = new EtudiantScolariteFilter();
        $qb = $this->createQueryBuilder();
        $qng = new QueryNameGenerator();

        $filter->apply($qb, $qng, EtudiantScolarite::class, null, [
            'filters' => [
                'enFormation' => true,
            ],
        ]);

        $dql = $qb->getDQL();
        self::assertStringContainsString('INNER JOIN o.etudiant etudiant_a1', $dql);
        self::assertStringContainsString('etudiant_a1.annee_sortie = 0', $dql);
    }

    public function testEnFormationFalseNeFiltrePasSurAnneeSortie(): void
    {
        $filter = new EtudiantScolariteFilter();
        $qb = $this->createQueryBuilder();
        $qng = new QueryNameGenerator();

        $filter->apply($qb, $qng, EtudiantScolarite::class, null, [
            'filters' => [
                'enFormation' => false,
            ],
        ]);

        $dql = $qb->getDQL();
        self::assertStringNotContainsString('annee_sortie', $dql);
    }

    public function testEnFormationEtNomReutilisentLaMemeJointureEtudiant(): void
    {
        $filter = new EtudiantScolariteFilter();
        $qb = $this->createQueryBuilder();
        $qng = new QueryNameGenerator();

        $filter->apply($qb, $qng, EtudiantScolarite::class, null, [
            'filters' => [
                'nom' => 'Dupont',
                'enFormation' => 'true',
            ],
        ]);

        $dql = $qb->getDQL();
        self::assertSame(1, substr_count($dql, 'o.etudiant'));
        self::assertStringContainsString('etudiant_a1.annee_sortie = 0', $dql);
        self::assertStringContainsString('LOWER(etudiant_a1.nom) LIKE LOWER(', $dql);
    }

    public function testAnneeSortieFiltreSurAnneeDonnee(): void
    {
        $filter = new EtudiantScolariteFilter();
        $qb = $this->createQueryBuilder();
        $qng = new QueryNameGenerator();

        $filter->apply($qb, $qng, EtudiantScolarite::class, null, [
            'filters' => [
                'anneeSortie' => '2025',
            ],
        ]);

        $dql = $qb->getDQL();
        self::assertStringContainsString('etudiant_a1.annee_sortie = :anneeSortie_p1', $dql);
        self::assertSame(2025, $qb->getParameter('anneeSortie_p1')?->getValue());
    }

    public function testCountProviderPropageLesParametersDeLOperation(): void
    {
        $parameters = new Parameters([
            'enFormation' => (new QueryParameter(key: 'enFormation', filter: EtudiantScolariteFilter::class))->setValue(true),
        ]);

        $operation = (new Get(class: EtudiantScolarite::class))
            ->withParameters($parameters);

        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([]);

        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('getQuery')->willReturn($query);

        $repository = $this->createMock(EntityRepository::class);
        $repository->method('createQueryBuilder')->willReturn($qb);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        $capturedOperation = null;
        $extension = new class ($capturedOperation) implements QueryCollectionExtensionInterface {
            public function __construct(private mixed &$capturedOperation)
            {
            }

            public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
            {
                $this->capturedOperation = $operation;
            }
        };

        $metadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $collectionProvider = new CollectionProvider($metadataFactory, $registry, [$extension]);

        $provider = new EtudiantCountProvider($collectionProvider);
        $result = $provider->provide($operation);

        self::assertSame(['total' => 0], $result);
        self::assertInstanceOf(GetCollection::class, $capturedOperation);
        self::assertSame($parameters, $capturedOperation->getParameters());
    }

    public function testTriParDefautSurNomEtPrenom(): void
    {
        $reflection = new \ReflectionClass(EtudiantScolarite::class);
        $attributes = $reflection->getAttributes(ApiResource::class);
        self::assertCount(1, $attributes);

        /** @var ApiResource $apiResource */
        $apiResource = $attributes[0]->newInstance();
        self::assertSame(['etudiant.nom' => 'ASC', 'etudiant.prenom' => 'ASC'], $apiResource->getOrder());

        $metadata = new ClassMetadata(EtudiantScolarite::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getExpressionBuilder')->willReturn(new Expr());
        $em->method('getClassMetadata')->with(EtudiantScolarite::class)->willReturn($metadata);

        $qb = new QueryBuilder($em);
        $qb->select('o')->from(EtudiantScolarite::class, 'o');
        $qng = new QueryNameGenerator();

        $filter = new EtudiantScolariteFilter();
        $filter->apply($qb, $qng, EtudiantScolarite::class, null, [
            'filters' => ['enFormation' => true],
        ]);

        $operation = (new GetCollection(class: EtudiantScolarite::class))
            ->withOrder($apiResource->getOrder());

        (new OrderExtension())->applyToCollection($qb, $qng, EtudiantScolarite::class, $operation);

        $dql = $qb->getDQL();
        self::assertSame(1, substr_count($dql, 'o.etudiant'));
        self::assertStringContainsString('ORDER BY etudiant_a1.nom ASC, etudiant_a1.prenom ASC', $dql);
    }
}

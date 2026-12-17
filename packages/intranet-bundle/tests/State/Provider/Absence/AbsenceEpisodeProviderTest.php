<?php

declare(strict_types=1);

namespace IntranetBundle\Tests\State\Provider\Absence;

use ApiPlatform\Doctrine\Orm\Extension\QueryResultCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\State\Pagination\ArrayPaginator;
use ApiPlatform\State\Pagination\Pagination;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\State\Provider\Absence\AbsenceEpisodeProvider;
use PHPUnit\Framework\TestCase;

final class AbsenceEpisodeProviderTest extends TestCase
{
    /**
     * @param EtudiantAbsence[] $absences
     */
    private function createProvider(array $absences): AbsenceEpisodeProvider
    {
        $qb = $this->createMock(QueryBuilder::class);
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('createQueryBuilder')->willReturn($qb);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(EtudiantAbsence::class)->willReturn($repository);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->with(EtudiantAbsence::class)->willReturn($em);

        $resourceMetadataFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);

        $extension = new class($absences) implements QueryResultCollectionExtensionInterface {
            /** @param EtudiantAbsence[] $absences */
            public function __construct(private readonly array $absences)
            {
            }

            public function applyToCollection(
                QueryBuilder $queryBuilder,
                QueryNameGeneratorInterface $queryNameGenerator,
                string $resourceClass,
                ?Operation $operation = null,
                array $context = [],
            ): void {
            }

            public function supportsResult(string $resourceClass, ?Operation $operation = null, array $context = []): bool
            {
                return true;
            }

            public function getResult(QueryBuilder $queryBuilder, ?string $resourceClass = null, ?Operation $operation = null, array $context = []): iterable
            {
                return $this->absences;
            }
        };

        $collectionProvider = new CollectionProvider(
            $resourceMetadataFactory,
            $registry,
            [$extension],
        );

        $pagination = new Pagination([
            'enabled' => true,
            'client_enabled' => true,
            'client_items_per_page' => true,
            'items_per_page' => 30,
        ]);

        return new AbsenceEpisodeProvider($collectionProvider, $pagination);
    }

    /**
     * @return EtudiantAbsence[]
     */
    private function createDistinctEpisodes(int $count): array
    {
        $scolariteSemestre = $this->createMock(EtudiantScolariteSemestre::class);
        $scolariteSemestre->method('getId')->willReturn(1);

        $absences = [];
        $baseDate = new \DateTimeImmutable('2025-09-01 08:00:00');
        for ($i = 0; $i < $count; ++$i) {
            $absence = new EtudiantAbsence();
            $absence->setScolariteSemestre($scolariteSemestre);
            // Espacer de 3 jours pour former des épisodes distincts
            $absence->setLegacyContext([
                'dateHeure' => $baseDate->modify('+' . ($i * 3) . ' days')->format(\DATE_ATOM),
            ]);
            $absences[] = $absence;
        }

        return $absences;
    }

    public function testProvideRetourneUnPaginatorAvecTotalItemsReelEtPageDemandee(): void
    {
        $provider = $this->createProvider($this->createDistinctEpisodes(65));
        $operation = new GetCollection(class: EtudiantAbsence::class);

        $result = $provider->provide($operation, [], [
            'filters' => [
                'itemsPerPage' => '50',
                'page' => '2',
            ],
        ]);

        self::assertInstanceOf(ArrayPaginator::class, $result);
        self::assertSame(65.0, $result->getTotalItems());
        self::assertSame(50.0, $result->getItemsPerPage());
        self::assertSame(2.0, $result->getCurrentPage());
        self::assertCount(15, iterator_to_array($result));
    }

    public function testProvideRetourneUnTableauCompletQuandPaginationDesactivee(): void
    {
        $provider = $this->createProvider($this->createDistinctEpisodes(65));
        $operation = new GetCollection(class: EtudiantAbsence::class);

        $result = $provider->provide($operation, [], [
            'filters' => [
                'pagination' => 'false',
            ],
        ]);

        self::assertIsArray($result);
        self::assertCount(65, $result);
    }

    public function testProvideRespectePaginationEnabledFalseSurOperation(): void
    {
        $provider = $this->createProvider($this->createDistinctEpisodes(12));
        $operation = new GetCollection(class: EtudiantAbsence::class, paginationEnabled: false);

        $result = $provider->provide($operation, [], [
            'filters' => [
                'itemsPerPage' => '5',
                'page' => '1',
            ],
        ]);

        self::assertIsArray($result);
        self::assertCount(12, $result);
    }

    public function testProvideExposeGroupesTdEtTpTriesParTypeEtLibelle(): void
    {
        $groupeCm = new \App\Entity\Structure\StructureGroupe();
        $groupeCm->setLibelle('CM Promo');
        $groupeCm->setType(\App\Enum\TypeGroupeEnum::TYPE_GROUPE_CM);

        $groupeTp = new \App\Entity\Structure\StructureGroupe();
        $groupeTp->setLibelle('TP B');
        $groupeTp->setType(\App\Enum\TypeGroupeEnum::TYPE_GROUPE_TP);

        $groupeTd = new \App\Entity\Structure\StructureGroupe();
        $groupeTd->setLibelle('TD AB');
        $groupeTd->setType(\App\Enum\TypeGroupeEnum::TYPE_GROUPE_TD);

        $scolariteSemestre = new EtudiantScolariteSemestre();
        (new \ReflectionProperty($scolariteSemestre, 'id'))->setValue($scolariteSemestre, 42);
        $scolariteSemestre->addGroupe($groupeCm);
        $scolariteSemestre->addGroupe($groupeTp);
        $scolariteSemestre->addGroupe($groupeTd);

        $absence = new EtudiantAbsence();
        $absence->setScolariteSemestre($scolariteSemestre);
        $absence->setLegacyContext(['dateHeure' => '2025-10-01T08:00:00+00:00']);

        $provider = $this->createProvider([$absence]);
        $operation = new GetCollection(class: EtudiantAbsence::class, paginationEnabled: false);

        $result = $provider->provide($operation);

        self::assertIsArray($result);
        self::assertCount(1, $result);
        self::assertSame([
            ['id' => null, 'libelle' => 'TD AB', 'type' => 'TD'],
            ['id' => null, 'libelle' => 'TP B', 'type' => 'TP'],
        ], $result[0]['groupes']);
    }
}

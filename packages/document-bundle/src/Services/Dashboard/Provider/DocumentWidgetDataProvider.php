<?php

namespace DocumentBundle\Services\Dashboard\Provider;

use App\Domain\Dashboard\WidgetDataProviderInterface;
use App\Domain\Dashboard\DashboardContext;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use DocumentBundle\Repository\DocumentCategoryRepository;
use DocumentBundle\Repository\DocumentRepository;
use Doctrine\ORM\QueryBuilder;
use DocumentBundle\Entity\Document;
use DocumentBundle\Filter\DocumentListeFilter;
use DocumentBundle\Repository\DocumentFavoriRepository;

class DocumentWidgetDataProvider implements WidgetDataProviderInterface
{
    public function __construct(
        private readonly DocumentRepository $documentRepository,
        private readonly DocumentCategoryRepository $categoryRepository,
        private readonly \DocumentBundle\Doctrine\DocumentScope $scope,
        private readonly DocumentFavoriRepository $favoris
    ) {}

    public function supports(string $code): bool
    {
        return str_starts_with($code, 'document.');
    }

    public function getData(string $code, Personnel|Etudiant $user, ?DashboardContext $context = null): array
    {
        $documents = $this->documentRepository->createQueryBuilder('d');
        $categories = $this->categoryRepository->createQueryBuilder('c');
        $this->scope->apply($documents, true);
        $this->scope->apply($categories, false);
        // Portail affiché pour un département : ses documents et les documents communs, comme sur la page Documents.
        if (($departement = $context?->getDepartementId()) !== null) {
            DocumentListeFilter::departement($documents, $departement);
            DocumentListeFilter::departement($categories, $departement);
        }

        return match ($code) {
            'document.recents' => ['items' => $this->recents($documents, $user)],
            'document.stats' => [
                'totalDocuments' => (int) (clone $documents)->select('COUNT(d.id)')->getQuery()->getSingleScalarResult(),
                'totalCategories' => (int) $categories->select('COUNT(c.id)')->getQuery()->getSingleScalarResult(),
                'favoriteCount' => (int) DocumentFavoriRepository::restreindre((clone $documents)->select('COUNT(d.id)'), $user)->getQuery()->getSingleScalarResult(),
            ],
            default => [],
        };
    }

    /** @return list<array<string, mixed>> les cinq derniers documents visibles. */
    private function recents(QueryBuilder $documents, Personnel|Etudiant $user): array
    {
        $favoris = $this->favoris->idsFavoris($user);
        $depuis = new \DateTimeImmutable('-7 days');

        return array_map(static function (Document $document) use ($favoris, $depuis): array {
            $departement = $document->getDepartement();

            return [
                'id' => $document->getId(),
                'title' => $document->getTitre(),
                'type' => $document->getType(),
                'size' => $document->getFileSize(),
                'category' => $document->getCategory()?->getLibelle(),
                'departement' => $departement === null ? null : ['libelle' => $departement->getLibelle(), 'couleur' => $departement->getCouleur()],
                'createdAt' => $document->getCreatedAt()?->format(\DATE_ATOM),
                'nouveau' => $document->getCreatedAt() !== null && $document->getCreatedAt() >= $depuis,
                'favori' => isset($favoris[$document->getId()]),
            ];
        }, $documents->orderBy('d.createdAt', 'DESC')->addOrderBy('d.id', 'DESC')->setMaxResults(5)->getQuery()->getResult());
    }
}

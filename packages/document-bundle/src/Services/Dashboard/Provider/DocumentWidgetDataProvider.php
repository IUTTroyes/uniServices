<?php

namespace DocumentBundle\Services\Dashboard\Provider;

use App\Domain\Dashboard\WidgetDataProviderInterface;
use App\Domain\Dashboard\DashboardContext;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use DocumentBundle\Repository\DocumentCategoryRepository;
use DocumentBundle\Repository\DocumentRepository;

class DocumentWidgetDataProvider implements WidgetDataProviderInterface
{
    public function __construct(
        private readonly DocumentRepository $documentRepository,
        private readonly DocumentCategoryRepository $categoryRepository,
        private readonly \DocumentBundle\Doctrine\DocumentScope $scope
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
        return match ($code) {
            'document.recents' => [
                'items' => array_map(
                    fn($doc) => [
                        'id' => $doc->getId(),
                        'title' => $doc->getTitre(),
                        'type' => $doc->getType(),
                        'size' => $doc->getFileSize(),
                        'category' => $doc->getCategory()?->getLibelle() ?? 'Général',
                        'updatedAt' => $doc->getUpdatedAt()?->format('d/m/Y H:i') ?? $doc->getCreatedAt()?->format('d/m/Y H:i'),
                        'author' => $doc->getAuthor(),
                    ],
                    $documents->orderBy('d.createdAt', 'DESC')->setMaxResults(5)->getQuery()->getResult()
                ),
            ],
            'document.stats' => [
                'totalDocuments' => (int) (clone $documents)->select('COUNT(d.id)')->getQuery()->getSingleScalarResult(),
                'totalCategories' => (int) $categories->select('COUNT(c.id)')->getQuery()->getSingleScalarResult(),
                'favoriteCount' => (int) \DocumentBundle\Repository\DocumentFavoriRepository::restreindre((clone $documents)->select('COUNT(d.id)'), $user)->getQuery()->getSingleScalarResult(),
            ],
            default => [],
        };
    }
}

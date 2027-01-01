<?php

namespace DocumentBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Organisation\ContexteEtablissement;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentCategory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final readonly class DocumentProcessor implements ProcessorInterface
{
    public function __construct(private EntityManagerInterface $em, private ContexteEtablissement $contexte) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof Document && !$data instanceof DocumentCategory) throw new BadRequestHttpException('Document invalide.');
        $e = $data->getEtablissement() ?? $data->getDepartement()?->getEtablissement() ?? $this->contexte->courant();
        if ($e === null) throw new BadRequestHttpException('Établissement requis.');
        $data->setEtablissement($e);
        if ($data instanceof Document) {
            if (!in_array($data->getVisibility(), Document::VISIBILITES, true)) throw new BadRequestHttpException('Visibilité inconnue.');
            if ($data->getVisibility() === 'DEPARTEMENT' && $data->getDepartement() === null) throw new BadRequestHttpException('Choisissez le département concerné.');
        }
        if ($data->getDepartement() !== null && $data->getDepartement()->getEtablissement() !== $e) throw new BadRequestHttpException('Département hors établissement.');
        $parent = $data instanceof Document ? $data->getCategory() : $data->getParent();
        if ($parent !== null && ((!$parent->isPartageInstance() && $parent->getEtablissement() !== $e) || ($data->isPartageInstance() && !$parent->isPartageInstance()))) {
            throw new BadRequestHttpException('Le périmètre de la catégorie ne permet pas ce rattachement.');
        }
        if ($data instanceof DocumentCategory && $parent !== null) $this->controlerHierarchie($data, $parent);
        if ($data instanceof DocumentCategory) $this->controlerSousCategories($data);
        $this->em->persist($data);
        $this->em->flush();
        return $data;
    }

    /** Rattacher un parent à un département ne doit pas y laisser des sous-catégories d'un autre périmètre. */
    private function controlerSousCategories(DocumentCategory $categorie): void
    {
        if ($categorie->getDepartement() === null) return;
        foreach ($categorie->getChildren() as $enfant) {
            if ($enfant->getDepartement() !== $categorie->getDepartement()) {
                throw new BadRequestHttpException(sprintf('La sous-catégorie « %s » est d’un autre département : modifiez-la d’abord.', $enfant->getLibelle()));
            }
        }
    }

    /** Une boucle ferait tourner sans fin le comptage récursif des documents. */
    private function controlerHierarchie(DocumentCategory $categorie, DocumentCategory $parent): void
    {
        if ($parent->getDepartement() !== null && $parent->getDepartement() !== $categorie->getDepartement()) {
            throw new BadRequestHttpException('La catégorie parente appartient à un autre département.');
        }
        $vues = [];
        for ($ancetre = $parent; $ancetre !== null && !in_array($ancetre, $vues, true); $ancetre = $ancetre->getParent()) {
            if ($ancetre === $categorie) throw new BadRequestHttpException('Une catégorie ne peut pas être placée sous elle-même.');
            $vues[] = $ancetre;
        }
    }
}

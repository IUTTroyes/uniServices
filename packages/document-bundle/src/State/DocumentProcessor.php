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
        $this->em->persist($data);
        $this->em->flush();
        return $data;
    }
}

<?php

namespace App\State\Processor\Structure;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Organisation\ContexteEtablissement;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Écriture d'un département ou d'un service. L'établissement est fixé à la création (contexte courant à défaut)
 * et ne change plus ensuite ; l'unicité du libellé dans l'établissement est vérifiée une fois le périmètre fixé.
 */
final readonly class StructureWriteProcessor implements ProcessorInterface
{
    public function __construct(
        private ContexteEtablissement $contexte,
        private ValidatorInterface $validator,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof StructureService || $data instanceof StructureDepartement) {
            $precedent = $context['previous_data'] ?? null;
            if ($precedent !== null && $precedent->getEtablissement() !== $data->getEtablissement()) {
                throw new BadRequestHttpException('La structure appartient à un autre établissement.');
            }
            if ($data->getEtablissement() === null) {
                $data->setEtablissement($this->contexte->courant() ?? throw new UnprocessableEntityHttpException('Établissement requis.'));
            }
            if ($data->getLibelle() !== null) {
                $data->setLibelle(trim($data->getLibelle()));
            }
            if ($data instanceof StructureDepartement && $data->isActif() === null) {
                $data->setActif(true);
            }
            $errors = $this->validator->validate($data);
            if (count($errors) > 0) throw new ValidationException($errors);
        }
        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}

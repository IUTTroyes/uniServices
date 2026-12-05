<?php

namespace App\State\Processor\Structure;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\Structure\StructureService;
use App\Organisation\ContexteEtablissement;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Le périmètre doit être fixé avant de vérifier l'unicité locale du libellé. */
final readonly class StructureServiceWriteProcessor implements ProcessorInterface
{
    public function __construct(
        private ContexteEtablissement $contexte,
        private ValidatorInterface $validator,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof StructureService) {
            if ($data->getEtablissement() === null) {
                $data->setEtablissement($this->contexte->courant() ?? throw new UnprocessableEntityHttpException('Établissement requis.'));
            }
            $errors = $this->validator->validate($data);
            if (count($errors) > 0) throw new ValidationException($errors);
        }
        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}

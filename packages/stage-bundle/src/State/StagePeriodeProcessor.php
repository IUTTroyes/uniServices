<?php

namespace StageBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Users\Personnel;
use StageBundle\Entity\Stages\StagePeriode;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Création d'une période : l'auteur est la personne connectée, jamais une valeur envoyée par le client. */
final readonly class StagePeriodeProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
        private Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $user = $this->security->getUser();
        if ($data instanceof StagePeriode && $user instanceof Personnel) {
            $data->definirAuteur($user);
        }

        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}

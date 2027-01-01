<?php

namespace FinanceBundle\State;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use FinanceBundle\Entity\FinanceBudget;
use FinanceBundle\Service\FinanceBudgetService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Le service financier ne gère que les enveloppes des structures de ses établissements.
 *
 * @implements ProcessorInterface<mixed, mixed>
 */
final class FinanceBudgetProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persist,
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private readonly ProcessorInterface $remove,
        private readonly FinanceBudgetService $budgets,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof FinanceBudget && !$this->budgets->peutGerer($this->security->getUser(), $data->getDepartement()?->getEtablissement() ?? $data->getService()?->getEtablissement())) {
            throw new AccessDeniedHttpException('Cette structure ne relève pas de votre service financier.');
        }

        return ($operation instanceof DeleteOperationInterface ? $this->remove : $this->persist)->process($data, $operation, $uriVariables, $context);
    }
}

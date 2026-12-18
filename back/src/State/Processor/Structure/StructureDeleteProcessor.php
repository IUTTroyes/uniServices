<?php

namespace App\State\Processor\Structure;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Structure\StructureService;
use App\Extension\SuppressionBloqueeInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Suppression d'un département ou d'un service : refusée (409) tant qu'il est utilisé. Pour un service, la suppression
 * emporterait sinon les éléments que les bundles lui rattachent et le rattachement de ses personnels ; toute autre
 * référence (diplômes, demandes d'achat…) est signalée par la base. Désactiver la structure reste possible.
 *
 * @implements ProcessorInterface<StructureService|\App\Entity\Structure\StructureDepartement, void>
 */
final class StructureDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private readonly ProcessorInterface $remove,
        /** @var iterable<SuppressionBloqueeInterface> */
        #[AutowireIterator('app.suppression_bloquee')]
        private readonly iterable $blocages = [],
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof StructureService && $this->estUtilise($data)) {
            throw new ConflictHttpException('Ce service a des personnels ou des catégories helpdesk rattachés : il ne peut pas être supprimé. Désactivez-le.');
        }
        try {
            $this->remove->process($data, $operation, $uriVariables, $context);
        } catch (ForeignKeyConstraintViolationException) {
            throw new ConflictHttpException('Cette structure est encore utilisée : elle ne peut pas être supprimée. Désactivez-la.');
        }

        return null;
    }

    private function estUtilise(StructureService $service): bool
    {
        if (!$service->getPersonnel()->isEmpty()) {
            return true;
        }
        foreach ($this->blocages as $blocage) {
            if ($blocage->bloque($service)) {
                return true;
            }
        }

        return false;
    }
}

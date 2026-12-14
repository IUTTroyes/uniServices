<?php

namespace App\State\Processor\Structure;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Security\PermissionDefinition;
use App\Security\PermissionRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gestion des accès (Post/Patch d'une affectation de département) : seuls les rôles qui déclarent le niveau
 * département sont enregistrés (400 sinon), les rôles calculés sont retirés.
 */
final readonly class AffectationDepartementWriteProcessor implements ProcessorInterface
{
    public function __construct(
        private PermissionRegistry $registry,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof StructureDepartementPersonnel) {
            $data->setPermissions($this->registry->rolesAttribuables($data->getPermissions(), PermissionDefinition::DEPARTEMENT));
        }
        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}

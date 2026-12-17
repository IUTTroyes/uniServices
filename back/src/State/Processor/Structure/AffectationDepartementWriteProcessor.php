<?php

namespace App\State\Processor\Structure;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Organisation\ModuleCatalog;
use App\Security\PermissionDefinition;
use App\Security\PermissionRegistry;
use App\Security\UserEffectivePermissionService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Gestion des accès (Post/Patch d'une affectation de département) : seuls les rôles qui déclarent le niveau
 * département sont enregistrés (400 sinon), les rôles calculés sont retirés, et seuls les modules installés
 * (ModuleCatalog) sont acceptés comme packages. Hors super administrateur
 * (ROLE_ETAB_ADMIN de l'établissement, contrôlé par la sécurité de l'opération), les rôles de
 * UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL ne sont ni attribués ni retirés.
 */
final readonly class AffectationDepartementWriteProcessor implements ProcessorInterface
{
    public function __construct(
        private PermissionRegistry $registry,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
        private Security $security,
        private UserEffectivePermissionService $permissions,
        private ModuleCatalog $modules,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof StructureDepartementPersonnel) {
            $data->setPermissions($this->registry->rolesAttribuables($data->getPermissions(), PermissionDefinition::DEPARTEMENT));
            $this->modules->verifierPackages($data->getPackages());
            $user = $this->security->getUser();
            if (!$user instanceof Personnel || !$this->permissions->isSuperAdmin($user)) {
                $avant = ($context['previous_data'] ?? null) instanceof StructureDepartementPersonnel ? $context['previous_data']->getPermissions() : [];
                if (array_intersect([...$avant, ...$data->getPermissions()], UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL) !== []) {
                    throw new AccessDeniedHttpException('Ce rôle est attribué par le super administrateur.');
                }
            }
        }
        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}

<?php

namespace App\State\Provider\Personnel;

use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\PaginatorInterface;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Etablissement;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Security\UserEffectivePermissionService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Liste de la Gestion des accès. La collection est limitée à l'établissement du contexte (OrganisationQueryExtension).
 * Hors super administrateur, il faut administrer cet établissement (ROLE_ETAB_ADMIN), et seules ses affectations de
 * département sont exposées.
 */
class PersonnelConfigProvider implements ProviderInterface
{
    public function __construct(
        #[Autowire(service: CollectionProvider::class)]
        private ProviderInterface $collectionProvider,
        #[Autowire(service: ItemProvider::class)]
        private ProviderInterface $itemProvider,
        private UserEffectivePermissionService $effectivePermissionService,
        private ContexteEtablissement $contexte,
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof GetCollection) {
            $user = $this->security->getUser();
            if (!$user instanceof Personnel) throw new AccessDeniedHttpException();
            $limite = null;
            if (!$this->effectivePermissionService->isSuperAdmin($user)) {
                $etablissement = $this->contexte->courant();
                if ($etablissement === null || !$this->effectivePermissionService->estAdminEtablissement($user, $etablissement)) {
                    throw new AccessDeniedHttpException('Gestion des accès réservée à l’administration de cet établissement.');
                }
                $limite = $etablissement;
            }
            $data = $this->collectionProvider->provide($operation, $uriVariables, $context);

            if ($data instanceof PaginatorInterface) {
                $items = [];
                foreach ($data as $item) {
                    $items[] = $this->formatPersonnel($item, $limite);
                }

                return new TraversablePaginator(
                    new \ArrayIterator($items),
                    $data->getCurrentPage(),
                    $data->getItemsPerPage(),
                    $data->getTotalItems()
                );
            }

            $items = [];
            foreach ($data as $item) {
                $items[] = $this->formatPersonnel($item, $limite);
            }

            // récupérer le nombre total d'éléments sans la pagination
            $items['nbPersonnels'] = count($items);

            return $items;
        }

        return $this->itemProvider->provide($operation, $uriVariables, $context);
    }

    /** $limite : établissement dont seules les affectations de département sont exposées (null : toutes). */
    public function formatPersonnel($item, ?Etablissement $limite = null): array
    {
        $departements = [];
        $packages = [];
        $permissions = [];

        foreach ($item->getDepartementsPersonnel() as $departementPersonnel) {
            $departement = $departementPersonnel->getDepartement();
            if ($limite !== null && $departement?->getEtablissement()?->getId() !== $limite->getId()) continue;
            $entry = [
                'id' => $departementPersonnel->getId(),
                'departementId' => $departement?->getId(),
                'libelle' => $departement?->getLibelle(),
                'defaut' => $departementPersonnel->isDefaut(),
                'affectation' => $departementPersonnel->isAffectation(),
                'packages' => array_values(array_unique(array_map('strval', $departementPersonnel->getPackages()))),
                'responsableParcoursDiplomes' => array_values(array_map(static fn ($diplome) => '/api/structure_diplomes/'.$diplome->getId(), $departementPersonnel->getResponsableParcoursDiplomes()->toArray())),
                'diplomes' => array_map(static fn ($diplome) => ['id' => $diplome->getId(), 'libelle' => $diplome->getLibelle(), 'iri' => '/api/structure_diplomes/'.$diplome->getId()], $departement?->getStructureDiplomes()->toArray() ?? []),
                'permissions' => array_values(array_unique(array_map('strval', $departementPersonnel->getPermissions()))),
            ];

            $departements[] = $entry;

            foreach ($entry['packages'] as $package) {
                $packages[$package] = true;
            }

            foreach ($entry['permissions'] as $permission) {
                $permissions[$permission] = true;
            }
        }

        return [
            'id' => $item->getId(),
            'nom' => $item->getNom(),
            'prenom' => $item->getPrenom(),
            'username' => $item->getUsername(),
            'mailUniv' => $item->getMailUniv(),
            'photoName' => $item->getPhotoName(),
            'categorie' => $item->getCategorie()?->value,
            'roles' => $this->effectivePermissionService->getEffectivePermissions($item),
            'departements' => $departements,
            'packages' => array_keys($packages),
            'permissions' => array_keys($permissions),
            'departementCount' => count($departements),
            'numeroHarpege' => $item->getNumeroHarpege(),
        ];
    }
}

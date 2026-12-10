<?php

namespace App\Controller;

use App\Entity\Etablissement;
use App\Entity\InstanceConfiguration;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Organisation\IntegrationCatalog;
use App\Organisation\ModuleCatalog;
use App\Organisation\SaisieConfiguration;
use App\Organisation\SecretCipher;
use App\Service\Etablissement\EtablissementSettingsService;
use App\Security\PermissionRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Organisation et configuration de l’installation.')]
final class OrganisationController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private readonly ?ModuleCatalog $modules = null,
        private readonly ?SecretCipher $cipher = null,
        private readonly ?EtablissementSettingsService $settings = null,
        private readonly ?SaisieConfiguration $saisie = null,
    ) {}

    #[Route('/api/organisation/contexte', methods: ['GET'])]
    /** @param iterable<\App\Extension\PerimetreGlobalInterface> $perimetres */
    public function contexte(
        ContexteEtablissement $contexte,
        #[\Symfony\Component\DependencyInjection\Attribute\AutowireIterator('app.perimetre_global')] iterable $perimetres = [],
    ): JsonResponse
    {
        $globaux = [];
        foreach ($perimetres as $perimetre) {
            $globaux[$perimetre->module()] = $perimetre->global();
        }

        return $this->json(['etablissements' => array_map($this->identite(...), $contexte->accessibles()), 'courant' => $contexte->courant()?->getId(), 'globaux' => $globaux]);
    }

    #[Route('/api/organisation/administration', methods: ['GET'])]
    #[IsGranted('SUPER_ADMIN')]
    public function administration(): JsonResponse
    {
        $configuration = $this->em->find(InstanceConfiguration::class, 1);
        $settings = $this->settings ?? new EtablissementSettingsService($this->em);
        $modules = $this->catalogue()->modules();
        return $this->json([
            'modules' => $modules,
            'integrations' => IntegrationCatalog::DEFINITIONS,
            'masqueSecret' => IntegrationCatalog::MASQUE,
            'chiffrementDisponible' => ($this->cipher ?? new SecretCipher())->disponible(),
            'services' => array_map(fn ($s) => ['id' => $s->getId(), 'libelle' => $s->getLibelle(), 'etablissement' => $s->getEtablissement()?->getId()], $this->em->getRepository(\App\Entity\Structure\StructureService::class)->findAll()),
            'departements' => array_map(fn ($d) => ['id' => $d->getId(), 'libelle' => $d->getLibelle(), 'etablissement' => $d->getEtablissement()?->getId()], $this->em->getRepository(\App\Entity\Structure\StructureDepartement::class)->findAll()),
            'instance' => ['settings' => (object) IntegrationCatalog::masquer($configuration?->getSettings() ?? []), 'bundles' => (object) ($configuration?->getBundles() ?? [])],
            'etablissements' => array_map(fn (Etablissement $e) => $this->identite($e) + [
                'settings' => (object) IntegrationCatalog::masquer($e->getSettingsOverrides()),
                'bundles' => (object) $e->getBundles(),
                'modulesEffectifs' => (object) array_combine(array_column($modules, 'cle'), array_map(fn ($m) => $settings->bundleActif($e, $m['cle']), $modules) ?: []),
                'departements' => $this->em->getRepository(\App\Entity\Structure\StructureDepartement::class)->count(['etablissement' => $e]),
                'services' => $this->em->getRepository(\App\Entity\Structure\StructureService::class)->count(['etablissement' => $e]),
            ], $this->em->getRepository(Etablissement::class)->findBy([], ['libelle' => 'ASC'])),
        ]);
    }

    /** Configuration commune : chaque clé envoyée remplace la précédente ; une clé absente est conservée. */
    #[Route('/api/organisation/instance', methods: ['PUT'])]
    #[IsGranted('SUPER_ADMIN')]
    public function instance(Request $request): JsonResponse
    {
        $data = $request->toArray();
        $configuration = $this->em->find(InstanceConfiguration::class, 1) ?? new InstanceConfiguration();
        $saisie = $this->saisie ?? new SaisieConfiguration($this->catalogue(), $this->cipher ?? new SecretCipher());
        if (array_key_exists('settings', $data)) $configuration->setSettings($saisie->settings($data['settings'], $configuration->getSettings()));
        if (array_key_exists('bundles', $data)) $configuration->setBundles($saisie->bundles($data['bundles']));
        $this->em->persist($configuration);
        $this->em->flush();
        return $this->json(['saved' => true]);
    }

    /** Inventaire préalable à la suppression définitive d'un établissement, et motif de refus éventuel. */
    #[Route('/api/organisation/etablissements/{id}/suppression', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function inventaireSuppression(int $id, \App\Organisation\SuppressionEtablissement $suppression): JsonResponse
    {
        $e = $this->em->find(Etablissement::class, $id) ?? throw $this->createNotFoundException();
        $user = $this->getUser();
        $inventaire = $suppression->inventaire($e, $user instanceof Personnel ? $user->getId() : null);
        $raison = $suppression->raisonRefus($e);
        if ($raison === null && $inventaire['total'] > \App\Organisation\SuppressionEtablissement::SEUIL_API) {
            $raison = 'Volume trop important pour une suppression depuis l’interface : utilisez la commande console.';
        }
        return $this->json($inventaire + [
            'libelle' => $e->getLibelle(),
            'seuil' => \App\Organisation\SuppressionEtablissement::SEUIL_API,
            'commande' => \App\Organisation\SuppressionEtablissement::COMMANDE.' '.$e->getId(),
            'autorise' => $raison === null && $this->isGranted('ETABLISSEMENT_SUPPRIMER', $e),
            'raison' => $raison,
        ]);
    }

    /** Personnels rattachés à un établissement, avec leurs habilitations à ce niveau. */
    #[Route('/api/organisation/etablissements/{id}/personnels', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function personnelsEtablissement(int $id): JsonResponse
    {
        $e = $this->em->find(Etablissement::class, $id) ?? throw $this->createNotFoundException();
        $rattachements = $this->em->getRepository(PersonnelEtablissement::class)->findBy(['etablissement' => $e]);
        $rows = array_map(static fn (PersonnelEtablissement $r) => [
            'id' => $r->getPersonnel()?->getId(),
            'libelle' => trim(($r->getPersonnel()?->getNom() ?? '').' '.($r->getPersonnel()?->getPrenom() ?? '')),
            'permissions' => $r->getPermissions(),
            'packages' => $r->getPackages(),
        ], $rattachements);
        usort($rows, static fn ($a, $b) => strcmp($a['libelle'], $b['libelle']));
        return $this->json($rows);
    }

    #[Route('/api/organisation/personnels', methods: ['GET'])]
    #[IsGranted('SUPER_ADMIN')]
    public function personnels(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query->get('recherche', '')), 0, 100);
        $users = $this->em->getRepository(Personnel::class)->createQueryBuilder('p')
            ->where('p.nom LIKE :search OR p.prenom LIKE :search')->setParameter('search', '%'.$search.'%')
            ->orderBy('p.nom', 'ASC')->setMaxResults(50)->getQuery()->getResult();
        return $this->json(array_map(fn (Personnel $p) => ['id' => $p->getId(), 'libelle' => trim($p->getNom().' '.$p->getPrenom())], $users));
    }

    #[Route('/api/organisation/personnels/{id}/habilitations', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function lireHabilitations(int $id): JsonResponse
    {
        $p = $this->em->find(Personnel::class, $id) ?? throw $this->createNotFoundException();
        $rows = [['etablissement' => null, 'service' => null, 'departement' => null, 'permissions' => $p->getInstancePermissions(), 'packages' => $p->getInstancePackages()]];
        foreach ($p->getEtablissementsPersonnel() as $a) {
            $rows[] = ['etablissement' => $a->getEtablissement()?->getId(), 'service' => null, 'departement' => null, 'permissions' => $a->getPermissions(), 'packages' => $a->getPackages()];
            foreach ($a->getServices() as $service) $rows[] = ['etablissement' => $a->getEtablissement()?->getId(), 'service' => $service->getService()?->getId(), 'departement' => null, 'permissions' => $service->getPermissions(), 'packages' => $service->getPackages()];
        }
        foreach ($p->getDepartementsPersonnel() as $a) $rows[] = ['etablissement' => $a->getDepartement()?->getEtablissement()?->getId(), 'service' => null, 'departement' => $a->getDepartement()?->getId(), 'permissions' => $a->getPermissions(), 'packages' => $a->getPackages()];
        return $this->json($rows);
    }

    #[Route('/api/organisation/personnels/{id}/habilitations', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function habilitations(int $id, Request $request, PermissionRegistry $registry): JsonResponse
    {
        $personnel = $this->em->find(Personnel::class, $id) ?? throw $this->createNotFoundException();
        $data = $request->toArray();
        $roles = $data['permissions'] ?? [];
        $packages = $data['packages'] ?? [];
        if (!is_array($roles) || !array_is_list($roles) || !is_array($packages) || !array_is_list($packages)) throw new BadRequestHttpException('Listes attendues.');
        foreach ($roles as $role) {
            if (!is_string($role) || ($role !== 'ROLE_SUPER_ADMIN' && $registry->getPermissionByRole($role) === null)) throw new BadRequestHttpException('Permission inconnue.');
        }
        foreach ($packages as $package) {
            if (!is_string($package) || !preg_match('/^[a-z]+$/', $package)) throw new BadRequestHttpException('Module invalide.');
        }
        if (($data['etablissement'] ?? null) === null) {
            $personnel->setInstancePermissions($roles)->setInstancePackages($packages);
        } else {
            if (array_intersect($roles, ['SUPER_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_RESP_PARCOURS'])) throw new BadRequestHttpException('Cette habilitation exige un autre périmètre.');
            $e = $this->em->find(Etablissement::class, $data['etablissement']) ?? throw $this->createNotFoundException();
            $affectation = $this->em->getRepository(PersonnelEtablissement::class)->findOneBy(['personnel' => $personnel, 'etablissement' => $e])
                ?? (new PersonnelEtablissement())->setPersonnel($personnel)->setEtablissement($e);
            if (isset($data['departement'])) {
                $department = $this->em->find(\App\Entity\Structure\StructureDepartement::class, $data['departement']) ?? throw $this->createNotFoundException();
                if ($department->getEtablissement() !== $e || isset($data['service'])) throw new BadRequestHttpException('Affectation incohérente.');
                $dp = $this->em->getRepository(\App\Entity\Structure\StructureDepartementPersonnel::class)->findOneBy(['personnel' => $personnel, 'departement' => $department])
                    ?? (new \App\Entity\Structure\StructureDepartementPersonnel())->setPersonnel($personnel)->setDepartement($department)->setDefaut(false);
                $dp->setPermissions($roles)->setPackages($packages);
                $this->em->persist($dp);
            } elseif (isset($data['service'])) {
                $service = $this->em->find(\App\Entity\Structure\StructureService::class, $data['service']) ?? throw $this->createNotFoundException();
                if ($service->getEtablissement() !== $e) throw new BadRequestHttpException('Le service appartient à un autre établissement.');
                $serviceAssignment = ($affectation->getId() === null ? null : $this->em->getRepository(\App\Entity\Personnel\PersonnelService::class)->findOneBy(['rattachement' => $affectation, 'service' => $service]))
                    ?? (new \App\Entity\Personnel\PersonnelService())->setRattachement($affectation)->setService($service);
                $serviceAssignment->setPermissions($roles)->setPackages($packages);
                $this->em->persist($serviceAssignment);
                $service->addPersonnel($personnel);
            } else {
                $affectation->setPermissions($roles)->setPackages($packages);
            }
            $this->em->persist($affectation);
        }
        $this->em->flush();
        return $this->json(['saved' => true]);
    }

    #[Route('/api/organisation/personnels/{id}/habilitations', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function supprimerHabilitation(int $id, Request $request): JsonResponse
    {
        $personnel = $this->em->find(Personnel::class, $id) ?? throw $this->createNotFoundException();
        $query = $request->query->all();
        foreach (['etablissement', 'service', 'departement'] as $key) {
            if (isset($query[$key]) && (!is_string($query[$key]) || !preg_match('/^[1-9][0-9]*$/D', $query[$key]))) throw new BadRequestHttpException('Périmètre invalide.');
        }
        if (!isset($query['etablissement']) || (isset($query['service']) && isset($query['departement']))) throw new BadRequestHttpException('Périmètre invalide.');
        $e = $this->em->find(Etablissement::class, (int) $query['etablissement']) ?? throw $this->createNotFoundException();
        if (isset($query['departement'])) {
            $department = $this->em->find(\App\Entity\Structure\StructureDepartement::class, (int) $query['departement']) ?? throw $this->createNotFoundException();
            if ($department->getEtablissement() !== $e) throw new BadRequestHttpException('Affectation incohérente.');
            $assignment = $this->em->getRepository(\App\Entity\Structure\StructureDepartementPersonnel::class)->findOneBy(['personnel' => $personnel, 'departement' => $department]) ?? throw $this->createNotFoundException();
        } else {
            $membership = $this->em->getRepository(PersonnelEtablissement::class)->findOneBy(['personnel' => $personnel, 'etablissement' => $e]) ?? throw $this->createNotFoundException();
            if (isset($query['service'])) {
                $service = $this->em->find(\App\Entity\Structure\StructureService::class, (int) $query['service']) ?? throw $this->createNotFoundException();
                if ($service->getEtablissement() !== $e) throw new BadRequestHttpException('Affectation incohérente.');
                $assignment = $this->em->getRepository(\App\Entity\Personnel\PersonnelService::class)->findOneBy(['rattachement' => $membership, 'service' => $service]) ?? throw $this->createNotFoundException();
                $service->removePersonnel($personnel);
            } else {
                if (!$membership->getServices()->isEmpty()) throw new ConflictHttpException('Supprimez d’abord les affectations de service.');
                foreach ($personnel->getDepartementsPersonnel() as $departmentAssignment) {
                    if ($departmentAssignment->getDepartement()?->getEtablissement() === $e) throw new ConflictHttpException('Supprimez d’abord les affectations de département.');
                }
                $assignment = $membership;
            }
        }
        $this->em->remove($assignment);
        $this->em->flush();
        return $this->json(['deleted' => true]);
    }

    private function catalogue(): ModuleCatalog
    {
        return $this->modules ?? new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true));
    }

    private function identite(Etablissement $e): array
    {
        return ['id' => $e->getId(), 'libelle' => $e->getLibelle(), 'actif' => $e->isActif(), 'pedagogique' => $e->isPedagogique()];
    }
}

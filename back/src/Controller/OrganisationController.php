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
        private readonly ?\App\Security\UserEffectivePermissionService $permissions = null,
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

    /**
     * Données des écrans de Configuration. Super administrateur : tout. Administrateur d'établissement (ROLE_ETAB_ADMIN) :
     * ses établissements et leurs structures ; la configuration commune n'est fournie qu'en lecture, pour afficher les
     * valeurs héritées. Les secrets sont toujours masqués (IntegrationCatalog::masquer).
     */
    #[Route('/api/organisation/administration', methods: ['GET'])]
    #[IsGranted('CONFIGURATION_ACCES')]
    public function administration(): JsonResponse
    {
        $configuration = $this->em->find(InstanceConfiguration::class, 1);
        $settings = $this->settings ?? new EtablissementSettingsService($this->em);
        $modules = $this->catalogue()->modules();
        if (!$this->estSuperAdmin()) {
            $administres = $this->etablissementsAdministres();
            $ids = array_map(static fn (Etablissement $e) => $e->getId(), $administres);
            $decrire = static fn (array $liste) => array_map(static fn ($s) => ['id' => $s->getId(), 'libelle' => $s->getLibelle(), 'etablissement' => $s->getEtablissement()?->getId(), 'actif' => $s->isActif()], $liste);
            $criteres = ['etablissement' => $ids ?: [0]];
            return $this->json([
                'superAdmin' => false,
                'modules' => $modules,
                'integrations' => IntegrationCatalog::DEFINITIONS,
                'typesSensibles' => IntegrationCatalog::TYPES_SENSIBLES,
                'masqueSecret' => IntegrationCatalog::MASQUE,
                'chiffrementDisponible' => ($this->cipher ?? new SecretCipher())->disponible(),
                'services' => $decrire($this->em->getRepository(\App\Entity\Structure\StructureService::class)->findBy($criteres, ['libelle' => 'ASC'])),
                'departements' => $decrire($this->em->getRepository(\App\Entity\Structure\StructureDepartement::class)->findBy($criteres, ['libelle' => 'ASC'])),
                'instance' => ['settings' => (object) IntegrationCatalog::masquer($configuration?->getSettings() ?? []), 'bundles' => (object) ($configuration?->getBundles() ?? [])],
                'etablissements' => array_map(fn (Etablissement $e) => $this->identite($e) + [
                    'settings' => (object) IntegrationCatalog::masquer($e->getSettingsOverrides()),
                    'bundles' => (object) $e->getBundles(),
                    ...$this->modulesEtablissement($e, $modules, $settings),
                    'departements' => $this->em->getRepository(\App\Entity\Structure\StructureDepartement::class)->count(['etablissement' => $e]),
                    'services' => $this->em->getRepository(\App\Entity\Structure\StructureService::class)->count(['etablissement' => $e]),
                ], $administres),
            ]);
        }
        return $this->json([
            'superAdmin' => true,
            'typesSensibles' => IntegrationCatalog::TYPES_SENSIBLES,
            'modules' => $modules,
            'integrations' => IntegrationCatalog::DEFINITIONS,
            'masqueSecret' => IntegrationCatalog::MASQUE,
            'chiffrementDisponible' => ($this->cipher ?? new SecretCipher())->disponible(),
            'services' => array_map(fn ($s) => ['id' => $s->getId(), 'libelle' => $s->getLibelle(), 'etablissement' => $s->getEtablissement()?->getId(), 'actif' => $s->isActif()], $this->em->getRepository(\App\Entity\Structure\StructureService::class)->findAll()),
            'departements' => array_map(fn ($d) => ['id' => $d->getId(), 'libelle' => $d->getLibelle(), 'etablissement' => $d->getEtablissement()?->getId(), 'actif' => $d->isActif()], $this->em->getRepository(\App\Entity\Structure\StructureDepartement::class)->findAll()),
            'instance' => ['settings' => (object) IntegrationCatalog::masquer($configuration?->getSettings() ?? []), 'bundles' => (object) ($configuration?->getBundles() ?? [])],
            'etablissements' => array_map(fn (Etablissement $e) => $this->identite($e) + [
                'settings' => (object) IntegrationCatalog::masquer($e->getSettingsOverrides()),
                'bundles' => (object) $e->getBundles(),
                ...$this->modulesEtablissement($e, $modules, $settings),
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
    public function personnelsEtablissement(int $id): JsonResponse
    {
        $e = $this->em->find(Etablissement::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(\App\Security\EtablissementVoter::CONFIGURER, $e);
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

    /** Recherche de personnels : toute l'instance pour le super administrateur, les rattachés à ses établissements sinon. */
    #[Route('/api/organisation/personnels', methods: ['GET'])]
    #[IsGranted('CONFIGURATION_ACCES')]
    public function personnels(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query->get('recherche', '')), 0, 100);
        $qb = $this->em->getRepository(Personnel::class)->createQueryBuilder('p')
            ->where('p.nom LIKE :search OR p.prenom LIKE :search')->setParameter('search', '%'.$search.'%');
        if (!$this->estSuperAdmin()) {
            $qb->andWhere('EXISTS (SELECT 1 FROM '.PersonnelEtablissement::class.' pe WHERE pe.personnel = p AND pe.etablissement IN (:etablissements))')
                ->setParameter('etablissements', $this->etablissementsAdministres() ?: [0]);
        }
        $users = $qb->orderBy('p.nom', 'ASC')->setMaxResults(50)->getQuery()->getResult();
        return $this->json(array_map(fn (Personnel $p) => ['id' => $p->getId(), 'libelle' => trim($p->getNom().' '.$p->getPrenom())], $users));
    }

    /** Habilitations d'un personnel ; l'administrateur d'établissement ne lit que celles de ses établissements. */
    #[Route('/api/organisation/personnels/{id}/habilitations', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('CONFIGURATION_ACCES')]
    public function lireHabilitations(int $id): JsonResponse
    {
        $p = $this->em->find(Personnel::class, $id) ?? throw $this->createNotFoundException();
        if (!$this->estSuperAdmin()) {
            $ids = array_map(static fn (Etablissement $e) => $e->getId(), $this->etablissementsAdministres());
            $rows = array_values(array_filter($this->habilitationsDe($p), static fn (array $r) => in_array($r['etablissement'], $ids, true)));
            if ($rows === []) throw $this->createNotFoundException();
            return $this->json($rows);
        }
        return $this->json($this->habilitationsDe($p));
    }

    /** @return list<array{etablissement: ?int, service: ?int, departement: ?int, permissions: list<string>, packages: list<string>}> */
    private function habilitationsDe(Personnel $p): array
    {
        $rows = [['etablissement' => null, 'service' => null, 'departement' => null, 'permissions' => $p->getInstancePermissions(), 'packages' => $p->getInstancePackages()]];
        foreach ($p->getEtablissementsPersonnel() as $a) {
            $rows[] = ['etablissement' => $a->getEtablissement()?->getId(), 'service' => null, 'departement' => null, 'permissions' => $a->getPermissions(), 'packages' => $a->getPackages()];
            foreach ($a->getServices() as $service) $rows[] = ['etablissement' => $a->getEtablissement()?->getId(), 'service' => $service->getService()?->getId(), 'departement' => null, 'permissions' => $service->getPermissions(), 'packages' => $service->getPackages()];
        }
        foreach ($p->getDepartementsPersonnel() as $a) $rows[] = ['etablissement' => $a->getDepartement()?->getEtablissement()?->getId(), 'service' => null, 'departement' => $a->getDepartement()?->getId(), 'permissions' => $a->getPermissions(), 'packages' => $a->getPackages()];
        return $rows;
    }

    /**
     * Attribution des habilitations d'un personnel à un niveau. Instance : super administrateur. Établissement, service,
     * département : super administrateur ou ROLE_ETAB_ADMIN de l'établissement visé ; ce dernier ne travaille que sur des
     * personnels déjà rattachés et n'attribue ni ne modifie les rôles de UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL.
     * Chaque rôle n'est accepté qu'aux niveaux que déclare sa PermissionDefinition.
     */
    #[Route('/api/organisation/personnels/{id}/habilitations', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('CONFIGURATION_ACCES')]
    public function habilitations(int $id, Request $request, PermissionRegistry $registry): JsonResponse
    {
        $personnel = $this->em->find(Personnel::class, $id) ?? throw $this->createNotFoundException();
        $data = $request->toArray();
        $roles = $data['permissions'] ?? [];
        $packages = $data['packages'] ?? [];
        if (!is_array($roles) || !array_is_list($roles) || !is_array($packages) || !array_is_list($packages)) throw new BadRequestHttpException('Listes attendues.');
        foreach ($packages as $package) {
            if (!is_string($package) || !preg_match('/^[a-z]+$/', $package)) throw new BadRequestHttpException('Module invalide.');
        }
        // Niveaux déclarés par chaque rôle (PermissionDefinition) ; rôles calculés retirés. ROLE_RESP_PARCOURS exige
        // des diplômes : il se donne par la gestion des accès, pas par cet écran.
        $niveau = match (true) {
            ($data['etablissement'] ?? null) === null => \App\Security\PermissionDefinition::INSTANCE,
            isset($data['departement']) => \App\Security\PermissionDefinition::DEPARTEMENT,
            isset($data['service']) => \App\Security\PermissionDefinition::SERVICE,
            default => \App\Security\PermissionDefinition::ETABLISSEMENT,
        };
        if ($niveau === \App\Security\PermissionDefinition::INSTANCE && !$this->estSuperAdmin()) throw $this->createAccessDeniedException();
        $roles = $registry->rolesAttribuables($roles, $niveau);
        if (($data['etablissement'] ?? null) === null) {
            $personnel->setInstancePermissions($roles)->setInstancePackages($packages);
        } else {
            if (in_array('ROLE_RESP_PARCOURS', $roles, true)) throw new BadRequestHttpException('Cette habilitation exige un autre périmètre.');
            $e = $this->em->find(Etablissement::class, $data['etablissement']) ?? throw $this->createNotFoundException();
            $this->denyAccessUnlessGranted(\App\Security\EtablissementVoter::CONFIGURER, $e);
            $superAdmin = $this->estSuperAdmin();
            if (!$superAdmin) {
                if (!$personnel->appartientAEtablissement($e)) throw new BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
                $this->refuserRolesSuperAdmin($roles);
            }
            $affectation = $this->em->getRepository(PersonnelEtablissement::class)->findOneBy(['personnel' => $personnel, 'etablissement' => $e])
                ?? (new PersonnelEtablissement())->setPersonnel($personnel)->setEtablissement($e);
            if (isset($data['departement'])) {
                $department = $this->em->find(\App\Entity\Structure\StructureDepartement::class, $data['departement']) ?? throw $this->createNotFoundException();
                if ($department->getEtablissement() !== $e || isset($data['service'])) throw new BadRequestHttpException('Affectation incohérente.');
                $dp = $this->em->getRepository(\App\Entity\Structure\StructureDepartementPersonnel::class)->findOneBy(['personnel' => $personnel, 'departement' => $department])
                    ?? (new \App\Entity\Structure\StructureDepartementPersonnel())->setPersonnel($personnel)->setDepartement($department)->setDefaut(false);
                if (!$superAdmin) $this->refuserRolesSuperAdmin($dp->getPermissions());
                $dp->setPermissions($roles)->setPackages($packages);
                $this->em->persist($dp);
            } elseif (isset($data['service'])) {
                $service = $this->em->find(\App\Entity\Structure\StructureService::class, $data['service']) ?? throw $this->createNotFoundException();
                if ($service->getEtablissement() !== $e) throw new BadRequestHttpException('Le service appartient à un autre établissement.');
                $serviceAssignment = ($affectation->getId() === null ? null : $this->em->getRepository(\App\Entity\Personnel\PersonnelService::class)->findOneBy(['rattachement' => $affectation, 'service' => $service]))
                    ?? (new \App\Entity\Personnel\PersonnelService())->setRattachement($affectation)->setService($service);
                if (!$superAdmin) $this->refuserRolesSuperAdmin($serviceAssignment->getPermissions());
                $serviceAssignment->setPermissions($roles)->setPackages($packages);
                $this->em->persist($serviceAssignment);
                $service->addPersonnel($personnel);
            } else {
                if (!$superAdmin) $this->refuserRolesSuperAdmin($affectation->getPermissions());
                $affectation->setPermissions($roles)->setPackages($packages);
            }
            $this->em->persist($affectation);
        }
        $this->em->flush();
        return $this->json(['saved' => true]);
    }

    #[Route('/api/organisation/personnels/{id}/habilitations', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('CONFIGURATION_ACCES')]
    public function supprimerHabilitation(int $id, Request $request): JsonResponse
    {
        $personnel = $this->em->find(Personnel::class, $id) ?? throw $this->createNotFoundException();
        $query = $request->query->all();
        foreach (['etablissement', 'service', 'departement'] as $key) {
            if (isset($query[$key]) && (!is_string($query[$key]) || !preg_match('/^[1-9][0-9]*$/D', $query[$key]))) throw new BadRequestHttpException('Périmètre invalide.');
        }
        if (!isset($query['etablissement']) || (isset($query['service']) && isset($query['departement']))) throw new BadRequestHttpException('Périmètre invalide.');
        $e = $this->em->find(Etablissement::class, (int) $query['etablissement']) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(\App\Security\EtablissementVoter::CONFIGURER, $e);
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
        if (!$this->estSuperAdmin()) $this->refuserRolesSuperAdmin($assignment->getPermissions());
        $this->em->remove($assignment);
        $this->em->flush();
        return $this->json(['deleted' => true]);
    }

    private function estSuperAdmin(): bool
    {
        $user = $this->getUser();
        return $user instanceof Personnel && ($this->permissions?->isSuperAdmin($user) ?? $this->isGranted('SUPER_ADMIN'));
    }

    /** @return list<Etablissement> */
    private function etablissementsAdministres(): array
    {
        $user = $this->getUser();
        return $user instanceof Personnel && $this->permissions !== null ? $this->permissions->etablissementsAdministres($user) : [];
    }

    /** Rôles que seul le super administrateur attribue, retire ou modifie. */
    private function refuserRolesSuperAdmin(array $roles): void
    {
        if (array_intersect($roles, \App\Security\UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL) !== []) {
            throw $this->createAccessDeniedException('Ce rôle est attribué par le super administrateur.');
        }
    }

    private function catalogue(): ModuleCatalog
    {
        return $this->modules ?? new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true));
    }

    /**
     * Activation effective des applications et activation par défaut (sans choix de l'établissement).
     *
     * @param list<array{cle: string, libelle: string}> $modules
     */
    private function modulesEtablissement(Etablissement $e, array $modules, EtablissementSettingsService $settings): array
    {
        $cles = array_column($modules, 'cle');
        $calculer = static fn (callable $f) => (object) ($cles ? array_combine($cles, array_map($f, $cles)) : []);
        return [
            'modulesEffectifs' => $calculer(fn (string $cle) => $settings->bundleActif($e, $cle)),
            'modulesParDefaut' => $calculer(fn (string $cle) => $settings->bundleParDefaut($e, $cle)),
        ];
    }

    private function identite(Etablissement $e): array
    {
        return ['id' => $e->getId(), 'libelle' => $e->getLibelle(), 'actif' => $e->isActif(), 'pedagogique' => $e->isPedagogique()];
    }
}

<?php

namespace App\Controller;

use App\Entity\Etablissement;
use App\Entity\InstanceConfiguration;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Security\PermissionRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Organisation et configuration de l’installation.')]
final class OrganisationController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em) {}

    #[Route('/api/organisation/contexte', methods: ['GET'])]
    public function contexte(ContexteEtablissement $contexte, \ParcautoBundle\Service\PerimetreParcauto $parcauto): JsonResponse
    {
        return $this->json(['etablissements' => array_map($this->identite(...), $contexte->accessibles()), 'courant' => $contexte->courant()?->getId(), 'globaux' => ['parcauto' => $parcauto->global()]]);
    }

    #[Route('/api/organisation/administration', methods: ['GET'])]
    #[IsGranted('SUPER_ADMIN')]
    public function administration(): JsonResponse
    {
        $configuration = $this->em->find(InstanceConfiguration::class, 1);
        return $this->json([
            'services' => array_map(fn ($s) => ['id' => $s->getId(), 'libelle' => $s->getLibelle(), 'etablissement' => $s->getEtablissement()?->getId()], $this->em->getRepository(\App\Entity\Structure\StructureService::class)->findAll()),
            'departements' => array_map(fn ($d) => ['id' => $d->getId(), 'libelle' => $d->getLibelle(), 'etablissement' => $d->getEtablissement()?->getId()], $this->em->getRepository(\App\Entity\Structure\StructureDepartement::class)->findAll()),
            'instance' => ['settings' => (object) ($configuration?->getSettings() ?? []), 'bundles' => (object) ($configuration?->getBundles() ?? [])],
            'etablissements' => array_map(fn (Etablissement $e) => $this->identite($e) + ['settings' => (object) $e->getSettingsOverrides(), 'bundles' => (object) $e->getBundles()], $this->em->getRepository(Etablissement::class)->findBy([], ['libelle' => 'ASC'])),
        ]);
    }

    #[Route('/api/organisation/instance', methods: ['PUT'])]
    #[IsGranted('SUPER_ADMIN')]
    public function instance(Request $request): JsonResponse
    {
        $data = $request->toArray();
        $configuration = $this->em->find(InstanceConfiguration::class, 1) ?? new InstanceConfiguration();
        $settings = $this->objet($data, 'settings');
        $this->validerSettings(new Etablissement(), $settings);
        $configuration->setSettings($settings)->setBundles($this->bundles($data));
        $this->em->persist($configuration);
        $this->em->flush();
        return $this->json(['saved' => true]);
    }

    #[Route('/api/organisation/etablissements', methods: ['POST'])]
    #[Route('/api/organisation/etablissements/{id}', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function enregistrer(Request $request, \App\Organisation\EtablissementLifecycle $lifecycle, ?int $id = null): JsonResponse
    {
        $e = $id === null ? new Etablissement() : $this->em->find(Etablissement::class, $id);
        if (!$e) throw $this->createNotFoundException();
        $data = $request->toArray();
        if (!is_string($data['libelle'] ?? null) || trim($data['libelle']) === '' || mb_strlen($data['libelle']) > 255) throw new BadRequestHttpException('Libellé obligatoire (255 caractères maximum).');
        foreach (['actif', 'pedagogique'] as $key) {
            if (!is_bool($data[$key] ?? null)) throw new BadRequestHttpException('Statut invalide.');
        }
        if (!$data['actif'] && $e->isActif() && $id !== null) {
            if ($lifecycle->possedeDesDonnees($e)) throw new BadRequestHttpException('Cet établissement possède des données ; leur conservation doit être organisée avant désactivation.');
        }
        $settings = $this->objet($data, 'settings');
        $bundles = $this->bundles($data);
        $this->validerSettings($e, $settings);
        $e->setLibelle(trim($data['libelle']))->setActif($data['actif'])->setPedagogique($data['pedagogique'])->setBundles($bundles);
        $this->em->persist($e);
        $this->em->flush();
        return $this->json($this->identite($e));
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

    private function validerSettings(Etablissement $etablissement, array $settings): void
    {
        try { $etablissement->setSettings($settings); }
        catch (OptionsException $e) { throw new BadRequestHttpException('Configuration invalide : '.$e->getMessage(), $e); }
    }

    private function identite(Etablissement $e): array
    {
        return ['id' => $e->getId(), 'libelle' => $e->getLibelle(), 'actif' => $e->isActif(), 'pedagogique' => $e->isPedagogique()];
    }

    private function objet(array $data, string $key): array
    {
        if (!is_array($data[$key] ?? null)) throw new BadRequestHttpException('Configuration invalide.');
        return $data[$key];
    }

    private function bundles(array $data): array
    {
        $bundles = $this->objet($data, 'bundles');
        foreach ($bundles as $name => $enabled) {
            if (!is_string($name) || !in_array($name, ['auth', 'core', 'intranet', 'finance', 'helpdesk', 'parcauto', 'questionnaire', 'unifolio', 'stage', 'documents', 'message'], true) || !is_bool($enabled)) throw new BadRequestHttpException('Activation de module invalide.');
        }
        return $bundles;
    }
}

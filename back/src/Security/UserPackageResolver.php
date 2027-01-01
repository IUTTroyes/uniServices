<?php

namespace App\Security;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Repository\Structure\StructureDepartementPersonnelRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Packages (applications) dont dispose une personne : source unique, utilisée par le contexte de sécurité du front
 * et par les notifications.
 *  - personnel : packages de son affectation départementale par défaut (à défaut, la première) ;
 *  - étudiant  : ses « applications » (Intranet par défaut) ;
 *  - super administrateur : tous les packages.
 */
class UserPackageResolver
{
    /** Packages toujours disponibles, quel que soit le profil. */
    private const TOUJOURS = ['auth', 'core'];
    /** Anciens noms → nom canonique (même table que le front : securityStore.hasPackage). */
    private const ALIAS = ['stages' => 'stage', 'document' => 'documents'];
    /**
     * Rôles qui ouvrent le module Formations, avec le responsable de parcours (« canViewAdministration » côté front).
     * Le module n'est attribuable à personne : il suit la fonction. Il n'ouvre que la consultation, les écritures
     * restent jugées par les voters.
     */
    private const ROLES_FORMATION = [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_DIRECTEUR_ETUDES', 'ROLE_SCOLARITE', 'ROLE_NOTES_MANAGER'];

    public function __construct(
        private readonly StructureDepartementPersonnelRepository $affectations,
        private readonly UserEffectivePermissionService $permissions,
        /** @var list<string> */
        #[Autowire('%app.paquets_implicites%')]
        private readonly array $paquetsImplicites = [],
        /** @var list<string> */
        #[Autowire('%app.applications_etudiant%')]
        private readonly array $applicationsEtudiant = ['intranet'],
        private readonly ?\App\Organisation\ContexteEtablissement $contexte = null,
        private readonly ?\App\Service\Etablissement\EtablissementSettingsService $settings = null,
    ) {
    }

    /** @return list<string> noms normalisés en minuscules */
    public function packages(Personnel|Etudiant $user): array
    {
        if ($user instanceof Etudiant) {
            $brutes = array_map(static fn ($a) => (string) $a, $user->getApplications() ?? []);

            $packages = $this->normaliser(array_merge($brutes === [] ? $this->applicationsEtudiant : $brutes, $this->paquetsImplicites));
            $e = $this->contexte?->courant();
            return $e !== null && $this->settings !== null ? array_values(array_filter($packages, fn ($bundle) => $this->settings->bundleActif($e, $bundle))) : $packages;
        }

        $etablissement = $this->contexte?->courant();
        if ($this->permissions->isSuperAdmin($user)) {
            // Le super administrateur a tous les modules, même désactivés pour l'établissement ou l'installation.
            return $this->normaliser(['auth', 'formation', 'intranet', 'finance', 'helpdesk', 'parcauto', 'questionnaire', 'unifolio', 'stage', 'documents', 'message']);
        }
        // « formation » fait partie du socle du personnel ; les droits restent contrôlés par les rôles et les voters.
        $brutes = array_merge(['formation'], $user->getInstancePackages());
        $assignment = $this->permissions->getActiveDepartementPersonnel($user);
        $brutes = array_merge($brutes, $assignment?->getPackages() ?? []);
        foreach ($user->getEtablissementsPersonnel() as $affectation) {
            if ($affectation->getEtablissement() === $etablissement) {
                $brutes = array_merge($brutes, $affectation->getPackages());
                foreach ($affectation->getServices() as $service) {
                    if ($service->coherent()) $brutes = array_merge($brutes, $service->getPackages());
                }
            }
        }
        if ($this->permissions->hasAnyPermission($user, self::ROLES_FORMATION)
            || isset($this->permissions->getScopedPermissions($user)['ROLE_RESP_PARCOURS'])) {
            $brutes[] = 'formation';
        }
        $packages = $this->normaliser(array_merge($brutes, $this->paquetsImplicites));
        return $etablissement !== null && $this->settings !== null
            ? array_values(array_filter($packages, fn ($bundle) => $this->settings->bundleActif($etablissement, $bundle))) : $packages;
    }

    /**
     * Modules accordés au super administrateur bien que désactivés pour l'établissement courant ou pour l'installation :
     * l'interface les signale. Vide pour tout autre profil, dont les modules désactivés sont déjà retirés.
     *
     * @return list<string>
     */
    public function packagesDesactives(Personnel|Etudiant $user): array
    {
        if (!$this->permissions->isSuperAdmin($user) || $this->settings === null) return [];
        $etablissement = $this->contexte?->courant();
        return array_values(array_filter($this->packages($user), fn (string $bundle) => $etablissement !== null
            ? !$this->settings->bundleActif($etablissement, $bundle)
            : !$this->settings->bundleActifPourInstance($bundle)));
    }

    public function hasPackage(Personnel|Etudiant $user, string $package): bool
    {
        $package = self::canonique($package);
        if (\in_array($package, self::TOUJOURS, true)) {
            return true;
        }

        return \in_array($package, $this->packages($user), true);
    }

    public static function canonique(string $package): string
    {
        $p = strtolower($package);

        return self::ALIAS[$p] ?? $p;
    }

    /**
     * @param array<int, mixed> $noms
     *
     * @return list<string>
     */
    private function normaliser(array $noms): array
    {
        return array_values(array_unique(array_map(fn ($n) => self::canonique((string) $n), $noms)));
    }
}

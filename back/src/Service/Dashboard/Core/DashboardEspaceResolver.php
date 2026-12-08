<?php

namespace App\Service\Dashboard\Core;

use App\Domain\Dashboard\DashboardEspace;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Security\UserEffectivePermissionService;
use App\Service\Etablissement\EtablissementSettingsService;

/**
 * Espaces de Portail d'une personne : chaque département et chaque service où elle est affectée, et son
 * établissement quand elle n'y a ni département ni service. Le département affiché suit le département actif
 * de l'application ; les services de l'établissement courant peuvent être choisis sur le Portail.
 */
final class DashboardEspaceResolver
{
    public function __construct(
        private readonly UserEffectivePermissionService $permissions,
        private readonly ?ContexteEtablissement $contexte = null,
        private readonly ?EtablissementSettingsService $settings = null,
    ) {}

    /**
     * Tous les espaces de la personne, dans ses établissements actifs (cible d'une copie de disposition).
     *
     * @return list<DashboardEspace>
     */
    public function tous(Personnel|Etudiant $user): array
    {
        if ($user instanceof Etudiant) return [$this->etudiant($user)];

        $espaces = [];
        $etablissementsAvecStructure = [];
        foreach ($user->getDepartementsPersonnel() as $affectation) {
            $departement = $affectation->getDepartement();
            $etablissement = $departement?->getEtablissement();
            if ($departement === null || $departement->isActif() === false || $etablissement === null || !$etablissement->isActif()) continue;
            $packages = [...$user->getInstancePackages(), ...$affectation->getPackages(), ...($this->rattachement($user, $etablissement)?->getPackages() ?? [])];
            $espaces[] = DashboardEspace::departement($affectation, $this->filtrer($packages, $etablissement));
            $etablissementsAvecStructure[$etablissement->getId()] = true;
        }
        foreach ($user->getEtablissementsPersonnel() as $rattachement) {
            $etablissement = $rattachement->getEtablissement();
            if ($etablissement === null || !$etablissement->isActif()) continue;
            foreach ($rattachement->getServices() as $affectation) {
                if (!$affectation->coherent() || $affectation->getService()?->isActif() !== true) continue;
                $packages = [...$user->getInstancePackages(), ...$rattachement->getPackages(), ...$affectation->getPackages()];
                $espaces[] = DashboardEspace::service($affectation, $this->filtrer($packages, $etablissement));
                $etablissementsAvecStructure[$etablissement->getId()] = true;
            }
        }
        foreach ($user->getEtablissementsPersonnel() as $rattachement) {
            $etablissement = $rattachement->getEtablissement();
            if ($etablissement === null || !$etablissement->isActif() || isset($etablissementsAvecStructure[$etablissement->getId()])) continue;
            $packages = [...$user->getInstancePackages(), ...$rattachement->getPackages()];
            $espaces[] = DashboardEspace::etablissement($etablissement, $this->filtrer($packages, $etablissement));
            $etablissementsAvecStructure[$etablissement->getId()] = true;
        }

        $uniques = [];
        foreach ($espaces as $espace) $uniques[$espace->cle] ??= $espace;
        if ($uniques === []) {
            $sansAffectation = $this->sansAffectation($user);
            $uniques[$sansAffectation->cle] = $sansAffectation;
        }
        return array_values($uniques);
    }

    /**
     * Espaces proposés sur le Portail : le département actif et les services de l'établissement courant,
     * ou l'établissement courant à défaut.
     *
     * @return list<DashboardEspace>
     */
    public function selectionnables(Personnel|Etudiant $user): array
    {
        if ($user instanceof Etudiant) return [$this->etudiant($user)];

        $tous = $this->tous($user);
        $courant = $this->contexte?->courant();
        $actif = $this->permissions->getActiveDepartementPersonnel($user)?->getDepartement();
        $dansCourant = static fn (DashboardEspace $e) => $courant === null || $e->etablissement?->getId() === $courant->getId();

        $espaces = array_values(array_filter($tous, static fn (DashboardEspace $e) => $dansCourant($e) && (
            ($e->type === DashboardEspace::DEPARTEMENT && $actif !== null && $e->departement?->getId() === $actif->getId())
            || $e->type === DashboardEspace::SERVICE
        )));
        if ($espaces !== []) return $espaces;

        $etablissement = array_values(array_filter($tous, static fn (DashboardEspace $e) => $dansCourant($e) && $e->type === DashboardEspace::ETABLISSEMENT));
        if ($etablissement !== []) return $etablissement;
        return [$this->sansAffectation($user)];
    }

    /** Espace demandé s'il est proposé à la personne, sinon le premier espace proposé. */
    public function actif(Personnel|Etudiant $user, ?string $cle = null): DashboardEspace
    {
        $espaces = $this->selectionnables($user);
        foreach ($espaces as $espace) {
            if ($cle !== null && $espace->cle === $cle) return $espace;
        }
        return $espaces[0];
    }

    /** Un des espaces de la personne, ou null s'il ne lui appartient pas. */
    public function trouver(Personnel|Etudiant $user, string $cle): ?DashboardEspace
    {
        foreach ($this->tous($user) as $espace) {
            if ($espace->cle === $cle) return $espace;
        }
        foreach ($this->selectionnables($user) as $espace) {
            if ($espace->cle === $cle) return $espace;
        }
        return null;
    }

    private function etudiant(Etudiant $user): DashboardEspace
    {
        return DashboardEspace::etudiant(array_map(static fn ($a) => (string) $a, $user->getApplications() ?? ['intranet']));
    }

    /** Personne sans aucune affectation (administration d'instance) : l'établissement courant, sinon un espace personnel. */
    private function sansAffectation(Personnel $user): DashboardEspace
    {
        $courant = $this->contexte?->courant();
        return $courant !== null
            ? DashboardEspace::etablissement($courant, $this->filtrer($user->getInstancePackages(), $courant))
            : DashboardEspace::aucun($user->getInstancePackages());
    }

    private function rattachement(Personnel $user, Etablissement $etablissement): ?PersonnelEtablissement
    {
        foreach ($user->getEtablissementsPersonnel() as $rattachement) {
            $e = $rattachement->getEtablissement();
            if ($e === $etablissement || ($e?->getId() !== null && $e->getId() === $etablissement->getId())) return $rattachement;
        }
        return null;
    }

    /**
     * @param array<int, mixed> $packages
     * @return list<string>
     */
    private function filtrer(array $packages, Etablissement $etablissement): array
    {
        $packages = array_values(array_unique(array_map(static fn ($p) => (string) $p, $packages)));
        return $this->settings === null ? $packages
            : array_values(array_filter($packages, fn (string $bundle) => $this->settings->bundleActif($etablissement, $bundle)));
    }
}

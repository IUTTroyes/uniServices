<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Assistant\Exception\OutilRefuseException;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use App\Service\Etablissement\EtablissementSettingsService;
use Doctrine\ORM\EntityManagerInterface;

/** Contrôles communs aux outils, à partir de la ressource et non des en-têtes de la requête. */
final readonly class AccesOutil
{
    public function __construct(
        private UserEffectivePermissionService $permissions,
        private EtablissementSettingsService $settings,
        private EntityManagerInterface $em,
    ) {
    }

    /**
     * Un des rôles dans le département, module actif dans son établissement.
     *
     * @param list<string> $roles
     * @param mixed        $sujet  ressource qui porte le diplôme, pour les rôles limités à un diplôme
     */
    public function autorise(Personnel $personnel, array $roles, ?StructureDepartement $departement, string $module, mixed $sujet = null): bool
    {
        // Le super administrateur accède à tous les modules, même désactivés (ContexteEtablissementListener).
        if ($this->permissions->isSuperAdmin($personnel)) {
            return true;
        }
        $etablissement = $departement?->getEtablissement();
        $actif = $etablissement !== null
            ? $etablissement->isActif() && $this->settings->bundleActif($etablissement, $module)
            : $this->settings->bundleActifPourInstance($module);

        return $actif && $this->permissions->hasAnyPermissionInDepartment($personnel, $roles, $departement, $sujet);
    }

    /** Année demandée, sinon année active. */
    public function annee(?int $id): StructureAnneeUniversitaire
    {
        $annee = $id !== null
            ? $this->em->find(StructureAnneeUniversitaire::class, $id)
            : $this->em->getRepository(StructureAnneeUniversitaire::class)->findOneBy(['actif' => true]);

        return $annee ?? throw new OutilRefuseException('Année universitaire introuvable.');
    }

    /** @return array<string, int|string|null> rappel du périmètre, joint à chaque résultat */
    public function contexte(?StructureDepartement $departement, ?StructureAnneeUniversitaire $annee, ?string $ressource = null): array
    {
        return array_filter([
            'etablissement' => $departement?->getEtablissement()?->getLibelle(),
            'departement' => $departement?->getLibelle(),
            'anneeUniversitaire' => $annee?->getLibelle(),
            'anneeUniversitaireId' => $annee?->getId(),
            'ressource' => $ressource,
            'calculeLe' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ], static fn ($valeur) => $valeur !== null);
    }
}

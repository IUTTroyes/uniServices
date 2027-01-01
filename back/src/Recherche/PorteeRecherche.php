<?php

namespace App\Recherche;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Security\CorePermissionProvider;
use App\Security\UserEffectivePermissionService;

/**
 * Départements sur lesquels porte une recherche. Élargir ne dépasse jamais les départements de rattachement, sauf pour
 * le super administrateur et les fonctions exercées sur tout l'établissement (administration, direction, scolarité).
 */
final readonly class PorteeRecherche
{
    public function __construct(
        private UserEffectivePermissionService $permissions,
        private ContexteEtablissement $contexte,
    ) {
    }

    /**
     * @return array{departements: list<int>|null, departement: array{libelle: ?string, limite: bool, elargissement: ?string}|null}
     *                   « departements » : null sans limite, vide pour ne garder que les résultats sans département
     */
    public function determiner(Personnel|Etudiant $user, bool $elargie): array
    {
        $rattaches = $this->rattachements($user);
        $tout = $this->voitToutLEtablissement($user);

        // Le département demandé par le navigateur ne vaut que s'il fait partie de ceux autorisés.
        $actif = $user instanceof Personnel ? $this->permissions->getActiveDepartment($user) : null;
        if ($actif === null || (!$tout && !isset($rattaches[$actif->getId()]))) {
            $actif = $rattaches === [] || $tout ? null : reset($rattaches);
        }

        $autorises = $tout ? null : array_keys($rattaches);
        $limite = $actif !== null && !$elargie;
        $departements = $limite ? [(int) $actif->getId()] : $autorises;

        $elargissement = null;
        if ($actif !== null && ($tout || \count($rattaches) > 1)) {
            $elargissement = $tout ? 'tous' : 'mes';
        }

        return [
            'departements' => $departements,
            // Rien à signaler pour une recherche sans aucune limite.
            'departement' => $departements === null && $actif === null ? null : [
                'libelle' => $actif?->getLibelle(),
                'limite' => $limite || ($actif === null && $autorises !== null),
                'elargissement' => $elargissement,
            ],
        ];
    }

    private function voitToutLEtablissement(Personnel|Etudiant $user): bool
    {
        if (!$user instanceof Personnel) {
            return false;
        }
        if ($this->permissions->isSuperAdmin($user)) {
            return true;
        }
        $etablissement = $this->contexte->courant();

        // Rôles d'établissement ou d'instance seulement : ceux d'un département ne valent que pour lui.
        return $etablissement !== null && $this->permissions->hasAnyPermissionInEtablissement(
            $user,
            [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_SCOLARITE'],
            $etablissement,
        );
    }

    /** @return array<int, StructureDepartement> départements de la personne dans l'établissement courant */
    private function rattachements(Personnel|Etudiant $user): array
    {
        $departements = [];
        if ($user instanceof Personnel) {
            foreach ($user->getDepartementsPersonnel() as $affectation) {
                $departements[] = $affectation->getDepartement();
            }
        } else {
            foreach ($user->getScolarites() as $scolarite) {
                if ($scolarite->isActif()) {
                    $departements[] = $scolarite->getDepartement();
                }
            }
        }

        $etablissement = $this->contexte->courant();
        $retenus = [];
        foreach ($departements as $departement) {
            if ($departement !== null && $departement->getEtablissement() === $etablissement) {
                $retenus[(int) $departement->getId()] = $departement;
            }
        }

        return $retenus;
    }
}

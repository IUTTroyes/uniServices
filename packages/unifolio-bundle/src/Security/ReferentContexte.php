<?php

namespace UnifolioBundle\Security;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;

/** Périmètre d'administration d'un personnel : son département actif et l’année de travail. */
class ReferentContexte
{
    public function __construct(
        private readonly \UnifolioBundle\Service\Perimetre\UnifolioPerimetre $perimetre,
        private readonly \App\AnneeUniversitaire\AnneeUniversitaireContext $annee,
        private readonly UserEffectivePermissionService $permissions,
    ) {
    }

    public function isSuperAdmin(Personnel $personnel): bool
    {
        return $this->permissions->isSuperAdmin($personnel);
    }

    /** Département actif du personnel (y compris pour un super administrateur) : portée par défaut des créations. */
    public function departementActif(Personnel $personnel): ?StructureDepartement
    {
        return $this->permissions->getActiveDepartementPersonnel($personnel)?->getDepartement();
    }

    public function administre(Personnel $personnel, ?StructureDepartement $departement): bool
    {
        $sien = $this->departementActif($personnel);

        return $sien !== null && $departement !== null && $sien->getId() === $departement->getId();
    }

    public function anneeId(): int
    {
        return $this->annee->requireId();
    }

    public function campagne(Personnel $personnel, \UnifolioBundle\Entity\Campagne $campagne): bool
    {
        return $this->administre($personnel, $campagne->getDiplome()->getDepartement())
            && $campagne->getAnneeUniversitaire()->getId() === $this->annee->requireId();
    }

    public function scolarite(Personnel $personnel, ?\App\Entity\Etudiant\EtudiantScolarite $scolarite): bool
    {
        return $scolarite !== null
            && $this->administre($personnel, $this->perimetre->getDiplome($scolarite)?->getDepartement())
            && $scolarite->getAnneeUniversitaire()?->getId() === $this->annee->requireId();
    }
}

<?php

namespace App\Domain\Dashboard;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;

/**
 * Espace dans lequel un personnel organise son Portail : un département, un service, ou son établissement
 * lorsqu'il n'est rattaché à aucune structure. Un étudiant n'a qu'un espace.
 * Les paquets sont ceux de l'affectation qui ouvre l'espace ; ils décident des widgets disponibles.
 */
final class DashboardEspace
{
    public const DEPARTEMENT = 'departement';
    public const SERVICE = 'service';
    public const ETABLISSEMENT = 'etablissement';
    public const AUCUN = 'aucun';
    public const ETUDIANT = 'etudiant';

    /** @param list<string> $packages */
    private function __construct(
        public readonly string $type,
        public readonly string $cle,
        public readonly string $libelle,
        public readonly array $packages,
        public readonly ?Etablissement $etablissement = null,
        public readonly ?StructureDepartement $departement = null,
        public readonly ?StructureService $service = null,
        public readonly ?StructureDepartementPersonnel $affectationDepartement = null,
    ) {}

    /** @param list<string> $packages */
    public static function departement(StructureDepartementPersonnel $affectation, array $packages): self
    {
        $departement = $affectation->getDepartement();
        return new self(self::DEPARTEMENT, 'dep:'.$departement?->getId(), (string) $departement?->getLibelle(), $packages,
            $departement?->getEtablissement(), $departement, null, $affectation);
    }

    /** @param list<string> $packages */
    public static function service(PersonnelService $affectation, array $packages): self
    {
        $service = $affectation->getService();
        return new self(self::SERVICE, 'srv:'.$service?->getId(), (string) $service?->getLibelle(), $packages,
            $service?->getEtablissement(), null, $service);
    }

    /** @param list<string> $packages */
    public static function etablissement(Etablissement $etablissement, array $packages): self
    {
        return new self(self::ETABLISSEMENT, 'eta:'.$etablissement->getId(), (string) $etablissement->getLibelle(), $packages, $etablissement);
    }

    /** @param list<string> $packages */
    public static function aucun(array $packages): self
    {
        return new self(self::AUCUN, 'aucun', 'Mon espace', $packages);
    }

    /** @param list<string> $packages */
    public static function etudiant(array $packages): self
    {
        return new self(self::ETUDIANT, 'etudiant', 'Mon espace', $packages);
    }

    /** @return array{cle: string, type: string, libelle: string, etablissement: ?string} */
    public function toArray(): array
    {
        return ['cle' => $this->cle, 'type' => $this->type, 'libelle' => $this->libelle, 'etablissement' => $this->etablissement?->getLibelle()];
    }
}

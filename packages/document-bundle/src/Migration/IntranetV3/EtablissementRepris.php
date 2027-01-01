<?php

namespace DocumentBundle\Migration\IntranetV3;

use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use Doctrine\ORM\EntityManagerInterface;

/** Établissement des données reprises : celui du département, sinon l'établissement n° 1 (intranet d'origine). */
final class EtablissementRepris
{
    public static function pour(EntityManagerInterface $em, ?StructureDepartement $departement): Etablissement
    {
        return $departement?->getEtablissement()
            ?? $em->find(Etablissement::class, 1)
            ?? throw new \RuntimeException('L’établissement #1 est introuvable.');
    }
}

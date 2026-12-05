<?php

namespace App\Organisation;

use App\Entity\Etablissement;
use Doctrine\ORM\EntityManagerInterface;

/** Inclut les données des bundles, y compris les véhicules mutualisés sans personnel rattaché. */
final readonly class EtablissementLifecycle
{
    public function __construct(private EntityManagerInterface $em) {}

    public function possedeDesDonnees(Etablissement $etablissement): bool
    {
        if ($etablissement->getId() === null) return false;
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) continue;
            foreach ($metadata->getAssociationMappings() as $field => $mapping) {
                if ($mapping->targetEntity !== Etablissement::class) continue;
                $condition = $mapping->isToOne() ? 'source.'.$field.' = :etablissement' : ':etablissement MEMBER OF source.'.$field;
                $found = $this->em->createQueryBuilder()->select('1')->from($metadata->getName(), 'source')
                    ->where($condition)->setParameter('etablissement', $etablissement)->setMaxResults(1)->getQuery()->getOneOrNullResult();
                if ($found !== null) return true;
            }
        }
        return false;
    }
}

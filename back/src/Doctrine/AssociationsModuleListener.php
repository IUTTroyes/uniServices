<?php

namespace App\Doctrine;

use Doctrine\ORM\Event\LoadClassMetadataEventArgs;

/**
 * Déclare, depuis un module, les côtés inverses de relations portées par des entités du noyau.
 *
 * Le noyau garde la propriété PHP (collection ou objet nullable) mais aucun attribut ORM vers le module : sans le
 * module, la propriété n'est pas mappée et reste vide ; avec le module, la relation (cascade, orphanRemoval…) est
 * identique à une déclaration par attributs. Le côté propriétaire reste dans l'entité du module.
 *
 * Une sous-classe du module porte #[AsDoctrineListener(event: Events::loadClassMetadata)].
 */
abstract class AssociationsModuleListener
{
    /**
     * Classe du noyau => liste de mappings Doctrine, avec 'type' => 'oneToMany' | 'oneToOne'.
     *
     * @return array<class-string, list<array<string, mixed>>>
     */
    abstract protected function associations(): array;

    public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
    {
        $metadata = $args->getClassMetadata();
        foreach ($this->associations()[$metadata->getName()] ?? [] as $mapping) {
            if ($metadata->hasAssociation($mapping['fieldName'])) {
                continue;
            }
            $type = $mapping['type'];
            unset($mapping['type']);
            match ($type) {
                'oneToMany' => $metadata->mapOneToMany($mapping),
                'oneToOne' => $metadata->mapOneToOne($mapping),
                default => throw new \LogicException(sprintf('Type d\'association non géré : %s.', (string) $type)),
            };
        }
    }
}

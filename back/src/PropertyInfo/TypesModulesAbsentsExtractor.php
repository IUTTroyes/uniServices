<?php

namespace App\PropertyInfo;

use Symfony\Component\PropertyInfo\PropertyInfoExtractorInterface;
use Symfony\Component\PropertyInfo\PropertyInitializableExtractorInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\CompositeTypeInterface;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\WrappingTypeInterface;

/**
 * Neutralise les types qui désignent une classe d'un module non installé.
 *
 * Des entités du noyau exposent des relations vers des modules (ex. Personnel::$previsionnels, typée
 * Collection<int, Previsionnel> par PHPDoc et par addPrevisionnel()). Sans le module, API Platform et le
 * Serializer échoueraient sur cette classe inconnue : le type est alors rendu inconnu (null) et la propriété,
 * non mappée par Doctrine, reste une collection vide. Avec le module, les types sont transmis tels quels.
 *
 * Décore property_info et api_platform.property_info (config/services.yaml).
 */
final class TypesModulesAbsentsExtractor implements PropertyInfoExtractorInterface, PropertyInitializableExtractorInterface
{
    public function __construct(private readonly PropertyInfoExtractorInterface&PropertyInitializableExtractorInterface $inner)
    {
    }

    public function getType(string $class, string $property, array $context = []): ?Type
    {
        $type = $this->inner->getType($class, $property, $context);

        return null !== $type && self::designeClasseAbsente($type) ? null : $type;
    }

    public function getProperties(string $class, array $context = []): ?array
    {
        return $this->inner->getProperties($class, $context);
    }

    public function getShortDescription(string $class, string $property, array $context = []): ?string
    {
        return $this->inner->getShortDescription($class, $property, $context);
    }

    public function getLongDescription(string $class, string $property, array $context = []): ?string
    {
        return $this->inner->getLongDescription($class, $property, $context);
    }

    public function isReadable(string $class, string $property, array $context = []): ?bool
    {
        return $this->inner->isReadable($class, $property, $context);
    }

    public function isWritable(string $class, string $property, array $context = []): ?bool
    {
        return $this->inner->isWritable($class, $property, $context);
    }

    public function isInitializable(string $class, string $property, array $context = []): ?bool
    {
        return $this->inner->isInitializable($class, $property, $context);
    }

    private static function designeClasseAbsente(Type $type): bool
    {
        if ($type instanceof ObjectType) {
            $classe = $type->getClassName();
            if (!class_exists($classe) && !interface_exists($classe) && !enum_exists($classe)) {
                return true;
            }
        }
        if ($type instanceof GenericType) {
            foreach ($type->getVariableTypes() as $variable) {
                if (self::designeClasseAbsente($variable)) {
                    return true;
                }
            }
        }
        if ($type instanceof WrappingTypeInterface && self::designeClasseAbsente($type->getWrappedType())) {
            return true;
        }
        if ($type instanceof CompositeTypeInterface) {
            foreach ($type->getTypes() as $membre) {
                if (self::designeClasseAbsente($membre)) {
                    return true;
                }
            }
        }

        return false;
    }
}

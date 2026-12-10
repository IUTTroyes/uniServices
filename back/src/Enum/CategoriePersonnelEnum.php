<?php

namespace App\Enum;

/**
 * Catégorie statutaire du personnel : attribut de la personne, distinct de ses affectations.
 * Elle détermine les rôles calculés ROLE_TEACHER et ROLE_BIATSS (voir UserEffectivePermissionService).
 */
enum CategoriePersonnelEnum: string implements BadgeEnumInterface
{
    case ENSEIGNANT = 'ENSEIGNANT';
    case BIATSS = 'BIATSS';

    public function getLibelle(): string
    {
        return match ($this) {
            self::ENSEIGNANT => 'Enseignant',
            self::BIATSS => 'BIATSS',
        };
    }

    public function getBadge(): string
    {
        return match ($this) {
            self::ENSEIGNANT => 'success',
            self::BIATSS => 'warn',
        };
    }

    /**
     * Catégorie déduite du statut, utilisée pour la reprise et le rapport de cohérence.
     * Null pour un statut ambigu (assistant, contractuel, autre) : la catégorie est alors à renseigner.
     */
    public static function depuisStatut(?StatutEnum $statut): ?self
    {
        return match ($statut) {
            StatutEnum::MCF, StatutEnum::PU, StatutEnum::PR, StatutEnum::ATER, StatutEnum::PRAG, StatutEnum::PRCE,
            StatutEnum::ENSAM, StatutEnum::DO, StatutEnum::VAC, StatutEnum::PRO, StatutEnum::Profession,
            StatutEnum::PEPS, StatutEnum::PRCACDD => self::ENSEIGNANT,
            StatutEnum::BIATSS, StatutEnum::IE, StatutEnum::TEC, StatutEnum::ADM => self::BIATSS,
            default => null,
        };
    }

    /** Rôle calculé correspondant à la catégorie. */
    public function getRole(): string
    {
        return match ($this) {
            self::ENSEIGNANT => 'ROLE_TEACHER',
            self::BIATSS => 'ROLE_BIATSS',
        };
    }
}

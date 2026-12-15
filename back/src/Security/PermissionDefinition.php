<?php

namespace App\Security;

class PermissionDefinition
{
    public const INSTANCE = 'instance';
    public const ETABLISSEMENT = 'etablissement';
    public const SERVICE = 'service';
    public const DEPARTEMENT = 'departement';
    public const NIVEAUX = [self::INSTANCE, self::ETABLISSEMENT, self::SERVICE, self::DEPARTEMENT];

    /**
     * Fonctions métier qui regroupent les rôles dans les écrans d'attribution, dans l'ordre d'affichage. Un rôle attribuable
     * déclare la sienne ; les rôles calculés n'en ont pas (ils relèvent de la catégorie du personnel).
     */
    public const GROUPES = [
        'direction' => 'Direction',
        'pedagogie' => 'Pédagogie et scolarité',
        'communication' => 'Communication',
        'finance' => 'Finances',
        'stages' => 'Stages',
        'helpdesk' => 'Helpdesk',
        'questionnaires' => 'Questionnaires',
        'portfolio' => 'Portfolio',
        'parcauto' => 'Parc auto',
        'documents' => 'Documents',
        'previsionnel' => 'Prévisionnel (HRS)',
    ];

    /**
     * @param list<string> $niveaux niveaux où le rôle s'attribue (NIVEAUX) ; vide pour un rôle calculé, qui ne s'attribue jamais
     */
    public function __construct(
        private readonly string $code,
        private readonly string $role,
        private readonly string $label,
        private readonly string $package,
        private readonly array $inheritedRoles = [],
        private readonly bool $defaultAccess = false,
        /** Rôle déduit de la personne (catégorie, activité) : jamais attribué ni lu dans une affectation. */
        private readonly bool $calcule = false,
        private readonly array $niveaux = [],
        /** Clé de GROUPES ; null pour un rôle calculé. */
        private readonly ?string $groupe = null,
    ) {
        if (array_diff($niveaux, self::NIVEAUX) !== []) throw new \InvalidArgumentException('Niveau d’attribution inconnu pour '.$role.'.');
        if ($groupe !== null && !isset(self::GROUPES[$groupe])) throw new \InvalidArgumentException('Groupe inconnu pour '.$role.'.');
        if ($calcule && $niveaux !== []) throw new \InvalidArgumentException('Un rôle calculé ne s’attribue pas : '.$role.'.');
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getPackage(): string
    {
        return $this->package;
    }

    public function getInheritedRoles(): array
    {
        return $this->inheritedRoles;
    }

    public function isDefaultAccess(): bool
    {
        return $this->defaultAccess;
    }

    public function isCalcule(): bool
    {
        return $this->calcule;
    }

    /** @return list<string> */
    public function getNiveaux(): array
    {
        return $this->niveaux;
    }

    public function getGroupe(): ?string
    {
        return $this->groupe;
    }

    public function sAttribueA(string $niveau): bool
    {
        return in_array($niveau, $this->niveaux, true);
    }

    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'role' => $this->role,
            'label' => $this->label,
            'package' => $this->package,
            'inheritedRoles' => $this->inheritedRoles,
            'defaultAccess' => $this->defaultAccess,
            'calcule' => $this->calcule,
            'niveaux' => $this->niveaux,
            'groupe' => $this->groupe,
            'groupeLibelle' => $this->groupe === null ? null : self::GROUPES[$this->groupe],
            'groupeOrdre' => $this->groupe === null ? null : array_search($this->groupe, array_keys(self::GROUPES), true),
        ];
    }
}

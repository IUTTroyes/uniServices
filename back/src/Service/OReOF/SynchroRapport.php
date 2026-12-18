<?php

declare(strict_types=1);

namespace App\Service\OReOF;

/** Bilan d'une synchronisation : ce qui a été créé, mis à jour, laissé tel quel, et ce qui demande un regard humain. */
final class SynchroRapport
{
    public const ELEMENTS = ['pn', 'annees', 'semestres', 'ues', 'enseignements', 'liens'];

    /** @var array<string, array{crees: int, maj: int, inchanges: int}> */
    private array $compteurs = [];

    /** @var list<string> */
    private array $avertissements = [];

    /** @var list<string> */
    private array $absentsOreof = [];

    public function __construct(public readonly bool $simulation)
    {
        foreach (self::ELEMENTS as $e) {
            $this->compteurs[$e] = ['crees' => 0, 'maj' => 0, 'inchanges' => 0];
        }
    }

    public function cree(string $element): void
    {
        ++$this->compteurs[$element]['crees'];
    }

    public function maj(string $element): void
    {
        ++$this->compteurs[$element]['maj'];
    }

    public function inchange(string $element): void
    {
        ++$this->compteurs[$element]['inchanges'];
    }

    public function avertir(string $message): void
    {
        $this->avertissements[] = $message;
    }

    public function absentOreof(string $code): void
    {
        $this->absentsOreof[] = $code;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'simulation' => $this->simulation,
            'compteurs' => $this->compteurs,
            'avertissements' => $this->avertissements,
            'absentsOreof' => $this->absentsOreof,
        ];
    }
}

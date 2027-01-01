<?php

namespace App\Pilotage;

/** Anomalie signalée par un package. Aucun secret ni message technique : tout est affiché tel quel. */
final readonly class Alerte implements \JsonSerializable
{
    public const ERREUR = 'erreur';
    public const AVERTISSEMENT = 'avertissement';

    /**
     * @param list<string> $elements éléments concernés
     * @param ?string      $lien     route du frontend où corriger
     */
    public function __construct(
        public string $titre,
        public string $message,
        public string $niveau = self::AVERTISSEMENT,
        public array $elements = [],
        public ?string $lien = null,
    ) {
    }

    /** @return array{niveau: string, titre: string, message: string, elements: list<string>, lien: ?string} */
    public function jsonSerialize(): array
    {
        return ['niveau' => $this->niveau, 'titre' => $this->titre, 'message' => $this->message, 'elements' => $this->elements, 'lien' => $this->lien];
    }
}

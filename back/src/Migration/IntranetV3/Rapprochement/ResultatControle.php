<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3\Rapprochement;

final readonly class ResultatControle
{
    /**
     * @param list<array{cle: string, motif: string}>                                     $absents
     * @param list<array{cle: string, champ: string, v3: scalar|null, v4: scalar|null}>   $differences
     */
    public function __construct(
        public string $domaine,
        public int $attendus,
        public int $conformes,
        public array $absents,
        public array $differences,
    ) {
    }

    public function estConforme(): bool
    {
        return $this->conformes === $this->attendus;
    }

    /** @return array<string, int> */
    public function motifs(): array
    {
        $motifs = array_count_values(array_column($this->absents, 'motif'));
        arsort($motifs);

        return $motifs;
    }

    /** Nombre de lignes présentes dont au moins une valeur diffère. */
    public function nbDifferents(): int
    {
        return $this->attendus - $this->conformes - \count($this->absents);
    }
}

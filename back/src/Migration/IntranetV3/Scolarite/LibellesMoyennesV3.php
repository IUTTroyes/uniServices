<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3\Scolarite;

use Doctrine\DBAL\Connection;

/**
 * Nomme les moyennes historiques stockées par la V3 dans `scolarite`.
 * Clés des enseignements : `matiere_<id>`, `ressource_<id>`, `sae_<id>`, ou
 * l'id de la matière seul (2020). Clés des UE : id de l'UE.
 *
 * Le code et le libellé sont copiés avec la moyenne : la maquette V4 ne
 * contient pas les enseignements des années passées. Les clés V3 sont
 * conservées ; une référence disparue de la V3 reste sans code ni libellé.
 */
final class LibellesMoyennesV3
{
    private const REQUETES = [
        'matiere' => 'SELECT id, COALESCE(NULLIF(code_matiere, \'\'), NULLIF(code_element, \'\')) AS code, libelle FROM matiere',
        'ressource' => 'SELECT id, COALESCE(NULLIF(code_matiere, \'\'), NULLIF(code_element, \'\')) AS code, libelle FROM apc_ressource',
        'sae' => 'SELECT id, COALESCE(NULLIF(code_matiere, \'\'), NULLIF(code_element, \'\')) AS code, libelle FROM apc_sae',
        'ue' => 'SELECT id, NULLIF(code_element, \'\') AS code, libelle, numero_ue AS numero FROM ue',
    ];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $references = [];

    public function __construct(private readonly Connection $source)
    {
    }

    /**
     * @param array<int|string, mixed>|null $moyennes
     *
     * @return array<int|string, mixed>|null
     */
    public function enseignements(?array $moyennes): ?array
    {
        if (null === $moyennes) {
            return null;
        }

        foreach ($moyennes as $cle => $valeur) {
            if (is_int($cle)) {
                $moyennes[$cle] = $this->nommer('matiere', $cle, $valeur);
            } elseif (preg_match('/^(matiere|ressource|sae)_(\d+)$/', $cle, $parties)) {
                $moyennes[$cle] = $this->nommer($parties[1], (int) $parties[2], $valeur);
            }
        }

        return $moyennes;
    }

    /**
     * @param array<int|string, mixed>|null $moyennes
     *
     * @return array<int|string, mixed>|null
     */
    public function ues(?array $moyennes): ?array
    {
        if (null === $moyennes) {
            return null;
        }

        foreach ($moyennes as $cle => $valeur) {
            if (is_int($cle)) {
                $moyennes[$cle] = $this->nommer('ue', $cle, $valeur);
            }
        }

        return $moyennes;
    }

    private function nommer(string $type, int $oldId, mixed $valeur): mixed
    {
        if (!is_array($valeur)) {
            return $valeur;
        }

        if (!isset($this->references[$type])) {
            $this->references[$type] = [];
            foreach ($this->source->fetchAllAssociative(self::REQUETES[$type]) as $ligne) {
                $id = (int) $ligne['id'];
                unset($ligne['id']);
                $this->references[$type][$id] = $ligne;
            }
        }

        return array_replace($valeur, ['type' => $type, 'oldId' => $oldId], $this->references[$type][$oldId] ?? []);
    }
}

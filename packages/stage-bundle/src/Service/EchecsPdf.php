<?php

namespace StageBundle\Service;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Échecs de génération de PDF des sept derniers jours, pour la page de pilotage du super administrateur. Aucun message
 * technique n'est conservé ici (il reste dans les journaux).
 */
class EchecsPdf
{
    private const CLE = 'stage.echecs_pdf';
    private const DUREE = 604800;

    public function __construct(private readonly CacheItemPoolInterface $cache)
    {
    }

    public function signaler(string $document, int $dossier): void
    {
        $item = $this->cache->getItem(self::CLE);
        $echecs = [...$this->recents(), ['date' => time(), 'document' => $document, 'dossier' => $dossier]];
        $this->cache->save($item->set(\array_slice($echecs, -20))->expiresAfter(self::DUREE));
    }

    /** @return list<array{date: int, document: string, dossier: int}> */
    public function recents(): array
    {
        $echecs = $this->cache->getItem(self::CLE)->get() ?? [];

        return array_values(array_filter($echecs, static fn (array $e): bool => $e['date'] > time() - self::DUREE));
    }
}

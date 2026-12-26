<?php

declare(strict_types=1);

namespace App\Assistant;

use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Log\Logger;

/** Fichier dédié aux appels d'outils. Sans journal possible, aucun appel : l'erreur est volontairement bloquante. */
final class JournalAppels
{
    public static function creer(string $fichier): LoggerInterface
    {
        (new Filesystem())->mkdir(\dirname($fichier));

        return new Logger('info', $fichier);
    }
}

<?php

declare(strict_types=1);

namespace App\Assistant\Exception;

/** Refus dont le message peut être transmis au modèle et à l'utilisateur. */
final class OutilRefuseException extends \RuntimeException
{
    /** Même message pour une ressource absente ou interdite : ne pas révéler son existence. */
    public static function ressource(): self
    {
        return new self('Ressource introuvable ou non autorisée.');
    }
}

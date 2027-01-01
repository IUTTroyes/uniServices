<?php

namespace App\Pilotage;

/** Résultat d'un contrôle de service. Le message est rédigé pour l'affichage : jamais d'exception, d'hôte ni de chemin. */
final readonly class ResultatControle
{
    private function __construct(public string $etat, public string $message)
    {
    }

    public static function ok(string $message): self
    {
        return new self('ok', $message);
    }

    public static function avertissement(string $message): self
    {
        return new self('avertissement', $message);
    }

    public static function erreur(string $message): self
    {
        return new self('erreur', $message);
    }

    /** Service non configuré ou que l'on ne sait pas vérifier sans effet réel. */
    public static function neutre(string $message): self
    {
        return new self('neutre', $message);
    }
}

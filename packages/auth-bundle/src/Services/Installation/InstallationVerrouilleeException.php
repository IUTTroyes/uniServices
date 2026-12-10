<?php

namespace AuthBundle\Services\Installation;

/** Un compte existe déjà : l'assistant d'installation n'est plus utilisable. */
final class InstallationVerrouilleeException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('L’application est déjà installée.');
    }
}

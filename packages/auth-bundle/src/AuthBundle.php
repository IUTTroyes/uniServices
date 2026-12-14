<?php

namespace AuthBundle;

use App\Bundle\ModuleBundle;

/** Services, entités, templates et routes : voir App\Bundle\ModuleBundle. */
class AuthBundle extends ModuleBundle
{
    /** Seul l'assistant d'installation est routé : AuthBundle\Controller\AuthController double App\Controller\AuthController. */
    public function routes(): array
    {
        return [$this->getPath().'/src/Controller/InstallationController.php'];
    }
}

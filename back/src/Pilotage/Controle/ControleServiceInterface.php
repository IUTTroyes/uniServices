<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * État d'un service pour la page de pilotage. Le contrôle doit être rapide (délai de l'ordre de 2 secondes) et sans
 * effet : aucun envoi, aucune écriture.
 */
#[AutoconfigureTag('app.controle_service')]
interface ControleServiceInterface
{
    public function getCle(): string;

    public function getLibelle(): string;

    public function controler(): ResultatControle;
}

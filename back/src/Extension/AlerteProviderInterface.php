<?php

namespace App\Extension;

use App\Pilotage\Alerte;

/**
 * À implémenter dans un package pour signaler ses anomalies sur la page de pilotage (super administrateur).
 * Étiquetée automatiquement « app.alerte_provider » (voir Kernel::EXTENSIONS).
 */
interface AlerteProviderInterface
{
    /** Intitulé du contrôle, affiché notamment lorsqu'il ne peut pas être effectué. */
    public function getLibelle(): string;

    /** @return iterable<Alerte> aucune alerte lorsque tout est en ordre */
    public function getAlertes(): iterable;
}

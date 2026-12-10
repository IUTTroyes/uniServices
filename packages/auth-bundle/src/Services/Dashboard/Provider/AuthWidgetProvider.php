<?php

namespace AuthBundle\Services\Dashboard\Provider;

use App\Domain\Dashboard\WidgetDefinition;
use App\Domain\Dashboard\WidgetProviderInterface;
use App\Repository\EtablissementRepository;

class AuthWidgetProvider implements WidgetProviderInterface
{

    public function __construct(private \App\Organisation\ContexteEtablissement $contexte)
    {

    }

    /**
     * @inheritDoc
     */
    public function getWidgets(): array
    {
        return [
                new WidgetDefinition('auth.actus_ext', 'auth', 'Actualités de ' . $this->getEtablissementLibelle(), 'pi pi-calendar', 'ExtActusWidget', 'large', defaultConfig: ['position' => 3, 'colSpan' => 2, 'rowSpan' => 1]),
                new WidgetDefinition('auth.actus_int', 'auth', 'Actualités du département', 'pi pi-calendar', 'IntActusWidget', 'large', defaultConfig: ['position' => 4, 'colSpan' => 2, 'rowSpan' => 1]),
        ];
    }

    public function getEtablissementLibelle(): string
    {
        $etablissement = $this->contexte->courant();
        return $etablissement ? $etablissement->getLibelle() : '';
    }

    public function getBundleCode(): string
    {
        return 'auth';
    }

    public function getBundleLabel(): string
    {
        return 'Auth';
    }
}

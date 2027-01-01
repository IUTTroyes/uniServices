<?php

namespace App\Pilotage;

use App\Extension\AlerteProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Rassemble les alertes des packages ; un contrôle en échec n'interrompt pas les autres. */
class AlerteRegistry
{
    /** @param iterable<AlerteProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator('app.alerte_provider')]
        private readonly iterable $providers,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** @return array{alertes: list<Alerte>, indisponibles: list<string>} */
    public function collecter(): array
    {
        $alertes = [];
        $indisponibles = [];
        foreach ($this->providers as $provider) {
            try {
                $trouvees = [];
                foreach ($provider->getAlertes() as $alerte) {
                    $trouvees[] = $alerte;
                }
                array_push($alertes, ...$trouvees);
            } catch (\Throwable $e) {
                $this->logger?->error('Contrôle d’alertes en échec : '.$provider::class, ['exception' => $e]);
                $indisponibles[] = $provider->getLibelle();
            }
        }

        return ['alertes' => $alertes, 'indisponibles' => $indisponibles];
    }
}

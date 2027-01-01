<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsTaggedItem(priority: 40)]
final class GotenbergControle implements ControleServiceInterface
{
    private const DELAI = 2;

    public function __construct(#[Autowire(service: 'gotenberg.client')] private readonly HttpClientInterface $client)
    {
    }

    public function getCle(): string
    {
        return 'gotenberg';
    }

    public function getLibelle(): string
    {
        return 'Génération des PDF (Gotenberg)';
    }

    public function controler(): ResultatControle
    {
        $code = $this->client->request('GET', 'health', ['timeout' => self::DELAI, 'max_duration' => self::DELAI])->getStatusCode();

        return $code === 200
            ? ResultatControle::ok('Le service répond.')
            : ResultatControle::erreur('Le service se déclare indisponible.');
    }
}

<?php

declare(strict_types=1);

namespace App\Service\OReOF;

use App\Entity\Etablissement;
use App\Service\Etablissement\EtablissementSettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Accès en lecture à l'API publique ORéOF « site/web/v2 ».
 *
 * L'URL de base vient de l'intégration « maquette » de l'établissement
 * (Configuration > Établissement > Intégrations) ; à défaut, l'API de production d'ORéOF.
 */
class OreofClient
{
    public const URL_PAR_DEFAUT = 'https://oreof.univ-reims.fr/api/site/web/v2';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly EtablissementSettingsService $settings,
    ) {
    }

    public function urlDeBase(?Etablissement $etablissement): string
    {
        $url = $etablissement ? $this->settings->getMaquetteApiUrl($etablissement) : null;

        return rtrim($url ?: self::URL_PAR_DEFAUT, '/');
    }

    /**
     * Offre de formation validée (formations et leurs parcours).
     *
     * @return list<array<string, mixed>>
     */
    public function offre(?Etablissement $etablissement): array
    {
        return $this->get($this->urlDeBase($etablissement));
    }

    /**
     * Maquette validée CFVU d'un parcours (identifiant `id` du parcours dans l'offre).
     * On suit le lien `maquette-json` de la fiche `parcours/{id}/cfvu-valid`, comme le fait le site.
     *
     * @return array<string, mixed>
     */
    public function maquette(?Etablissement $etablissement, int $parcoursId): array
    {
        $base = $this->urlDeBase($etablissement);
        $fiche = $this->get($base . '/parcours/' . $parcoursId . '/cfvu-valid');

        return $this->get($fiche['maquette-json'] ?? $base . '/parcours/' . $parcoursId . '/maquette');
    }

    /** @return array<mixed> */
    private function get(string $url): array
    {
        $response = $this->httpClient->request('GET', $url, [
            'timeout' => 60,
            'max_redirects' => 3,
            'headers' => ['Accept' => 'application/json'],
        ]);

        try {
            $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException('Réponse ORéOF illisible : ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($data)) {
            throw new \RuntimeException('Réponse ORéOF inattendue.');
        }

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Assistant\Exception\ModeleIndisponibleException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Modèle hébergé par l'établissement, derrière une API « chat completions » (vLLM, Ollama, llama.cpp, LM Studio…).
 * Aucune adresse par défaut : sans configuration, l'assistant est désactivé et rien ne sort de l'application.
 */
final readonly class ModeleLocal implements ModeleInterface
{
    public function __construct(
        private HttpClientInterface $client,
        #[Autowire('%env(default::ASSISTANT_IA_URL)%')]
        private ?string $url = null,
        #[Autowire('%env(default::ASSISTANT_IA_MODELE)%')]
        private ?string $modele = null,
        #[\SensitiveParameter]
        #[Autowire('%env(default::ASSISTANT_IA_CLE)%')]
        private ?string $cle = null,
    ) {
    }

    public function estConfigure(): bool
    {
        return ($this->url ?? '') !== '' && ($this->modele ?? '') !== '';
    }

    public function repondre(array $messages, array $outils, float $delai): array
    {
        if (!$this->estConfigure()) {
            throw new ModeleIndisponibleException('Assistant non configuré.');
        }
        $corps = ['model' => $this->modele, 'messages' => $messages, 'temperature' => 0, 'stream' => false];
        if ($outils !== []) {
            $corps['tools'] = $outils;
        }
        // Aucune redirection : les échanges ne doivent pas quitter le serveur configuré.
        $options = ['json' => $corps, 'timeout' => $delai, 'max_duration' => $delai, 'max_redirects' => 0];
        if (($this->cle ?? '') !== '') {
            $options['auth_bearer'] = $this->cle;
        }

        try {
            $message = $this->client->request('POST', rtrim((string) $this->url, '/').'/chat/completions', $options)
                ->toArray()['choices'][0]['message'] ?? null;
        } catch (ExceptionInterface $e) {
            throw new ModeleIndisponibleException('Le modèle local ne répond pas.', previous: $e);
        }
        if (!is_array($message)) {
            throw new ModeleIndisponibleException('Réponse du modèle local inexploitable.');
        }

        $appels = [];
        foreach (is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [] as $i => $appel) {
            $nom = $appel['function']['name'] ?? null;
            if (!is_string($nom)) {
                continue;
            }
            $arguments = $appel['function']['arguments'] ?? '{}';
            $id = $appel['id'] ?? null;
            $appels[] = [
                'id' => is_string($id) && $id !== '' ? $id : 'appel_'.$i,
                'nom' => $nom,
                'arguments' => is_string($arguments) ? $arguments : (string) json_encode($arguments ?: new \stdClass()),
            ];
        }

        return ['contenu' => is_string($message['content'] ?? null) ? $message['content'] : '', 'appels' => $appels];
    }
}

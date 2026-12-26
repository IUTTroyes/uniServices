<?php

namespace App\Tests\Assistant;

use App\Assistant\Exception\ModeleIndisponibleException;
use App\Assistant\ModeleLocal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ModeleLocalTest extends TestCase
{
    public function testSansConfigurationRienNEstEnvoye(): void
    {
        $client = new MockHttpClient(static fn () => self::fail('Aucune requête ne doit partir.'));
        $modele = new ModeleLocal($client, null, null);
        self::assertFalse($modele->estConfigure());
        self::assertFalse((new ModeleLocal($client, 'http://ia.test/v1', ''))->estConfigure());

        $this->expectException(ModeleIndisponibleException::class);
        $modele->repondre([], [], 5);
    }

    public function testEchangeAvecOutils(): void
    {
        $reponse = new MockResponse((string) json_encode(['choices' => [['message' => ['content' => null, 'tool_calls' => [
            ['id' => 'a', 'function' => ['name' => 'synthese', 'arguments' => '{"semestreId":3}']],
            ['function' => ['name' => 'lister', 'arguments' => []]],
        ]]]]]));
        $modele = new ModeleLocal(new MockHttpClient($reponse), 'http://ia.test/v1/', 'local', 'cle-de-test');

        $resultat = $modele->repondre([['role' => 'user', 'content' => 'Bonjour']], [['type' => 'function']], 12.5);

        self::assertSame(['contenu' => '', 'appels' => [
            ['id' => 'a', 'nom' => 'synthese', 'arguments' => '{"semestreId":3}'],
            ['id' => 'appel_1', 'nom' => 'lister', 'arguments' => '{}'],
        ]], $resultat);
        self::assertSame('http://ia.test/v1/chat/completions', $reponse->getRequestUrl());
        self::assertSame(0, $reponse->getRequestOptions()['max_redirects']);
        self::assertSame(12.5, $reponse->getRequestOptions()['max_duration']);
        self::assertContains('Authorization: Bearer cle-de-test', $reponse->getRequestOptions()['headers']);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function pannes(): iterable
    {
        yield 'erreur du serveur' => [new MockResponse('non', ['http_code' => 500])];
        yield 'redirection' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://ailleurs.test']])];
        yield 'réponse illisible' => [new MockResponse('pas du JSON')];
        yield 'réponse vide' => [new MockResponse('{"choices":[]}')];
        yield 'délai dépassé' => [new MockResponse('', ['error' => 'timeout'])];
    }

    #[DataProvider('pannes')]
    public function testUnePanneDonneUneSeuleErreur(MockResponse $reponse): void
    {
        $this->expectException(ModeleIndisponibleException::class);
        (new ModeleLocal(new MockHttpClient($reponse), 'http://ia.test/v1', 'local'))->repondre([], [], 5);
    }
}

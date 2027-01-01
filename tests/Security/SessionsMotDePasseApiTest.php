<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\ResetToken;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use PHPUnit\Framework\Attributes\DataProvider;
use StageBundle\Tests\Api\StageApiTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class SessionsMotDePasseApiTest extends StageApiTestCase
{
    private const ANCIEN = 'Ancien-Mot2Passe!';
    private const NOUVEAU = 'Nouveau-Mot2Passe!';

    /** @return iterable<string, array{string}> */
    public static function comptes(): iterable
    {
        yield 'personnel' => ['personnel'];
        yield 'étudiant' => ['etudiant'];
    }

    #[DataProvider('comptes')]
    public function testReinitialiserLeMotDePasseFermeLesSessionsDeLaPersonneSeulement(string $type): void
    {
        $personne = $this->compte($type);
        $autre = $this->compte($type);
        $jeton = bin2hex(random_bytes(32));
        $reset = (new ResetToken())->setToken(hash('sha256', $jeton));
        $personne instanceof Etudiant ? $reset->setEtudiant($personne) : $reset->setPersonnel($personne);
        $this->em->persist($reset);
        $this->enregistrer();
        $login = $personne->getUserIdentifier();

        $poste = $this->connecter($login, self::ANCIEN);
        $telephone = $this->connecter($login, self::ANCIEN);
        $sessionAutre = $this->connecter($autre->getUserIdentifier(), self::ANCIEN);
        $renouvellement = $this->renouveler($poste);
        self::assertTrue($renouvellement->isSuccessful(), 'session renouvelable avant le changement');
        $poste = $this->cookie($renouvellement);

        $reponse = $this->appeler('/api/reset_password', ['token' => $jeton, 'password' => self::NOUVEAU]);
        self::assertTrue($reponse->isSuccessful(), (string) $reponse->getContent());

        self::assertSame(401, $this->renouveler($poste)->getStatusCode(), 'première session fermée');
        self::assertSame(401, $this->renouveler($telephone)->getStatusCode(), 'seconde session fermée');
        self::assertTrue($this->renouveler($sessionAutre)->isSuccessful(), 'session d’une autre personne conservée');
        self::assertTrue($this->renouveler($this->connecter($login, self::NOUVEAU))->isSuccessful(), 'nouvelle connexion possible');
    }

    public function testModifierUnAutreChampConserveLaSession(): void
    {
        $personne = $this->compte('personnel');
        $this->enregistrer();
        $session = $this->connecter($personne->getUserIdentifier(), self::ANCIEN);

        $this->em->getRepository(Personnel::class)->find($personne->getId())->setPrenom('Autre');
        $this->em->flush();

        self::assertTrue($this->renouveler($session)->isSuccessful());
    }

    private function compte(string $type): Personnel|Etudiant
    {
        $compte = 'etudiant' === $type ? $this->etudiant() : $this->personnel();
        $compte->setPassword($this->service('security.user_password_hasher')->hashPassword($compte, self::ANCIEN));

        return $compte;
    }

    private function connecter(string $login, string $motDePasse): string
    {
        $reponse = $this->appeler('/api/login', ['username' => $login, 'password' => $motDePasse]);
        self::assertTrue($reponse->isSuccessful(), (string) $reponse->getContent());

        return $this->cookie($reponse);
    }

    private function renouveler(string $session): Response
    {
        return $this->appeler('/api/token/refresh', [], ['refresh_token' => $session]);
    }

    private function cookie(Response $reponse): string
    {
        $valeur = null;
        foreach ($reponse->headers->getCookies() as $cookie) {
            if ('refresh_token' === $cookie->getName()) {
                $valeur = $cookie->getValue();
            }
        }
        self::assertNotEmpty($valeur, 'cookie de session posé');

        return $valeur;
    }

    /**
     * @param array<string, string> $json
     * @param array<string, string> $cookies
     */
    private function appeler(string $uri, array $json, array $cookies = []): Response
    {
        // Adresse propre à chaque appel : les limiteurs par IP gardent leur état d'un test à l'autre.
        $ip = sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254));
        $requete = Request::create($uri, 'POST', [], $cookies, [], [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip,
        ], json_encode($json, \JSON_THROW_ON_ERROR | \JSON_FORCE_OBJECT));
        $reponse = $this->service('kernel')->handle($requete);
        $this->em = $this->service('doctrine')->getManager();

        return $reponse;
    }
}

<?php

namespace App\Tests\Assistant;

use ApiPlatform\Metadata\Post;
use App\Assistant\RegistreOutils;
use App\Entity\Users\Personnel;
use App\Entity\Users\PersonnelJetonMcp;
use App\Extension\OutilAssistantInterface;
use App\Repository\PersonnelJetonMcpRepository;
use App\State\Processor\Personnel\PersonnelJetonMcpProcessor;
use StageBundle\Tests\Api\StageApiTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Serveur MCP par HTTP : activation, authentification, outils exposés et refus. */
final class McpServeurTest extends StageApiTestCase
{
    private ?string $session = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = null;
        $_SERVER['MCP_ACTIF'] = $_ENV['MCP_ACTIF'] = '1';
    }

    protected function tearDown(): void
    {
        $_SERVER['MCP_ACTIF'] = $_ENV['MCP_ACTIF'] = '0';
        parent::tearDown();
    }

    private function mcp(string $methode, array $parametres = [], ?string $jeton = null, string $hote = 'localhost', string $uri = '/mcp'): Response
    {
        $serveur = ['HTTP_HOST' => $hote, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
        if ($jeton !== null) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer '.$jeton;
        }
        if ($this->session !== null) {
            $serveur += ['HTTP_MCP_SESSION_ID' => $this->session, 'HTTP_MCP_PROTOCOL_VERSION' => '2025-06-18'];
        }
        $message = ['jsonrpc' => '2.0', 'method' => $methode, 'params' => $parametres ?: new \stdClass()];
        if (!str_starts_with($methode, 'notifications/')) {
            $message['id'] = 1;
        }
        $reponse = $this->service('kernel')->handle(Request::create($uri, 'POST', [], [], [], $serveur, json_encode($message, \JSON_THROW_ON_ERROR)));
        $this->em = $this->service('doctrine')->getManager();

        return $reponse;
    }

    private function initialiser(?string $jeton, string $hote = 'localhost'): Response
    {
        $reponse = $this->mcp('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']], $jeton, $hote);
        $this->session = $reponse->headers->get('Mcp-Session-Id');

        return $reponse;
    }

    private function jeton(Personnel $personnel, string $maintenant = 'now'): string
    {
        // Repris en base : une requête précédente a pu renouveler le gestionnaire d'entités.
        $personnel = $this->em->find(Personnel::class, $personnel->getId());
        $jeton = (new PersonnelJetonMcp())->setLibelle('Test')->emettre($personnel, new \DateTimeImmutable($maintenant));
        $this->em->persist($jeton);
        $this->em->flush();

        return $jeton->getJeton();
    }

    private function connecter(Personnel $personnel): string
    {
        $jeton = $this->jeton($personnel);
        $reponse = $this->initialiser($jeton);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $this->mcp('notifications/initialized', [], $jeton);

        return $jeton;
    }

    private function appeler(string $jeton, string $outil, array $arguments): array
    {
        return $this->json($this->mcp('tools/call', ['name' => $outil, 'arguments' => $arguments ?: new \stdClass()], $jeton));
    }

    public function testAbsentSansActivation(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();
        $_SERVER['MCP_ACTIF'] = $_ENV['MCP_ACTIF'] = '0';

        self::assertSame(404, $this->initialiser($this->jeton($personnel))->getStatusCode());
    }

    public function testExigeUnJetonMcpValideEnEnTete(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();
        $valide = $this->jeton($personnel);
        $expire = $this->jeton($personnel, '-31 days');

        self::assertSame(401, $this->initialiser(null)->getStatusCode(), 'sans jeton');
        self::assertSame(401, $this->initialiser('usmcp_x')->getStatusCode(), 'jeton quelconque');
        self::assertSame(401, $this->initialiser($expire)->getStatusCode(), 'jeton expiré');
        self::assertSame(401, $this->initialiser(PersonnelJetonMcp::calculerEmpreinte($valide))->getStatusCode(), 'empreinte lue en base');
        self::assertSame(401, $this->mcp('initialize', [], null, 'localhost', '/mcp?access_token='.$valide)->getStatusCode(), 'jeton dans l’adresse');
        self::assertSame(200, $this->initialiser($valide)->getStatusCode());
    }

    public function testCycleDeVieDUnJetonParLApi(): void
    {
        $dept = $this->departement();
        $personnel = $this->personnel($dept);
        $autre = $this->personnel($dept, ['SUPER_ADMIN']);
        $etudiant = $this->etudiant();
        $this->enregistrer();
        $creer = fn ($qui, array $corps) => $this->requete('POST', '/api/jetons_mcp', $qui, $corps, contentType: 'application/ld+json');

        self::assertSame(401, $creer(null, ['libelle' => 'x'])->getStatusCode());
        self::assertSame(403, $creer($etudiant, ['libelle' => 'x'])->getStatusCode());
        self::assertSame(422, $creer($personnel, ['libelle' => '  '])->getStatusCode());
        self::assertSame(422, $creer($personnel, ['libelle' => 'x', 'dureeJours' => 3650])->getStatusCode());

        $reponse = $creer($personnel, ['libelle' => ' Mon client ', 'dureeJours' => 7, 'personnel' => '/api/personnels/'.$autre->getId(), 'empreinte' => 'x']);
        self::assertSame(201, $reponse->getStatusCode(), (string) $reponse->getContent());
        $cree = $this->json($reponse);
        self::assertSame('Mon client', $cree['libelle']);
        self::assertSame(7, (new \DateTimeImmutable($cree['creeLe']))->diff(new \DateTimeImmutable($cree['expireLe']))->days);
        self::assertArrayNotHasKey('empreinte', $cree);

        // La valeur n'est plus jamais renvoyée, et personne d'autre ne voit ni ne révoque le jeton.
        $liste = (string) $this->requete('GET', '/api/jetons_mcp', $personnel)->getContent();
        self::assertStringContainsString('Mon client', $liste);
        self::assertStringNotContainsString($cree['jeton'], $liste);
        self::assertStringNotContainsString(PersonnelJetonMcp::calculerEmpreinte($cree['jeton']), $liste);
        self::assertStringNotContainsString('Mon client', (string) $this->requete('GET', '/api/jetons_mcp', $autre)->getContent());
        self::assertSame(403, $this->requete('GET', '/api/jetons_mcp', $etudiant)->getStatusCode());
        $adresse = '/api/jetons_mcp/'.$cree['id'];
        self::assertSame(403, $this->requete('GET', $adresse, $autre)->getStatusCode());
        self::assertSame(403, $this->requete('DELETE', $adresse, $autre)->getStatusCode());

        self::assertSame(200, $this->initialiser($cree['jeton'])->getStatusCode());
        self::assertNotNull($this->json($this->requete('GET', $adresse, $personnel))['utiliseLe']);
        self::assertSame(204, $this->requete('DELETE', $adresse, $personnel)->getStatusCode());
        self::assertSame(401, $this->initialiser($cree['jeton'])->getStatusCode(), 'jeton révoqué');
    }

    public function testUnChangementDeMotDePasseRevoqueLesJetons(): void
    {
        $dept = $this->departement();
        $personnel = $this->personnel($dept);
        $voisin = $this->personnel($dept);
        $this->enregistrer();
        $jeton = $this->jeton($personnel);
        $jetonVoisin = $this->jeton($voisin);

        $personnel = $this->em->find(Personnel::class, $personnel->getId());
        $personnel->setPrenom('Autre');
        $this->em->flush();
        self::assertSame(200, $this->initialiser($jeton)->getStatusCode(), 'une autre modification ne révoque rien');

        $this->em->find(Personnel::class, $personnel->getId())->setPassword('nouvelle-empreinte');
        $this->em->flush();
        self::assertSame(401, $this->initialiser($jeton)->getStatusCode(), 'jeton révoqué');
        self::assertSame(200, $this->initialiser($jetonVoisin)->getStatusCode(), 'jeton d’une autre personne');
    }

    public function testSeulUnSuperAdministrateurRevoqueLesJetonsDUnePersonne(): void
    {
        $dept = $this->departement();
        $personnel = $this->personnel($dept);
        $voisin = $this->personnel($dept);
        $chef = $this->personnel($dept, ['ROLE_ADMIN_DEPARTEMENT']);
        $admin = $this->personnel($dept, ['SUPER_ADMIN']);
        $etudiant = $this->etudiant();
        $this->enregistrer();
        $jeton = $this->jeton($personnel);
        $jetonVoisin = $this->jeton($voisin);
        $adresse = '/api/personnels/'.$personnel->getId().'/jetons_mcp';

        self::assertSame(401, $this->requete('DELETE', $adresse, null)->getStatusCode());
        foreach ([$etudiant, $voisin, $chef, $personnel] as $qui) {
            self::assertSame(403, $this->requete('DELETE', $adresse, $qui)->getStatusCode());
        }
        self::assertSame(200, $this->initialiser($jeton)->getStatusCode());

        self::assertSame(404, $this->requete('DELETE', '/api/personnels/999999999/jetons_mcp', $admin)->getStatusCode());
        $reponse = $this->requete('DELETE', $adresse, $admin);
        self::assertSame(204, $reponse->getStatusCode());
        self::assertSame('', (string) $reponse->getContent());
        self::assertSame(401, $this->initialiser($jeton)->getStatusCode(), 'jeton révoqué');
        self::assertSame(200, $this->initialiser($jetonVoisin)->getStatusCode(), 'jeton d’une autre personne');
        self::assertNotNull($this->em->find(Personnel::class, $personnel->getId()), 'le compte est conservé');
    }

    public function testLimiteLeNombreDeJetons(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();
        $this->jeton($personnel, '-31 days');
        for ($i = 0; $i < 4; ++$i) {
            $this->jeton($personnel);
        }
        $creer = fn () => $this->requete('POST', '/api/jetons_mcp', $personnel, ['libelle' => 'x'], contentType: 'application/ld+json')->getStatusCode();

        self::assertSame(201, $creer(), 'un jeton expiré ne compte pas');
        self::assertSame(5, $this->em->getRepository(PersonnelJetonMcp::class)->count([]), 'jeton expiré purgé');
        self::assertSame(422, $creer());
    }

    public function testNEmetAucunJetonSansActivation(): void
    {
        $service = $this->service(...);
        $processor = new PersonnelJetonMcpProcessor(
            false, $service('security.helper'), $service(PersonnelJetonMcpRepository::class), $service('clock'), $service('api_platform.doctrine.orm.state.persist_processor'),
        );

        $this->expectException(NotFoundHttpException::class);
        $processor->process(new PersonnelJetonMcp(), new Post());
    }

    public function testLesJetonsDeSessionEtMcpNeSontPasInterchangeables(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();

        $jwt = $this->service('lexik_jwt_authentication.jwt_manager')->create($personnel);
        self::assertSame(401, $this->initialiser($jwt)->getStatusCode(), 'jeton de session sur le MCP');

        $requete = Request::create('/api/assistant', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->jeton($personnel)]);
        self::assertSame(401, $this->service('kernel')->handle($requete)->getStatusCode(), 'jeton MCP sur l’API');
    }

    public function testRefuseUnHoteDistant(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();

        self::assertSame(403, $this->initialiser($this->jeton($personnel), 'exemple.fr')->getStatusCode());
    }

    public function testExposeSeulementLesOutilsDeLAssistantEnLectureSeule(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();
        $jeton = $this->connecter($personnel);

        $outils = $this->json($this->mcp('tools/list', [], $jeton))['result']['tools'];
        $attendus = array_map(static fn (OutilAssistantInterface $o) => $o->nom(), $this->service(RegistreOutils::class)->tous());
        self::assertEqualsCanonicalizing($attendus, array_column($outils, 'name'));
        foreach ($outils as $outil) {
            self::assertTrue($outil['annotations']['readOnlyHint'], $outil['name']);
            self::assertFalse($outil['inputSchema']['additionalProperties'], $outil['name']);
        }
    }

    public function testAppliqueLesDroitsDeLaPersonneMemeAvecUneSessionReprise(): void
    {
        $dept = $this->departement('A');
        $responsable = $this->personnel($dept, ['ROLE_STAGE_MANAGER']);
        $voisin = $this->personnel($this->departement('B'), ['ROLE_STAGE_MANAGER']);
        $periode = $this->periode($dept);
        $this->enregistrer();
        $id = $periode->getId();
        $jetonVoisin = $this->jeton($voisin);

        $jeton = $this->connecter($responsable);
        self::assertSame([$id], array_column($this->appeler($jeton, 'lister_periodes_stage', [])['result']['structuredContent']['periodes'], 'periodeId'));
        self::assertSame(0, $this->appeler($jeton, 'etat_stages', ['periodeId' => $id])['result']['structuredContent']['nbDossiers']);

        // Même identifiant de session MCP, autre personne : seul le jeton compte.
        $refus = $this->appeler($jetonVoisin, 'etat_stages', ['periodeId' => $id])['result'];
        self::assertTrue($refus['isError']);
        self::assertSame('Ressource introuvable ou non autorisée.', $refus['content'][0]['text']);

        foreach ([['periodeId' => 'x'], ['periodeId' => 0], ['periodeId' => $id, 'autre' => 1], []] as $arguments) {
            self::assertArrayHasKey('error', $this->appeler($jeton, 'etat_stages', $arguments));
        }
        self::assertArrayHasKey('error', $this->appeler($jeton, 'inconnu', []));
    }
}

<?php

namespace App\Tests\Assistant;

use App\Assistant\AssistantService;
use App\Assistant\Exception\ModeleIndisponibleException;
use App\Assistant\Exception\OutilRefuseException;
use App\Assistant\ModeleInterface;
use App\Assistant\RegistreOutils;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class AssistantServiceTest extends TestCase
{
    private const QUESTION = [['role' => 'user', 'content' => 'Où en est le S3 ?']];

    private function outil(): OutilAssistantInterface
    {
        return new class implements OutilAssistantInterface {
            /** @var list<array{Personnel, array<string, int>}> */
            public array $appels = [];
            public function nom(): string { return 'synthese'; }
            public function libelle(): string { return 'Synthèse'; }
            public function description(): string { return 'Synthèse d’un semestre.'; }
            public function parametres(): array { return ['semestreId' => ['description' => 'Semestre', 'requis' => true]]; }
            public function executer(Personnel $personnel, array $arguments): array
            {
                $this->appels[] = [$personnel, $arguments];
                if ($arguments['semestreId'] === 9) throw OutilRefuseException::ressource();

                return ['contexte' => ['ressource' => 'S3'], 'ecart' => -12.5];
            }
        };
    }

    /** @param list<array{string, list<array{string, string}>}> $reponses [texte, [[outil, arguments JSON]]] */
    private function modele(array $reponses, ?MockClock $horloge = null): ModeleInterface
    {
        return new class($reponses, $horloge) implements ModeleInterface {
            public array $recus = [];
            public array $delais = [];
            public function __construct(private array $reponses, private ?MockClock $horloge) {}
            public function estConfigure(): bool { return true; }
            public function repondre(array $messages, array $outils, float $delai): array
            {
                $this->delais[] = $delai;
                $this->horloge?->sleep(20);
                $this->recus[] = [$messages, $outils];
                [$texte, $appels] = count($this->reponses) > 1 ? array_shift($this->reponses) : $this->reponses[0];

                return ['contenu' => $texte, 'appels' => array_map(static fn ($a) => ['id' => 'x', 'nom' => $a[0], 'arguments' => $a[1]], $appels)];
            }
        };
    }

    private function registre(OutilAssistantInterface $outil): RegistreOutils
    {
        return new RegistreOutils([$outil], new NullLogger());
    }

    public function testLeResultatDeLOutilEstTransmisAuModele(): void
    {
        $outil = $this->outil();
        $modele = $this->modele([['', [['synthese', '{"semestreId":"3"}']]], ['Il manque 12,5 h.', []]]);
        $personnel = new Personnel();

        $resultat = (new AssistantService($modele, $this->registre($outil)))->repondre($personnel, self::QUESTION);

        self::assertSame([[$personnel, ['semestreId' => 3]]], $outil->appels, 'l’outil reçoit la personne connectée et un entier');
        self::assertSame('Il manque 12,5 h.', $resultat['reponse']);
        self::assertSame([['outil' => 'synthese', 'libelle' => 'Synthèse', 'statut' => 'ok', 'contexte' => ['ressource' => 'S3']]], $resultat['sources']);
        $messages = $modele->recus[1][0];
        self::assertSame(['system', 'user', 'assistant', 'tool'], array_column($messages, 'role'));
        self::assertStringContainsString('-12.5', $messages[3]['content']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refus(): iterable
    {
        yield 'ressource interdite' => ['synthese', '{"semestreId":9}', 'introuvable ou non autorisée'];
        yield 'outil inventé' => ['supprimer_tout', '{}', 'Outil inconnu'];
        yield 'argument manquant' => ['synthese', '{}', 'obligatoire'];
        yield 'argument invalide' => ['synthese', '{"semestreId":"1 OR 1=1"}', 'entier positif'];
        yield 'argument en trop' => ['synthese', '{"semestreId":3,"personnel":1}', 'Paramètre inconnu'];
        yield 'JSON invalide' => ['synthese', '{', 'illisibles'];
    }

    #[DataProvider('refus')]
    public function testUnRefusEstRenduAuModeleSansInterrompreLaReponse(string $nom, string $arguments, string $erreur): void
    {
        $modele = $this->modele([['', [[$nom, $arguments]]], ['Je n’ai pas accès à cette donnée.', []]]);

        $resultat = (new AssistantService($modele, $this->registre($this->outil())))->repondre(new Personnel(), self::QUESTION);

        self::assertSame('refus', $resultat['sources'][0]['statut']);
        self::assertStringContainsString($erreur, $modele->recus[1][0][3]['content']);
    }

    public function testUnModeleQuiBoucleEstArrete(): void
    {
        $outil = $this->outil();
        $modele = $this->modele([['', array_fill(0, 5, ['synthese', '{"semestreId":3}'])]]);

        try {
            (new AssistantService($modele, $this->registre($outil)))->repondre(new Personnel(), self::QUESTION);
            self::fail('Sans texte, la réponse est inexploitable.');
        } catch (ModeleIndisponibleException) {
        }

        self::assertCount(12, $outil->appels);
        self::assertSame([], $modele->recus[array_key_last($modele->recus)][1], 'aucun outil n’est proposé au dernier tour');
    }

    public function testLaDureeTotaleDUneQuestionEstBornee(): void
    {
        $horloge = new MockClock();
        $modele = $this->modele([['', [['synthese', '{"semestreId":3}']]]], $horloge);

        try {
            (new AssistantService($modele, $this->registre($this->outil()), $horloge, 50))->repondre(new Personnel(), self::QUESTION);
            self::fail('Le délai aurait dû interrompre la question.');
        } catch (ModeleIndisponibleException $e) {
            self::assertStringContainsString('50 secondes', $e->getMessage());
        }

        self::assertEqualsWithDelta([50.0, 30.0, 10.0], $modele->delais, 0.01, 'chaque échange ne reçoit que le temps restant');
    }

    public function testDeuxOutilsDeMemeNomSontRefuses(): void
    {
        $this->expectException(\LogicException::class);
        new RegistreOutils([$this->outil(), $this->outil()], new NullLogger());
    }
}

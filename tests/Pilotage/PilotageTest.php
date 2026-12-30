<?php

declare(strict_types=1);

namespace App\Tests\Pilotage;

use App\Entity\Scheduler\SchedulerTask;
use App\EventListener\Scheduler\SchedulerEventListener;
use App\Extension\AlerteProviderInterface;
use App\Pilotage\Alerte;
use App\Pilotage\AlerteRegistry;
use App\Pilotage\Controle\EmailControle;
use App\Pilotage\Controle\GotenbergControle;
use App\Pilotage\EtatDesTaches;
use App\Repository\Scheduler\SchedulerTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Scheduler\Event\FailureEvent;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class PilotageTest extends TestCase
{
    public function testUnEchecNeConcerneQueLaTacheExecutee(): void
    {
        $matin = $this->tache('0 8 * * 1-5');
        $apresMidi = $this->tache('30 13 * * 1-5');
        $depot = $this->createStub(SchedulerTaskRepository::class);
        $depot->method('findBy')->willReturn([$matin, $apresMidi]);

        $declencheur = CronExpressionTrigger::fromSpec('30 13 * * 1-5');
        $message = new RunCommandMessage('finance:recapitulatif');
        $date = new \DateTimeImmutable('2026-12-30 13:30');
        $contexte = new MessageContext('default', RecurringMessage::trigger($declencheur, $message)->getId(), $declencheur, $date);
        $planification = new class implements ScheduleProviderInterface {
            public function getSchedule(): Schedule
            {
                return new Schedule();
            }
        };

        (new SchedulerEventListener($this->createStub(EntityManagerInterface::class), $depot))
            ->onFailure(new FailureEvent($planification, $contexte, $message, new \RuntimeException('secret')));

        self::assertNull($matin->getLastRun());
        self::assertSame(SchedulerTask::STATUT_ECHEC, $apresMidi->getLastStatus());
        self::assertEquals($date, $apresMidi->getLastFailure());
    }

    public function testSituationDesTaches(): void
    {
        $etat = new EtatDesTaches($this->createStub(SchedulerTaskRepository::class));
        $maintenant = new \DateTimeImmutable('2026-12-30 12:00');
        $tache = $this->tache('0 8 * * *');

        self::assertSame('jamais', $etat->etat($tache, $maintenant));
        $tache->enregistrerExecution(new \DateTimeImmutable('2026-12-30 08:00'), null, true);
        self::assertSame('succes', $etat->etat($tache, $maintenant));
        $tache->enregistrerExecution(new \DateTimeImmutable('2026-12-30 08:00'), null, false);
        self::assertSame('echec', $etat->etat($tache, $maintenant));
        self::assertSame('retard', $etat->etat($tache, $maintenant->modify('+1 day')));
        self::assertSame('invalide', $etat->etat($this->tache('n’importe quoi'), $maintenant));
        self::assertSame('inactive', $etat->etat($tache->setActive(false), $maintenant));
    }

    public function testUnControleDAlertesEnEchecNInterromptPasLesAutres(): void
    {
        $casse = new class implements AlerteProviderInterface {
            public function getLibelle(): string
            {
                return 'Cassé';
            }

            public function getAlertes(): iterable
            {
                yield new Alerte('Perdue', 'Alerte émise avant l’échec');
                throw new \RuntimeException('mot de passe secret');
            }
        };
        $valide = new class implements AlerteProviderInterface {
            public function getLibelle(): string
            {
                return 'Valide';
            }

            public function getAlertes(): iterable
            {
                yield new Alerte('Titre', 'Message');
            }
        };

        $resultat = (new AlerteRegistry([$casse, $valide]))->collecter();

        self::assertSame(['Cassé'], $resultat['indisponibles']);
        self::assertSame(['Titre'], array_column($resultat['alertes'], 'titre'));
        self::assertStringNotContainsString('secret', json_encode($resultat, \JSON_THROW_ON_ERROR));
    }

    public function testEmailSansEnvoiNiSecretAffiche(): void
    {
        self::assertSame('avertissement', (new EmailControle('null://null'))->controler()->etat);
        self::assertSame('erreur', (new EmailControle(''))->controler()->etat);
        self::assertSame('neutre', (new EmailControle('sendmail://default'))->controler()->etat);

        // Port fermé sur la machine locale : erreur sans hôte ni identifiants.
        $resultat = (new EmailControle('smtp://utilisateur:motdepasse@127.0.0.1:1'))->controler();
        self::assertSame('erreur', $resultat->etat);
        self::assertStringNotContainsString('127.0.0.1', $resultat->message);
        self::assertStringNotContainsString('motdepasse', $resultat->message);
    }

    public function testGotenberg(): void
    {
        $controle = fn (int $code) => (new GotenbergControle(new MockHttpClient(new MockResponse('', ['http_code' => $code]), 'http://gotenberg.test')))->controler()->etat;

        self::assertSame('ok', $controle(200));
        self::assertSame('erreur', $controle(503));
    }

    private function tache(string $cron): SchedulerTask
    {
        return (new SchedulerTask())->setName($cron)->setCommand('finance:recapitulatif')->setCronExpression($cron);
    }
}

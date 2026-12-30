<?php

namespace UnifolioBundle\Tests\Service;

use App\Entity\Apc\ApcApprentissageCritique;
use App\Entity\Notification\Notification;
use App\Notification\NotificationService;
use App\Service\Email\EmailService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use UnifolioBundle\Entity\Evaluation;
use UnifolioBundle\Entity\Trace;
use UnifolioBundle\Entity\TraceRattachement;
use UnifolioBundle\Service\Evaluation\EvaluationNotifier;

final class EvaluationNotifierTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function issues(): iterable
    {
        yield 'notification enregistrée' => [true];
        yield 'notification ignorée' => [false];
    }

    #[DataProvider('issues')]
    public function testUneEvaluationRendueSignaleSiElleEstNotifiee(bool $enregistree): void
    {
        $evaluation = $this->createStub(Evaluation::class);
        $evaluation->method('isVisibleEtudiant')->willReturn(true);
        $evaluation->method('getCible')->willReturn($this->createStub(ApcApprentissageCritique::class));

        self::assertSame($enregistree, $this->notifier($enregistree)->evaluationRendue($evaluation));
    }

    #[DataProvider('issues')]
    public function testUneDemandeDeRevisionSignaleSiElleEstNotifiee(bool $enregistree): void
    {
        $rattachement = $this->createStub(TraceRattachement::class);
        $rattachement->method('getTrace')->willReturn($this->createStub(Trace::class));
        $evaluation = $this->createStub(Evaluation::class);
        $evaluation->method('getRattachement')->willReturn($rattachement);

        self::assertSame($enregistree, $this->notifier($enregistree)->revisionDemandee($evaluation));
    }

    private function notifier(bool $enregistree): EvaluationNotifier
    {
        $notifications = $this->createStub(NotificationService::class);
        $notifications->method('notifier')->willReturn($enregistree ? $this->createStub(Notification::class) : null);

        // EmailService est final et n'est pas appelé : la notification est simulée.
        $emails = (new \ReflectionClass(EmailService::class))->newInstanceWithoutConstructor();

        return new EvaluationNotifier($emails, new NullLogger(), $notifications);
    }
}

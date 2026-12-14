<?php

declare(strict_types=1);

namespace App\Tests\AnneeUniversitaire;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\State\Pagination\Pagination;
use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\AnneeUniversitaire\AnnualRequestSubscriber;
use App\AnneeUniversitaire\PerimetreAnnuelRegistry;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Etudiant;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class AnnualRequestSubscriberTest extends TestCase
{
    private function createSubscriber(int $yearId = 9): AnnualRequestSubscriber
    {
        $annee = new StructureAnneeUniversitaire();

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')
            ->with(StructureAnneeUniversitaire::class, $yearId)
            ->willReturn($annee);

        $registry = new PerimetreAnnuelRegistry();
        $context = new AnneeUniversitaireContext(new RequestStack(), $em, $registry);

        return new AnnualRequestSubscriber($context, $registry, $em);
    }

    private function createControllerEvent(Request $request): ControllerEvent
    {
        $kernel = $this->createMock(HttpKernelInterface::class);

        return new ControllerEvent(
            $kernel,
            static fn (): null => null,
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }

    public function testNormaliserPreservePaginationEtAutresFiltresDansApiFilters(): void
    {
        $subscriber = $this->createSubscriber(9);

        $request = Request::create(
            '/api/etudiants?departement=1&anneeSortie=0&pagination=false&itemsPerPage=1000',
            'GET',
            [],
            [],
            [],
            [
                'HTTP_X_ANNEE_UNIVERSITAIRE' => '9',
                'HTTP_X_CONTEXTE_ANNUEL' => 'selection',
            ],
        );
        $operation = new GetCollection(
            class: Etudiant::class,
            paginationClientEnabled: true,
            paginationClientItemsPerPage: true,
        );
        $request->attributes->set('_api_resource_class', Etudiant::class);
        $request->attributes->set('_api_operation', $operation);

        $subscriber->controller($this->createControllerEvent($request));

        $apiFilters = $request->attributes->get('_api_filters');
        self::assertIsArray($apiFilters);
        self::assertSame('1', $apiFilters['departement']);
        self::assertSame('0', $apiFilters['anneeSortie']);
        self::assertSame('false', $apiFilters['pagination']);
        self::assertSame('1000', $apiFilters['itemsPerPage']);
        self::assertSame(9, $apiFilters['anneeUniversitaire']);
        self::assertSame(9, $request->query->get('anneeUniversitaire'));

        $pagination = new Pagination([
            'enabled' => true,
            'client_enabled' => true,
            'client_items_per_page' => true,
            'items_per_page' => 30,
        ]);
        self::assertFalse($pagination->isEnabled($operation, ['filters' => $apiFilters]));
        self::assertSame(1000, $pagination->getLimit($operation, ['filters' => $apiFilters]));
    }

    public function testNormaliserSansQueryStringInitialiseApiFiltersAvecAnnee(): void
    {
        $subscriber = $this->createSubscriber(9);

        $request = Request::create(
            '/api/etudiants',
            'GET',
            [],
            [],
            [],
            [
                'HTTP_X_ANNEE_UNIVERSITAIRE' => '9',
                'HTTP_X_CONTEXTE_ANNUEL' => 'selection',
            ],
        );
        $request->attributes->set('_api_resource_class', Etudiant::class);
        $request->attributes->set('_api_operation', new GetCollection(class: Etudiant::class));

        $subscriber->controller($this->createControllerEvent($request));

        self::assertSame(['anneeUniversitaire' => 9], $request->attributes->get('_api_filters'));
        self::assertSame(9, $request->query->get('anneeUniversitaire'));
    }

    public function testNormaliserPreserveApiFiltersDejaPreRemplis(): void
    {
        $subscriber = $this->createSubscriber(9);

        $request = Request::create(
            '/api/etudiants?page=2',
            'GET',
            [],
            [],
            [],
            [
                'HTTP_X_ANNEE_UNIVERSITAIRE' => '9',
                'HTTP_X_CONTEXTE_ANNUEL' => 'selection',
            ],
        );
        $request->attributes->set('_api_resource_class', Etudiant::class);
        $request->attributes->set('_api_operation', new GetCollection(class: Etudiant::class));
        $request->attributes->set('_api_filters', ['page' => '2', 'custom' => 'abc']);

        $subscriber->controller($this->createControllerEvent($request));

        self::assertSame(
            ['page' => '2', 'custom' => 'abc', 'anneeUniversitaire' => 9],
            $request->attributes->get('_api_filters'),
        );
    }
}

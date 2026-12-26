<?php

declare(strict_types=1);

namespace App\State\Processor\Personnel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Users\Personnel;
use App\Entity\Users\PersonnelJetonMcp;
use App\Repository\PersonnelJetonMcpRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Émission d'un jeton MCP pour la personne connectée, jamais pour une autre. */
final readonly class PersonnelJetonMcpProcessor implements ProcessorInterface
{
    private const MAXIMUM = 5;

    public function __construct(
        #[Autowire('%env(bool:MCP_ACTIF)%')] private bool $mcpActif,
        private Security $security,
        private PersonnelJetonMcpRepository $jetons,
        private ClockInterface $horloge,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$this->mcpActif) {
            throw new NotFoundHttpException('Le serveur MCP n’est pas activé.');
        }
        $personnel = $this->security->getUser();
        if (!$personnel instanceof Personnel || !$data instanceof PersonnelJetonMcp) {
            throw new AccessDeniedHttpException();
        }
        $maintenant = $this->horloge->now();
        if ($this->jetons->compterValides($personnel, $maintenant) >= self::MAXIMUM) {
            throw new UnprocessableEntityHttpException(sprintf('Vous avez déjà %d jetons valides. Révoquez-en un avant d’en créer un autre.', self::MAXIMUM));
        }
        $this->jetons->supprimerExpires($personnel, $maintenant);

        return $this->persist->process($data->emettre($personnel, $maintenant), $operation, $uriVariables, $context);
    }
}

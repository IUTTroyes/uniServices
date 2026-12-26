<?php

declare(strict_types=1);

namespace App\State\Processor\Personnel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\PersonnelJetonMcpRepository;
use App\Repository\PersonnelRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Révocation, par un super administrateur, de tous les jetons MCP d'une personne ; aucun n'est lu ni renvoyé. */
final readonly class RevocationJetonsMcpProcessor implements ProcessorInterface
{
    public function __construct(private PersonnelRepository $personnels, private PersonnelJetonMcpRepository $jetons)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $personnel = $this->personnels->find($uriVariables['personnelId']) ?? throw new NotFoundHttpException('Personnel introuvable.');
        $this->jetons->revoquerTous($personnel);

        return null;
    }
}

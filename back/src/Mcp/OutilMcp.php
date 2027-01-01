<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Assistant\Exception\OutilRefuseException;
use App\Assistant\RegistreOutils;
use App\Entity\Users\Personnel;
use Mcp\Exception\ToolCallException;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ToolHandlerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Appel MCP d'un outil de l'assistant : mêmes validations, mêmes droits et même journal. */
final readonly class OutilMcp implements ToolHandlerInterface
{
    public function __construct(
        private string $nom,
        private RegistreOutils $outils,
        private Security $security,
        private RateLimiterFactoryInterface $limiteur,
    ) {
    }

    /** @return array<string, mixed> */
    public function execute(array $arguments, ClientGateway $gateway): array
    {
        $personnel = $this->security->getUser();
        if (!$personnel instanceof Personnel) {
            throw new ToolCallException('Accès réservé aux personnels.');
        }
        if (!$this->limiteur->create('personnel-'.$personnel->getId())->consume()->isAccepted()) {
            throw new ToolCallException('Trop d’appels. Réessayez dans quelques minutes.');
        }

        try {
            return $this->outils->executer($this->nom, $personnel, $arguments, 'mcp');
        } catch (OutilRefuseException $e) {
            throw new ToolCallException($e->getMessage(), previous: $e);
        }
    }
}

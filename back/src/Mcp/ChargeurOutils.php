<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Assistant\RegistreOutils;
use Mcp\Capability\Registry\Loader\ExplicitElementLoader;
use Mcp\Capability\Registry\Loader\LoaderInterface;
use Mcp\Capability\RegistryInterface;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Déclare au serveur MCP les outils de l'assistant, sans en ajouter. */
final readonly class ChargeurOutils implements LoaderInterface
{
    public function __construct(
        private RegistreOutils $outils,
        private Security $security,
        #[Autowire(service: 'limiter.mcp')]
        private RateLimiterFactoryInterface $limiteur,
    ) {
    }

    public function load(RegistryInterface $registry): void
    {
        $lectureSeule = new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
        $definitions = [];
        foreach ($this->outils->tous() as $outil) {
            $definitions[] = [
                'definition' => new Tool($outil->nom(), $outil->libelle(), $this->outils->schema($outil), $outil->description(), $lectureSeule),
                'handler' => new OutilMcp($outil->nom(), $this->outils, $this->security, $this->limiteur),
            ];
        }
        (new ExplicitElementLoader($definitions))->load($registry);
    }
}

<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsTaggedItem(priority: 20)]
final class StockageControle implements ControleServiceInterface
{
    private const SEUIL_AVERTISSEMENT = 15;
    private const SEUIL_ERREUR = 5;

    /** @var list<string> */
    private readonly array $dossiers;

    /** @param list<string>|null $dossiers */
    public function __construct(#[Autowire('%kernel.project_dir%')] string $racine, ?array $dossiers = null)
    {
        $this->dossiers = $dossiers ?? [$racine.'/var', $racine.'/public/uploads'];
    }

    public function getCle(): string
    {
        return 'stockage';
    }

    public function getLibelle(): string
    {
        return 'Stockage des fichiers';
    }

    public function controler(): ResultatControle
    {
        $libre = 100;
        foreach ($this->dossiers as $dossier) {
            // Un dossier pas encore créé le sera au premier dépôt : on juge alors son parent.
            while (!is_dir($dossier) && \dirname($dossier) !== $dossier) {
                $dossier = \dirname($dossier);
            }
            if (!is_writable($dossier)) {
                return ResultatControle::erreur('Un dossier de dépôt n’est pas accessible en écriture.');
            }
            $total = disk_total_space($dossier);
            $disponible = disk_free_space($dossier);
            if ($total === false || $disponible === false || $total <= 0) {
                return ResultatControle::neutre('L’espace disque ne peut pas être mesuré.');
            }
            $libre = min($libre, (int) floor($disponible * 100 / $total));
        }
        $message = sprintf('%d %% d’espace disque libre.', $libre);

        return match (true) {
            $libre < self::SEUIL_ERREUR => ResultatControle::erreur($message),
            $libre < self::SEUIL_AVERTISSEMENT => ResultatControle::avertissement($message),
            default => ResultatControle::ok($message),
        };
    }
}

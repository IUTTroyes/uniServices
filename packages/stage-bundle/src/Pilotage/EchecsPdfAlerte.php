<?php

namespace StageBundle\Pilotage;

use App\Extension\AlerteProviderInterface;
use App\Pilotage\Alerte;
use StageBundle\Service\EchecsPdf;

class EchecsPdfAlerte implements AlerteProviderInterface
{
    public function __construct(private readonly EchecsPdf $echecs)
    {
    }

    public function getLibelle(): string
    {
        return 'Génération des documents de stage';
    }

    public function getAlertes(): iterable
    {
        $echecs = $this->echecs->recents();
        if ($echecs === []) {
            return;
        }

        yield new Alerte(
            sprintf('Documents de stage non générés ces 7 derniers jours (%d)', \count($echecs)),
            'Vérifiez le service de génération PDF et les modèles de convention ; le détail technique est dans les journaux.',
            elements: array_map(static fn (array $e): string => sprintf('%s, dossier n° %d, le %s', $e['document'], $e['dossier'], date('d/m/Y à H:i', $e['date'])), $echecs),
            lien: '/stage/admin/templates',
        );
    }
}

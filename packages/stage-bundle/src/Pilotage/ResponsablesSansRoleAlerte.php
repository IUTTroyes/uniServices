<?php

namespace StageBundle\Pilotage;

use App\Extension\AlerteProviderInterface;
use App\Pilotage\Alerte;
use StageBundle\Service\ResponsablesSansRole;

class ResponsablesSansRoleAlerte implements AlerteProviderInterface
{
    public function __construct(private readonly ResponsablesSansRole $responsables)
    {
    }

    public function getLibelle(): string
    {
        return 'Droits des responsables de période de stage';
    }

    public function getAlertes(): iterable
    {
        $anomalies = $this->responsables->sansRole();
        if ($anomalies === []) {
            return;
        }

        yield new Alerte(
            sprintf('Responsables de période sans le rôle « Responsable des stages » (%d)', \count($anomalies)),
            'Ces personnes reçoivent les notifications mais ne peuvent pas gérer la période. Attribuez-leur le rôle dans le département, ou retirez leur désignation.',
            elements: array_map(static fn (array $a) => sprintf(
                '%s (%s) : %s%s', $a['personne'], $a['fonction'], $a['periode'], $a['departement'] === null ? '' : ', '.$a['departement'],
            ), $anomalies),
            lien: '/stage/responsable',
        );
    }
}

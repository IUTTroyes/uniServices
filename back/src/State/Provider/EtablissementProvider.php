<?php

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Etablissement;

class EtablissementProvider implements ProviderInterface
{
    public function __construct(
        private \App\Organisation\ContexteEtablissement $contexte,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        // Pour une opération GET (item)
        if (empty($uriVariables)) {
            return $this->getSingleEtablissement();
        }

        // Pour une opération GET (collection) - bien que dans ton cas ce ne soit pas nécessaire
        return [$this->getSingleEtablissement()];
    }

    private function getSingleEtablissement(): Etablissement
    {
        $etablissement = $this->contexte->courant();

        if (!$etablissement) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Aucun établissement accessible.');
        }

        return $etablissement;
    }

}

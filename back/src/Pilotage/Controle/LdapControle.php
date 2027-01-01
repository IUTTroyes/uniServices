<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use App\Service\Ldap\AnnuaireLdap;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 30)]
final class LdapControle implements ControleServiceInterface
{
    public function __construct(private readonly AnnuaireLdap $annuaire)
    {
    }

    public function getCle(): string
    {
        return 'ldap';
    }

    public function getLibelle(): string
    {
        return 'Annuaire LDAP';
    }

    public function controler(): ResultatControle
    {
        if (!$this->annuaire->isConfigured()) {
            return ResultatControle::neutre('L’annuaire n’est pas configuré.');
        }
        $this->annuaire->tester();

        return ResultatControle::ok('La connexion à l’annuaire aboutit.');
    }
}

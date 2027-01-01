<?php

namespace App\Service\Ldap;

use Symfony\Component\Ldap\Exception\ExceptionInterface as LdapException;

/**
 * Interrogation de l'annuaire LDAP pour retrouver un personnel à partir de son code RH (supannEmpId).
 */
class LdapPersonnelService
{
    public function __construct(private readonly AnnuaireLdap $annuaire)
    {
    }

    public function isConfigured(): bool
    {
        return $this->annuaire->isConfigured();
    }

    /**
     * @return array{login: ?string, mail: ?string, nom: ?string, prenom: ?string}|null null si aucun résultat unique
     *
     * @throws LdapException si l'annuaire est injoignable ou mal configuré
     */
    public function getInfoPersonnel(string $numeroHarpege): ?array
    {
        return $this->annuaire->chercher('supannEmpId', $numeroHarpege);
    }
}

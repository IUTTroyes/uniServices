<?php

declare(strict_types=1);

namespace App\Service\Ldap;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Ldap\Exception\ExceptionInterface as LdapException;
use Symfony\Component\Ldap\Ldap;
use Symfony\Component\Ldap\LdapInterface;

/** Recherche d'une personne dans l'annuaire de l'établissement par un identifiant SupAnn. */
class AnnuaireLdap
{
    private const DELAI = 5;

    private ?LdapInterface $connexion = null;

    public function __construct(
        #[Autowire(env: 'LDAP_HOST')] private readonly string $host,
        #[Autowire(env: 'LDAP_LOGIN')] private readonly string $login,
        #[\SensitiveParameter] #[Autowire(env: 'LDAP_PASSWORD')] private readonly string $password,
        #[Autowire(env: 'LDAP_BASE_DN')] private readonly string $baseDn,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->host && '' !== $this->baseDn && extension_loaded('ldap');
    }

    /**
     * Ouvre une connexion authentifiée avec un délai court, sans recherche.
     *
     * @throws LdapException si l'annuaire est injoignable ou refuse le compte de service
     */
    public function tester(int $delai = 2): void
    {
        $this->ouvrir($delai);
    }

    /**
     * @return array{login: ?string, mail: ?string, nom: ?string, prenom: ?string}|null null si aucun résultat unique
     *
     * @throws LdapException si l'annuaire est injoignable ou mal configuré
     */
    public function chercher(string $attribut, string $valeur): ?array
    {
        $ldap = $this->connexion();
        $filtre = sprintf('(%s=%s)', $attribut, $ldap->escape($valeur, '', LdapInterface::ESCAPE_FILTER));
        $resultats = $ldap->query($this->baseDn, $filtre, ['filter' => ['uid', 'mail', 'sn', 'givenName']])->execute()->toArray();

        if (1 !== count($resultats)) {
            return null;
        }

        $entree = $resultats[0];

        return [
            'login' => $entree->getAttribute('uid')[0] ?? null,
            'mail' => $entree->getAttribute('mail')[0] ?? null,
            'nom' => $entree->getAttribute('sn')[0] ?? null,
            'prenom' => $entree->getAttribute('givenName')[0] ?? null,
        ];
    }

    /** Une seule connexion pour toutes les recherches d'un import. */
    private function connexion(): LdapInterface
    {
        return $this->connexion ??= $this->ouvrir(self::DELAI);
    }

    private function ouvrir(int $delai): LdapInterface
    {
        $ldap = Ldap::create('ext_ldap', ['connection_string' => $this->host, 'version' => 3, 'options' => ['network_timeout' => $delai]]);
        $ldap->bind($this->login, $this->password);

        return $ldap;
    }
}

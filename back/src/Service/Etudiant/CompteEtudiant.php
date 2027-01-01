<?php

declare(strict_types=1);

namespace App\Service\Etudiant;

use App\Entity\Users\Etudiant;
use App\Repository\EtudiantRepository;
use App\Service\Ldap\AnnuaireLdap;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Ldap\Exception\ExceptionInterface as LdapException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

use function Symfony\Component\String\u;

/**
 * Identifiants d'un étudiant créé par import.
 *
 * Le login et le mail viennent de l'annuaire, à partir du numéro étudiant : l'étudiant se connecte par le CAS et n'a pas
 * de mot de passe local. Sans annuaire, un compte fictif n'est créé qu'en développement et en test.
 */
class CompteEtudiant
{
    /** Numéro étudiant dans le schéma SupAnn. */
    private const ATTRIBUT_NUMERO = 'supannEtuId';

    public function __construct(
        private readonly AnnuaireLdap $annuaire,
        private readonly EtudiantRepository $etudiants,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
    ) {
    }

    public function disponible(): bool
    {
        return $this->annuaire->isConfigured() || $this->horsProduction();
    }

    /**
     * Renseigne login et mail universitaire de l'étudiant, dont le nom et le prénom sont déjà saisis.
     *
     * @throws \InvalidArgumentException si la ligne ne permet pas d'identifier la personne
     * @throws LdapException             si l'annuaire est injoignable
     */
    public function identifier(Etudiant $etudiant, string $numero): void
    {
        if (!$this->annuaire->isConfigured()) {
            $this->compteFictif($etudiant);
        } else {
            $this->depuisAnnuaire($etudiant, trim($numero));
        }

        if ($this->etudiants->findOneBy(['username' => $etudiant->getUsername()]) !== null) {
            throw new \InvalidArgumentException(sprintf('Le login « %s » est déjà utilisé par un autre étudiant', $etudiant->getUsername()));
        }
    }

    private function depuisAnnuaire(Etudiant $etudiant, string $numero): void
    {
        if ($numero === '') {
            throw new \InvalidArgumentException('Le numéro étudiant est obligatoire pour retrouver le login dans l’annuaire');
        }

        $personne = $this->annuaire->chercher(self::ATTRIBUT_NUMERO, $numero)
            ?? throw new \InvalidArgumentException('Numéro étudiant introuvable dans l’annuaire');
        if (($personne['login'] ?? '') === '' || ($personne['mail'] ?? '') === '') {
            throw new \InvalidArgumentException('Login ou mail absent de l’annuaire pour ce numéro étudiant');
        }

        // Un numéro erroné donnerait à une autre personne l'accès à ce dossier. Un nom d'usage peut différer : un seul suffit.
        if (!$this->semblables($personne['nom'], $etudiant->getNom()) && !$this->semblables($personne['prenom'], $etudiant->getPrenom())) {
            throw new \InvalidArgumentException('Ce numéro étudiant correspond à une autre personne dans l’annuaire');
        }

        $etudiant->setUsername($personne['login']);
        $etudiant->setMailUniv($personne['mail']);
    }

    private function compteFictif(Etudiant $etudiant): void
    {
        if (!$this->horsProduction()) {
            throw new \LogicException('Annuaire LDAP non configuré.');
        }

        $login = preg_replace('/[^a-z0-9.]/', '', strtolower($etudiant->getPrenom().'.'.$etudiant->getNom()));
        $etudiant->setUsername($login);
        $etudiant->setMailUniv($login.'@etudiant.univ-reims.fr');
        $etudiant->setPassword($this->hasher->hashPassword($etudiant, 'test'));
    }

    private function horsProduction(): bool
    {
        return in_array($this->environnement, ['dev', 'test'], true);
    }

    private function semblables(?string $a, ?string $b): bool
    {
        $normaliser = static fn (?string $v): string => (string) preg_replace('/[^a-z]/', '', u((string) $v)->ascii()->lower()->toString());

        return $normaliser($a) !== '' && $normaliser($a) === $normaliser($b);
    }
}

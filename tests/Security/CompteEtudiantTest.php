<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Users\Etudiant;
use App\Repository\EtudiantRepository;
use App\Service\Etudiant\CompteEtudiant;
use App\Service\Ldap\AnnuaireLdap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Ldap\Exception\ConnectionException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Un étudiant importé reçoit son vrai login, jamais un mot de passe connu hors développement. */
final class CompteEtudiantTest extends TestCase
{
    private const PERSONNE = ['login' => 'mart0042', 'mail' => 'elodie.martin@exemple.test', 'nom' => 'MARTIN', 'prenom' => 'Élodie'];

    public function testLeLoginEtLeMailViennentDeLAnnuaire(): void
    {
        $annuaire = $this->createMock(AnnuaireLdap::class);
        $annuaire->method('isConfigured')->willReturn(true);
        $annuaire->expects(self::once())->method('chercher')->with('supannEtuId', '21700001')->willReturn(self::PERSONNE);
        $etudiant = $this->etudiant('Martin', 'Elodie');

        // Y compris en développement dès que l'annuaire est configuré.
        $this->comptes($annuaire, 'dev')->identifier($etudiant, ' 21700001 ');

        self::assertSame('mart0042', $etudiant->getUsername());
        self::assertSame('elodie.martin@exemple.test', $etudiant->getMailUniv());
        self::assertNull($etudiant->getPassword());
    }

    public function testUnNomDUsageDifferentResteAccepte(): void
    {
        $etudiant = $this->etudiant('Dupont-Martin', 'Elodie');
        $this->comptes($this->annuaire(self::PERSONNE))->identifier($etudiant, '21700001');
        self::assertSame('mart0042', $etudiant->getUsername());
    }

    /** @return iterable<string, array{array<string, ?string>|null, string, string}> */
    public static function refus(): iterable
    {
        yield 'numéro absent' => [self::PERSONNE, '', 'obligatoire'];
        yield 'numéro inconnu' => [null, '21700001', 'introuvable'];
        yield 'autre personne' => [['nom' => 'DURAND', 'prenom' => 'Paul'] + self::PERSONNE, '21700001', 'autre personne'];
        yield 'annuaire sans identité' => [['nom' => null, 'prenom' => null] + self::PERSONNE, '21700001', 'autre personne'];
        yield 'login absent' => [['login' => null] + self::PERSONNE, '21700001', 'absent'];
        yield 'mail absent' => [['mail' => null] + self::PERSONNE, '21700001', 'absent'];
    }

    /** @param array<string, ?string>|null $personne */
    #[DataProvider('refus')]
    public function testRefuseUneLigneQuiNIdentifiePasLaPersonne(?array $personne, string $numero, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $this->comptes($this->annuaire($personne))->identifier($this->etudiant('Martin', 'Elodie'), $numero);
    }

    public function testRefuseUnLoginDejaUtilise(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('déjà utilisé');
        $this->comptes($this->annuaire(self::PERSONNE), 'prod', new Etudiant())->identifier($this->etudiant('Martin', 'Elodie'), '21700001');
    }

    public function testUnePanneDeLAnnuaireRemonte(): void
    {
        $annuaire = $this->createStub(AnnuaireLdap::class);
        $annuaire->method('isConfigured')->willReturn(true);
        $annuaire->method('chercher')->willThrowException(new ConnectionException('injoignable'));

        $this->expectException(ConnectionException::class);
        $this->comptes($annuaire, 'dev')->identifier($this->etudiant('Martin', 'Elodie'), '21700001');
    }

    public function testSansAnnuaireAucunCompteEnProduction(): void
    {
        $annuaire = $this->createStub(AnnuaireLdap::class);
        self::assertTrue($this->comptes($annuaire, 'dev')->disponible());
        self::assertTrue($this->comptes($annuaire, 'test')->disponible());
        self::assertFalse($this->comptes($annuaire, 'prod')->disponible());

        $this->expectException(\LogicException::class);
        $this->comptes($annuaire, 'prod')->identifier($this->etudiant('Martin', 'Elodie'), '21700001');
    }

    private function etudiant(string $nom, string $prenom): Etudiant
    {
        return (new Etudiant())->setNom($nom)->setPrenom($prenom);
    }

    /** @param array<string, ?string>|null $personne */
    private function annuaire(?array $personne): AnnuaireLdap
    {
        $annuaire = $this->createStub(AnnuaireLdap::class);
        $annuaire->method('isConfigured')->willReturn(true);
        $annuaire->method('chercher')->willReturn($personne);

        return $annuaire;
    }

    private function comptes(AnnuaireLdap $annuaire, string $environnement = 'prod', ?Etudiant $existant = null): CompteEtudiant
    {
        $etudiants = $this->createStub(EtudiantRepository::class);
        $etudiants->method('findOneBy')->willReturn($existant);

        return new CompteEtudiant($annuaire, $etudiants, $this->createStub(UserPasswordHasherInterface::class), $environnement);
    }
}

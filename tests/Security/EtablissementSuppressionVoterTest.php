<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\SuppressionEtablissement;
use App\Security\DepartmentPermissionChecker;
use App\Security\EtablissementVoter;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Suppression définitive d'un établissement : super administrateur, établissement désactivé, pas le dernier. */
final class EtablissementSuppressionVoterTest extends TestCase
{
    private function voter(bool $superAdmin, int $nombreEtablissements): EtablissementVoter
    {
        $permissions = $this->createMock(UserEffectivePermissionService::class);
        $permissions->method('isSuperAdmin')->willReturn($superAdmin);
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('count')->willReturn($nombreEtablissements);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        return new EtablissementVoter($permissions, $this->createMock(DepartmentPermissionChecker::class), new SuppressionEtablissement($em));
    }

    private function vote(EtablissementVoter $voter, UserInterface $user, Etablissement $etablissement): int
    {
        return $voter->vote(new UsernamePasswordToken($user, 'api'), $etablissement, [EtablissementVoter::SUPPRIMER]);
    }

    public function testSuperAdminPeutSupprimerUnEtablissementDesactive(): void
    {
        $etablissement = (new Etablissement())->setLibelle('A')->setActif(false);
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(true, 2), new Personnel(), $etablissement));
    }

    public function testRefusSansSuperAdministrateur(): void
    {
        $etablissement = (new Etablissement())->setLibelle('A')->setActif(false);
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(false, 2), new Personnel(), $etablissement));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(true, 2), new Etudiant(), $etablissement));
    }

    public function testRefusSiEtablissementActif(): void
    {
        $etablissement = (new Etablissement())->setLibelle('A')->setActif(true);
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(true, 2), new Personnel(), $etablissement));
    }

    public function testRefusSiDernierEtablissement(): void
    {
        $etablissement = (new Etablissement())->setLibelle('A')->setActif(false);
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(true, 1), new Personnel(), $etablissement));
    }
}

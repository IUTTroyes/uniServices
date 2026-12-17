<?php

namespace StageBundle\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use PHPUnit\Framework\TestCase;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Security\StagePermissionProvider;
use StageBundle\Security\StageVoter;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Modifier ou supprimer une période : ROLE_STAGE_MANAGER (et rôles d'administration) dans le département de la période. */
final class StagePeriodeVoterTest extends TestCase
{
    private StructureDepartement $deptA;
    private StructureDepartement $deptB;
    private StageVoter $voter;

    protected function setUp(): void
    {
        $etablissement = new Etablissement();
        $this->deptA = (new StructureDepartement())->setEtablissement($etablissement);
        $this->deptB = (new StructureDepartement())->setEtablissement($etablissement);
        $registry = new PermissionRegistry([new CorePermissionProvider(), new StagePermissionProvider()]);
        $this->voter = new StageVoter(new UserEffectivePermissionService(new PermissionResolver($registry)));
    }

    /** @param list<string> $roles */
    private function personnel(StructureDepartement $departement, array $roles, array $packages = ['stages', 'intranet']): Personnel
    {
        return (new Personnel())->addDepartementPersonnel(
            (new StructureDepartementPersonnel())->setDepartement($departement)->setPermissions($roles)->setPackages($packages)
        );
    }

    private function accorde(Personnel $user, string $attribut, StructureDepartement $departement): bool
    {
        $periode = $this->createMock(StagePeriode::class);
        $periode->method('getDepartement')->willReturn($departement);
        $periode->method('getId')->willReturn(1);
        return $this->voter->vote(new UsernamePasswordToken($user, 'main', []), $periode, [$attribut]) === VoterInterface::ACCESS_GRANTED;
    }

    public function testResponsableDesStagesDansSonDepartementSeulement(): void
    {
        $responsable = $this->personnel($this->deptA, ['ROLE_STAGE_MANAGER']);
        foreach ([StageVoter::CAN_EDIT_STAGE_PERIODE, StageVoter::CAN_DELETE_STAGE_PERIODE] as $attribut) {
            self::assertTrue($this->accorde($responsable, $attribut, $this->deptA), $attribut);
            self::assertFalse($this->accorde($responsable, $attribut, $this->deptB), $attribut);
        }
    }

    public function testAncienRoleRespStagesSansEffet(): void
    {
        $ancien = $this->personnel($this->deptA, ['ROLE_RESP_STAGES']);
        self::assertFalse($this->accorde($ancien, StageVoter::CAN_EDIT_STAGE_PERIODE, $this->deptA));
        self::assertFalse($this->accorde($ancien, StageVoter::CAN_DELETE_STAGE_PERIODE, $this->deptA));
    }

    public function testScolariteNeModifiePasLesPeriodes(): void
    {
        // ROLE_SCOLARITE ne donne que la lecture des dossiers étudiants (décision du 14/12/2026).
        $scolarite = $this->personnel($this->deptA, ['ROLE_SCOLARITE']);
        self::assertFalse($this->accorde($scolarite, StageVoter::CAN_EDIT_STAGE_PERIODE, $this->deptA));
        self::assertFalse($this->accorde($scolarite, StageVoter::CAN_DELETE_STAGE_PERIODE, $this->deptA));
    }
}

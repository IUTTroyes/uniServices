<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\PostVoter;
use App\Security\UserEffectivePermissionService;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Responsable des absences (ROLE_ABSENCE) : absences et justificatifs de son département, sans suppression. */
final class AbsenceRoleTest extends TestCase
{
    private StructureDepartement $deptA;
    private StructureDepartement $deptB;
    private PostVoter $voter;

    protected function setUp(): void
    {
        $etablissement = new Etablissement();
        $this->deptA = (new StructureDepartement())->setEtablissement($etablissement);
        $this->deptB = (new StructureDepartement())->setEtablissement($etablissement);
        $this->voter = new PostVoter(new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()]))));
    }

    private function inscription(StructureDepartement $departement): EtudiantScolariteSemestre
    {
        return (new EtudiantScolariteSemestre())->setScolarite((new EtudiantScolarite())->setDepartement($departement));
    }

    private function responsable(): Personnel
    {
        return (new Personnel())->addDepartementPersonnel(
            (new StructureDepartementPersonnel())->setDepartement($this->deptA)->setPermissions(['ROLE_ABSENCE'])->setPackages(['intranet'])
        );
    }

    private function accorde(Personnel $user, string $attribut, object $sujet): bool
    {
        return $this->voter->vote(new UsernamePasswordToken($user, 'main', []), $sujet, [$attribut]) === VoterInterface::ACCESS_GRANTED;
    }

    public function testAbsencesDeSonDepartementSansSuppression(): void
    {
        $user = $this->responsable();
        $absenceA = (new EtudiantAbsence())->setScolariteSemestre($this->inscription($this->deptA));
        $absenceB = (new EtudiantAbsence())->setScolariteSemestre($this->inscription($this->deptB));
        self::assertTrue($this->accorde($user, PostVoter::CAN_VIEW_ABSENCE, $absenceA));
        self::assertTrue($this->accorde($user, PostVoter::CAN_EDIT_ABSENCE, $absenceA));
        self::assertFalse($this->accorde($user, PostVoter::CAN_DELETE_ABSENCE, $absenceA));
        self::assertFalse($this->accorde($user, PostVoter::CAN_VIEW_ABSENCE, $absenceB));
        self::assertFalse($this->accorde($user, PostVoter::CAN_EDIT_ABSENCE, $absenceB));
    }

    public function testJustificatifsDeSonDepartementSansSuppression(): void
    {
        $user = $this->responsable();
        $justificatifA = (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($this->deptA));
        $justificatifB = (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($this->deptB));
        self::assertTrue($this->accorde($user, PostVoter::CAN_VIEW_JUSTIFICATIF, $justificatifA));
        self::assertTrue($this->accorde($user, PostVoter::CAN_EDIT_JUSTIFICATIF, $justificatifA));
        self::assertFalse($this->accorde($user, PostVoter::CAN_DELETE_JUSTIFICATIF, $justificatifA));
        self::assertFalse($this->accorde($user, PostVoter::CAN_VIEW_JUSTIFICATIF, $justificatifB));
        self::assertFalse($this->accorde($user, PostVoter::CAN_EDIT_JUSTIFICATIF, $justificatifB));
    }

    public function testSansModuleIntranetLeRoleNEstPasResolu(): void
    {
        $user = (new Personnel())->addDepartementPersonnel(
            (new StructureDepartementPersonnel())->setDepartement($this->deptA)->setPermissions(['ROLE_ABSENCE'])->setPackages([])
        );
        $absence = (new EtudiantAbsence())->setScolariteSemestre($this->inscription($this->deptA));
        self::assertFalse($this->accorde($user, PostVoter::CAN_EDIT_ABSENCE, $absence));
    }
}

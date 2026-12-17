<?php

namespace App\Tests\Security;

use App\Entity\Edt\EdtProgression;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\{StructureAnnee, StructureDepartement, StructureDiplome, StructurePn, StructureSemestre, StructureUe};
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Personnel;
use App\Extension\AffectationsEnseignementInterface;
use App\Service\Enseignement\AffectationsEnseignement;
use App\Security\{CorePermissionProvider, EdtVoter, PermissionRegistry, PermissionResolver, UserEffectivePermissionService};
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class EdtOrganisationTest extends TestCase
{
    /** Enseignement de chaque progression, comme le prévisionnel de l'intranet le fournit en production. */
    private \SplObjectStorage $enseignements;

    protected function setUp(): void
    {
        $this->enseignements = new \SplObjectStorage();
    }

    private function affectations(): AffectationsEnseignement
    {
        $enseignements = $this->enseignements;

        return new AffectationsEnseignement([new class($enseignements) implements AffectationsEnseignementInterface {
            public function __construct(private \SplObjectStorage $enseignements) {}
            public function personnels(ScolEnseignement $enseignement, ?StructureAnneeUniversitaire $annee): array { return []; }
            public function enseignementDeProgression(EdtProgression $progression): ?ScolEnseignement { return $this->enseignements[$progression] ?? null; }
            public function dqlEnseignements(string $alias, string $parametrePersonnel, ?string $parametreAnnee = null): string { return ''; }
            public function dqlPersonnels(string $alias, string $parametreEnseignement): string { return ''; }
            public function dqlPersonnelsActifs(string $alias): string { return ''; }
            public function aAffectationActive(\App\Entity\Users\Personnel $personnel): bool { return false; }
            public function dqlAffectation(string $alias, string $parametrePersonnel, string $enseignement, string $annee): string { return ''; }
        }]);
    }

    private function progression(Etablissement $institution): EdtProgression
    {
        $department = (new StructureDepartement())->setEtablissement($institution);
        $diploma = (new StructureDiplome())->setDepartement($department);
        $program = new StructurePn($diploma);
        $year = (new StructureAnnee())->setPn($program);
        $semester = (new StructureSemestre())->setAnnee($year);
        $ue = (new StructureUe())->setSemestre($semester);
        $teaching = new ScolEnseignement();
        $teaching->addEnseignementUe(new ScolEnseignementUe($teaching, $ue));
        $progression = new EdtProgression();
        (new Previsionnel())->setEnseignement($teaching)->setProgression($progression);
        $this->enseignements[$progression] = $teaching;
        return $progression;
    }

    public function testProgressionUtiliseLesDroitsDeSonEnseignement(): void
    {
        $a = new Etablissement(); $b = new Etablissement();
        $user = new Personnel();
        $user->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($a)->setPermissions(['ROLE_ETAB_ADMIN'])->setPackages(['intranet']));
        $permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])));
        $voter = new EdtVoter($permissions, $this->affectations());
        $token = new UsernamePasswordToken($user, 'main', []);
        $local = $this->progression($a); $foreign = $this->progression($b);
        foreach ([EdtVoter::CAN_VIEW_EDT_PROGRESSION, EdtVoter::CAN_EDIT_EDT_PROGRESSION, EdtVoter::CAN_DELETE_EDT_PROGRESSION] as $permission) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $local, [$permission]));
            self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $foreign, [$permission]));
            self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, new EdtProgression(), [$permission]));
        }
        // Un rôle de département enregistré au niveau instance est ignoré ; seul SUPER_ADMIN s'y attribue.
        $user->setInstancePermissions(['ROLE_CHEF_DEPARTEMENT'])->setInstancePackages(['intranet']);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $foreign, [EdtVoter::CAN_EDIT_EDT_PROGRESSION]));
        $user->setInstancePermissions(['SUPER_ADMIN']);
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $foreign, [EdtVoter::CAN_EDIT_EDT_PROGRESSION]));
    }

    /** La progression ne connaît plus son prévisionnel : c'est le prévisionnel qui porte le lien. */
    public function testRemplacementProgressionGardeLaDerniere(): void
    {
        $a = new EdtProgression(); $b = new EdtProgression();
        $previsionnel = (new Previsionnel())->setProgression($a)->setProgression($b);
        self::assertSame($b, $previsionnel->getProgression());
    }
}

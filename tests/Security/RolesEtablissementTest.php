<?php

namespace App\Tests\Security;

use App\Entity\DepartementActualite;
use App\Entity\Etablissement;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Personnel\PersonnelEnseignantHrs;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructureGroupe;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Structure\StructureUe;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\PostVoter;
use IntranetBundle\Security\Voter\AbsenceVoter;
use App\Service\Enseignement\AffectationsEnseignement;
use App\Security\StructureVoter;
use App\Security\UserEffectivePermissionService;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use IntranetBundle\Security\Voter\PrevisionnelVoter;
use PHPUnit\Framework\TestCase;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Security\StageVoter;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Rôles d'établissement (décisions du 14/12/2026) : ROLE_SCOLARITE lit les dossiers étudiants de tous les départements
 * de son établissement, sans rien écrire ; ROLE_RELAI_COMM gère leurs actualités. Les écritures que ROLE_SCOLARITE
 * donnait restent au chef de département et à l'assistant ; les lectures de l'ancien ROLE_PERMANENT passent au
 * directeur des études.
 */
final class RolesEtablissementTest extends TestCase
{
    private Etablissement $etabA;
    private StructureDepartement $deptA;
    private StructureDepartement $deptB;
    private StructureDepartement $deptAutre;
    private UserEffectivePermissionService $permissions;
    private PostVoter $post;
    private AbsenceVoter $absence;

    protected function setUp(): void
    {
        $this->etabA = $this->etablissement(1);
        $this->deptA = (new StructureDepartement())->setEtablissement($this->etabA);
        $this->deptB = (new StructureDepartement())->setEtablissement($this->etabA);
        $this->deptAutre = (new StructureDepartement())->setEtablissement($this->etablissement(2));
        $this->permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])));
        $this->post = new PostVoter($this->permissions, new AffectationsEnseignement());
        $this->absence = new AbsenceVoter($this->permissions);
    }

    private function etablissement(int $id): Etablissement
    {
        $etablissement = new Etablissement();
        (new \ReflectionProperty($etablissement, 'id'))->setValue($etablissement, $id);
        return $etablissement;
    }

    private function rattache(string $role): Personnel
    {
        return (new Personnel())->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($this->etabA)
            ->setPermissions([$role])->setPackages(['intranet']));
    }

    private function affecte(string $role): Personnel
    {
        return (new Personnel())->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($this->deptA)
            ->setPermissions([$role])->setPackages(['intranet', 'stages'])->setDefaut(true));
    }

    private function accorde(Voter $voter, Personnel $user, string $attribut, mixed $sujet): bool
    {
        return $voter->vote(new UsernamePasswordToken($user, 'main', []), $sujet, [$attribut]) === VoterInterface::ACCESS_GRANTED;
    }

    private function scolarite(StructureDepartement $d): EtudiantScolarite
    {
        $scolarite = (new EtudiantScolarite())->setDepartement($d);
        $scolarite->setActif(true);
        return $scolarite;
    }

    private function inscription(StructureDepartement $d): EtudiantScolariteSemestre
    {
        return (new EtudiantScolariteSemestre())->setScolarite($this->scolarite($d));
    }

    private function groupe(StructureDepartement $d): StructureGroupe
    {
        $annee = (new StructureAnnee())->setPn(new StructurePn((new StructureDiplome())->setDepartement($d)));
        return (new StructureGroupe())->addSemestre((new StructureSemestre())->setAnnee($annee));
    }

    private function previsionnel(StructureDepartement $d, ?Personnel $enseignant = null): Previsionnel
    {
        $annee = (new StructureAnnee())->setPn(new StructurePn((new StructureDiplome())->setDepartement($d)));
        $enseignement = new ScolEnseignement();
        $enseignement->addEnseignementUe(new ScolEnseignementUe($enseignement, (new StructureUe())->setSemestre((new StructureSemestre())->setAnnee($annee))));
        return (new Previsionnel())->setEnseignement($enseignement)->setPersonnel($enseignant ?? new Personnel());
    }

    /** @return array<string, array{Voter, string, callable(StructureDepartement): mixed}> lectures du dossier étudiant */
    private function lectures(): array
    {
        return [
            'scolarité' => [$this->post, PostVoter::CAN_VIEW_SCOL, fn ($d) => $this->inscription($d)],
            'dossier' => [$this->post, PostVoter::CAN_VIEW_ETUDIANT_SCOLARITE, fn ($d) => $this->scolarite($d)],
            'absence' => [$this->absence, AbsenceVoter::CAN_VIEW_ABSENCE, fn ($d) => (new EtudiantAbsence())->setScolariteSemestre($this->inscription($d))],
            'justificatif' => [$this->absence, AbsenceVoter::CAN_VIEW_JUSTIFICATIF, fn ($d) => (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($d))],
        ];
    }

    /** @return array<string, array{Voter, string, callable(StructureDepartement): mixed}> écritures que ROLE_SCOLARITE donnait à HEAD */
    private function ecritures(): array
    {
        $periode = function ($d) {
            $periode = $this->createMock(StagePeriode::class);
            $periode->method('getDepartement')->willReturn($d);
            $periode->method('getId')->willReturn(1);
            return $periode;
        };
        return [
            'fiche étudiant' => [$this->post, PostVoter::CAN_EDIT_ETUDIANT, fn ($d) => (new Etudiant())->addScolarite($this->scolarite($d))],
            'inscription' => [$this->post, PostVoter::CAN_EDIT_SCOL, fn ($d) => $this->inscription($d)],
            'suppression inscription' => [$this->post, PostVoter::CAN_DELETE_SCOL, fn ($d) => $this->inscription($d)],
            'dossier' => [$this->post, PostVoter::CAN_EDIT_ETUDIANT_SCOLARITE, fn ($d) => $this->scolarite($d)],
            'suppression dossier' => [$this->post, PostVoter::CAN_DELETE_ETUDIANT_SCOLARITE, fn ($d) => $this->scolarite($d)],
            'absence' => [$this->absence, AbsenceVoter::CAN_EDIT_ABSENCE, fn ($d) => (new EtudiantAbsence())->setScolariteSemestre($this->inscription($d))],
            'suppression absence' => [$this->absence, AbsenceVoter::CAN_DELETE_ABSENCE, fn ($d) => (new EtudiantAbsence())->setScolariteSemestre($this->inscription($d))],
            'justificatif' => [$this->absence, AbsenceVoter::CAN_EDIT_JUSTIFICATIF, fn ($d) => (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($d))],
            'suppression justificatif' => [$this->absence, AbsenceVoter::CAN_DELETE_JUSTIFICATIF, fn ($d) => (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($d))],
            'groupe' => [new StructureVoter($this->permissions), StructureVoter::CAN_EDIT_GROUPE, fn ($d) => $this->groupe($d)],
            'période de stage' => [new StageVoter($this->permissions), StageVoter::CAN_EDIT_STAGE_PERIODE, $periode],
        ];
    }

    public function testScolariteDEtablissementLitLesDossiersDeTousSesDepartements(): void
    {
        $scolarite = $this->rattache('ROLE_SCOLARITE');
        foreach ($this->lectures() as $nom => [$voter, $attribut, $sujet]) {
            self::assertTrue($this->accorde($voter, $scolarite, $attribut, $sujet($this->deptA)), $nom.' (A)');
            self::assertTrue($this->accorde($voter, $scolarite, $attribut, $sujet($this->deptB)), $nom.' (B)');
            self::assertFalse($this->accorde($voter, $scolarite, $attribut, $sujet($this->deptAutre)), $nom.' (autre établissement)');
        }
    }

    public function testScolariteNEcritRienEtNeVoitPasLesNotes(): void
    {
        $scolarite = $this->rattache('ROLE_SCOLARITE');
        foreach ($this->ecritures() as $nom => [$voter, $attribut, $sujet]) {
            self::assertFalse($this->accorde($voter, $scolarite, $attribut, $sujet($this->deptA)), $nom);
        }
        self::assertFalse($this->accorde($this->post, $scolarite, PostVoter::CAN_VIEW_NOTES, $this->inscription($this->deptA)));
    }

    public function testLeRoleScolariteNeSAttribuePlusAUnDepartement(): void
    {
        $ancien = $this->affecte('ROLE_SCOLARITE');
        self::assertFalse($this->accorde($this->post, $ancien, PostVoter::CAN_VIEW_SCOL, $this->inscription($this->deptA)));
    }

    public function testChefDeDepartementConserveLesEcrituresDansSonDepartement(): void
    {
        $chef = $this->affecte('ROLE_CHEF_DEPARTEMENT');
        foreach ($this->ecritures() as $nom => [$voter, $attribut, $sujet]) {
            self::assertTrue($this->accorde($voter, $chef, $attribut, $sujet($this->deptA)), $nom);
            self::assertFalse($this->accorde($voter, $chef, $attribut, $sujet($this->deptB)), $nom.' (autre département)');
        }
    }

    public function testAssistantConserveScolariteGroupesEtLectureDesAbsences(): void
    {
        $assistant = $this->affecte('ROLE_ASSISTANT');
        self::assertTrue($this->accorde($this->post, $assistant, PostVoter::CAN_EDIT_SCOL, $this->inscription($this->deptA)));
        self::assertTrue($this->accorde(new StructureVoter($this->permissions), $assistant, StructureVoter::CAN_EDIT_GROUPE, $this->groupe($this->deptA)));
        self::assertTrue($this->accorde($this->absence, $assistant, AbsenceVoter::CAN_VIEW_ABSENCE, (new EtudiantAbsence())->setScolariteSemestre($this->inscription($this->deptA))));
        self::assertFalse($this->accorde($this->post, $assistant, PostVoter::CAN_EDIT_SCOL, $this->inscription($this->deptB)));
    }

    public function testDirecteurDesEtudesReprendLesLecturesDeLAncienPermanent(): void
    {
        $de = $this->affecte('ROLE_DIRECTEUR_ETUDES');
        $inscription = $this->inscription($this->deptA);
        self::assertTrue($this->accorde($this->post, $de, PostVoter::CAN_VIEW_SCOL, $inscription));
        self::assertTrue($this->accorde($this->post, $de, PostVoter::CAN_VIEW_NOTES, $inscription));
        self::assertTrue($this->accorde($this->absence, $de, AbsenceVoter::CAN_VIEW_ABSENCE, (new EtudiantAbsence())->setScolariteSemestre($inscription)));
        self::assertTrue($this->accorde($this->absence, $de, AbsenceVoter::CAN_EDIT_ABSENCE, (new EtudiantAbsence())->setScolariteSemestre($inscription)));
        self::assertTrue($this->accorde(new PrevisionnelVoter($this->permissions), $de, PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, $this->previsionnel($this->deptA)));
        self::assertNull((new PermissionRegistry([new CorePermissionProvider()]))->getPermissionByRole('ROLE_PERMANENT'), 'ROLE_PERMANENT est supprimé.');
    }

    public function testPrevisionnelDuDepartementReserveALaDirectionEtALAssistant(): void
    {
        $voter = new PrevisionnelVoter($this->permissions);
        $enseignant = $this->affecte('ROLE_EDT');
        self::assertTrue($this->accorde($voter, $enseignant, PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, $this->previsionnel($this->deptA, $enseignant)), 'son prévisionnel');
        self::assertFalse($this->accorde($voter, $enseignant, PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, $this->previsionnel($this->deptA)), 'celui d’un collègue');

        foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_ADMIN_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT'] as $role) {
            $user = $this->affecte($role);
            foreach ([PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, PrevisionnelVoter::CAN_EDIT_PREVISIONNEL, PrevisionnelVoter::CAN_DELETE_PREVISIONNEL] as $attribut) {
                self::assertTrue($this->accorde($voter, $user, $attribut, $this->previsionnel($this->deptA)), $role.' '.$attribut);
                self::assertFalse($this->accorde($voter, $user, $attribut, $this->previsionnel($this->deptB)), $role.' '.$attribut.' (autre département)');
            }
        }

        $admin = $this->affecte('ROLE_INTRANET_ADMIN');
        foreach ([PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, PrevisionnelVoter::CAN_EDIT_PREVISIONNEL, PrevisionnelVoter::CAN_DELETE_PREVISIONNEL] as $attribut) {
            self::assertFalse($this->accorde($voter, $admin, $attribut, $this->previsionnel($this->deptA)), 'administrateur de l’intranet '.$attribut);
        }
        $hrs = fn (StructureDepartement $d) => (new PersonnelEnseignantHrs())->setDiplome((new StructureDiplome())->setDepartement($d))->setPersonnel(new Personnel());
        foreach ([PrevisionnelVoter::CAN_VIEW_HRS, PrevisionnelVoter::CAN_EDIT_HRS, PrevisionnelVoter::CAN_DELETE_HRS] as $attribut) {
            self::assertFalse($this->accorde($voter, $admin, $attribut, null), 'administrateur de l’intranet '.$attribut);
            self::assertFalse($this->accorde($voter, $admin, $attribut, $hrs($this->deptA)), 'administrateur de l’intranet '.$attribut.' (ligne)');
        }

        // Le gestionnaire des HRS (établissement) lit le prévisionnel et gère les HRS de son établissement, sans les supprimer.
        $gestionnaire = $this->rattache('ROLE_PREVISIONNEL_HRS');
        self::assertTrue($this->accorde($voter, $gestionnaire, PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, $this->previsionnel($this->deptB)));
        self::assertFalse($this->accorde($voter, $gestionnaire, PrevisionnelVoter::CAN_VIEW_PREVISIONNEL, $this->previsionnel($this->deptAutre)));
        self::assertFalse($this->accorde($voter, $gestionnaire, PrevisionnelVoter::CAN_EDIT_PREVISIONNEL, $this->previsionnel($this->deptA)));
        self::assertTrue($this->accorde($voter, $gestionnaire, PrevisionnelVoter::CAN_EDIT_HRS, $hrs($this->deptB)));
        self::assertFalse($this->accorde($voter, $gestionnaire, PrevisionnelVoter::CAN_EDIT_HRS, $hrs($this->deptAutre)));
        self::assertFalse($this->accorde($voter, $gestionnaire, PrevisionnelVoter::CAN_DELETE_HRS, $hrs($this->deptA)));

        // Écritures HRS : assistant de son département seulement ; un enseignant lit ses propres heures.
        $assistant = $this->affecte('ROLE_ASSISTANT');
        self::assertTrue($this->accorde($voter, $assistant, PrevisionnelVoter::CAN_DELETE_HRS, $hrs($this->deptA)));
        self::assertFalse($this->accorde($voter, $assistant, PrevisionnelVoter::CAN_EDIT_HRS, $hrs($this->deptB)));
        $ligne = $hrs($this->deptA)->setPersonnel($enseignant);
        self::assertTrue($this->accorde($voter, $enseignant, PrevisionnelVoter::CAN_VIEW_HRS, $ligne));
        self::assertFalse($this->accorde($voter, $enseignant, PrevisionnelVoter::CAN_EDIT_HRS, $ligne));
    }

    public function testReferentCommunicationGereLesActualitesDeSonEtablissement(): void
    {
        $voter = new StructureVoter($this->permissions);
        $referent = $this->rattache('ROLE_RELAI_COMM');
        $actualite = fn (StructureDepartement $d) => (new DepartementActualite())->setDepartement($d);
        self::assertTrue($this->accorde($voter, $referent, StructureVoter::CAN_MANAGE_DEPARTEMENT_ACTUALITE, $actualite($this->deptA)));
        self::assertTrue($this->accorde($voter, $referent, StructureVoter::CAN_MANAGE_DEPARTEMENT_ACTUALITE, $actualite($this->deptB)));
        self::assertFalse($this->accorde($voter, $referent, StructureVoter::CAN_MANAGE_DEPARTEMENT_ACTUALITE, $actualite($this->deptAutre)));
        // Enregistré sur un département (donnée non migrée), il est ignoré.
        self::assertFalse($this->accorde($voter, $this->affecte('ROLE_RELAI_COMM'), StructureVoter::CAN_MANAGE_DEPARTEMENT_ACTUALITE, $actualite($this->deptA)));
    }

    public function testDonneesSensiblesDeLEtudiantReserveesAuxResponsables(): void
    {
        $etudiant = fn (StructureDepartement $d) => (new Etudiant())->addScolarite($this->scolarite($d));
        $sensible = fn (Personnel|Etudiant $user, Etudiant $sujet) => $this->post->vote(new UsernamePasswordToken($user, 'main', []), $sujet, [PostVoter::CAN_VIEW_ETUDIANT_SENSIBLE]) === VoterInterface::ACCESS_GRANTED;

        // La liste reste ouverte à tout le personnel, pas les données sensibles (décision du 01/01/2027).
        $sansRole = new Personnel();
        self::assertTrue($this->accorde($this->post, $sansRole, PostVoter::CAN_VIEW_ETUDIANT, $etudiant($this->deptA)));
        self::assertFalse($sensible($sansRole, $etudiant($this->deptA)));
        self::assertTrue($sensible($this->affecte('ROLE_DIRECTEUR_ETUDES'), $etudiant($this->deptA)));
        self::assertFalse($sensible($this->affecte('ROLE_DIRECTEUR_ETUDES'), $etudiant($this->deptB)));

        $assistant = $this->affecte('ROLE_ASSISTANT');
        self::assertTrue($sensible($assistant, $etudiant($this->deptA)));
        self::assertFalse($sensible($assistant, $etudiant($this->deptB)));

        $scolarite = $this->rattache('ROLE_SCOLARITE');
        self::assertTrue($sensible($scolarite, $etudiant($this->deptB)));
        self::assertFalse($sensible($scolarite, $etudiant($this->deptAutre)));

        $lui = $etudiant($this->deptA);
        self::assertTrue($sensible($lui, $lui));
        self::assertFalse($sensible($etudiant($this->deptA), $lui));
    }
}

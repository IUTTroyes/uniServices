<?php

namespace App\Tests\Security;

use App\Entity\Apc\ApcCompetence;
use App\Entity\Apc\ApcReferentiel;
use App\Entity\Etablissement;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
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
use App\Entity\Users\Personnel;
use App\Security\ApcVoter;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\PersonnelVoter;
use App\Security\PostVoter;
use IntranetBundle\Security\Voter\AbsenceVoter;
use App\Service\Enseignement\AffectationsEnseignement;
use App\Security\ScolariteVoter;
use App\Security\StructureVoter;
use App\Security\UserEffectivePermissionService;
use DocumentBundle\Entity\Document;
use DocumentBundle\Security\DocumentVoter;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use PHPUnit\Framework\TestCase;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Security\StageVoter;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * ROLE_CHEF_DEPARTEMENT reprend les droits de l'ancien ROLE_ADMIN : chaque suppression qui lui était réservée est
 * accordée au chef de département dans son département, et refusée dans un autre département. Depuis le 16/12/2026,
 * l'administrateur de département a les mêmes droits ; l'assistant et l'administrateur de l'intranet ceux de l'intranet
 * seulement ; la suppression du contenu synchronisé avec les outils externes est réservée au super administrateur.
 */
final class ChefDepartementSuppressionsTest extends TestCase
{
    private StructureDepartement $deptA;
    private StructureDepartement $deptB;
    private UserEffectivePermissionService $permissions;

    protected function setUp(): void
    {
        $etablissement = new Etablissement();
        $this->deptA = (new StructureDepartement())->setEtablissement($etablissement)->setLibelle('A');
        $this->deptB = (new StructureDepartement())->setEtablissement($etablissement)->setLibelle('B');
        $this->permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])));
    }

    private function chef(StructureDepartement $departement, string $role = 'ROLE_CHEF_DEPARTEMENT'): Personnel
    {
        return (new Personnel())->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($departement)
            ->setPermissions([$role])->setPackages(['intranet'])->setDefaut(true));
    }

    private function accorde(Voter $voter, Personnel $user, string $attribut, mixed $sujet): bool
    {
        return $voter->vote(new UsernamePasswordToken($user, 'main', []), $sujet, [$attribut]) === VoterInterface::ACCESS_GRANTED;
    }

    private function diplome(StructureDepartement $d): StructureDiplome
    {
        return (new StructureDiplome())->setDepartement($d);
    }

    private function semestre(StructureDepartement $d): StructureSemestre
    {
        $annee = (new StructureAnnee())->setPn(new StructurePn($this->diplome($d)));
        return (new StructureSemestre())->setAnnee($annee);
    }

    private function inscription(StructureDepartement $d): EtudiantScolariteSemestre
    {
        return (new EtudiantScolariteSemestre())->setScolarite((new EtudiantScolarite())->setDepartement($d));
    }

    /**
     * Suppressions de l'intranet, hors contenu synchronisé.
     *
     * @return list<array{Voter, string, callable(StructureDepartement): mixed}>
     */
    private function suppressionsIntranet(): array
    {
        $post = new PostVoter($this->permissions, new AffectationsEnseignement());
        return [
            [$post, PostVoter::CAN_DELETE_SCOL, fn ($d) => $this->inscription($d)],
            [$post, PostVoter::CAN_DELETE_NOTES, fn ($d) => $this->inscription($d)],
            [new AbsenceVoter($this->permissions), AbsenceVoter::CAN_DELETE_ABSENCE, fn ($d) => (new EtudiantAbsence())->setScolariteSemestre($this->inscription($d))],
            [new AbsenceVoter($this->permissions), AbsenceVoter::CAN_DELETE_JUSTIFICATIF, fn ($d) => (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($d))],
            [$post, PostVoter::CAN_DELETE_ETUDIANT_SCOLARITE, fn ($d) => (new EtudiantScolarite())->setDepartement($d)],
            [new ApcVoter($this->permissions), ApcVoter::CAN_DELETE_APC_PARCOURS, fn ($d) => (new ApcReferentiel())->setDepartement($d)],
        ];
    }

    /**
     * Suppressions hors de l'intranet (compte du personnel, stages, documents) : administrateur de département et chef.
     *
     * @return list<array{Voter, string, callable(StructureDepartement): mixed}>
     */
    private function suppressionsHorsIntranet(): array
    {
        return [
            [new PersonnelVoter($this->permissions), PersonnelVoter::CAN_DELETE_PERSONNEL, fn ($d) => (new Personnel())->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($d))],
            [new StageVoter($this->permissions), StageVoter::CAN_DELETE_STAGE_PERIODE, function ($d) {
                $periode = $this->createMock(StagePeriode::class);
                $periode->method('getDepartement')->willReturn($d);
                $periode->method('getId')->willReturn(1);
                return $periode;
            }],
            [new DocumentVoter($this->permissions), DocumentVoter::MANAGE, fn ($d) => (new Document())->setDepartement($d)],
        ];
    }

    /**
     * Contenu alimenté par la synchronisation avec les outils externes : super administrateur seulement.
     *
     * @return list<array{Voter, string, callable(StructureDepartement): mixed}>
     */
    private function suppressionsContenuSynchronise(): array
    {
        $structure = new StructureVoter($this->permissions);
        $scolarite = new ScolariteVoter($this->permissions);
        $apc = new ApcVoter($this->permissions);
        $ue = fn (StructureDepartement $d) => (new StructureUe())->setSemestre($this->semestre($d));
        $referentiel = fn (StructureDepartement $d) => (new ApcReferentiel())->setDepartement($d);

        return [
            [$structure, StructureVoter::CAN_DELETE_DIPLOME, fn ($d) => $this->diplome($d)],
            [$structure, StructureVoter::CAN_DELETE_PN, fn ($d) => new StructurePn($this->diplome($d))],
            [$structure, StructureVoter::CAN_DELETE_ANNEE, fn ($d) => (new StructureAnnee())->setPn(new StructurePn($this->diplome($d)))],
            [$structure, StructureVoter::CAN_DELETE_SEMESTRE, fn ($d) => $this->semestre($d)],
            [$structure, StructureVoter::CAN_DELETE_UE, $ue],
            [$structure, StructureVoter::CAN_DELETE_GROUPE, fn ($d) => (new StructureGroupe())->addSemestre($this->semestre($d))],
            [$scolarite, ScolariteVoter::CAN_DELETE_ENSEIGNEMENT_UE, fn ($d) => new ScolEnseignementUe(new ScolEnseignement(), $ue($d))],
            [$scolarite, ScolariteVoter::CAN_DELETE_ENSEIGNEMENT, function ($d) use ($ue) {
                $enseignement = new ScolEnseignement();
                return $enseignement->addEnseignementUe(new ScolEnseignementUe($enseignement, $ue($d)));
            }],
            [$apc, ApcVoter::CAN_DELETE_APC_REFERENTIEL, $referentiel],
            [$apc, ApcVoter::CAN_DELETE_APC_COMPETENCE, fn ($d) => (new ApcCompetence())->setReferentiel($referentiel($d))],
        ];
    }

    public function testChaqueSuppressionDeLAncienAdministrateurEstAccordeeDansSonDepartement(): void
    {
        // Le chef par héritage, l'administrateur de département directement (décision du 16/12/2026).
        foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_ADMIN_DEPARTEMENT'] as $role) {
            $gestionnaire = $this->chef($this->deptA, $role);
            foreach ([...$this->suppressionsIntranet(), ...$this->suppressionsHorsIntranet()] as [$voter, $attribut, $sujet]) {
                self::assertTrue($this->accorde($voter, $gestionnaire, $attribut, $sujet($this->deptA)), $role.' : '.$attribut.' dans son département');
                self::assertFalse($this->accorde($voter, $gestionnaire, $attribut, $sujet($this->deptB)), $role.' : '.$attribut.' dans un autre département');
            }
        }
    }

    public function testLAssistantEtLAdministrateurDeLIntranetSuppriment(): void
    {
        foreach (['ROLE_ASSISTANT', 'ROLE_INTRANET_ADMIN'] as $role) {
            $gestionnaire = $this->chef($this->deptA, $role);
            foreach ($this->suppressionsIntranet() as [$voter, $attribut, $sujet]) {
                self::assertTrue($this->accorde($voter, $gestionnaire, $attribut, $sujet($this->deptA)), $role.' : '.$attribut.' dans son département');
                self::assertFalse($this->accorde($voter, $gestionnaire, $attribut, $sujet($this->deptB)), $role.' : '.$attribut.' dans un autre département');
            }
            // Hors de l'intranet : ni compte du personnel, ni stages, ni documents.
            foreach ($this->suppressionsHorsIntranet() as [$voter, $attribut, $sujet]) {
                self::assertFalse($this->accorde($voter, $gestionnaire, $attribut, $sujet($this->deptA)), $role.' : '.$attribut);
            }
        }
    }

    public function testLeContenuSynchroniseNeSeSupprimeQueParLeSuperAdministrateur(): void
    {
        $superAdmin = (new Personnel())->setInstancePermissions(['SUPER_ADMIN']);
        foreach ($this->suppressionsContenuSynchronise() as [$voter, $attribut, $sujet]) {
            foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_ADMIN_DEPARTEMENT', 'ROLE_ASSISTANT', 'ROLE_INTRANET_ADMIN'] as $role) {
                self::assertFalse($this->accorde($voter, $this->chef($this->deptA, $role), $attribut, $sujet($this->deptA)), $role.' : '.$attribut);
            }
            self::assertTrue($this->accorde($voter, $superAdmin, $attribut, $sujet($this->deptA)), 'SUPER_ADMIN : '.$attribut);
        }
    }

    public function testSuppressionDUnEtudiantSelonLeDepartementActif(): void
    {
        $voter = new PostVoter($this->permissions, new AffectationsEnseignement());
        self::assertTrue($this->accorde($voter, $this->chef($this->deptA), PostVoter::CAN_DELETE_ETUDIANT, null));
        $scolarite = (new Personnel())->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($this->deptA)
            ->setPermissions(['ROLE_SCOLARITE'])->setPackages(['intranet'])->setDefaut(true));
        self::assertFalse($this->accorde($voter, $scolarite, PostVoter::CAN_DELETE_ETUDIANT, null));
    }

    public function testLeChefDeDepartementHeriteDesRolesDuCatalogue(): void
    {
        $chef = $this->chef($this->deptA);
        foreach (['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT'] as $role) {
            self::assertTrue($this->permissions->hasAnyPermissionInDepartment($chef, [$role], $this->deptA), $role);
            self::assertFalse($this->permissions->hasAnyPermissionInDepartment($chef, [$role], $this->deptB), $role);
        }
        // Scolarité (lecture d'établissement) n'est pas héritée : les écritures du chef sont nommées dans les voters.
        self::assertFalse($this->permissions->hasAnyPermissionInDepartment($chef, ['ROLE_SCOLARITE'], $this->deptA));
    }
}

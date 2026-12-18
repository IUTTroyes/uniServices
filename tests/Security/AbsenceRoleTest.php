<?php

namespace App\Tests\Security;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Doctrine\DepartmentCollectionAccessExtension;
use App\Entity\Etablissement;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Personnel\PersonnelEnseignantHrs;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use IntranetBundle\Doctrine\AbsenceAccessExtension;
use IntranetBundle\Doctrine\PrevisionnelCollectionAccessExtension;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use IntranetBundle\Security\Voter\AbsenceVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Responsable des absences (ROLE_ABSENCE) : absences et justificatifs de son département, sans suppression. */
final class AbsenceRoleTest extends TestCase
{
    private StructureDepartement $deptA;
    private StructureDepartement $deptB;
    private AbsenceVoter $voter;

    protected function setUp(): void
    {
        $etablissement = new Etablissement();
        $this->deptA = (new StructureDepartement())->setEtablissement($etablissement);
        $this->deptB = (new StructureDepartement())->setEtablissement($etablissement);
        $this->voter = new AbsenceVoter(new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()]))));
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
        self::assertTrue($this->accorde($user, AbsenceVoter::CAN_VIEW_ABSENCE, $absenceA));
        self::assertTrue($this->accorde($user, AbsenceVoter::CAN_EDIT_ABSENCE, $absenceA));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_DELETE_ABSENCE, $absenceA));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_VIEW_ABSENCE, $absenceB));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_EDIT_ABSENCE, $absenceB));
    }

    public function testJustificatifsDeSonDepartementSansSuppression(): void
    {
        $user = $this->responsable();
        $justificatifA = (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($this->deptA));
        $justificatifB = (new EtudiantAbsenceJustificatif())->setScolariteSemestre($this->inscription($this->deptB));
        self::assertTrue($this->accorde($user, AbsenceVoter::CAN_VIEW_JUSTIFICATIF, $justificatifA));
        self::assertTrue($this->accorde($user, AbsenceVoter::CAN_EDIT_JUSTIFICATIF, $justificatifA));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_DELETE_JUSTIFICATIF, $justificatifA));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_VIEW_JUSTIFICATIF, $justificatifB));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_EDIT_JUSTIFICATIF, $justificatifB));
    }

    public function testSansModuleIntranetLeRoleNEstPasResolu(): void
    {
        $user = (new Personnel())->addDepartementPersonnel(
            (new StructureDepartementPersonnel())->setDepartement($this->deptA)->setPermissions(['ROLE_ABSENCE'])->setPackages([])
        );
        $absence = (new EtudiantAbsence())->setScolariteSemestre($this->inscription($this->deptA));
        self::assertFalse($this->accorde($user, AbsenceVoter::CAN_EDIT_ABSENCE, $absence));
    }

    /**
     * Collections (audit du 16/12/2026) : `IS_PERSONNEL` ne suffit plus, la requête suit les règles du voter.
     *
     * @param class-string|null $extension
     *
     * @return array{string, string, array<string, mixed>} DQL, SQL générés et valeurs des paramètres
     */
    private function collection(Personnel|Etudiant $user, string $classe, ?string $extension = null): array
    {
        $extension ??= in_array($classe, [EtudiantAbsence::class, EtudiantAbsenceJustificatif::class], true)
            ? AbsenceAccessExtension::class
            : DepartmentCollectionAccessExtension::class;
        $config = ORMSetup::createAttributeMetadataConfig([], true);
        $config->enableNativeLazyObjects(true);
        $em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($user);
        $qb = $em->createQueryBuilder()->select('o.id')->from($classe, 'o');
        $permissions = new UserEffectivePermissionService(new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])));
        (new $extension($security, $permissions))->applyToCollection($qb, new QueryNameGenerator(), $classe);
        $parametres = [];
        foreach ($qb->getParameters() as $parametre) {
            $parametres[$parametre->getName()] = $parametre->getValue();
        }

        return [$qb->getDQL(), $qb->getQuery()->getSQL(), $parametres];
    }

    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension('pdo_sqlite')]
    public function testCollectionsDAbsencesFiltreesSelonLeVoter(): void
    {
        (new \ReflectionProperty($this->deptA, 'id'))->setValue($this->deptA, 1);

        // Personnel sans rôle : aucun justificatif ; seulement les absences qu'il a saisies ou de ses cours.
        [$dql] = $this->collection(new Personnel(), EtudiantAbsenceJustificatif::class);
        self::assertStringContainsString('1 = 0', $dql);
        [$dql] = $this->collection(new Personnel(), EtudiantAbsence::class);
        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertStringContainsString('o.personnel = :absence_owner', $dql);
        self::assertSame(2, substr_count($dql, '.personnel = :absence_owner'), 'Saisie par lui ou cours dont il est l’enseignant.');

        // Responsable des absences : les dossiers de son département.
        foreach ([EtudiantAbsence::class, EtudiantAbsenceJustificatif::class] as $classe) {
            [$dql] = $this->collection($this->responsable(), $classe);
            self::assertStringNotContainsString('1 = 0', $dql);
            self::assertStringContainsString('.id IN (:visible_departments', $dql);
        }
    }

    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension('pdo_sqlite')]
    public function testLEtudiantNeVoitQueLesEvaluationsVisiblesDeSesSemestres(): void
    {
        [$dql, $sql] = $this->collection(new Etudiant(), ScolEvaluation::class);
        self::assertStringContainsString('o.visible = true', $dql);
        self::assertStringContainsString('evaluation_scolarite.etudiant = :student_owner', $dql);
        self::assertNotSame('', $sql, 'La sous-requête DQL est valide.');

        // Le personnel garde la liste de l'établissement (OrganisationQueryExtension).
        [$dql] = $this->collection(new Personnel(), ScolEvaluation::class);
        self::assertStringNotContainsString('student_owner', $dql);
    }

    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension('pdo_sqlite')]
    public function testPrevisionnelLimiteASesLignesHorsDirectionEtAssistant(): void
    {
        (new \ReflectionProperty($this->deptA, 'id'))->setValue($this->deptA, 1);
        $affecte = fn (string $role) => (new Personnel())->addDepartementPersonnel((new StructureDepartementPersonnel())
            ->setDepartement($this->deptA)->setPermissions([$role])->setPackages(['intranet'])->setDefaut(true));

        foreach ([Previsionnel::class, PersonnelEnseignantHrs::class] as $classe) {
            // Enseignant sans rôle et administrateur de l'intranet : leurs seules lignes.
            foreach (['enseignant' => new Personnel(), 'administrateur de l’intranet' => $affecte('ROLE_INTRANET_ADMIN')] as $cas => $user) {
                [$dql, $sql, $parametres] = $this->collection($user, $classe, PrevisionnelCollectionAccessExtension::class);
                self::assertStringContainsString('o.personnel = :previsionnel_owner', $dql, $cas);
                self::assertNotSame('', $sql);
                self::assertSame([0], $this->parametre($parametres, 'previsionnel_departements'), $cas.' '.$classe);
            }

            // Direction et assistant : tout le département.
            foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT'] as $role) {
                [, , $parametres] = $this->collection($affecte($role), $classe, PrevisionnelCollectionAccessExtension::class);
                self::assertSame([1], $this->parametre($parametres, 'previsionnel_departements'), $role.' '.$classe);
            }
        }

        [$dql] = $this->collection(new Etudiant(), Previsionnel::class, PrevisionnelCollectionAccessExtension::class);
        self::assertStringContainsString('1 = 0', $dql);
    }

    /** @param array<string, mixed> $parametres */
    private function parametre(array $parametres, string $prefixe): mixed
    {
        foreach ($parametres as $nom => $valeur) {
            if (str_starts_with($nom, $prefixe)) {
                return $valeur;
            }
        }
        self::fail('Paramètre '.$prefixe.' absent.');
    }
}

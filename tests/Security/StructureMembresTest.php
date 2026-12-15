<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Organisation\ModuleCatalog;
use App\Organisation\StructureMembres;
use App\Security\CorePermissionProvider;
use App\Security\PermissionResolver;
use App\Security\StructureMembresVoter;
use App\Security\UserEffectivePermissionService;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use FinanceBundle\Security\FinancePermissionProvider;
use App\Security\PermissionRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Direction et membres des structures : règles appliquées quel que soit l'écran. */
final class StructureMembresTest extends TestCase
{
    private Etablissement $etablissement;

    protected function setUp(): void
    {
        $this->etablissement = new Etablissement();
        (new \ReflectionProperty($this->etablissement, 'id'))->setValue($this->etablissement, 1);
    }

    private static function avecId(object $o, int $id): object
    {
        (new \ReflectionProperty($o, 'id'))->setValue($o, $id);
        return $o;
    }

    private function personnel(int $id, bool $rattache = true): Personnel
    {
        $p = self::avecId(new Personnel(), $id);
        if ($rattache) $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($this->etablissement));
        return $p;
    }

    /** @param list<object> $affectations */
    private function service(array $affectations = [], array $personnels = []): StructureMembres
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(fn (array $criteres) => array_values(array_filter(
            $affectations,
            fn ($a) => isset($criteres['service']) ? $a instanceof PersonnelService && $a->getService() === $criteres['service']
                : $a instanceof StructureDepartementPersonnel && $a->getDepartement() === $criteres['departement'],
        )));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('find')->willReturnCallback(fn ($class, $id) => $personnels[$id] ?? null);
        return new StructureMembres($em, new PermissionRegistry([new CorePermissionProvider(), new FinancePermissionProvider()]), new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true)));
    }

    private function serviceStructure(): StructureService
    {
        return self::avecId((new StructureService())->setEtablissement($this->etablissement)->setLibelle('Informatique'), 5);
    }

    private function affecterService(Personnel $p, StructureService $s, array $roles): PersonnelService
    {
        $a = (new PersonnelService())->setService($s)->setPermissions($roles);
        $p->getEtablissementsPersonnel()->first()->addService($a);
        return $a;
    }

    public function testLaDirectionDUnServiceEstLeRoleDeSonAffectation(): void
    {
        $s = $this->serviceStructure();
        $chef = $this->personnel(1); $agent = $this->personnel(2);
        $affectations = [$this->affecterService($chef, $s, ['ROLE_RESP_SERVICE']), $this->affecterService($agent, $s, ['ROLE_ETAB_ADMIN'])];
        $membres = $this->service($affectations);
        self::assertTrue($membres->estDirection($chef, $s));
        self::assertFalse($membres->estDirection($agent, $s), 'Un rôle hérité ne donne pas la direction.');
        self::assertSame([$chef], $membres->direction($s));
        $s->setActif(false);
        self::assertFalse($membres->estDirection($chef, $s), 'Un service inactif n’a plus de direction active.');
    }

    public function testDesignationEtRetraitDeLaDirection(): void
    {
        $s = $this->serviceStructure();
        $ancien = $this->personnel(1); $nouveau = $this->personnel(2, false);
        $affectation = $this->affecterService($ancien, $s, ['ROLE_RESP_SERVICE', 'ROLE_FINANCE_DEMANDEUR']);
        $this->service([$affectation], [2 => $nouveau])->definirDirection($s, [2]);
        self::assertSame(['ROLE_FINANCE_DEMANDEUR'], $affectation->getPermissions(), 'Le retrait conserve les autres rôles.');
        self::assertTrue($nouveau->appartientAEtablissement($this->etablissement), 'Le personnel désigné est rattaché à l’établissement.');
        $nouvelle = $nouveau->getEtablissementsPersonnel()->first()->getServices()->first();
        self::assertSame(['ROLE_RESP_SERVICE'], $nouvelle->getPermissions());
        self::assertTrue($s->getPersonnel()->contains($nouveau));
    }

    public function testLaDirectionDUnDepartementActiveLeModuleIntranet(): void
    {
        $d = self::avecId((new StructureDepartement())->setEtablissement($this->etablissement)->setLibelle('GEA')->setActif(true), 3);
        $chef = $this->personnel(1);
        $this->service([], [1 => $chef])->definirDirection($d, [1]);
        $affectation = $chef->getDepartementsPersonnel()->first();
        self::assertContains('ROLE_CHEF_DEPARTEMENT', $affectation->getPermissions());
        self::assertContains('intranet', $affectation->getPackages());
    }

    public function testLaDirectionNAttribuePasLesRolesReserves(): void
    {
        $s = $this->serviceStructure();
        $membres = $this->service();
        // Réservé (403) ou non attribuable à un service (400).
        foreach (['ROLE_RESP_SERVICE', 'ROLE_CHEF_DEPARTEMENT', 'SUPER_ADMIN', 'ROLE_DIRECTEUR_IUT'] as $role) {
            try {
                $membres->enregistrerMembre($s, $this->personnel(9), [$role], [], false);
                self::fail($role.' doit être refusé.');
            } catch (AccessDeniedHttpException|BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
    }

    public function testLaDirectionNAjoutePasUnPersonnelHorsEtablissement(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->service()->enregistrerMembre($this->serviceStructure(), $this->personnel(9, false), ['ROLE_FINANCE_DEMANDEUR'], [], false);
    }

    public function testLaDirectionNeModifiePasUnAutreMembreDeLaDirection(): void
    {
        $s = $this->serviceStructure();
        $autreChef = $this->personnel(2);
        $membres = $this->service([$this->affecterService($autreChef, $s, ['ROLE_RESP_SERVICE'])]);
        $this->expectException(AccessDeniedHttpException::class);
        $membres->retirerMembre($s, $autreChef, false);
    }

    public function testAjoutDUnMembreEtModulesValides(): void
    {
        $s = $this->serviceStructure();
        $agent = $this->personnel(3);
        $membres = $this->service();
        $membres->enregistrerMembre($s, $agent, ['ROLE_FINANCE_DEMANDEUR'], ['finance'], false);
        $affectation = $agent->getEtablissementsPersonnel()->first()->getServices()->first();
        self::assertSame(['ROLE_FINANCE_DEMANDEUR'], $affectation->getPermissions());
        self::assertSame(['finance'], $affectation->getPackages());
        $this->expectException(BadRequestHttpException::class);
        $membres->enregistrerMembre($s, $agent, [], ['inconnu'], false);
    }

    public function testLeSuperAdministrateurNeRetirePasLaDirectionParLesMembres(): void
    {
        $s = $this->serviceStructure();
        $chef = $this->personnel(1);
        $affectation = $this->affecterService($chef, $s, ['ROLE_RESP_SERVICE']);
        $this->service([$affectation])->enregistrerMembre($s, $chef, ['ROLE_FINANCE_DEMANDEUR'], [], true);
        self::assertEqualsCanonicalizing(['ROLE_FINANCE_DEMANDEUR', 'ROLE_RESP_SERVICE'], $affectation->getPermissions());
    }
    // ---------- Ajout d'une affectation depuis la gestion des accès (même contrôle que l'ajout de membres) ----------

    private function departement(Etablissement $etablissement, int $id): StructureDepartement
    {
        return self::avecId((new StructureDepartement())->setEtablissement($etablissement)->setLibelle('Dépt '.$id)->setActif(true), $id);
    }

    private function peutGerer(Personnel $user, StructureDepartement $dept, StructureMembres $membres): bool
    {
        $registry = new PermissionRegistry([new CorePermissionProvider(), new FinancePermissionProvider()]);
        $voter = new StructureMembresVoter(new UserEffectivePermissionService(new PermissionResolver($registry)), $membres);
        return $voter->vote(new UsernamePasswordToken($user, 'main', []), $dept, [StructureMembresVoter::GERER_MEMBRES]) === VoterInterface::ACCESS_GRANTED;
    }

    public function testLAdministrateurDEtablissementAjouteDansSonEtablissementSeulement(): void
    {
        $autre = self::avecId(new Etablissement(), 2);
        $admin = self::avecId(new Personnel(), 9);
        $admin->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($this->etablissement)->setPermissions(['ROLE_ETAB_ADMIN'])->setPackages(['intranet']));
        $membres = $this->service();
        $dept = $this->departement($this->etablissement, 10);
        self::assertTrue($this->peutGerer($admin, $dept, $membres));
        self::assertFalse($this->peutGerer($admin, $this->departement($autre, 11), $membres));

        // Le personnel a déjà un département, sans département par défaut : le nouveau le devient.
        $agent = $this->personnel(3);
        $agent->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($this->departement($this->etablissement, 12))->setDefaut(false));
        $membres->enregistrerMembre($dept, $agent, ['ROLE_ASSISTANT'], ['intranet'], false, true);
        $nouvelle = $agent->getDepartementsPersonnel()->last();
        self::assertSame($dept, $nouvelle->getDepartement());
        self::assertTrue($nouvelle->isDefaut());
        self::assertSame(['ROLE_ASSISTANT'], $nouvelle->getPermissions());
    }

    public function testLaDirectionDuDepartementAjouteDansSaStructure(): void
    {
        $dept = $this->departement($this->etablissement, 10);
        $chef = $this->personnel(1);
        $direction = (new StructureDepartementPersonnel())->setDepartement($dept)->setPermissions(['ROLE_CHEF_DEPARTEMENT'])->setPackages(['intranet'])->setDefaut(true);
        $chef->addDepartementPersonnel($direction);
        $membres = $this->service([$direction]);
        self::assertTrue($this->peutGerer($chef, $dept, $membres));
        self::assertFalse($this->peutGerer($chef, $this->departement($this->etablissement, 11), $membres));

        $agent = $this->personnel(3);
        $membres->enregistrerMembre($dept, $agent, ['ROLE_NOTES_MANAGER'], ['intranet'], false);
        self::assertSame(['ROLE_NOTES_MANAGER'], $agent->getDepartementsPersonnel()->first()->getPermissions());
        self::assertTrue($agent->getDepartementsPersonnel()->first()->isDefaut(), 'Premier département : par défaut.');
    }

    public function testUnPersonnelSansDroitNAjoutePersonne(): void
    {
        $simple = $this->personnel(4);
        $simple->getEtablissementsPersonnel()->first()->setPackages(['intranet']);
        self::assertFalse($this->peutGerer($simple, $this->departement($this->etablissement, 10), $this->service()));
    }
}

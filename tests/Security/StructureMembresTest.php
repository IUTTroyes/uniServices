<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureDiplome;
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
    private function service(array $affectations = [], array $personnels = [], array $diplomes = []): StructureMembres
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(fn (array $criteres) => array_values(array_filter(
            $affectations,
            fn ($a) => isset($criteres['service']) ? $a instanceof PersonnelService && $a->getService() === $criteres['service']
                : $a instanceof StructureDepartementPersonnel && $a->getDepartement() === $criteres['departement'],
        )));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('find')->willReturnCallback(fn ($class, $id) => $class === StructureDiplome::class ? ($diplomes[$id] ?? null) : ($personnels[$id] ?? null));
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

    public function testLeSuperAdministrateurDesigneOuRetireLaDirectionParLesMembres(): void
    {
        $s = $this->serviceStructure();
        $chef = $this->personnel(1);
        $affectation = $this->affecterService($chef, $s, ['ROLE_RESP_SERVICE']);
        $membres = $this->service([$affectation]);
        // Les rôles envoyés font foi : sans le rôle de direction, la personne quitte la direction.
        $membres->enregistrerMembre($s, $chef, ['ROLE_FINANCE_DEMANDEUR'], [], true);
        self::assertSame(['ROLE_FINANCE_DEMANDEUR'], $affectation->getPermissions());
        self::assertFalse($membres->estDirection($chef, $s));
        $membres->enregistrerMembre($s, $chef, ['ROLE_FINANCE_DEMANDEUR', 'ROLE_RESP_SERVICE'], [], true);
        self::assertTrue($membres->estDirection($chef, $s));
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

    // ---------- Tous les rôles depuis les membres : direction et responsable de parcours (gestion de l'établissement) ----------

    private function diplome(StructureDepartement $dept, int $id): StructureDiplome
    {
        return self::avecId((new StructureDiplome())->setLibelle('BUT '.$id)->setDepartement($dept), $id);
    }

    public function testLAdministrateurDEtablissementDesigneUnChefEtUnResponsableDeParcours(): void
    {
        $dept = $this->departement($this->etablissement, 10);
        $but = $this->diplome($dept, 30);
        $membres = $this->service([], [], [30 => $but]);

        $chef = $this->personnel(3);
        $membres->enregistrerMembre($dept, $chef, ['ROLE_CHEF_DEPARTEMENT'], [], false, true);
        $affectation = $chef->getDepartementsPersonnel()->first();
        self::assertSame(['ROLE_CHEF_DEPARTEMENT'], $affectation->getPermissions());
        self::assertContains('intranet', $affectation->getPackages(), 'Le chef reçoit le module intranet, comme par la désignation.');

        $responsable = $this->personnel(4);
        $membres->enregistrerMembre($dept, $responsable, ['ROLE_RESP_PARCOURS'], ['intranet'], false, true, [30]);
        $affectation = $responsable->getDepartementsPersonnel()->first();
        self::assertSame(['ROLE_RESP_PARCOURS'], $affectation->getPermissions());
        self::assertSame([$but], $affectation->getResponsableParcoursDiplomes()->toArray());
        self::assertTrue($affectation->hasValidResponsableParcoursDiplomes());

        // Sans le rôle, les diplômes sont retirés (l'affectation est désormais trouvée comme membre).
        $this->service([$affectation], [], [30 => $but])->enregistrerMembre($dept, $responsable, ['ROLE_ASSISTANT'], ['intranet'], false, true, [30]);
        self::assertCount(0, $affectation->getResponsableParcoursDiplomes());
    }

    public function testLAdministrateurDEtablissementEstRefuseDansUnAutreEtablissement(): void
    {
        $autre = self::avecId(new Etablissement(), 2);
        $admin = self::avecId(new Personnel(), 9);
        $admin->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($this->etablissement)->setPermissions(['ROLE_ETAB_ADMIN'])->setPackages(['intranet']));
        // Le contrôleur exige ce vote avant enregistrerMembre : hors de son établissement, il n'administre pas la structure.
        self::assertFalse($this->peutGerer($admin, $this->departement($autre, 11), $this->service()));
    }

    public function testLeResponsableDeParcoursExigeUnDiplomeDuDepartement(): void
    {
        $dept = $this->departement($this->etablissement, 10);
        $ailleurs = $this->diplome($this->departement($this->etablissement, 11), 31);
        $membres = $this->service([], [], [31 => $ailleurs]);
        foreach ([[], [31], [999], ['31']] as $diplomes) {
            try {
                $membres->enregistrerMembre($dept, $this->personnel(5), ['ROLE_RESP_PARCOURS'], ['intranet'], false, true, $diplomes);
                self::fail('Diplômes '.json_encode($diplomes).' : refus attendu.');
            } catch (BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
    }

    public function testLaDirectionNAttribueToujoursNiLaDirectionNiLeParcours(): void
    {
        $dept = $this->departement($this->etablissement, 10);
        $membres = $this->service([], [], [30 => $this->diplome($dept, 30)]);
        foreach ([['ROLE_CHEF_DEPARTEMENT', []], ['ROLE_RESP_PARCOURS', [30]]] as [$role, $diplomes]) {
            try {
                $membres->enregistrerMembre($dept, $this->personnel(6), [$role], ['intranet'], false, false, $diplomes);
                self::fail($role.' doit être refusé à la direction.');
            } catch (AccessDeniedHttpException) {
                self::assertTrue(true);
            }
        }
    }

    // ---------- Gestion d'un département par son chef, son directeur des études ou son assistant (16/12) ----------

    private function membreDe(StructureDepartement $dept, int $id, array $roles): Personnel
    {
        $p = $this->personnel($id);
        $p->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($dept)->setPermissions($roles)->setPackages(['intranet'])->setDefaut(true));
        return $p;
    }

    public function testChefDirecteurDesEtudesEtAssistantGerentTousLesRolesDeLeurDepartement(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $b = $this->departement($this->etablissement, 11);
        $but = $this->diplome($a, 30);
        foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT'] as $i => $role) {
            $gestionnaire = $this->membreDe($a, 40 + $i, [$role]);
            $membres = $this->service([], [], [30 => $but]);
            self::assertTrue($membres->gereDepartement($gestionnaire, $a), $role.' gère son département.');
            self::assertTrue($this->peutGerer($gestionnaire, $a, $membres));
            self::assertFalse($this->peutGerer($gestionnaire, $b, $membres), $role.' ne gère pas un autre département.');

            // Le contrôleur passe gestionnaire = vrai : chef, responsable de parcours (avec diplômes) et rôle de module.
            $cible = $this->personnel(50 + $i);
            $membres->enregistrerMembre($a, $cible, ['ROLE_CHEF_DEPARTEMENT', 'ROLE_RESP_PARCOURS', 'ROLE_FINANCE_DEMANDEUR'], ['intranet', 'finance'], false, true, [30]);
            $affectation = $cible->getDepartementsPersonnel()->first();
            self::assertEqualsCanonicalizing(['ROLE_CHEF_DEPARTEMENT', 'ROLE_RESP_PARCOURS', 'ROLE_FINANCE_DEMANDEUR'], $affectation->getPermissions());
            self::assertSame([$but], $affectation->getResponsableParcoursDiplomes()->toArray());

            // Rôles d'un autre niveau (établissement, instance) : refusés.
            foreach (['ROLE_ETAB_ADMIN', 'SUPER_ADMIN'] as $interdit) {
                try {
                    $membres->enregistrerMembre($a, $this->personnel(60 + $i), [$interdit], [], false, true);
                    self::fail($interdit.' ne s’attribue pas par les membres d’un département.');
                } catch (BadRequestHttpException|AccessDeniedHttpException) {
                    self::assertTrue(true);
                }
            }
        }
    }

    public function testUnAssistantPeutSeNommerChef(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $assistant = $this->membreDe($a, 40, ['ROLE_ASSISTANT']);
        $affectation = $assistant->getDepartementsPersonnel()->first();
        $membres = $this->service([$affectation]);
        // Choix assumé du 16/12 : le gestionnaire modifie aussi sa propre affectation.
        $membres->enregistrerMembre($a, $assistant, ['ROLE_ASSISTANT', 'ROLE_CHEF_DEPARTEMENT'], ['intranet'], false, true);
        self::assertTrue($membres->estDirection($assistant, $a));
    }

    public function testUnEnseignantSansCesRolesNeGerePasLeDepartement(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $enseignant = $this->membreDe($a, 40, ['ROLE_EDT']);
        $membres = $this->service();
        self::assertFalse($membres->gereDepartement($enseignant, $a));
        self::assertFalse($this->peutGerer($enseignant, $a, $membres));
    }

    public function testPourUnServiceLaRegleNeChangePas(): void
    {
        $s = $this->serviceStructure();
        $a = $this->departement($this->etablissement, 10);
        $assistant = $this->membreDe($a, 40, ['ROLE_ASSISTANT']);
        $registry = new PermissionRegistry([new CorePermissionProvider(), new FinancePermissionProvider()]);
        $voter = new StructureMembresVoter(new UserEffectivePermissionService(new PermissionResolver($registry)), $this->service());
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new UsernamePasswordToken($assistant, 'main', []), $s, [StructureMembresVoter::GERER_MEMBRES]));
        // La direction d'un service (non gestionnaire) n'attribue toujours pas le rôle de direction.
        $this->expectException(AccessDeniedHttpException::class);
        $this->service()->enregistrerMembre($s, $this->personnel(9), ['ROLE_RESP_SERVICE'], [], false, false);
    }

    public function testLAssistantRetireLeChefDeSonDepartementEtPasAilleurs(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $b = $this->departement($this->etablissement, 11);
        $assistant = $this->membreDe($a, 40, ['ROLE_ASSISTANT']);
        $chef = $this->membreDe($a, 41, ['ROLE_CHEF_DEPARTEMENT']);
        $affectation = $chef->getDepartementsPersonnel()->first();
        $membres = $this->service([$affectation]);
        self::assertTrue($membres->estDirection($chef, $a));
        // Le contrôleur passe gestionnaire = vrai pour l'assistant de A : le chef (dernier chef compris) est retiré.
        $membres->retirerMembre($a, $chef, false, $membres->gereDepartement($assistant, $a));
        self::assertCount(0, $chef->getDepartementsPersonnel());
        // Dans B, l'assistant de A ne passe pas le voter.
        self::assertFalse($this->peutGerer($assistant, $b, $membres));
    }

    public function testLeChefSeRetireLuiMeme(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $chef = $this->membreDe($a, 41, ['ROLE_CHEF_DEPARTEMENT']);
        $membres = $this->service([$chef->getDepartementsPersonnel()->first()]);
        $membres->retirerMembre($a, $chef, false, $membres->gereDepartement($chef, $a));
        self::assertCount(0, $chef->getDepartementsPersonnel());
    }

    public function testUnEnseignantNeRetirePasLeChef(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $enseignant = $this->membreDe($a, 40, ['ROLE_EDT']);
        $chef = $this->membreDe($a, 41, ['ROLE_CHEF_DEPARTEMENT']);
        $membres = $this->service([$chef->getDepartementsPersonnel()->first()]);
        self::assertFalse($this->peutGerer($enseignant, $a, $membres));
        // Même hors voter, sans gestion le chef reste protégé.
        $this->expectException(AccessDeniedHttpException::class);
        $membres->retirerMembre($a, $chef, false, $membres->gereDepartement($enseignant, $a));
    }

    public function testUnPackageQuiNEstPasUnModuleEstRefuse(): void
    {
        // Seuls les modules installés (ModuleCatalog) s'attribuent, même si un ancien package reste en base.
        $a = $this->departement($this->etablissement, 10);
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Module invalide.');
        $this->service()->enregistrerMembre($a, $this->personnel(9), [], ['intranet', 'inconnu'], true);
    }

    public function testLAdministrateurDeDepartementGereLesRolesSansEtreLaDirection(): void
    {
        $a = $this->departement($this->etablissement, 10);
        $b = $this->departement($this->etablissement, 11);
        $admin = $this->membreDe($a, 40, ['ROLE_ADMIN_DEPARTEMENT']);
        $membres = $this->service([$admin->getDepartementsPersonnel()->first()]);
        self::assertTrue($membres->gereDepartement($admin, $a));
        self::assertTrue($this->peutGerer($admin, $a, $membres));
        self::assertFalse($this->peutGerer($admin, $b, $membres));
        // Ce n'est pas la direction (réservée au chef de département).
        self::assertFalse($membres->estDirection($admin, $a));
        // Il désigne un chef comme le chef lui-même.
        $cible = $this->personnel(50);
        $membres->enregistrerMembre($a, $cible, ['ROLE_CHEF_DEPARTEMENT'], ['intranet'], false, true);
        self::assertSame(['ROLE_CHEF_DEPARTEMENT'], $cible->getDepartementsPersonnel()->first()->getPermissions());
    }

    public function testLAdministrateurDeLIntranetNAttribueQueLesRolesDeLIntranet(): void
    {
        $a = $this->departement($this->etablissement, 20);
        $b = $this->departement($this->etablissement, 21);
        $admin = $this->membreDe($a, 60, ['ROLE_INTRANET_ADMIN']);
        $chef = $this->membreDe($a, 61, ['ROLE_CHEF_DEPARTEMENT']);
        $finance = $this->membreDe($a, 62, ['ROLE_ABSENCE', 'ROLE_FINANCE_VALIDEUR']);
        $simple = $this->membreDe($a, 63, ['ROLE_EDT']);
        $membres = $this->service(array_map(static fn (Personnel $p) => $p->getDepartementsPersonnel()->first(), [$admin, $chef, $finance, $simple]));

        self::assertFalse($membres->gereDepartement($admin, $a));
        self::assertTrue($membres->gereIntranetDepartement($admin, $a));
        self::assertTrue($this->peutGerer($admin, $a, $membres));
        self::assertFalse($this->peutGerer($admin, $b, $membres));
        self::assertContains($a, $membres->structuresDirigees($admin));

        $roles = $membres->rolesIntranet();
        foreach (['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_INTRANET_ADMIN', 'ROLE_NOTES_MANAGER', 'ROLE_RESP_PARCOURS'] as $role) self::assertContains($role, $roles);
        foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_ADMIN_DEPARTEMENT', 'ROLE_FINANCE_VALIDEUR', 'ROLE_ETAB_ADMIN'] as $role) self::assertNotContains($role, $roles);

        // Rôles de l'intranet : attribués à un nouveau membre ; les autres rôles d'un membre restent tels quels.
        $nouveau = $this->personnel(64);
        $membres->enregistrerMembre($a, $nouveau, ['ROLE_NOTES_MANAGER'], ['intranet'], false, false, [], true);
        self::assertSame(['ROLE_NOTES_MANAGER'], $nouveau->getDepartementsPersonnel()->first()->getPermissions());
        $membres->enregistrerMembre($a, $finance, ['ROLE_EDT', 'ROLE_FINANCE_VALIDEUR'], ['intranet'], false, false, [], true);
        self::assertSame(['ROLE_EDT', 'ROLE_FINANCE_VALIDEUR'], $finance->getDepartementsPersonnel()->first()->getPermissions());

        $refus = [
            'nommer un chef' => fn () => $membres->enregistrerMembre($a, $this->personnel(65), ['ROLE_CHEF_DEPARTEMENT'], ['intranet'], false, false, [], true),
            'nommer un administrateur de département' => fn () => $membres->enregistrerMembre($a, $this->personnel(66), ['ROLE_ADMIN_DEPARTEMENT'], ['intranet'], false, false, [], true),
            'attribuer un rôle d’un autre module' => fn () => $membres->enregistrerMembre($a, $simple, ['ROLE_EDT', 'ROLE_FINANCE_VALIDEUR'], ['intranet'], false, false, [], true),
            'retirer un rôle d’un autre module' => fn () => $membres->enregistrerMembre($a, $finance, ['ROLE_EDT'], ['intranet'], false, false, [], true),
            'modifier la direction' => fn () => $membres->enregistrerMembre($a, $chef, ['ROLE_CHEF_DEPARTEMENT', 'ROLE_EDT'], ['intranet'], false, false, [], true),
            'retirer la direction' => fn () => $membres->retirerMembre($a, $chef, false, false, true),
            'retirer un membre qui a un rôle d’un autre module' => fn () => $membres->retirerMembre($a, $finance, false, false, true),
        ];
        foreach ($refus as $cas => $action) {
            try {
                $action();
                self::fail($cas.' : refus attendu');
            } catch (AccessDeniedHttpException) {
                self::addToAssertionCount(1);
            }
        }
        $membres->retirerMembre($a, $simple, false, false, true);
        self::assertCount(0, $simple->getDepartementsPersonnel());
    }
}

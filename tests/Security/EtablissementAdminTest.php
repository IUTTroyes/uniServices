<?php

namespace App\Tests\Security;

use App\Controller\OrganisationController;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use App\Organisation\ModuleCatalog;
use App\Organisation\StructureMembres;
use App\Organisation\SuppressionEtablissement;
use App\Security\CorePermissionProvider;
use App\Security\DepartmentPermissionChecker;
use App\Security\EtablissementVoter;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Administrateur d'établissement (ROLE_ETAB_ADMIN) : Configuration de son établissement uniquement. */
final class EtablissementAdminTest extends TestCase
{
    use ConteneurSecuriteTrait;

    private PermissionRegistry $registry;
    private UserEffectivePermissionService $permissions;
    private Etablissement $a;
    private Etablissement $b;

    protected function setUp(): void
    {
        $this->registry = new PermissionRegistry([new CorePermissionProvider()]);
        $this->permissions = new UserEffectivePermissionService(new PermissionResolver($this->registry));
        $this->a = self::avecId((new Etablissement())->setLibelle('A'), 1);
        $this->b = self::avecId((new Etablissement())->setLibelle('B'), 2);
    }

    private static function avecId(object $objet, int $id): object
    {
        (new \ReflectionProperty($objet, 'id'))->setValue($objet, $id);
        return $objet;
    }

    /** @param list<string> $roles */
    private function rattache(Etablissement $e, array $roles = [], array $packages = ['intranet'], int $id = 10): Personnel
    {
        $p = self::avecId((new Personnel())->setNom('N'.$id)->setPrenom('P'), $id);
        $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($e)->setPermissions($roles)->setPackages($packages));
        return $p;
    }

    private function voter(): EtablissementVoter
    {
        return new EtablissementVoter($this->permissions, $this->createMock(DepartmentPermissionChecker::class), new SuppressionEtablissement($this->createMock(EntityManagerInterface::class)));
    }

    private function vote(Personnel $user, string $attribut, mixed $sujet = null): bool
    {
        return $this->voter()->vote(new UsernamePasswordToken($user, 'main', []), $sujet, [$attribut]) === VoterInterface::ACCESS_GRANTED;
    }

    public function testAdminEtablissementConfigureSonEtablissementSeulement(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        self::assertTrue($this->vote($admin, EtablissementVoter::CONFIGURATION_ACCES));
        self::assertTrue($this->vote($admin, EtablissementVoter::CONFIGURER, $this->a));
        self::assertTrue($this->vote($admin, EtablissementVoter::EDIT, $this->a));
        self::assertFalse($this->vote($admin, EtablissementVoter::CONFIGURER, $this->b));
        self::assertFalse($this->vote($admin, EtablissementVoter::EDIT, $this->b));
        self::assertFalse($this->vote($admin, EtablissementVoter::CONFIGURER, null), 'Ressource sans établissement : super administrateur seul.');
        self::assertFalse($this->vote($admin, EtablissementVoter::EDIT, new Etablissement()), 'La création reste au super administrateur.');
        self::assertFalse($this->vote($admin, EtablissementVoter::SUPPRIMER, $this->a));
        self::assertSame([$this->a], $this->permissions->etablissementsAdministres($admin));
        self::assertFalse($this->permissions->isSuperAdmin($admin));
    }

    public function testRoleEtabAdminHorsRattachementSansEffet(): void
    {
        // Établissement inactif : les rôles du rattachement ne sont pas résolus.
        $inactif = self::avecId((new Etablissement())->setLibelle('C')->setActif(false), 3);
        self::assertFalse($this->vote($this->rattache($inactif, ['ROLE_ETAB_ADMIN']), EtablissementVoter::CONFIGURER, $inactif));
        // Posé sur un département, le rôle n'ouvre pas la Configuration.
        $p = self::avecId(new Personnel(), 11);
        $p->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement((new StructureDepartement())->setEtablissement($this->a))->setPermissions(['ROLE_ETAB_ADMIN'])->setPackages(['intranet']));
        self::assertFalse($this->vote($p, EtablissementVoter::CONFIGURATION_ACCES));
        self::assertFalse($this->vote($p, EtablissementVoter::CONFIGURER, $this->a));
    }

    public function testSuperAdminReferentEtAdminDeDepartement(): void
    {
        $super = (new Personnel())->setInstancePermissions(['SUPER_ADMIN']);
        self::assertTrue($this->vote($super, EtablissementVoter::CONFIGURATION_ACCES));
        self::assertTrue($this->vote($super, EtablissementVoter::CONFIGURER, $this->b));
        self::assertTrue($this->vote($super, EtablissementVoter::CONFIGURER, null));
        self::assertTrue($this->vote($super, EtablissementVoter::EDIT, new Etablissement()));

        $referent = $this->rattache($this->a, ['ROLE_SCOLARITE']);
        self::assertFalse($this->vote($referent, EtablissementVoter::CONFIGURATION_ACCES), 'Un rôle d’établissement sans administration n’ouvre pas la Configuration.');
        self::assertFalse($this->vote($referent, EtablissementVoter::CONFIGURER, $this->a));

        $adminDept = self::avecId(new Personnel(), 12);
        $adminDept->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement((new StructureDepartement())->setEtablissement($this->a))->setPermissions(['ROLE_CHEF_DEPARTEMENT'])->setPackages(['intranet']));
        self::assertFalse($this->vote($adminDept, EtablissementVoter::CONFIGURATION_ACCES), 'Un chef de département seul n’accède pas à la Configuration.');
        self::assertFalse($this->vote($adminDept, EtablissementVoter::CONFIGURER, $this->a));
    }

    public function testHeritageChefDepartementLimiteASonEtablissement(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        $deptA = (new StructureDepartement())->setEtablissement($this->a);
        $deptA2 = (new StructureDepartement())->setEtablissement($this->a);
        $deptB = (new StructureDepartement())->setEtablissement($this->b);
        // Les rôles de département ne s'attribuent qu'à un département : l'admin d'établissement les hérite pour tous les siens.
        foreach ([$deptA, $deptA2] as $dept) {
            foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT'] as $role) {
                self::assertTrue($this->permissions->hasAnyPermissionInDepartment($admin, [$role], $dept), $role);
            }
        }
        self::assertFalse($this->permissions->hasAnyPermissionInDepartment($admin, ['ROLE_CHEF_DEPARTEMENT'], $deptB));
        // Sans le module intranet sur le rattachement, ROLE_CHEF_DEPARTEMENT n'est pas hérité ; la Configuration reste ouverte.
        $sansIntranet = $this->rattache($this->a, ['ROLE_ETAB_ADMIN'], []);
        self::assertFalse($this->permissions->hasAnyPermissionInDepartment($sansIntranet, ['ROLE_CHEF_DEPARTEMENT'], $deptA));
        self::assertTrue($this->vote($sansIntranet, EtablissementVoter::CONFIGURER, $this->a));
    }

    // ---------- Habilitations (OrganisationController) ----------

    private function controleur(Personnel $user, ?Personnel $cible, ?PersonnelEtablissement $existant = null, ?EntityManagerInterface &$em = null): OrganisationController
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($existant);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('find')->willReturnCallback(fn ($class, $id) => match ($class) {
            Personnel::class => $cible,
            Etablissement::class => [1 => $this->a, 2 => $this->b][(int) $id] ?? null,
            default => null,
        });
        $controleur = new OrganisationController($em, permissions: $this->permissions);
        $controleur->setContainer($this->conteneurSecurite($user, [$this->voter()], $this->permissions->isSuperAdmin($user)));
        return $controleur;
    }

    private static function put(array $data): Request
    {
        return Request::create('/', 'PUT', content: json_encode($data));
    }

    public function testAdminEtablissementAttribueUnRoleOrdinaireDansSonEtablissement(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        $cible = $this->rattache($this->a, [], [], 20);
        $existant = $cible->getEtablissementsPersonnel()->first();
        $controleur = $this->controleur($admin, $cible, $existant, $em);
        $em->expects(self::once())->method('flush');
        $controleur->habilitations(20, self::put(['etablissement' => 1, 'permissions' => ['ROLE_SCOLARITE'], 'packages' => ['intranet']]), $this->registry);
        self::assertSame(['ROLE_SCOLARITE'], $existant->getPermissions());
    }

    public function testAdminEtablissementRefuseSurUnAutreEtablissement(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        $cible = $this->rattache($this->b, [], [], 20);
        $controleur = $this->controleur($admin, $cible, $cible->getEtablissementsPersonnel()->first(), $em);
        $em->expects(self::never())->method('flush');
        $this->expectException(AccessDeniedException::class);
        $controleur->habilitations(20, self::put(['etablissement' => 2, 'permissions' => ['ROLE_SCOLARITE'], 'packages' => []]), $this->registry);
    }

    public function testAdminEtablissementRefuseLesOperationsGlobales(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        $controleur = $this->controleur($admin, $this->rattache($this->a, [], [], 20), null, $em);
        $em->expects(self::never())->method('flush');
        try {
            $controleur->habilitations(20, self::put(['etablissement' => null, 'permissions' => ['ROLE_SCOLARITE'], 'packages' => []]), $this->registry);
            self::fail('Les habilitations d’instance sont réservées au super administrateur.');
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $this->expectException(AccessDeniedException::class);
        $controleur->personnelsEtablissement(2);
    }

    public function testHabilitationRefuseeAUnNiveauQueLeRoleNeDeclarePas(): void
    {
        $super = (new Personnel())->setInstancePermissions(['SUPER_ADMIN']);
        $departementSeulement = array_map(fn ($r) => [1, $r], ['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT', 'ROLE_EDUSIGN']);
        foreach ([[null, 'ROLE_SCOLARITE'], [null, 'ROLE_ETAB_ADMIN'], [1, 'ROLE_RESP_SERVICE'], [1, 'SUPER_ADMIN'], ...$departementSeulement] as [$etablissement, $role]) {
            $cible = $this->rattache($this->a, [], [], 20);
            $controleur = $this->controleur($super, $cible, $cible->getEtablissementsPersonnel()->first(), $em);
            $em->expects(self::never())->method('flush');
            try {
                $controleur->habilitations(20, self::put(['etablissement' => $etablissement, 'permissions' => [$role], 'packages' => ['intranet']]), $this->registry);
                self::fail($role.' ne s’attribue pas à ce niveau.');
            } catch (BadRequestHttpException) {
                self::assertSame([], $cible->getInstancePermissions());
            }
        }
    }

    public function testRoleDeDepartementStockeALEtablissementSansEffet(): void
    {
        $dept = (new StructureDepartement())->setEtablissement($this->a);
        foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT', 'ROLE_EDUSIGN'] as $role) {
            $ancien = $this->rattache($this->a, [$role]);
            self::assertFalse($this->permissions->hasAnyPermissionInDepartment($ancien, [$role], $dept), $role);
            self::assertFalse($this->permissions->hasAnyPermissionInEtablissement($ancien, [$role], $this->a), $role);
        }
    }

    public function testAdminEtablissementNAttribuePasLesRolesDuSuperAdministrateur(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        foreach (['ROLE_DIRECTEUR_IUT', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', 'ROLE_ETAB_ADMIN', 'SUPER_ADMIN'] as $role) {
            $cible = $this->rattache($this->a, [], [], 20);
            $controleur = $this->controleur($admin, $cible, $cible->getEtablissementsPersonnel()->first(), $em);
            $em->expects(self::never())->method('flush');
            try {
                $controleur->habilitations(20, self::put(['etablissement' => 1, 'permissions' => [$role], 'packages' => ['intranet']]), $this->registry);
                self::fail($role.' doit être refusé.');
            } catch (AccessDeniedException|BadRequestHttpException) {
                self::assertSame([], $cible->getEtablissementsPersonnel()->first()->getPermissions());
            }
        }
        // Ni modifier un rattachement qui porte déjà un de ces rôles.
        $autreAdmin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN'], ['intranet'], 21);
        $controleur = $this->controleur($admin, $autreAdmin, $autreAdmin->getEtablissementsPersonnel()->first());
        $this->expectException(AccessDeniedException::class);
        $controleur->habilitations(21, self::put(['etablissement' => 1, 'permissions' => [], 'packages' => []]), $this->registry);
    }

    public function testAdminEtablissementNeRattachePasUnPersonnelExterieur(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        $controleur = $this->controleur($admin, $this->rattache($this->b, [], [], 20), null);
        $this->expectException(BadRequestHttpException::class);
        $controleur->habilitations(20, self::put(['etablissement' => 1, 'permissions' => ['ROLE_SCOLARITE'], 'packages' => []]), $this->registry);
    }

    public function testRoleEtabAdminAttribueParLeSuperAdministrateurAuNiveauEtablissementSeulement(): void
    {
        $super = (new Personnel())->setInstancePermissions(['SUPER_ADMIN']);
        $cible = $this->rattache($this->a, [], [], 20);
        $existant = $cible->getEtablissementsPersonnel()->first();
        $controleur = $this->controleur($super, $cible, $existant);
        $controleur->habilitations(20, self::put(['etablissement' => 1, 'permissions' => ['ROLE_ETAB_ADMIN'], 'packages' => ['intranet']]), $this->registry);
        self::assertSame(['ROLE_ETAB_ADMIN'], $existant->getPermissions());
        foreach ([['etablissement' => null], ['etablissement' => 1, 'departement' => 5]] as $perimetre) {
            try {
                $controleur->habilitations(20, self::put($perimetre + ['permissions' => ['ROLE_ETAB_ADMIN'], 'packages' => []]), $this->registry);
                self::fail('ROLE_ETAB_ADMIN ne s’attribue qu’au niveau d’un établissement.');
            } catch (BadRequestHttpException) {
                self::assertSame([], $cible->getInstancePermissions());
            }
        }
    }

    // ---------- Membres d'une structure (StructureMembres) ----------

    private function membres(array $affectations = []): StructureMembres
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(fn (array $c) => array_values(array_filter($affectations, fn ($a) => $a->getDepartement() === ($c['departement'] ?? null))));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        return new StructureMembres($em, $this->registry, new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true)));
    }

    public function testMembresParLAdministrateurDEtablissement(): void
    {
        $dept = self::avecId((new StructureDepartement())->setEtablissement($this->a)->setLibelle('Info'), 5);
        $agent = $this->rattache($this->a, [], [], 20);
        $this->membres()->enregistrerMembre($dept, $agent, ['ROLE_ASSISTANT', 'ROLE_CHEF_DEPARTEMENT'], ['intranet'], false, true);
        // Le rôle de direction envoyé désigne la direction (même effet que la désignation depuis la structure).
        self::assertSame(['ROLE_ASSISTANT', 'ROLE_CHEF_DEPARTEMENT'], $agent->getDepartementsPersonnel()->first()->getPermissions());

        foreach (['ROLE_DIRECTEUR_IUT', 'ROLE_ETAB_ADMIN', 'SUPER_ADMIN'] as $role) {
            try {
                $this->membres()->enregistrerMembre($dept, $this->rattache($this->a, [], [], 21), [$role], [], false, true);
                self::fail($role.' doit être refusé.');
            } catch (AccessDeniedHttpException|BadRequestHttpException) {
                self::assertTrue(true);
            }
        }
        $adminDept = $this->rattache($this->a, [], [], 22);
        $affectation = (new StructureDepartementPersonnel())->setDepartement($dept)->setPermissions(['ROLE_DIRECTEUR_IUT']);
        $adminDept->addDepartementPersonnel($affectation);
        $this->expectException(AccessDeniedHttpException::class);
        $this->membres([$affectation])->retirerMembre($dept, $adminDept, false, true);
    }

    public function testRoleEtabAdminJamaisSurUneStructure(): void
    {
        $dept = (new StructureDepartement())->setEtablissement($this->a);
        $this->expectException(BadRequestHttpException::class);
        $this->membres()->enregistrerMembre($dept, $this->rattache($this->a, [], [], 20), ['ROLE_ETAB_ADMIN'], [], true);
    }

    // ---------- Applications, intégrations, paramètres avancés (EtablissementProcessor) ----------

    private function processeur(bool $superAdmin, array $bundlesInstance = []): \App\State\Processor\EtablissementProcessor
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturn((new \App\Entity\InstanceConfiguration())->setBundles($bundlesInstance));
        $autorisations = $this->createMock(\Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface::class);
        $autorisations->method('isGranted')->willReturnCallback(fn ($attribut) => $attribut === 'SUPER_ADMIN' && $superAdmin);
        $cle = base64_encode(str_repeat('k', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $saisie = new \App\Organisation\SaisieConfiguration(new ModuleCatalog(array_fill_keys(array_keys(ModuleCatalog::MODULES), true)), new \App\Organisation\SecretCipher($cle));
        return new \App\State\Processor\EtablissementProcessor($em, sys_get_temp_dir(), $saisie, $autorisations);
    }

    /** Patch simulé : l'état stocké dans `previous_data`, la saisie sur l'entité. */
    private function patcher(bool $superAdmin, array $stockes, array $saisis, array $bundles = [], array $bundlesInstance = []): Etablissement
    {
        $precedent = (clone $this->a)->setSettings($stockes)->setBundles([]);
        $e = (clone $this->a)->setSettings($stockes)->setBundles($bundles);
        $e->setSettingsSaisis($saisis);
        $this->processeur($superAdmin, $bundlesInstance)->process($e, new \ApiPlatform\Metadata\Patch(), [], ['previous_data' => $precedent]);
        return $e;
    }

    public function testListeDesChampsSensibles(): void
    {
        self::assertSame([['edusign', 'apiUrl'], ['edusign', 'apiKey'], ['orebut', 'apiUrl'], ['orebut', 'apiKey'], ['cas', 'urlMotDePasse'], ['edt', 'apiUrl'], ['maquette', 'apiUrl']], \App\Organisation\IntegrationCatalog::cheminsSensibles());
    }

    public function testAdminEtablissementActiveModulesEtIntegrations(): void
    {
        $stockes = ['integrations' => ['edusign' => ['apiUrl' => 'https://edusign.test']]];
        $e = $this->patcher(false, $stockes, ['integrations' => ['edusign' => ['enabled' => true, 'scope' => ['FI'], 'apiUrl' => 'https://edusign.test']], 'stage' => ['gratification_minimale' => 5]], ['stage' => true]);
        self::assertTrue($e->getSettingsOverrides()['integrations']['edusign']['enabled']);
        self::assertSame('https://edusign.test', $e->getSettingsOverrides()['integrations']['edusign']['apiUrl']);
        self::assertSame(['stage' => true], $e->getBundles());
    }

    public function testAdminEtablissementNeModifiePasUrlNiCle(): void
    {
        $stockes = ['integrations' => ['edusign' => ['apiUrl' => 'https://edusign.test']]];
        foreach ([
            'URL modifiée' => ['integrations' => ['edusign' => ['apiUrl' => 'https://attaquant.test']]],
            'URL retirée (retour à la valeur commune)' => ['integrations' => ['edusign' => ['enabled' => true]]],
            'URL ajoutée' => ['integrations' => ['edusign' => ['apiUrl' => 'https://edusign.test'], 'edt' => ['apiUrl' => 'https://edt.test']]],
            'clé ajoutée' => ['integrations' => ['edusign' => ['apiUrl' => 'https://edusign.test', 'apiKey' => 'nouvelle']]],
        ] as $cas => $saisis) {
            try {
                $this->patcher(false, $stockes, $saisis);
                self::fail($cas.' : doit être refusé.');
            } catch (AccessDeniedHttpException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAdminEtablissementNActivePasUnModuleDesactiveSurLInstallation(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->patcher(false, [], [], ['finance' => true], ['finance' => false]);
    }

    public function testSuperAdminModifieUrlEtCle(): void
    {
        $stockes = ['integrations' => ['edusign' => ['apiUrl' => 'https://edusign.test']]];
        $e = $this->patcher(true, $stockes, ['integrations' => ['edusign' => ['apiUrl' => 'https://nouvelle.test', 'apiKey' => 'cle']]], ['finance' => true], ['finance' => false]);
        self::assertSame('https://nouvelle.test', $e->getSettingsOverrides()['integrations']['edusign']['apiUrl']);
        self::assertTrue(\App\Organisation\SecretCipher::estChiffre($e->getSettingsOverrides()['integrations']['edusign']['apiKey']));
    }

    public function testReglagesDUnAutreEtablissementRefuses(): void
    {
        // Les propriétés settings et bundles exigent ETABLISSEMENT_CONFIGURER sur l'établissement modifié.
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN']);
        foreach (['settingsSaisis', 'bundles'] as $propriete) {
            $attribut = (new \ReflectionProperty(Etablissement::class, $propriete))->getAttributes(\ApiPlatform\Metadata\ApiProperty::class)[0]->newInstance();
            self::assertSame("is_granted('ETABLISSEMENT_CONFIGURER', object)", $attribut->getSecurityPostDenormalize());
        }
        self::assertFalse($this->vote($admin, EtablissementVoter::CONFIGURER, $this->b));
        self::assertFalse($this->vote($admin, EtablissementVoter::EDIT, $this->b));
    }

    // ---------- Gestion des accès ouverte à l'administrateur d'établissement ----------

    /** Liste de la Gestion des accès pour $user, établissement du contexte $contexte (en-tête X-Etablissement). */
    private function listeGestionAcces(Personnel $user, Etablissement $contexte, array $personnels): array
    {
        $security = $this->createMock(\Symfony\Bundle\SecurityBundle\Security::class);
        $security->method('getUser')->willReturn($user);
        $requests = new \Symfony\Component\HttpFoundation\RequestStack();
        $requests->push(new Request(server: ['HTTP_X_ETABLISSEMENT' => (string) $contexte->getId()]));
        $em = $this->createMock(EntityManagerInterface::class);
        $collection = $this->createMock(\ApiPlatform\State\ProviderInterface::class);
        $collection->method('provide')->willReturn($personnels);
        $provider = new \App\State\Provider\Personnel\PersonnelConfigProvider(
            $collection, $this->createMock(\ApiPlatform\State\ProviderInterface::class), $this->permissions,
            new \App\Organisation\ContexteEtablissement($security, $requests, $em, $this->permissions), $security,
        );
        $resultat = $provider->provide(new \ApiPlatform\Metadata\GetCollection());
        unset($resultat['nbPersonnels']);
        return array_values($resultat);
    }

    public function testGestionDesAccesDeLAdministrateurLimiteeASonEtablissement(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN'], ['intranet'], 1);
        $admin->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($this->b)->setPackages(['intranet']));
        $agent = $this->rattache($this->a, [], ['intranet'], 2)->setUsername('agent')->setMailUniv('agent@exemple.test');
        $deptA = self::avecId((new StructureDepartement())->setEtablissement($this->a)->setLibelle('GMP'), 10);
        $deptB = self::avecId((new StructureDepartement())->setEtablissement($this->b)->setLibelle('Autre'), 11);
        $agent->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($deptA)->setPermissions(['ROLE_EDT'])->setDefaut(true));
        $agent->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($deptB)->setPermissions(['ROLE_NOTES_MANAGER'])->setDefaut(false));

        // Dans son établissement : seules les affectations de cet établissement sont exposées.
        $liste = $this->listeGestionAcces($admin, $this->a, [$agent]);
        self::assertSame(['GMP'], array_column($liste[0]['departements'], 'libelle'));

        // Rattaché à B sans l'administrer : refusé, même avec l'en-tête de B.
        try {
            $this->listeGestionAcces($admin, $this->b, [$agent]);
            self::fail('La Gestion des accès d’un établissement non administré doit être refusée.');
        } catch (AccessDeniedHttpException) {
            self::assertTrue(true);
        }

        // Établissement inaccessible (en-tête forgé) : refus du contexte.
        $etranger = $this->rattache($this->b, ['ROLE_ETAB_ADMIN'], ['intranet'], 3);
        $this->expectException(AccessDeniedHttpException::class);
        $this->listeGestionAcces($etranger, $this->a, [$agent]);
    }

    public function testLAdministrateurNeModifieQueLesAffectationsDeSonEtablissement(): void
    {
        $admin = $this->rattache($this->a, ['ROLE_ETAB_ADMIN'], ['intranet'], 1);
        $deptA = self::avecId((new StructureDepartement())->setEtablissement($this->a)->setLibelle('GMP'), 10);
        $deptB = self::avecId((new StructureDepartement())->setEtablissement($this->b)->setLibelle('Autre'), 11);
        // Sécurité de l'opération Patch : ETABLISSEMENT_CONFIGURER sur l'établissement du département.
        self::assertTrue($this->vote($admin, EtablissementVoter::CONFIGURER, $deptA->getEtablissement()));
        self::assertFalse($this->vote($admin, EtablissementVoter::CONFIGURER, $deptB->getEtablissement()));

        $security = $this->createMock(\Symfony\Bundle\SecurityBundle\Security::class);
        $security->method('getUser')->willReturn($admin);
        $persist = $this->createMock(\ApiPlatform\State\ProcessorInterface::class);
        $persist->method('process')->willReturnArgument(0);
        $processeur = new \App\State\Processor\Structure\AffectationDepartementWriteProcessor($this->registry, $persist, $security, $this->permissions, new \App\Organisation\ModuleCatalog(array_fill_keys(array_keys(\App\Organisation\ModuleCatalog::MODULES), true)));
        $affectation = (new StructureDepartementPersonnel())->setDepartement($deptA)->setPermissions(['ROLE_EDT', 'ROLE_CHEF_DEPARTEMENT']);
        self::assertSame(['ROLE_EDT', 'ROLE_CHEF_DEPARTEMENT'], $processeur->process($affectation, new \ApiPlatform\Metadata\Patch())->getPermissions());

        // Un rôle du super administrateur déjà présent n'est ni retiré ni modifié par l'administrateur.
        $avant = (new StructureDepartementPersonnel())->setDepartement($deptA)->setPermissions(['ROLE_CHEF_SERVICES_ADMINISTRATIFS']);
        $this->expectException(AccessDeniedHttpException::class);
        $processeur->process((new StructureDepartementPersonnel())->setDepartement($deptA)->setPermissions(['ROLE_EDT']), new \ApiPlatform\Metadata\Patch(), [], ['previous_data' => $avant]);
    }
}

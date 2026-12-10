<?php

namespace App\Tests\Security;

use App\Domain\Dashboard\DashboardEspace;
use App\Domain\Dashboard\PortalDashboardDefinition;
use App\Domain\Dashboard\WidgetDefinition;
use App\Domain\Dashboard\WidgetProviderInterface;
use App\Entity\Dashboard\DashboardLayout;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Repository\Dashboard\DashboardLayoutRepository;
use App\Security\DashboardLayoutVoter;
use App\Security\UserEffectivePermissionService;
use App\Service\Dashboard\Core\DashboardEspaceResolver;
use App\Service\Dashboard\Core\DashboardLayouts;
use App\Service\Dashboard\Core\WidgetAccessChecker;
use App\Service\Dashboard\Core\WidgetRegistry;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Espaces du Portail (département, service, établissement), nettoyage des dispositions et propriété. */
final class DashboardEspaceTest extends TestCase
{
    private Etablissement $etablissement;

    protected function setUp(): void
    {
        $this->etablissement = self::avecId((new Etablissement())->setLibelle('IUT')->setActif(true), 1);
    }

    private static function avecId(object $o, int $id): object
    {
        (new \ReflectionProperty($o, 'id'))->setValue($o, $id);
        return $o;
    }

    private function personnel(int $id, array $packagesEtablissement = []): Personnel
    {
        $p = self::avecId(new Personnel(), $id);
        $p->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($this->etablissement)->setPackages($packagesEtablissement));
        return $p;
    }

    private function affecterService(Personnel $p, int $id, array $packages): StructureService
    {
        $s = self::avecId((new StructureService())->setEtablissement($this->etablissement)->setLibelle('Informatique')->setActif(true), $id);
        $p->getEtablissementsPersonnel()->first()->addService((new PersonnelService())->setService($s)->setPackages($packages));
        return $s;
    }

    private function affecterDepartement(Personnel $p, int $id, array $packages): StructureDepartementPersonnel
    {
        $d = self::avecId((new StructureDepartement())->setEtablissement($this->etablissement)->setLibelle('GEA')->setActif(true), $id);
        $a = (new StructureDepartementPersonnel())->setDepartement($d)->setPersonnel($p)->setPackages($packages)->setDefaut(true);
        $p->addDepartementPersonnel($a);
        return $a;
    }

    private function permissions(?StructureDepartementPersonnel $actif = null): UserEffectivePermissionService
    {
        $permissions = $this->createMock(UserEffectivePermissionService::class);
        $permissions->method('getActiveDepartementPersonnel')->willReturn($actif);
        $permissions->method('getScopedPermissions')->willReturn([]);
        return $permissions;
    }

    public function testUnPersonnelDeServiceAUnEspaceParServiceAvecSesPaquets(): void
    {
        $p = $this->personnel(10, ['finance']);
        $this->affecterService($p, 5, ['helpdesk']);
        $resolver = new DashboardEspaceResolver($this->permissions());

        $espaces = $resolver->tous($p);

        self::assertSame(['srv:5'], array_map(static fn (DashboardEspace $e) => $e->cle, $espaces));
        self::assertEqualsCanonicalizing(['finance', 'helpdesk'], $espaces[0]->packages);
        self::assertSame('srv:5', $resolver->actif($p)->cle);
    }

    public function testUnPersonnelSansStructureAPourEspaceSonEtablissement(): void
    {
        $p = $this->personnel(11, ['message']);
        $resolver = new DashboardEspaceResolver($this->permissions());

        self::assertSame('eta:1', $resolver->actif($p)->cle);
        self::assertSame(['message'], $resolver->actif($p)->packages);
    }

    public function testLeDepartementActifEtLesServicesSontProposesSurLePortail(): void
    {
        $p = $this->personnel(12);
        $affectation = $this->affecterDepartement($p, 3, ['intranet']);
        $this->affecterService($p, 5, []);
        $resolver = new DashboardEspaceResolver($this->permissions($affectation));

        self::assertSame(['dep:3', 'srv:5'], array_map(static fn (DashboardEspace $e) => $e->cle, $resolver->selectionnables($p)));
        self::assertSame('srv:5', $resolver->actif($p, 'srv:5')->cle);
        self::assertSame('dep:3', $resolver->actif($p, 'srv:999')->cle, 'Un espace inconnu revient à l’espace par défaut.');
        self::assertNull($resolver->trouver($p, 'srv:999'));
    }

    public function testUneDispositionNeGardeQueLesWidgetsAutorisesDansLEspace(): void
    {
        $p = $this->personnel(13);
        $this->affecterService($p, 5, ['helpdesk']);
        $permissions = $this->permissions();
        $resolver = new DashboardEspaceResolver($permissions);
        $registry = new WidgetRegistry([new class implements WidgetProviderInterface {
            public function getWidgets(): array
            {
                return [
                    new WidgetDefinition('auth.actus', 'auth', 'Actualités', 'pi pi-megaphone', 'ActusWidget'),
                    new WidgetDefinition('helpdesk.tickets', 'helpdesk', 'Tickets', 'pi pi-ticket', 'TicketsWidget'),
                    new WidgetDefinition('intranet.notes', 'intranet', 'Notes', 'pi pi-book', 'NotesWidget'),
                ];
            }
            public function getBundleCode(): string { return 'test'; }
            public function getBundleLabel(): string { return 'Test'; }
        }]);
        $layouts = new DashboardLayouts(
            $this->createMock(DashboardLayoutRepository::class),
            $registry,
            new WidgetAccessChecker($permissions, $resolver),
            $resolver,
            $this->createMock(EntityManagerInterface::class),
        );

        $widgets = $layouts->nettoyer([
            ['code' => 'helpdesk.tickets', 'colSpan' => 9, 'rowSpan' => 0],
            ['code' => 'intranet.notes'],
            ['code' => 'inconnu'],
            ['code' => 'auth.actus', 'enabled' => false],
            ['code' => 'helpdesk.tickets'],
            'pas un widget',
        ], $p, $resolver->actif($p), new PortalDashboardDefinition($registry));

        self::assertSame([['code' => 'helpdesk.tickets', 'colSpan' => 4, 'rowSpan' => 1]], $widgets);
    }

    public function testUneDispositionNAppartientQuASaProprietaire(): void
    {
        $proprietaire = $this->personnel(20);
        $autre = $this->personnel(21);
        $layout = self::avecId((new DashboardLayout())->setProprietaire($proprietaire)->rattacher('eta:1', null, null, $this->etablissement), 1);
        $voter = new DashboardLayoutVoter();
        $vote = static fn (Personnel $user, DashboardLayout $subject) => $voter->vote(new UsernamePasswordToken($user, 'main', []), $subject, [DashboardLayoutVoter::EDIT]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $vote($proprietaire, $layout));
        self::assertSame(VoterInterface::ACCESS_DENIED, $vote($autre, $layout));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $vote($autre, new DashboardLayout()), 'Une nouvelle disposition est attribuée par le processor.');
        self::assertSame('per:20/eta:1', $layout->getCle());
    }
}

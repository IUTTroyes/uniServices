<?php

declare(strict_types=1);

namespace App\Tests\Oreof;

use App\Entity\Apc\ApcParcours;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureTypeDiplome;
use App\Repository\Apc\ApcCompetenceRepository;
use App\Repository\Structure\StructureAnneeUniversitaireRepository;
use App\Repository\Structure\StructureDiplomeRepository;
use App\Service\OReOF\OreofClient;
use App\Service\OReOF\SynchroRefFormation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

/** Chemin « premier import » : PN vide. Le rapprochement sur un PN déjà peuplé se vérifie sur une base de recette. */
final class SynchroRefFormationTest extends TestCase
{
    private ?StructurePn $pn = null;

    /** @var list<StructureDiplome> */
    private array $memeFormation = [];

    /** @var list<ScolEnseignement> */
    private array $enseignements = [];

    private function service(EntityManagerInterface $em, ?StructureDiplome &$diplome = null): SynchroRefFormation
    {
        $diplome = new StructureDiplome();
        $diplome->setLibelle('BUT Informatique');
        $annee = new StructureAnneeUniversitaire();

        $annees = $this->createMock(StructureAnneeUniversitaireRepository::class);
        $annees->method('find')->willReturn($annee);
        $diplomes = $this->createMock(StructureDiplomeRepository::class);
        $diplomes->method('find')->willReturn($diplome);
        $diplomes->method('findBy')->willReturnCallback(fn () => $this->memeFormation);

        $client = $this->createMock(OreofClient::class);
        $client->method('maquette')->willReturn(json_decode((string) file_get_contents(__DIR__ . '/maquette_but_reduite.json'), true));

        return new SynchroRefFormation($this->createMock(ApcCompetenceRepository::class), $annees, $diplomes, $client, $em);
    }

    private function em(): EntityManagerInterface
    {
        $pnRepo = $this->createMock(EntityRepository::class);
        $pnRepo->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $o): void {
            if ($o instanceof StructurePn) {
                $this->pn = $o;
            }
            if ($o instanceof ScolEnseignement) {
                $this->enseignements[] = $o;
            }
        });
        $em->method('getRepository')->with(StructurePn::class)->willReturn($pnRepo);

        return $em;
    }

    public function testPremierImportCreeToutLeContenu(): void
    {
        $em = $this->em();
        $em->expects(self::once())->method('commit');
        $em->expects(self::never())->method('rollback');

        $rapport = $this->service($em, $diplome)->synchroniser(1, 1, 1168)->toArray();

        $c = $rapport['compteurs'];
        self::assertSame(1, $c['pn']['crees']);
        self::assertSame(1, $c['annees']['crees']);
        self::assertSame(2, $c['semestres']['crees']);
        self::assertSame(3, $c['ues']['crees']);
        self::assertSame(5, $c['enseignements']['crees'], 'R1.01 sert deux UE mais n’est créé qu’une fois ; le code STAGE de S1 et de S2 désigne deux enseignements');
        self::assertSame(6, $c['liens']['crees']);
        self::assertSame([], $rapport['absentsOreof']);
        self::assertSame(1168, $this->pn?->getCleOreof(), 'l’identifiant ORéOF de l’année est mémorisé sur le PN');
    }

    public function testChaqueEnseignementCreeRemonteJusquAuPnEnMemoire(): void
    {
        $this->service($this->em(), $diplome)->synchroniser(1, 1, 1168);

        self::assertCount(5, $this->enseignements);
        foreach ($this->enseignements as $ec) {
            $pn = $ec->getEnseignementUes()->first()?->getUe()?->getSemestre()?->getAnnee()?->getPn();
            self::assertSame($this->pn, $pn, 'AnnualWriteListener résout l’année par enseignementUes.ue.semestre.annee.pn');
        }
        self::assertCount(2, $this->enseignements[0]->getEnseignementUes(), 'R1.01 sert deux UE');
    }

    public function testSimulationAnnuleLaTransaction(): void
    {
        $em = $this->em();
        $em->expects(self::once())->method('rollback');
        $em->expects(self::never())->method('commit');

        $rapport = $this->service($em, $diplome)->synchroniser(1, 1, 1168, true)->toArray();

        self::assertTrue($rapport['simulation']);
        self::assertSame(5, $rapport['compteurs']['enseignements']['crees']);
    }

    public function testPourUnParcoursDeButLeTroncCommunVaSurLeDiplomeParent(): void
    {
        $service = $this->service($this->em(), $diplome);
        $parent = $this->but($diplome);

        $rapport = $service->synchroniser(1, 1, 1168)->toArray();

        self::assertSame(2, $rapport['compteurs']['pn']['crees'], 'PN du parent et PN du parcours');
        $semestres = [];
        foreach ($this->enseignements as $ec) {
            $semestre = $ec->getEnseignementUes()->first()->getUe()->getSemestre();
            $semestres[$semestre->getOrdreLmd()] = $semestre->getAnnee()->getPn()->getDiplome();
        }
        self::assertSame([1, 2], array_keys($semestres));
        self::assertSame($parent, $semestres[1]);
        self::assertSame($parent, $semestres[2]);
        self::assertSame($diplome, $this->pn->getDiplome(), 'le dernier PN créé est celui du parcours');
        self::assertSame(1168, $this->pn->getCleOreof());
    }

    public function testSansDroitSurLeParentLeTroncCommunNEstPasEcrit(): void
    {
        $service = $this->service($this->em(), $diplome);
        $this->but($diplome);

        $rapport = $service->synchroniser(1, 1, 1168, false, static fn () => false)->toArray();

        self::assertSame(1, $rapport['compteurs']['pn']['crees']);
        self::assertSame(0, $rapport['compteurs']['semestres']['crees'], 'la fixture n’a que S1 et S2');
        self::assertSame([], $this->enseignements);
    }

    public function testSansLienParentLeTroncCommunEstLeSeulButSansParcoursDuDepartement(): void
    {
        $service = $this->service($this->em(), $diplome);
        $tronc = $this->sansLienParent($diplome, 1);

        $service->synchroniser(1, 1, 1168);

        foreach ($this->enseignements as $ec) {
            self::assertSame($tronc[0], $ec->getEnseignementUes()->first()->getUe()->getSemestre()->getAnnee()->getPn()->getDiplome());
        }
        self::assertCount(5, $this->enseignements);
    }

    public function testAvecDeuxTroncsCommunsPossiblesRienNEstDevine(): void
    {
        $service = $this->service($this->em(), $diplome);
        $this->sansLienParent($diplome, 2);

        $rapport = $service->synchroniser(1, 1, 1168)->toArray();

        self::assertSame([], $this->enseignements);
        self::assertStringContainsString('plusieurs diplômes', implode(' ', $rapport['avertissements']));
    }

    /** @return list<StructureDiplome> les diplômes sans parcours du même département */
    private function sansLienParent(StructureDiplome $parcours, int $nombre): array
    {
        $type = (new StructureTypeDiplome())->setApc(true);
        $departement = new StructureDepartement();
        $parcours->setTypeDiplome($type);
        $parcours->setDepartement($departement);
        $parcours->setParcours($this->createMock(ApcParcours::class));
        $troncs = [];
        for ($i = 0; $i < $nombre; ++$i) {
            $tronc = new StructureDiplome();
            $tronc->setLibelle('BUT Informatique');
            $tronc->setTypeDiplome($type);
            $tronc->setDepartement($departement);
            $troncs[] = $tronc;
        }
        $this->memeFormation = [...$troncs, $parcours];

        return $troncs;
    }

    private function but(StructureDiplome $parcours): StructureDiplome
    {
        $type = (new StructureTypeDiplome())->setApc(true);
        $parent = new StructureDiplome();
        $parent->setLibelle('BUT Informatique');
        $parent->setTypeDiplome($type);
        $parcours->setTypeDiplome($type);
        $parent->addEnfant($parcours);
        $parcours->setParcours($this->createMock(ApcParcours::class));

        return $parent;
    }

    public function testSansIdentifiantOreofLaSynchroEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service($this->em())->synchroniser(1, 1);
    }
}

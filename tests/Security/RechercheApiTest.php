<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\LienUtile;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Structure\StructureUe;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use DocumentBundle\Entity\Document;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

/** Périmètres de la recherche globale : requêtes HTTP réelles sur la base « <base>_test », transaction annulée. */
final class RechercheApiTest extends TestCase
{
    private static ?Kernel $noyau = null;
    private static ?string $indisponible = null;

    private EntityManagerInterface $em;
    private Etablissement $a;
    private Etablissement $b;
    private Personnel $user;
    private StructureDepartement $departementA;
    private StructureDepartement $departementB;
    private StructureAnneeUniversitaire $annee;
    /** Suffixe propre au test : les recherches ne portent que sur ses données. */
    private string $cle;

    public static function setUpBeforeClass(): void
    {
        if (self::$noyau !== null || self::$indisponible !== null) {
            return;
        }
        $racine = \dirname(__DIR__, 2).'/back';
        $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
        $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';
        (new Dotenv())->bootEnv($racine.'/.env');
        $_SERVER['MAILER_DSN'] = $_ENV['MAILER_DSN'] = 'null://null';
        try {
            $noyau = new Kernel('test', true);
            $noyau->boot();
            $noyau->getContainer()->get('doctrine')->getConnection()->executeQuery('SELECT 1 FROM personnel_etablissement LIMIT 1');
            self::$noyau = $noyau;
        } catch (\Throwable $e) {
            self::$indisponible = $e->getMessage();
        }
    }

    protected function setUp(): void
    {
        if (self::$noyau === null) {
            self::markTestSkipped('Base de test indisponible (make test-db, back/.env.test.local) : '.self::$indisponible);
        }
        $this->em = $this->service('doctrine')->getManager();
        $this->em->getConnection()->beginTransaction();

        $this->cle = 'zz'.bin2hex(random_bytes(4));
        $this->annee = (new StructureAnneeUniversitaire())->setLibelle('2026/2027')->setAnnee(2026)->setActif(true);
        $this->a = (new Etablissement())->setLibelle($this->cle.' A');
        $this->b = (new Etablissement())->setLibelle($this->cle.' B');
        $this->departementA = (new StructureDepartement())->setLibelle('Département A')->setActif(true)->setEtablissement($this->a);
        $this->departementB = (new StructureDepartement())->setLibelle('Département B')->setActif(true)->setEtablissement($this->b);
        foreach ([$this->annee, $this->a, $this->b, $this->departementA, $this->departementB] as $entite) {
            $this->em->persist($entite);
        }
        // Personnel sans rôle particulier, rattaché à A seulement.
        $this->user = $this->personnel('Demandeur', $this->a);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if (self::$noyau === null) {
            return;
        }
        $connexion = $this->service('doctrine')->getConnection();
        while ($connexion->isTransactionActive()) {
            $connexion->rollBack();
        }
        $this->service('doctrine')->getManager()->clear();
    }

    public function testPersonnelTrouveSeulementLesPersonnesDeSonEtablissement(): void
    {
        $this->administrateur();
        $etudiantA = $this->etudiant('Alpha', $this->departementA);
        $etudiantB = $this->etudiant('Bravo', $this->departementB);
        $collegueA = $this->personnel('Charlie', $this->a);
        $collegueB = $this->personnel('Delta', $this->b);
        $this->em->flush();

        $groupes = $this->rechercher($this->cle, $this->a);

        self::assertSame([$etudiantA->getId()], $this->ids($groupes, 'etudiant'), 'Aucun étudiant d’un autre établissement');
        self::assertEqualsCanonicalizing([$this->user->getId(), $collegueA->getId()], $this->ids($groupes, 'personnel'));
        self::assertNotContains($collegueB->getId(), $this->ids($groupes, 'personnel'));
        $resultat = $groupes['etudiant']['resultats'][0];
        self::assertSame('/intranet/trombinoscope?fiche=etudiant-'.$etudiantA->getId(), $resultat['lien']);
        self::assertSame('Département A', $resultat['departements'][0]['libelle']);

        // Ni le nom exact ni le type demandé n'élargissent le périmètre.
        self::assertSame([], $this->rechercher($etudiantB->getNom(), $this->a));
        self::assertSame([], $this->rechercher($etudiantB->getNom(), $this->a, type: 'etudiant'));
        // Un contexte d'établissement ne donne aucune habilitation.
        $this->get('/api/recherche?q='.$this->cle, $this->b->getId(), 403);
    }

    public function testEtudiantNeTrouveAucunePersonne(): void
    {
        $etudiant = $this->etudiant('Alpha', $this->departementA);
        $this->etudiant('Camarade', $this->departementA);
        $this->em->flush();

        self::assertSame([], $this->rechercher($this->cle, $this->a, compte: $etudiant));
        self::assertSame([], $this->rechercher($this->cle, $this->a, compte: $etudiant, type: 'personnel'));
        self::assertSame([], $this->rechercher($etudiant->getNom(), $this->a, compte: $etudiant), 'Pas même sa propre fiche');
    }

    public function testPerimetreAppliqueAvantLaLimiteEtLeComptage(): void
    {
        $this->administrateur();
        for ($i = 1; $i <= 7; ++$i) {
            $this->etudiant('Nombre'.$i, $this->departementA);
            // Classés avant dans l'ordre alphabétique : un filtrage après la limite viderait la liste.
            $this->etudiant('Aaa'.$i, $this->departementB);
        }
        $this->em->flush();

        $apercu = $this->rechercher($this->cle, $this->a)['etudiant'];
        self::assertSame(7, $apercu['total']);
        self::assertCount(5, $apercu['resultats']);

        $complet = $this->rechercher($this->cle, $this->a, type: 'etudiant');
        self::assertSame(['etudiant'], array_keys($complet));
        self::assertCount(7, $complet['etudiant']['resultats']);
    }

    public function testModuleIntranetDesactiveAucunePersonne(): void
    {
        $this->etudiant('Alpha', $this->departementA);
        $this->a->setBundles(['intranet' => false]);
        $this->em->flush();

        self::assertSame([], $this->rechercher($this->cle, $this->a));
    }

    public function testSaisie(): void
    {
        $this->administrateur();
        $etudiant = $this->etudiant('Alpha', $this->departementA)->setNumEtudiant($this->cle.'42')->setNumIne($this->cle.'INE');
        $this->em->flush();

        self::assertSame([$etudiant->getId()], $this->ids($this->rechercher('alpha '.$this->cle, $this->a), 'etudiant'), 'Chaque mot doit correspondre');
        self::assertSame([], $this->rechercher('inconnu '.$this->cle, $this->a));
        self::assertSame([$etudiant->getId()], $this->ids($this->rechercher($this->cle.'42', $this->a), 'etudiant'), 'Numéro d’étudiant');
        self::assertSame([], $this->rechercher($this->cle.'INE', $this->a), 'INE réservé : jamais interrogé');
        self::assertSame([], $this->rechercher('a', $this->a), 'Deux caractères au minimum');
        self::assertSame([], $this->rechercher('%%', $this->a), 'Les jokers sont du texte');
        self::assertSame([], $this->rechercher('__', $this->a));
    }

    public function testEnseignementsDeLEtablissementEtDeLAnnee(): void
    {
        $this->administrateur();
        $passee = (new StructureAnneeUniversitaire())->setLibelle('2025/2026')->setAnnee(2025)->setActif(false);
        $this->em->persist($passee);
        $visible = $this->enseignement('Visible', $this->departementA, $this->annee);
        $this->enseignement('Ailleurs', $this->departementB, $this->annee);
        $this->enseignement('Ancien', $this->departementA, $passee);
        $this->enseignement('Suspendu', $this->departementA, $this->annee)->setSuspendu(true);
        $etudiant = $this->etudiant('Alpha', $this->departementA);
        $this->em->flush();

        foreach ([null, $etudiant] as $compte) {
            $groupes = $this->rechercher($this->cle, $this->a, compte: $compte);
            self::assertSame([$visible->getId()], $this->ids($groupes, 'enseignement'));
            self::assertSame('/intranet/enseignements/'.$visible->getId(), $groupes['enseignement']['resultats'][0]['lien']);
        }

        // La fiche ouverte par ce lien reçoit les semestres.
        self::assertSame(['S1'], $this->get('/api/scol_enseignements/'.$visible->getId(), $this->a->getId(), 200)['semestresLibelles']);
    }

    public function testDocumentsPartagesSeulementEtModuleActif(): void
    {
        $public = $this->document('Public', $this->a, 'PUBLIC');
        $personnel = $this->document('Personnel', $this->a, 'PERSONNEL');
        $this->document('Etudiants', $this->a, 'ETUDIANT');
        $this->document('Departement', $this->a, 'DEPARTEMENT')->setDepartement($this->departementA);
        $this->document('Autre', $this->b, 'PUBLIC');
        $this->em->flush();

        // Sans le module, aucune catégorie « document ».
        self::assertArrayNotHasKey('document', $this->rechercher($this->cle, $this->a));

        $this->user = $this->em->find(Personnel::class, $this->user->getId());
        $this->user->getEtablissementsPersonnel()->first()->setPackages(['intranet', 'documents']);
        $this->em->flush();

        $groupes = $this->rechercher($this->cle, $this->a, type: 'document');
        self::assertEqualsCanonicalizing([$public->getId(), $personnel->getId()], $this->ids($groupes, 'document'), 'Ni autre public, ni autre département, ni autre établissement');
    }

    public function testLiensUtilesWebSeulement(): void
    {
        $lien = (new LienUtile())->setLibelle($this->cle.' ENT')->setUrl('https://ent.example.invalid/accueil')->setIcon('pi');
        $piege = (new LienUtile())->setLibelle($this->cle.' piège')->setUrl('javascript:alert(1)')->setIcon('pi');
        $this->em->persist($lien);
        $this->em->persist($piege);
        $this->em->flush();

        $groupes = $this->rechercher($this->cle, $this->a, type: 'lien');
        self::assertSame([$lien->getId()], $this->ids($groupes, 'lien'));
    }

    private function enseignement(string $nom, StructureDepartement $departement, StructureAnneeUniversitaire $annee): ScolEnseignement
    {
        $diplome = (new StructureDiplome())->setDepartement($departement)->setLibelle($nom);
        $pn = (new StructurePn($diplome))->setAnneeUniversitaire($annee)->setLibelle($nom);
        $anneeFormation = (new StructureAnnee())->setPn($pn)->setLibelle($nom)->setOrdre(1);
        $semestre = (new StructureSemestre())->setAnnee($anneeFormation)->setLibelle('S1')->setOrdreAnnee(1)->setOrdreLmd(1);
        $ue = (new StructureUe())->setSemestre($semestre)->setLibelle('UE')->setNumero(1);
        $enseignement = (new ScolEnseignement())->setLibelle($nom.' '.$this->cle)->setCodeEnseignement('R1.01');
        $lien = new ScolEnseignementUe($enseignement, $ue);
        $enseignement->addEnseignementUe($lien);
        foreach ([$diplome, $pn, $anneeFormation, $semestre, $ue, $enseignement, $lien] as $entite) {
            $this->em->persist($entite);
        }

        return $enseignement;
    }

    private function document(string $titre, Etablissement $etablissement, string $visibilite): Document
    {
        $document = (new Document())->setEtablissement($etablissement)->setTitre($titre.' '.$this->cle)->setVisibility($visibilite);
        $this->em->persist($document);

        return $document;
    }

    public function testLimiteAuDepartementActifSaufDemandeContraire(): void
    {
        $this->administrateur();
        $voisin = $this->departement('Département voisin');
        $this->affecter($this->departementA, defaut: true);
        $ici = $this->etudiant('Ici', $this->departementA);
        $la = $this->etudiant('Labas', $voisin);
        $this->etudiant('Ailleurs', $this->departementB);
        $cours = $this->enseignement('Ici', $this->departementA, $this->annee);
        $autreCours = $this->enseignement('Labas', $voisin, $this->annee);
        $this->em->flush();

        $reponse = $this->get('/api/recherche?q='.$this->cle, $this->a->getId(), 200);
        $groupes = array_column($reponse['groupes'], null, 'type');
        self::assertSame(['libelle' => 'Département A', 'limite' => true, 'elargissement' => 'tous'], $reponse['departement']);
        self::assertSame([$ici->getId()], $this->ids($groupes, 'etudiant'));
        self::assertSame([$cours->getId()], $this->ids($groupes, 'enseignement'));

        $tous = array_column($this->get('/api/recherche?portee=tous&q='.$this->cle, $this->a->getId(), 200)['groupes'], null, 'type');
        self::assertEqualsCanonicalizing([$ici->getId(), $la->getId()], $this->ids($tous, 'etudiant'), 'Élargi à l’établissement, pas au-delà');
        self::assertEqualsCanonicalizing([$cours->getId(), $autreCours->getId()], $this->ids($tous, 'enseignement'));
        $pastilles = array_column($tous['etudiant']['resultats'], 'departements', 'id');
        self::assertSame('Département voisin', $pastilles[$la->getId()][0]['libelle']);
    }

    public function testAncienEtudiantGardeSonDernierDepartement(): void
    {
        $this->administrateur();
        $ancien = $this->etudiant('Ancien', $this->departementA);
        $ancien->getScolarites()->first()->setActif(false);
        $this->em->flush();

        $reponse = $this->get('/api/recherche?portee=tous&q='.$this->cle, $this->a->getId(), 200);
        $resultat = array_column($reponse['groupes'], null, 'type')['etudiant']['resultats'][0];
        self::assertStringStartsWith('Ancien étudiant', $resultat['sousTitre']);
        self::assertSame('Département A', $resultat['departements'][0]['libelle']);
    }

    public function testEnseignantNElargitQuASesDepartements(): void
    {
        $second = $this->departement('Département second');
        $etranger = $this->departement('Département étranger');
        $this->affecter($this->departementA, defaut: true);
        $this->affecter($second);
        $ici = $this->etudiant('Ici', $this->departementA);
        $aussi = $this->etudiant('Aussi', $second);
        $this->etudiant('Interdit', $etranger);
        $this->enseignement('Interdit', $etranger, $this->annee);
        $collegue = $this->personnel('Etranger', $this->a);
        $this->em->flush();

        $reponse = $this->get('/api/recherche?portee=tous&q='.$this->cle, $this->a->getId(), 200);
        $groupes = array_column($reponse['groupes'], null, 'type');
        self::assertSame('mes', $reponse['departement']['elargissement']);
        self::assertEqualsCanonicalizing([$ici->getId(), $aussi->getId()], $this->ids($groupes, 'etudiant'));
        self::assertNotContains($collegue->getId(), $this->ids($groupes, 'personnel'));
        self::assertArrayNotHasKey('enseignement', $groupes);

        // Désigner un autre département dans la requête n'y donne pas accès.
        $force = array_column($this->get('/api/recherche?q='.$this->cle, $this->a->getId(), 200, departement: $etranger->getId())['groupes'], null, 'type');
        self::assertSame([$ici->getId()], $this->ids($force, 'etudiant'));
        self::assertArrayNotHasKey('enseignement', $force);
    }

    public function testSansRattachementAucunResultatDeDepartement(): void
    {
        $this->etudiant('Alpha', $this->departementA);
        $this->enseignement('Alpha', $this->departementA, $this->annee);
        $this->em->flush();

        $reponse = $this->get('/api/recherche?portee=tous&q='.$this->cle, $this->a->getId(), 200);
        self::assertSame([], $reponse['groupes']);
        self::assertSame(['libelle' => null, 'limite' => true, 'elargissement' => null], $reponse['departement']);
    }

    public function testConnexionObligatoire(): void
    {
        $reponse = self::$noyau->handle(Request::create('/api/recherche?q=test', server: ['HTTP_ACCEPT' => 'application/json']));

        self::assertSame(401, $reponse->getStatusCode());
    }

    /** Fonction exercée sur tout l'établissement : tous ses départements sont cherchables. */
    private function administrateur(): void
    {
        $this->user->getEtablissementsPersonnel()->first()->setPermissions(['ROLE_ETAB_ADMIN']);
    }

    private function departement(string $libelle): StructureDepartement
    {
        $departement = (new StructureDepartement())->setLibelle($libelle)->setActif(true)->setEtablissement($this->a);
        $this->em->persist($departement);

        return $departement;
    }

    private function affecter(StructureDepartement $departement, bool $defaut = false): void
    {
        $affectation = (new StructureDepartementPersonnel())->setPersonnel($this->user)->setDepartement($departement)->setDefaut($defaut)->setPackages(['intranet']);
        $this->user->addDepartementPersonnel($affectation);
        $this->em->persist($affectation);
    }

    private function personnel(string $nom, Etablissement $etablissement): Personnel
    {
        $login = $this->cle.'-'.strtolower($nom);
        $personnel = (new Personnel())->setUsername($login)->setNom($nom.' '.$this->cle)->setPrenom('Sacha')->setMailUniv($login.'@example.invalid');
        $rattachement = (new PersonnelEtablissement())->setEtablissement($etablissement)->setPackages(['intranet']);
        $personnel->addEtablissementPersonnel($rattachement);
        $this->em->persist($personnel);
        $this->em->persist($rattachement);

        return $personnel;
    }

    private function etudiant(string $nom, StructureDepartement $departement): Etudiant
    {
        $login = 'etu-'.strtolower($nom).'-'.$this->cle;
        $etudiant = (new Etudiant())->setUsername($login)->setMailUniv($login.'@example.invalid')
            ->setPrenom('Alice')->setNom($nom.' '.$this->cle)->setRoles([])->setBoursier(false)->setAnneeSortie(0);
        $scolarite = (new EtudiantScolarite())->setEtudiant($etudiant)->setDepartement($departement)->setAnneeUniversitaire($this->annee);
        $scolarite->setActif(true);
        $etudiant->addScolarite($scolarite);
        $this->em->persist($etudiant);
        $this->em->persist($scolarite);

        return $etudiant;
    }

    /** @return array<string, array{type: string, total: int, resultats: list<array<string, mixed>>}> */
    private function rechercher(string $q, Etablissement $etablissement, Personnel|Etudiant|null $compte = null, ?string $type = null): array
    {
        $uri = '/api/recherche?'.http_build_query(array_filter(['q' => $q, 'type' => $type]));

        return array_column($this->get($uri, $etablissement->getId(), 200, $compte)['groupes'], null, 'type');
    }

    /** @return list<int> */
    private function ids(array $groupes, string $type): array
    {
        return array_column($groupes[$type]['resultats'] ?? [], 'id');
    }

    private function get(string $uri, ?int $etablissement, int $attendu, Personnel|Etudiant|null $compte = null, ?int $departement = null): array
    {
        $compte ??= $this->user;
        $compte = $this->em->find($compte::class, $compte->getId()) ?? $compte;
        $serveur = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->service('lexik_jwt_authentication.jwt_manager')->create($compte),
            'HTTP_ACCEPT' => 'application/json',
        ];
        if ($etablissement !== null) {
            $serveur['HTTP_X_ETABLISSEMENT'] = (string) $etablissement;
        }
        if ($departement !== null) {
            $serveur['HTTP_X_DEPARTEMENT'] = (string) $departement;
        }
        $reponse = self::$noyau->handle(Request::create($uri, server: $serveur));
        $this->em = $this->service('doctrine')->getManager();
        self::assertSame($attendu, $reponse->getStatusCode(), $uri.' : '.substr((string) $reponse->getContent(), 0, 600));

        return json_decode((string) $reponse->getContent(), true) ?? [];
    }

    private function service(string $id): mixed
    {
        return self::$noyau->getContainer()->get('test.service_container')->get($id);
    }
}

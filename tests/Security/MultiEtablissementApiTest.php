<?php

namespace App\Tests\Security;

use App\Entity\Edt\EdtEvent;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Enum\TypeEvenementEdt;
use App\Kernel;
use DocumentBundle\Entity\DocumentCategory;
use Doctrine\ORM\EntityManagerInterface;
use HelpdeskBundle\Entity\HelpdeskCategorie;
use HelpdeskBundle\Entity\HelpdeskTicket;
use ParcautoBundle\Entity\Vehicule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

/**
 * Cloisonnement multi-établissements de bout en bout : requêtes HTTP traitées par le noyau réel (environnement « test »,
 * base « <base>_test »), jeton JWT réel, transaction annulée après chaque test. Reprend les scénarios de
 * scripts/check-multi-etablissements.php sans toucher à la base de développement.
 */
final class MultiEtablissementApiTest extends TestCase
{
    private static ?Kernel $noyau = null;
    private static ?string $indisponible = null;

    private EntityManagerInterface $em;
    private Etablissement $a;
    private Etablissement $b;
    private Personnel $user;
    private StructureDepartement $departement;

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

        $prefixe = 'test-organisation-'.bin2hex(random_bytes(4));
        $this->a = (new Etablissement())->setLibelle($prefixe.' A');
        $this->b = (new Etablissement())->setLibelle($prefixe.' B')->setPedagogique(false);
        $this->em->persist($this->a);
        $this->em->persist($this->b);
        $this->user = (new Personnel())->setUsername($prefixe)->setNom('Test')->setPrenom('Organisation')->setMailUniv($prefixe.'@example.invalid');
        $this->em->persist($this->user);
        foreach ([$this->a, $this->b] as $e) {
            $rattachement = (new PersonnelEtablissement())->setEtablissement($e)->setPackages(['finance', 'parcauto', 'intranet', 'message'])
                ->setPermissions($e === $this->a ? ['ROLE_FINANCE_MANAGER', 'ROLE_PARCAUTO_MANAGER', 'ROLE_SCOLARITE'] : []);
            $this->user->addEtablissementPersonnel($rattachement);
            $this->em->persist($rattachement);
        }
        $this->departement = (new StructureDepartement())->setLibelle($prefixe)->setActif(true)->setEtablissement($this->a);
        $this->em->persist($this->departement);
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

    public function testContexteLimiteAuxEtablissementsRattaches(): void
    {
        $contexte = $this->get('/api/organisation/contexte', null, 200);
        self::assertCount(2, $contexte['etablissements'], 'Deux rattachements directs, sans département personnel');
        $this->get('/api/organisation/contexte', 2147483647, 403);
        $this->get('/api/organisation/administration', $this->a->getId(), 403);
    }

    public function testPermissionsEtModulesPropresAChaqueEtablissement(): void
    {
        $securiteA = $this->get('/api/me/security-context', $this->a->getId(), 200, $this->departement->getId());
        self::assertContains('ROLE_FINANCE_MANAGER', $securiteA['permissions']);
        $securiteB = $this->get('/api/me/security-context', $this->b->getId(), 200);
        self::assertNotContains('ROLE_FINANCE_MANAGER', $securiteB['permissions'], 'Aucune promotion de droits vers B');
        self::assertNotContains('intranet', $securiteB['packages'], 'Module pédagogique désactivé pour B administratif');
        // Un département de A ne peut pas être sélectionné dans le contexte de B.
        $this->get('/api/me/security-context', $this->b->getId(), 403, $this->departement->getId());
    }

    public function testModuleFormationSuitLaFonctionEtLeSuperAdministrateur(): void
    {
        // Scolarité de A : consultation des formations ; aucune fonction sur B.
        self::assertContains('formation', $this->get('/api/me/security-context', $this->a->getId(), 200)['packages']);
        self::assertNotContains('formation', $this->get('/api/me/security-context', $this->b->getId(), 200)['packages']);

        $this->em->getConnection()->update('personnel', ['instance_permissions' => json_encode(['SUPER_ADMIN'])], ['id' => $this->user->getId()]);
        $this->em->clear();
        self::assertContains('formation', $this->get('/api/me/security-context', $this->b->getId(), 200)['packages']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fonctionsDeDepartement')]
    public function testModuleFormationSelonLaFonctionDeDepartement(array $roles, bool $attendu): void
    {
        $affectation = (new \App\Entity\Structure\StructureDepartementPersonnel())->setPersonnel($this->user)
            ->setDepartement($this->departement)->setDefaut(true)->setPackages(['intranet'])->setPermissions($roles);
        $this->user->addDepartementPersonnel($affectation);
        // Sans le rôle d'établissement posé par défaut.
        foreach ($this->user->getEtablissementsPersonnel() as $rattachement) {
            $rattachement->setPermissions([]);
        }
        if (\in_array('ROLE_RESP_PARCOURS', $roles, true)) {
            $diplome = (new \App\Entity\Structure\StructureDiplome())->setLibelle('Diplôme')->setDepartement($this->departement);
            $this->em->persist($diplome);
            $affectation->addResponsableParcoursDiplome($diplome);
        }
        $this->em->persist($affectation);
        $this->em->flush();

        $packages = $this->get('/api/me/security-context', $this->a->getId(), 200, $this->departement->getId())['packages'];

        self::assertSame($attendu, \in_array('formation', $packages, true));
    }

    public static function fonctionsDeDepartement(): iterable
    {
        yield 'assistant' => [['ROLE_ASSISTANT'], true];
        yield 'directeur des études' => [['ROLE_DIRECTEUR_ETUDES'], true];
        yield 'administrateur de département' => [['ROLE_ADMIN_DEPARTEMENT'], true];
        yield 'responsable des notes' => [['ROLE_NOTES_MANAGER'], true];
        yield 'responsable de parcours' => [['ROLE_RESP_PARCOURS'], true];
        yield 'sans fonction' => [[], false];
        yield 'absences seulement' => [['ROLE_ABSENCE'], false];
    }

    public function testDepartementsCloisonnes(): void
    {
        $departements = $this->get('/api/structure_departements', $this->a->getId(), 200);
        $membres = $departements['member'] ?? $departements['hydra:member'] ?? [];
        self::assertSame([$this->departement->getId()], array_map(static fn (array $d): int => $d['id'], $membres));
        $this->get('/api/structure_departements/'.$this->departement->getId(), $this->b->getId(), 404);
    }

    public function testHelpdeskEtDocumentsCloisonnes(): void
    {
        $serviceA = (new StructureService())->setLibelle('Service A')->setEtablissement($this->a);
        $serviceB = (new StructureService())->setLibelle('Service B')->setEtablissement($this->b);
        $this->em->persist($serviceA);
        $this->em->persist($serviceB);
        $tickets = [];
        $documents = [];
        foreach (['a' => $serviceA, 'b' => $serviceB] as $cle => $service) {
            $categorie = (new HelpdeskCategorie())->setLibelle('Catégorie '.$cle)->setService($service);
            $tickets[$cle] = (new HelpdeskTicket())->setSubject('Ticket '.$cle)->setAuteur($this->user)->setHelpdeskCategorie($categorie);
            $documents[$cle] = (new DocumentCategory())->setLibelle('Documents '.$cle)->setEtablissement($service->getEtablissement());
            foreach ([$categorie, $tickets[$cle], $documents[$cle]] as $entite) {
                $this->em->persist($entite);
            }
        }
        $partage = (new DocumentCategory())->setLibelle('Documents partagés')->setEtablissement($this->b)->setPartageInstance(true);
        $this->em->persist($partage);
        $this->em->flush();

        $this->get('/api/helpdesk_tickets/'.$tickets['a']->getId(), $this->a->getId(), 200);
        $this->get('/api/helpdesk_tickets/'.$tickets['b']->getId(), $this->a->getId(), 404);
        $this->get('/api/helpdesk_tickets/'.$tickets['b']->getId(), $this->b->getId(), 200);
        $this->get('/api/document_categories/'.$documents['a']->getId(), $this->a->getId(), 200);
        $this->get('/api/document_categories/'.$documents['b']->getId(), $this->a->getId(), 404);
        $this->get('/api/document_categories/'.$partage->getId(), $this->a->getId(), 200);
    }

    public function testListeDesDocumentsFiltreePagineeEtComptee(): void
    {
        $parent = (new DocumentCategory())->setLibelle('Parent')->setEtablissement($this->a);
        $enfant = (new DocumentCategory())->setLibelle('Enfant')->setEtablissement($this->a)->setParent($parent);
        $this->em->persist($parent);
        $this->em->persist($enfant);
        foreach ([['Alpha', $parent, false, $this->a], ['Bravo', $enfant, true, $this->a], ['Charlie', null, false, $this->a], ['Ailleurs', null, true, $this->b]] as [$titre, $categorie, $favori, $etablissement]) {
            $document = (new \DocumentBundle\Entity\Document())->setTitre($titre)->setCategory($categorie)
                ->setEtablissement($etablissement)->setTags($titre === 'Charlie' ? ['Budget'] : []);
            $this->em->persist($document);
            if ($favori) {
                $this->em->persist(\DocumentBundle\Entity\DocumentFavori::pour($document, $this->user));
            }
        }
        $this->em->flush();

        $titres = fn (string $requete): array => array_column($this->get('/api/documents?'.$requete, $this->a->getId(), 200)['member'], 'titre');
        self::assertSame(['Alpha', 'Bravo'], $titres('categorie='.$parent->getId().'&order[titre]=asc'));
        self::assertSame(['Bravo'], $titres('favori=true'));
        self::assertSame(['Charlie'], $titres('q=budget'));
        self::assertSame(['Bravo'], $titres('itemsPerPage=1&page=2&order[titre]=asc'));
        self::assertSame(3, $this->get('/api/documents?itemsPerPage=1', $this->a->getId(), 200)['totalItems']);

        $compteurs = $this->get('/api/documents/compteurs', $this->a->getId(), 200);
        self::assertSame(3, $compteurs['total']);
        self::assertSame(1, $compteurs['favoris']);
        self::assertSame(1, $compteurs['categories'][$parent->getId()]);
        self::assertSame(1, $compteurs['categories'][$enfant->getId()]);
    }

    public function testHierarchieDesCategoriesCoherenteAvecLeDepartement(): void
    {
        $categorie = fn (string $libelle): DocumentCategory => (new DocumentCategory())->setLibelle($libelle)->setEtablissement($this->a);
        $parent = $categorie('Parent');
        $enfant = $categorie('Enfant')->setDepartement($this->departement);
        $parent->addChild($enfant);
        $autre = (new StructureDepartement())->setLibelle('Autre')->setActif(true)->setEtablissement($this->a);
        $processor = $this->processeurDocuments();
        $refuse = static function (DocumentCategory $c) use ($processor): bool {
            try {
                $processor->process($c, new \ApiPlatform\Metadata\Patch());
                return false;
            } catch (\Symfony\Component\HttpKernel\Exception\BadRequestHttpException) {
                return true;
            }
        };

        $rattache = $categorie('Rattaché')->setDepartement($this->departement);
        foreach ([$autre, $parent, $enfant, $rattache] as $entite) {
            $this->em->persist($entite);
        }
        self::assertTrue($refuse($parent->setDepartement($autre)), 'Parent déplacé hors du département de sa sous-catégorie');
        self::assertTrue($refuse($enfant->setDepartement($autre)->setParent($rattache)), 'Sous-catégorie sous un parent d’un autre département');
        self::assertTrue($refuse($parent->setDepartement(null)->setParent($parent)), 'Boucle');
        $parent->setParent(null);
        $enfant->setParent($parent)->setDepartement($this->departement);
        self::assertFalse($refuse($parent), 'Parent commun à l’établissement');
        self::assertFalse($refuse($enfant), 'Sous-catégorie d’un département sous un parent commun');
    }

    public function testDocumentRangeDansUneCategorieDeSonDepartement(): void
    {
        $commune = (new DocumentCategory())->setLibelle('Commune')->setEtablissement($this->a);
        $locale = (new DocumentCategory())->setLibelle('Locale')->setEtablissement($this->a)->setDepartement($this->departement);
        $this->em->persist($commune);
        $this->em->persist($locale);
        $processor = $this->processeurDocuments();
        $document = fn (DocumentCategory $c): \DocumentBundle\Entity\Document => (new \DocumentBundle\Entity\Document())
            ->setTitre('Note')->setEtablissement($this->a)->setCategory($c);
        $refuse = static function (\DocumentBundle\Entity\Document $d) use ($processor): bool {
            try {
                $processor->process($d, new \ApiPlatform\Metadata\Post());
                return false;
            } catch (\Symfony\Component\HttpKernel\Exception\BadRequestHttpException) {
                return true;
            }
        };

        self::assertTrue($refuse($document($locale)), 'Catégorie d’un département, document sans ce département');
        self::assertTrue($refuse($document($commune)->setDepartement($this->departement)), 'Catégorie commune sans gestion documentaire');
        self::assertFalse($refuse($document($locale)->setDepartement($this->departement)->setVisibility('DEPARTEMENT')));
        self::assertTrue($refuse($document($locale)->setDepartement($this->departement)->setVisibility('PUBLIC')), 'Document de département visible de tous');
    }

    public function testDocumentsCiblesSelonLeCompteConnecte(): void
    {
        $document = function (string $titre, string $visibilite): \DocumentBundle\Entity\Document {
            $d = (new \DocumentBundle\Entity\Document())->setTitre($titre)->setVisibility($visibilite)->setEtablissement($this->a)->setPartageInstance(true);
            $this->em->persist($d);
            return $d;
        };
        $annee = (new \App\Entity\Structure\StructureAnneeUniversitaire())->setLibelle('2026/2027')->setAnnee(2026)->setActif(true);
        $semestre = (new \App\Entity\Structure\StructureSemestre())->setLibelle('S1');
        $autreSemestre = (new \App\Entity\Structure\StructureSemestre())->setLibelle('S3');
        $etudiant = (new \App\Entity\Users\Etudiant())->setUsername('etu-'.bin2hex(random_bytes(3)))->setMailUniv('etu@example.invalid')
            ->setPrenom('Alice')->setNom('Ciblage')->setRoles([])->setBoursier(false)->setAnneeSortie(0);
        $scolarite = (new \App\Entity\Etudiant\EtudiantScolarite())->setEtudiant($etudiant)->setDepartement($this->departement)->setAnneeUniversitaire($annee);
        $scolarite->setActif(true);
        $etudiant->addScolarite($scolarite);
        $inscription = (new \App\Entity\Etudiant\EtudiantScolariteSemestre())->setSemestre($semestre);
        $scolarite->addScolariteSemestre($inscription);
        foreach ([$annee, $semestre, $autreSemestre, $etudiant, $scolarite, $inscription] as $entite) {
            $this->em->persist($entite);
        }
        $this->user->setStatut(\App\Enum\StatutEnum::MCF);
        $document('Enseignants', 'PERSONNEL')->setTypesPersonnel(['MCF', 'PU']);
        $document('Administratifs', 'PERSONNEL')->setTypesPersonnel(['BIATSS']);
        $document('Personnels du département', 'PERSONNEL')->setDepartement($this->departement);
        $document('Tous étudiants', 'ETUDIANT');
        $document('Mon semestre', 'ETUDIANT')->addSemestre($semestre)->setDepartement($this->departement);
        $document('Autre semestre', 'ETUDIANT')->addSemestre($autreSemestre);
        $this->em->flush();

        $titres = array_column($this->get('/api/documents?order[titre]=asc', $this->a->getId(), 200)['member'], 'titre');
        self::assertSame(['Enseignants'], $titres, 'Personnel sans département, statut MCF');

        $security = $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class);
        $security->method('getUser')->willReturn($etudiant);
        $vide = static fn (string $classe): object => (new \ReflectionClass($classe))->newInstanceWithoutConstructor();
        $scope = new \DocumentBundle\Doctrine\DocumentScope($this->service('test.service_container')->get(\App\Organisation\ContexteEtablissement::class), $security, $vide(\App\Security\UserEffectivePermissionService::class));
        $qb = $this->em->createQueryBuilder()->select('d.titre')->from(\DocumentBundle\Entity\Document::class, 'd')->orderBy('d.titre');
        $scope->apply($qb, true);
        self::assertSame(['Mon semestre', 'Tous étudiants'], array_column($qb->getQuery()->getArrayResult(), 'titre'));
    }

    /** Processeur réel, sans compte connecté : aucun droit de gestion sur l'établissement. */
    public function testDeposantModifieSonDocumentSansLeDeplacer(): void
    {
        $document = function (string $titre): \DocumentBundle\Entity\Document {
            $d = (new \DocumentBundle\Entity\Document())->setTitre($titre)->setVisibility('PUBLIC')->setEtablissement($this->a);
            $this->em->persist($d);
            return $d;
        };
        // Visé aux seuls étudiants : le déposant doit tout de même le retrouver.
        $sien = $document('Le mien')->setVisibility('ETUDIANT')->setDeposePar($this->user);
        $autre = $document('Celui d’un autre');
        $this->em->flush();

        $membres = array_column($this->get('/api/documents', $this->a->getId(), 200)['member'], 'modifiable', 'titre');
        self::assertSame(['Celui d’un autre' => false, 'Le mien' => true], [
            'Celui d’un autre' => $membres['Celui d’un autre'], 'Le mien' => $membres['Le mien'],
        ]);
        $modifier = fn (\DocumentBundle\Entity\Document $d, array $json, int $attendu) => $this->get('/api/documents/'.$d->getId(), $this->a->getId(), $attendu, methode: 'PATCH', json: $json);
        self::assertSame('Corrigé', $modifier($sien, ['titre' => 'Corrigé'], 200)['titre']);
        $modifier($sien, ['departement' => '/api/structure_departements/'.$this->departement->getId(), 'visibility' => 'DEPARTEMENT'], 403);
        $modifier($autre, ['titre' => 'Pris'], 403);
        $supprimerFichier = fn (\DocumentBundle\Entity\Document $d, int $attendu) => $this->get('/api/documents/'.$d->getId().'/fichier', $this->a->getId(), $attendu, methode: 'DELETE');
        $supprimerFichier($sien, 204);
        $supprimerFichier($autre, 403);
    }

    public function testFavorisPropresAChaqueCompte(): void
    {
        $document = function (string $titre, string $visibilite): \DocumentBundle\Entity\Document {
            $d = (new \DocumentBundle\Entity\Document())->setTitre($titre)->setVisibility($visibilite)->setEtablissement($this->a);
            $this->em->persist($d);
            return $d;
        };
        $commun = $document('Commun', 'PUBLIC');
        $cache = $document('Réservé aux étudiants', 'ETUDIANT');
        $collegue = (new Personnel())->setUsername('collegue-'.bin2hex(random_bytes(3)))->setMailUniv('collegue@example.invalid')->setPrenom('Bob')->setNom('Favori');
        $this->em->persist($collegue);
        $this->em->flush();
        $this->em->persist(\DocumentBundle\Entity\DocumentFavori::pour($commun, $collegue));
        $this->em->flush();

        $lire = fn (): array => array_column($this->get('/api/documents', $this->a->getId(), 200)['member'], 'isFavorite', 'titre');
        self::assertFalse($lire()['Commun'], 'Le favori d’un collègue ne me concerne pas');
        $basculer = fn (\DocumentBundle\Entity\Document $d, string $methode, int $attendu) => $this->get('/api/documents/'.$d->getId().'/favori', $this->a->getId(), $attendu, methode: $methode);
        $basculer($cache, 'PUT', 403);
        $basculer($commun, 'PUT', 200);
        $basculer($commun, 'PUT', 200);
        self::assertTrue($lire()['Commun']);
        self::assertSame(['Commun'], array_column($this->get('/api/documents?favori=true', $this->a->getId(), 200)['member'], 'titre'));
        self::assertSame(1, $this->get('/api/documents/compteurs', $this->a->getId(), 200)['favoris']);
        $basculer($commun, 'DELETE', 200);
        self::assertSame([], $this->get('/api/documents?favori=true', $this->a->getId(), 200)['member']);
    }

    public function testVersionAugmenteAChaqueDepot(): void
    {
        $document = new \DocumentBundle\Entity\Document();
        self::assertNull($document->getVersion());
        self::assertSame('v1.0', $document->numeroterDepot()->getVersion());
        self::assertSame('v2.0', $document->numeroterDepot()->getVersion());
        self::assertSame('v3.0', $document->setVersion('v2.7')->numeroterDepot()->getVersion());
    }

    public function testListeEtCompteursSuiventLeDepartementAffiche(): void
    {
        $autre = (new StructureDepartement())->setLibelle('Autre département')->setActif(true)->setEtablissement($this->a);
        $this->em->persist($autre);
        foreach (['Commun' => null, 'Du département' => $this->departement, 'D’ailleurs' => $autre] as $titre => $departement) {
            $this->em->persist((new \DocumentBundle\Entity\Document())->setTitre($titre)->setEtablissement($this->a)->setDepartement($departement));
        }
        $this->em->flush();

        $url = 'departement='.$this->departement->getId();
        self::assertSame(['Commun', 'Du département'], array_column($this->get('/api/documents?order[titre]=asc&'.$url, $this->a->getId(), 200)['member'], 'titre'));
        self::assertSame(2, $this->get('/api/documents/compteurs?'.$url, $this->a->getId(), 200)['total']);

        // Les widgets du Portail suivent le département de l'espace affiché.
        $security = $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class);
        $security->method('getUser')->willReturn($this->user);
        $permissions = $this->createStub(\App\Security\UserEffectivePermissionService::class);
        $permissions->method('isSuperAdmin')->willReturn(true);
        $scope = new \DocumentBundle\Doctrine\DocumentScope($this->service(\App\Organisation\ContexteEtablissement::class), $security, $permissions);
        foreach ($this->em->getRepository(\DocumentBundle\Entity\Document::class)->findAll() as $document) {
            $document->setPartageInstance(true);
        }
        $this->em->flush();
        $widgets = new \DocumentBundle\Services\Dashboard\Provider\DocumentWidgetDataProvider(
            $this->em->getRepository(\DocumentBundle\Entity\Document::class),
            $this->em->getRepository(DocumentCategory::class),
            $scope,
            $this->em->getRepository(\DocumentBundle\Entity\DocumentFavori::class),
        );
        $espace = new \App\Domain\Dashboard\DashboardContext($this->departement->getId());
        $titres = array_column($widgets->getData('document.recents', $this->user, $espace)['items'], 'title');
        self::assertContains('Du département', $titres);
        self::assertNotContains('D’ailleurs', $titres);
        self::assertContains('D’ailleurs', array_column($widgets->getData('document.recents', $this->user)['items'], 'title'));
    }

    public function testRepriseV3DesDocumentsAvecEtablissementSemestresEtFavoris(): void
    {
        $this->departement->setOldId(9001);
        $diplome = (new \App\Entity\Structure\StructureDiplome())->setLibelle('BUT')->setDepartement($this->departement);
        $pn = (new \App\Entity\Structure\StructurePn($diplome))->setLibelle('PN');
        $annee = (new \App\Entity\Structure\StructureAnnee())->setLibelle('BUT1')->setOrdre(1)->setPn($pn);
        $semestre = (new \App\Entity\Structure\StructureSemestre())->setLibelle('S1')->setAnnee($annee)->setOldId(9002);
        $etudiant = (new \App\Entity\Users\Etudiant())->setUsername('v3-'.bin2hex(random_bytes(3)))->setMailUniv('v3@example.invalid')
            ->setPrenom('Ana')->setNom('Reprise')->setRoles([])->setBoursier(false)->setAnneeSortie(0)->setOldId(9003);
        foreach ([$diplome, $pn, $annee, $semestre, $etudiant] as $entite) {
            $this->em->persist($entite);
        }
        $this->em->flush();

        $v3 = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ([
            'CREATE TABLE type_document (id INTEGER, libelle TEXT, departement_id INTEGER, parent_id INTEGER, originaux INTEGER)',
            'CREATE TABLE document (id INTEGER, taille INTEGER, type_fichier TEXT, type_document_id INTEGER, description TEXT, libelle TEXT, document_name TEXT, type_destinataire TEXT, created TEXT, updated TEXT)',
            'CREATE TABLE document_semestre (document_id INTEGER, semestre_id INTEGER)',
            'CREATE TABLE DocumentFavori (id INTEGER, document_id INTEGER, etudiant_id INTEGER, personnel_id INTEGER)',
            "INSERT INTO type_document VALUES (9100, 'Rentrée', 9001, NULL, 0)",
            "INSERT INTO document VALUES (9201, 10, 'application/pdf', 9100, '', 'Ciblé', 'a.pdf', 'ETU', NULL, NULL)",
            "INSERT INTO document VALUES (9202, 10, 'application/pdf', 9100, '', 'Semestre perdu', 'b.pdf', 'ETU', NULL, NULL)",
            "INSERT INTO document VALUES (9203, 10, 'application/pdf', 9100, '', 'Public du département', 'c.pdf', '', NULL, NULL)",
            'INSERT INTO document_semestre VALUES (9201, 9002), (9202, 424242)',
            'INSERT INTO DocumentFavori VALUES (1, 9201, 9003, NULL), (2, 9201, 9003, NULL), (3, 1, 9003, NULL)',
        ] as $sql) {
            $v3->executeStatement($sql);
        }
        $contexte = new \App\Migration\IntranetV3\MigrationContext();
        $departementId = $this->departement->getId();
        (new \DocumentBundle\Migration\IntranetV3\DocumentCategoryMigrator($v3, $this->em))->migrate($contexte);
        (new \DocumentBundle\Migration\IntranetV3\DocumentMigrator($v3, $this->em))->migrate($contexte);
        $favoris = (new \DocumentBundle\Migration\IntranetV3\DocumentFavoriMigrator($v3, $this->em))->migrate($contexte);
        self::assertSame([1, 1, 1], [$favoris->created, $favoris->updated, $favoris->skipped]);

        $repris = fn (int $id): \DocumentBundle\Entity\Document => $this->em->getRepository(\DocumentBundle\Entity\Document::class)->findOneBy(['oldId' => $id]);
        foreach ([9201, 9202, 9203] as $id) {
            self::assertSame($this->a->getId(), $repris($id)->getEtablissement()->getId());
            self::assertSame($departementId, $repris($id)->getDepartement()->getId());
        }
        self::assertSame(['ETUDIANT', 1], [$repris(9201)->getVisibility(), $repris(9201)->getSemestres()->count()]);
        self::assertSame(['PERSONNEL', 0], [$repris(9202)->getVisibility(), $repris(9202)->getSemestres()->count()]);
        self::assertSame('DEPARTEMENT', $repris(9203)->getVisibility());
    }

    private function processeurDocuments(): \DocumentBundle\State\DocumentProcessor
    {
        $vide = static fn (string $classe): object => (new \ReflectionClass($classe))->newInstanceWithoutConstructor();
        $security = $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class);

        return new \DocumentBundle\State\DocumentProcessor($this->em, $vide(\App\Organisation\ContexteEtablissement::class), $security, $vide(\App\Security\UserEffectivePermissionService::class));
    }

    public function testEvenementPersonnelVisibleHorsStructure(): void
    {
        $evenement = (new EdtEvent())->setPersonnel($this->user)->setTypeEvenement(TypeEvenementEdt::Personnel);
        $this->em->persist($evenement);
        $this->em->flush();
        $this->get('/api/edt_events/'.$evenement->getId(), $this->a->getId(), 200);
    }

    public function testParcAutoLocalMutualiseEtVueInstance(): void
    {
        foreach (['local' => $this->a, 'partage' => $this->b, 'prive' => $this->b] as $nom => $proprietaire) {
            $v = new Vehicule(substr(bin2hex(random_bytes(4)), 0, 8).$nom, 'Véhicule '.$nom, 'Test', 'essence', 0);
            $v->etablissement = $proprietaire;
            if ($nom === 'partage') {
                $v->etablissementsAutorises->add($this->a);
            }
            $this->em->persist($v);
        }
        $this->em->flush();

        $parc = $this->get('/api/parcauto', $this->a->getId(), 200);
        self::assertCount(2, $parc['vehicules'], 'Véhicule local et véhicule explicitement mutualisé seulement');
        $this->get('/api/parcauto?perimetre=instance', $this->a->getId(), 403);

        $this->em->getConnection()->update('personnel', [
            'instance_packages' => json_encode(['parcauto']),
            'instance_permissions' => json_encode(['ROLE_PARCAUTO_MANAGER']),
        ], ['id' => $this->user->getId()]);
        $this->em->clear();
        // Les rôles du parc automobile ne s'attribuent qu'à l'établissement : au niveau instance, ils sont ignorés.
        $this->get('/api/parcauto?perimetre=instance', $this->a->getId(), 403);
        $this->em->getConnection()->update('personnel', ['instance_permissions' => json_encode(['SUPER_ADMIN'])], ['id' => $this->user->getId()]);
        $this->em->clear();
        $global = $this->get('/api/parcauto?perimetre=instance', $this->a->getId(), 200);
        self::assertGreaterThanOrEqual(3, \count($global['vehicules']), 'Vue globale du super administrateur');
    }

    public function testDestinatairesDeMessagerieLimitesALEtablissementSelectionne(): void
    {
        $annee = (new \App\Entity\Structure\StructureAnneeUniversitaire())->setLibelle('2026/2027')->setAnnee(2026)->setActif(true);
        $this->em->persist($annee);
        $departementB = (new StructureDepartement())->setLibelle('Département B')->setActif(true)->setEtablissement($this->b);
        $this->em->persist($departementB);
        $etudiants = [];
        foreach (['a' => $this->departement, 'b' => $departementB] as $cle => $departement) {
            $login = 'etu-'.$cle.'-'.bin2hex(random_bytes(3));
            $etudiants[$cle] = (new \App\Entity\Users\Etudiant())->setUsername($login)->setMailUniv($login.'@example.invalid')
                ->setPrenom('Alice')->setNom(strtoupper($login))->setRoles([])->setBoursier(false)->setAnneeSortie(0);
            $scolarite = (new \App\Entity\Etudiant\EtudiantScolarite())->setEtudiant($etudiants[$cle])->setDepartement($departement)->setAnneeUniversitaire($annee);
            $scolarite->setActif(true);
            $etudiants[$cle]->addScolarite($scolarite);
            $this->em->persist($etudiants[$cle]);
            $this->em->persist($scolarite);
        }
        $collegueB = (new Personnel())->setUsername('collegue-b-'.bin2hex(random_bytes(3)))->setNom('B')->setPrenom('Collègue')->setMailUniv('b@example.invalid');
        $rattachementB = (new PersonnelEtablissement())->setEtablissement($this->b);
        $collegueB->addEtablissementPersonnel($rattachementB);
        $this->em->persist($collegueB);
        $this->em->persist($rattachementB);
        $this->em->flush();

        $cibles = $this->get('/api/messages/targets?anneeUniversitaire=courante', $this->a->getId(), 200);
        $idsEtudiants = array_column($cibles['etudiants'], 'id');
        self::assertContains($etudiants['a']->getId(), $idsEtudiants);
        self::assertNotContains($etudiants['b']->getId(), $idsEtudiants, 'Aucun étudiant d’un autre établissement');
        $idsPersonnels = array_column($cibles['personnels'], 'id');
        self::assertContains($this->user->getId(), $idsPersonnels);
        self::assertNotContains($collegueB->getId(), $idsPersonnels, 'Aucun personnel rattaché seulement à un autre établissement');
    }

    public function testScolariteDEtablissementVoitTousSesDepartementsEtRienAilleurs(): void
    {
        $annee = (new \App\Entity\Structure\StructureAnneeUniversitaire())->setLibelle('2026/2027')->setAnnee(2026)->setActif(true);
        $this->em->persist($annee);
        $departementA2 = (new StructureDepartement())->setLibelle('Département A2')->setActif(true)->setEtablissement($this->a);
        $departementB = (new StructureDepartement())->setLibelle('Département B')->setActif(true)->setEtablissement($this->b);
        $this->em->persist($departementA2);
        $this->em->persist($departementB);
        $scolarites = [];
        foreach (['a1' => $this->departement, 'a2' => $departementA2, 'b' => $departementB] as $cle => $departement) {
            $login = 'etu-'.$cle.'-'.bin2hex(random_bytes(3));
            $etudiant = (new \App\Entity\Users\Etudiant())->setUsername($login)->setMailUniv($login.'@example.invalid')
                ->setPrenom('Alice')->setNom(strtoupper($login))->setRoles([])->setBoursier(false)->setAnneeSortie(0);
            $scolarites[$cle] = (new \App\Entity\Etudiant\EtudiantScolarite())->setEtudiant($etudiant)->setDepartement($departement)->setAnneeUniversitaire($annee);
            $scolarites[$cle]->setActif(true);
            $etudiant->addScolarite($scolarites[$cle]);
            $this->em->persist($etudiant);
            $this->em->persist($scolarites[$cle]);
        }
        $this->em->flush();

        // ROLE_SCOLARITE est porté par le rattachement direct à A, sans affectation départementale.
        $liste = $this->get('/api/etudiant_scolarites', $this->a->getId(), 200, annee: $annee->getId());
        $ids = array_map(static fn (array $s): int => (int) $s['id'], $liste['member'] ?? $liste['hydra:member'] ?? []);
        self::assertContains($scolarites['a1']->getId(), $ids);
        self::assertContains($scolarites['a2']->getId(), $ids, 'Plusieurs départements de l’établissement habilité');
        self::assertNotContains($scolarites['b']->getId(), $ids, 'Aucune scolarité d’un autre établissement');
        $this->get('/api/etudiant_scolarites/'.$scolarites['b']->getId(), $this->a->getId(), 404, annee: $annee->getId());
    }

    public function testSuperAdministrateurSansAucuneAffectation(): void
    {
        $login = 'super-admin-'.bin2hex(random_bytes(3));
        $this->user = (new Personnel())->setUsername($login)->setNom('Admin')->setPrenom('Super')->setMailUniv($login.'@example.invalid')
            ->setInstancePermissions(['SUPER_ADMIN']);
        $this->em->persist($this->user);
        $this->em->flush();

        $sansContexte = $this->get('/api/me/security-context', null, 200);
        self::assertContains('SUPER_ADMIN', $sansContexte['permissions']);
        self::assertContains('SUPER_ADMIN', $sansContexte['user']['roles']);
        self::assertContains('intranet', $sansContexte['packages']);

        // Département choisi dans la barre de contexte, sans affectation : le serveur le retient et garde SUPER_ADMIN.
        $avecDepartement = $this->get('/api/me/security-context', $this->a->getId(), 200, $this->departement->getId());
        self::assertSame($this->departement->getId(), $avecDepartement['currentDepartment']['id'] ?? null);
        self::assertContains($this->departement->getId(), array_column($avecDepartement['departments'], 'id'));
        self::assertContains('SUPER_ADMIN', $avecDepartement['permissions']);

        $contexte = $this->get('/api/organisation/contexte', null, 200);
        self::assertContains($this->a->getId(), array_column($contexte['etablissements'], 'id'));
        $this->get('/api/organisation/administration', $this->a->getId(), 200);
    }

    public function testModuleDesactiveRefuseSaufAuSuperAdministrateur(): void
    {
        // B est administratif : l'intranet y est désactivé par défaut.
        $this->a->setBundles(['helpdesk' => false]);
        $annee = (new \App\Entity\Structure\StructureAnneeUniversitaire())->setLibelle('2026/2027')->setAnnee(2026)->setActif(true);
        $this->em->persist($annee);
        $this->em->flush();
        $securiteA = $this->get('/api/me/security-context', $this->a->getId(), 200);
        self::assertNotContains('helpdesk', $securiteA['packages']);
        self::assertSame([], $securiteA['packagesDesactives'], 'Indicateur réservé au super administrateur');
        $this->get('/api/edt_events', $this->b->getId(), 403, annee: $annee->getId());
        $this->get('/api/helpdesk_tickets', $this->a->getId(), 403);

        $this->em->getConnection()->update('personnel', ['instance_permissions' => json_encode(['SUPER_ADMIN'])], ['id' => $this->user->getId()]);
        $this->em->clear();
        $securite = $this->get('/api/me/security-context', $this->b->getId(), 200);
        self::assertContains('intranet', $securite['packages'], 'Limite de l’établissement ignorée pour le super administrateur');
        self::assertContains('intranet', $securite['packagesDesactives'], 'Module signalé comme désactivé pour B');
        self::assertContains('helpdesk', $this->get('/api/me/security-context', $this->a->getId(), 200)['packagesDesactives']);
        $this->get('/api/edt_events', $this->b->getId(), 200, annee: $annee->getId());
        $this->get('/api/helpdesk_tickets', $this->a->getId(), 200);

        // Un module désactivé pour toute l'installation reste accessible au super administrateur.
        $instance = $this->em->find(\App\Entity\InstanceConfiguration::class, 1);
        if ($instance === null) {
            $instance = new \App\Entity\InstanceConfiguration();
            $this->em->persist($instance);
        }
        $instance->setBundles(['helpdesk' => false]);
        $this->em->flush();
        self::assertContains('helpdesk', $this->get('/api/me/security-context', $this->a->getId(), 200)['packages']);
        $this->get('/api/helpdesk_tickets', $this->a->getId(), 200);
    }

    public function testEcritureDepuisUnAutreEtablissementRefusee(): void
    {
        $departementB = (new StructureDepartement())->setLibelle('Département B')->setActif(true)->setEtablissement($this->b);
        $this->em->persist($departementB);
        $this->em->flush();

        // Depuis le contexte A, l’objet de B est invisible : la modification ne peut pas l’atteindre.
        $this->get('/api/structure_departements/'.$departementB->getId(), $this->a->getId(), 404, methode: 'PATCH', json: ['libelle' => 'Renommé']);
        $this->em->clear();
        self::assertSame('Département B', $this->em->find(StructureDepartement::class, $departementB->getId())?->getLibelle());
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array<mixed>
     */
    private function get(string $uri, ?int $etablissement, int $attendu, ?int $departement = null, ?int $annee = null, string $methode = 'GET', ?array $json = null): array
    {
        $user = $this->em->find(Personnel::class, $this->user->getId()) ?? $this->user;
        $serveur = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->service('lexik_jwt_authentication.jwt_manager')->create($user),
            'HTTP_ACCEPT' => 'application/ld+json',
        ];
        if ($etablissement !== null) {
            $serveur['HTTP_X_ETABLISSEMENT'] = (string) $etablissement;
        }
        if ($departement !== null) {
            $serveur['HTTP_X_DEPARTEMENT'] = (string) $departement;
        }
        if ($annee !== null) {
            $serveur['HTTP_X_ANNEE_UNIVERSITAIRE'] = (string) $annee;
        }
        if ($json !== null) {
            $serveur['CONTENT_TYPE'] = 'application/merge-patch+json';
        }
        $reponse = self::$noyau->handle(Request::create($uri, $methode, server: $serveur, content: $json !== null ? json_encode($json, \JSON_THROW_ON_ERROR) : null));
        $this->em = $this->service('doctrine')->getManager();
        self::assertSame($attendu, $reponse->getStatusCode(), $uri.' : '.substr((string) $reponse->getContent(), 0, 300));

        return json_decode((string) $reponse->getContent(), true) ?? [];
    }

    private function service(string $id): mixed
    {
        return self::$noyau->getContainer()->get('test.service_container')->get($id);
    }
}

<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Kernel;
use App\Organisation\SuppressionEtablissement;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * Suppression définitive d'un établissement sur la base de test (« <base>_test »), dans une transaction
 * annulée après chaque test : données supprimées, comptes partagés détachés, autre établissement intact.
 */
final class SuppressionEtablissementTest extends TestCase
{
    private static ?Kernel $noyau = null;
    private static ?string $indisponible = null;

    private EntityManagerInterface $em;
    private Connection $db;
    /** @var array<string, int> */
    private array $id = [];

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
        $this->em = self::$noyau->getContainer()->get('doctrine')->getManager();
        $this->db = $this->em->getConnection();
        $this->db->beginTransaction();
        $this->creerJeuDeDonnees();
    }

    protected function tearDown(): void
    {
        if (self::$noyau === null) {
            return;
        }
        while ($this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        $this->em->clear();
    }

    public function testInventaireEtRegles(): void
    {
        $service = new SuppressionEtablissement($this->em);
        $a = $this->em->find(Etablissement::class, $this->id['a']);
        $inventaire = $service->inventaire($a);
        $nombres = array_column($inventaire['supprimes'], 'nombre', 'table');
        self::assertSame(1, $nombres['structure_departement']);
        self::assertSame(2, $nombres['etudiant_scolarite']);
        self::assertSame(2, $nombres['etudiant_note']);
        self::assertSame(1, $nombres['personnel'], 'Seul le personnel rattaché uniquement à A est supprimé');
        self::assertSame(1, $nombres['etudiant'], 'Seul l’étudiant inscrit uniquement dans A est supprimé');
        $conserves = array_column($inventaire['conserves'], 'nombre', 'cle');
        self::assertSame(2, $conserves['personnels_detaches']);
        self::assertSame(1, $conserves['etudiants_detaches']);
        self::assertSame(array_sum($nombres), $inventaire['total']);

        self::assertNull($service->raisonRefus($a));
        $a->setActif(true);
        self::assertNotNull($service->raisonRefus($a), 'Un établissement actif doit d’abord être désactivé');
    }

    public function testSuppressionCompleteSansToucherAuxAutresEtablissements(): void
    {
        $service = new SuppressionEtablissement($this->em);
        $supprimes = $service->supprimer($this->em->find(Etablissement::class, $this->id['a']));
        self::assertSame(1, $supprimes['etablissement']);

        foreach (['etablissement' => 'a', 'structure_departement' => 'depA', 'structure_service' => 'serviceA', 'structure_diplome' => 'diplome',
            'structure_semestre' => 'semestre', 'scol_evaluation' => 'evaluation', 'etudiant_scolarite' => 'scolSeul', 'parcauto_vehicule' => 'vehicule',
            'document' => 'documentA', 'document_category' => 'categorieA', 'personnel' => 'personnelSeul', 'etudiant' => 'etudiantSeul'] as $table => $cle) {
            self::assertFalse($this->existe($table, $this->id[$cle]), "$table #{$this->id[$cle]} aurait dû être supprimé");
        }
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM etudiant_note WHERE evaluation_id = ?', [$this->id['evaluation']]));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM personnel_etablissement WHERE etablissement_id = ?', [$this->id['a']]));

        // Comptes partagés conservés et détachés.
        self::assertTrue($this->existe('personnel', $this->id['personnelPartage']));
        self::assertSame([$this->id['b']], array_map('intval', $this->db->fetchFirstColumn('SELECT etablissement_id FROM personnel_etablissement WHERE personnel_id = ?', [$this->id['personnelPartage']])));
        self::assertTrue($this->existe('personnel', $this->id['superAdmin']), 'Une habilitation d’instance conserve le compte');
        self::assertTrue($this->existe('etudiant', $this->id['etudiantPartage']));
        self::assertTrue($this->existe('etudiant_scolarite', $this->id['scolB']));

        // Établissement B et données communes intacts.
        foreach (['etablissement' => 'b', 'structure_departement' => 'depB', 'document' => 'documentB', 'structure_annee_universitaire' => 'anneeUniv'] as $table => $cle) {
            self::assertTrue($this->existe($table, $this->id[$cle]), "$table #{$this->id[$cle]} aurait dû être conservé");
        }
    }

    private function existe(string $table, int $id): bool
    {
        return (bool) $this->db->fetchOne("SELECT 1 FROM $table WHERE id = ?", [$id]);
    }

    /** Insère une ligne (colonnes obligatoires communes complétées) et retourne son identifiant. */
    private function inserer(string $table, array $valeurs): int
    {
        $colonnes = $this->db->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
        $defauts = ['created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'), 'opt' => '{}', 'uuid' => random_bytes(16), 'actif' => 1];
        foreach ($defauts as $nom => $valeur) {
            if (in_array($nom, $colonnes, true) && !array_key_exists($nom, $valeurs)) $valeurs[$nom] = $valeur;
        }
        $this->db->insert($table, $valeurs);
        return (int) $this->db->lastInsertId();
    }

    private function creerJeuDeDonnees(): void
    {
        $p = 'test-suppression-'.bin2hex(random_bytes(4));
        $i = &$this->id;
        $i['a'] = $this->inserer('etablissement', ['libelle' => "$p A", 'bundles' => '{}', 'actif' => 0]);
        $i['b'] = $this->inserer('etablissement', ['libelle' => "$p B", 'bundles' => '{}']);
        $i['anneeUniv'] = $this->inserer('structure_annee_universitaire', ['libelle' => $p, 'annee' => 2099, 'actif' => 0]);

        $i['depA'] = $this->inserer('structure_departement', ['libelle' => "$p dep A", 'etablissement_id' => $i['a']]);
        $i['depB'] = $this->inserer('structure_departement', ['libelle' => "$p dep B", 'etablissement_id' => $i['b']]);
        $i['serviceA'] = $this->inserer('structure_service', ['libelle' => "$p service A", 'etablissement_id' => $i['a']]);
        $i['diplome'] = $this->inserer('structure_diplome', ['libelle' => "$p diplôme", 'volume_horaire' => 0, 'departement_id' => $i['depA']]);
        $i['pn'] = $this->inserer('structure_pn', ['libelle' => "$p PN", 'annee_publication' => 2099, 'diplome_id' => $i['diplome']]);
        $i['annee'] = $this->inserer('structure_annee', ['libelle' => "$p année", 'ordre' => 1, 'pn_id' => $i['pn']]);
        $i['semestre'] = $this->inserer('structure_semestre', ['libelle' => "$p S1", 'ordre_annee' => 1, 'ordre_lmd' => 1, 'cloture' => 0, 'resultats_generation' => 0, 'annee_id' => $i['annee']]);
        $i['evaluation'] = $this->inserer('scol_evaluation', ['libelle' => "$p éval", 'visible' => 1, 'modifiable' => 1, 'etat' => 'planifie', 'semestre_id' => $i['semestre']]);

        $etudiant = fn (string $nom) => $this->inserer('etudiant', ['username' => "$p-$nom", 'mail_univ' => "$p-$nom@example.invalid", 'roles' => '[]', 'prenom' => $nom, 'nom' => $p, 'boursier' => 0, 'annee_sortie' => 0]);
        // Une seule scolarité par étudiant et par année : celle de B date de l'année précédente.
        $i['anneePrecedente'] = $this->inserer('structure_annee_universitaire', ['libelle' => '2098/2099', 'annee' => 2098, 'actif' => 0]);
        $scolarite = fn (int $etudiantId, int $departement, string $annee = 'anneeUniv') => $this->inserer('etudiant_scolarite', ['ordre' => 1, 'nb_absences' => 0, 'public' => 0, 'packages' => '[]', 'etudiant_id' => $etudiantId, 'annee_universitaire_id' => $i[$annee], 'departement_id' => $departement]);
        $i['etudiantSeul'] = $etudiant('seul');
        $i['etudiantPartage'] = $etudiant('partage');
        $i['scolSeul'] = $scolarite($i['etudiantSeul'], $i['depA']);
        $i['scolPartageA'] = $scolarite($i['etudiantPartage'], $i['depA']);
        $i['scolB'] = $scolarite($i['etudiantPartage'], $i['depB'], 'anneePrecedente');
        foreach (['scolSeul', 'scolPartageA'] as $scol) {
            $inscription = $this->inserer('etudiant_scolarite_semestre', ['scolarite_id' => $i[$scol], 'semestre_id' => $i['semestre']]);
            $this->inserer('etudiant_note', ['presence_statut' => 'present', 'publiee' => 0, 'evaluation_id' => $i['evaluation'], 'scolarite_semestre_id' => $inscription]);
        }

        $personnel = fn (string $nom, array $instance = []) => $this->inserer('personnel', ['username' => "$p-$nom", 'mail_univ' => "$p-$nom@example.invalid", 'prenom' => $nom, 'nom' => $p, 'instance_permissions' => json_encode($instance), 'instance_packages' => '[]']);
        $rattacher = fn (int $personnelId, int $etablissement) => $this->inserer('personnel_etablissement', ['permissions' => '[]', 'packages' => '[]', 'personnel_id' => $personnelId, 'etablissement_id' => $etablissement]);
        $i['personnelSeul'] = $personnel('seul');
        $i['personnelPartage'] = $personnel('partage');
        $i['superAdmin'] = $personnel('admin', ['SUPER_ADMIN']);
        $rattachementSeul = $rattacher($i['personnelSeul'], $i['a']);
        $rattacher($i['personnelPartage'], $i['a']);
        $rattacher($i['personnelPartage'], $i['b']);
        $rattacher($i['superAdmin'], $i['a']);
        $this->inserer('structure_departement_personnel', ['packages' => '[]', 'permissions' => '[]', 'defaut' => 1, 'affectation' => 1, 'personnel_id' => $i['personnelSeul'], 'departement_id' => $i['depA']]);
        $this->inserer('personnel_service', ['rattachement_id' => $rattachementSeul, 'service_id' => $i['serviceA']] + $this->colonnesObligatoires('personnel_service'));

        $i['vehicule'] = $this->inserer('parcauto_vehicule', ['achat_centimes' => 0, 'immatriculation' => substr($p, -8), 'libelle' => "$p véhicule", 'site' => 'Troyes', 'energie' => 'essence', 'kilometrage' => 0, 'etablissement_id' => $i['a']]);
        $i['categorieA'] = $this->inserer('document_category', ['libelle' => "$p documents A", 'etablissement_id' => $i['a']]);
        $document = fn (int $etablissement, ?int $categorie) => $this->inserer('document', ['titre' => $p, 'filename' => "$p.pdf", 'mime_type' => 'application/pdf', 'file_size' => 1, 'type' => 'file', 'is_favorite' => 0, 'visibility' => 'private', 'etablissement_id' => $etablissement, 'category_id' => $categorie]);
        $i['documentA'] = $document($i['a'], $i['categorieA']);
        $i['documentB'] = $document($i['b'], null);
    }

    /** Valeurs neutres pour les colonnes obligatoires sans défaut d'une table de liaison. */
    private function colonnesObligatoires(string $table): array
    {
        $valeurs = [];
        foreach ($this->db->fetchAllAssociative("SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND EXTRA NOT LIKE '%auto_increment%'", [$table]) as $c) {
            if (in_array($c['COLUMN_NAME'], ['rattachement_id', 'service_id'], true)) continue;
            $valeurs[$c['COLUMN_NAME']] = match ($c['DATA_TYPE']) { 'json' => '[]', 'datetime', 'datetime_immutable' => date('Y-m-d H:i:s'), 'tinyint', 'int', 'smallint' => 0, default => '' };
        }
        return $valeurs;
    }
}

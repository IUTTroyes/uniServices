<?php

declare(strict_types=1);

namespace App\Tests\Filter;

use ApiPlatform\Doctrine\Orm\Extension\ParameterExtension;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\AnneeUniversitaire\PerimetreAnnuelRegistry;
use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Users\Personnel;
use App\Filter\EnseignementFilter;
use App\Organisation\ContexteEtablissement;
use App\Organisation\OrganisationQueryExtension;
use App\Organisation\PerimetreOrganisationRegistry;
use App\Security\CorePermissionProvider;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use App\Service\Enseignement\AffectationsEnseignement;
use IntranetBundle\Service\Previsionnel\AffectationsPrevisionnel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class EnseignementFilterTest extends TestCase
{
    public static function criteres(): iterable
    {
        yield 'MMI S1' => [['departement' => 1, 'semestre' => 1], [1]];
        yield 'Info S3' => [['departement' => 2, 'semestre' => 3], [1]];
        yield 'MMI S3' => [['departement' => 1, 'semestre' => 3], []];
        yield 'UE et année distinctes' => [['ue' => 1, 'annee' => 2], []];
        yield 'autre année universitaire' => [['ue' => 4], []];
        yield 'autre établissement' => [['ue' => 5], []];
        yield 'prévisionnel de la même année' => [['personnel' => 136, 'ue' => 1], [1]];
        yield 'prévisionnel ancien' => [['personnel' => 137], []];
        yield 'plusieurs UE, une ligne' => [['departement' => 1], [1]];
        yield 'année après personnel' => [['personnel' => 137], [], true];
        yield 'filtres groupés' => [['semestre' => 3, 'departement' => 1, 'anneeUniversitaire' => 9], [], true];
    }

    /**
     * @param array<string, int> $criteres
     * @param list<int> $attendus
     */
    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension('pdo_sqlite')]
    #[\PHPUnit\Framework\Attributes\DataProvider('criteres')]
    public function testEnseignementMutualise(array $criteres, array $attendus, bool $groupes = false): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $config = ORMSetup::createAttributeMetadataConfig([], true);
        $config->enableNativeLazyObjects(true);
        $em = new EntityManager($connection, $config);
        $qb = $em->createQueryBuilder()->select('o.id')->from(ScolEnseignement::class, 'o');

        // Seules les colonnes utilisées par le SQL Doctrine sont nécessaires en mémoire.
        $connection->getNativeConnection()->exec(<<<'SQL'
            CREATE TABLE ScolEnseignement AS SELECT 1 id;
            CREATE TABLE ScolEnseignementUe (enseignement_id, ue_id);
            INSERT INTO ScolEnseignementUe VALUES (1,1),(1,2),(1,3),(1,4),(1,5);
            CREATE TABLE StructureUe (id INTEGER, semestre_id);
            INSERT INTO StructureUe VALUES (1,1),(2,1),(3,3),(4,4),(5,5);
            CREATE TABLE StructureSemestre (id INTEGER, annee_id);
            INSERT INTO StructureSemestre VALUES (1,1),(3,2),(4,3),(5,4);
            CREATE TABLE StructureAnnee (id INTEGER, pn_id);
            INSERT INTO StructureAnnee VALUES (1,1),(2,2),(3,3),(4,4);
            CREATE TABLE StructurePn (id INTEGER, diplome_id, anneeUniversitaire_id);
            INSERT INTO StructurePn VALUES (1,1,9),(2,2,9),(3,1,8),(4,3,9);
            CREATE TABLE StructureAnneeUniversitaire (id INTEGER);
            INSERT INTO StructureAnneeUniversitaire VALUES (8),(9);
            CREATE TABLE StructureDiplome (id INTEGER, departement_id);
            INSERT INTO StructureDiplome VALUES (1,1),(2,2),(3,3);
            CREATE TABLE StructureDepartement (id INTEGER, etablissement_id);
            INSERT INTO StructureDepartement VALUES (1,1),(2,1),(3,2);
            CREATE TABLE Etablissement (id INTEGER);
            INSERT INTO Etablissement VALUES (1),(2);
            CREATE TABLE Personnel (id INTEGER);
            INSERT INTO Personnel VALUES (136),(137);
            CREATE TABLE Previsionnel (enseignement_id, personnel_id, anneeUniversitaire_id);
            INSERT INTO Previsionnel VALUES (1,136,9),(1,137,8);
            SQL);

        $etablissement = new Etablissement();
        (new \ReflectionProperty($etablissement, 'id'))->setValue($etablissement, 1);
        $personnel = new Personnel();
        $personnel->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($etablissement));

        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($personnel);

        $requests = new RequestStack();
        $requests->push(new Request());

        $permissions = new UserEffectivePermissionService(
            new PermissionResolver(new PermissionRegistry([new CorePermissionProvider()])),
            $requests,
        );
        $contexteEtablissement = new ContexteEtablissement($security, $requests, $em, $permissions);
        $orgExtension = new OrganisationQueryExtension($contexteEtablissement, new PerimetreOrganisationRegistry(), $security);

        $annualContext = new AnneeUniversitaireContext($requests, $em, new PerimetreAnnuelRegistry());
        $qng = new QueryNameGenerator();
        if ($groupes) {
            (new EnseignementFilter(new AffectationsEnseignement([new AffectationsPrevisionnel($em)])))->apply($qb, $qng, ScolEnseignement::class, null, ['filters' => $criteres]);
            $orgExtension->applyToCollection($qb, $qng, ScolEnseignement::class);
            if (!isset($criteres['anneeUniversitaire'])) {
                $annualContext->apply($qb, ScolEnseignement::class, 'o', 9);
            }
        } else {
            $annualContext->apply($qb, ScolEnseignement::class, 'o', 9);
            $orgExtension->applyToCollection($qb, $qng, ScolEnseignement::class);
            $resource = (new \ReflectionClass(ScolEnseignement::class))->getAttributes(ApiResource::class)[0]->newInstance();
            $parameters = $resource->getParameters();
            $extension = new ParameterExtension(new ServiceLocator([
                EnseignementFilter::class => static fn () => new EnseignementFilter(new AffectationsEnseignement([new AffectationsPrevisionnel($em)])),
            ]));
            foreach ($criteres as $key => $value) {
                $parameters->add($key, $parameters->get($key)->withKey($key)->setValue($value));
            }
            $extension->applyToCollection($qb, $qng, ScolEnseignement::class, new GetCollection(parameters: $parameters));
        }

        self::assertSame([], $qb->getDQLPart('join'));
        self::assertSame(1, substr_count($qb->getDQL(), '.enseignementUes '));
        self::assertStringNotContainsString('DISTINCT', $qb->getQuery()->getSQL());
        self::assertSame($attendus, $qb->getQuery()->getSingleColumnResult());
    }
}

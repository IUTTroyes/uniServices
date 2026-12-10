<?php

declare(strict_types=1);

namespace App\Tests\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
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
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class EnseignementFilterTest extends TestCase
{
    public function testAnnualOrganisationAndEnseignementFilterReuseSharedInnerJoins(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getExpressionBuilder')->willReturn(new Expr());

        $qb = new QueryBuilder($em);
        $qb->select('o')->from(ScolEnseignement::class, 'o');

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
        $filter = new EnseignementFilter();
        $qng = new QueryNameGenerator();

        $annualContext->apply($qb, ScolEnseignement::class, 'o', 9);
        $orgExtension->applyToCollection($qb, $qng, ScolEnseignement::class);
        $filter->apply($qb, $qng, ScolEnseignement::class, null, [
            'filters' => [
                'semestre' => 42,
                'personnel' => 136,
            ],
        ]);

        $dql = $qb->getDQL();
        self::assertSame(1, preg_match_all('/INNER JOIN o\.enseignementUes\b/', $dql));
        self::assertSame(1, preg_match_all('/INNER JOIN [^\s]+\.ue\b/', $dql));
        self::assertSame(1, preg_match_all('/INNER JOIN [^\s]+\.semestre\b/', $dql));
        self::assertSame(1, preg_match_all('/INNER JOIN [^\s]+\.annee\b/', $dql));
        self::assertSame(1, preg_match_all('/INNER JOIN [^\s]+\.pn\b/', $dql));
        self::assertSame(1, preg_match_all('/INNER JOIN o\.previsionnels\b/', $dql));
    }
}

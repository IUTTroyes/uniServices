<?php

declare(strict_types=1);

namespace IntranetBundle\Tests\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Enum\EtatJustificatifEnum;
use IntranetBundle\Filter\AbsenceFilter;
use PHPUnit\Framework\TestCase;

final class AbsenceFilterTest extends TestCase
{
    private function createQueryBuilder(): QueryBuilder
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $qb->select('o')->from(EtudiantAbsence::class, 'o');

        return $qb;
    }

    private function createFilter(): AbsenceFilter
    {
        $registry = $this->createMock(ManagerRegistry::class);

        return new AbsenceFilter($registry);
    }

    public function testFilterByEtudiantAppliesCaseInsensitiveConcatSearch(): void
    {
        $qb = $this->createQueryBuilder();
        $filter = $this->createFilter();

        $filter->apply(
            $qb,
            new QueryNameGenerator(),
            EtudiantAbsence::class,
            null,
            ['filters' => ['etudiant' => '  Jean Dupont  ']]
        );

        $dql = $qb->getDQL();
        $this->assertStringContainsString('o.scolariteSemestre', $dql);
        $this->assertStringContainsString('.scolarite', $dql);
        $this->assertStringContainsString('.etudiant', $dql);
        $this->assertStringContainsString('LOWER(CONCAT(', $dql);
        $this->assertSame('%jean dupont%', $qb->getParameters()->first()->getValue());
    }

    public function testBlankEtudiantFilterIsIgnored(): void
    {
        $qb = $this->createQueryBuilder();
        $filter = $this->createFilter();

        $filter->apply(
            $qb,
            new QueryNameGenerator(),
            EtudiantAbsence::class,
            null,
            ['filters' => ['etudiant' => '   ']]
        );

        $this->assertNull($qb->getDQLPart('where'));
        $this->assertCount(0, $qb->getParameters());
    }

    public function testFilterByGroupeJoinsScolariteSemestreGroupes(): void
    {
        $qb = $this->createQueryBuilder();
        $filter = $this->createFilter();

        $filter->apply(
            $qb,
            new QueryNameGenerator(),
            EtudiantAbsence::class,
            null,
            ['filters' => ['groupe' => '311']]
        );

        $dql = $qb->getDQL();
        $this->assertStringContainsString('o.scolariteSemestre', $dql);
        $this->assertStringContainsString('.groupes', $dql);
        $this->assertStringContainsString('.id = :groupe_p1', $dql);
        $this->assertSame(311, $qb->getParameter('groupe_p1')?->getValue());
    }

    public function testFilterByJustifieeHandlesTrueFalseAndInvalid(): void
    {
        $filter = $this->createFilter();

        $qbTrue = $this->createQueryBuilder();
        $filter->apply(
            $qbTrue,
            new QueryNameGenerator(),
            EtudiantAbsence::class,
            null,
            ['filters' => ['justifiee' => 'true']]
        );
        $this->assertStringContainsString('.etat = :justifiee_p1', $qbTrue->getDQL());
        $this->assertSame(EtatJustificatifEnum::VALIDE, $qbTrue->getParameter('justifiee_p1')?->getValue());

        $qbFalse = $this->createQueryBuilder();
        $filter->apply(
            $qbFalse,
            new QueryNameGenerator(),
            EtudiantAbsence::class,
            null,
            ['filters' => ['justifiee' => 'false']]
        );
        $this->assertStringContainsString('IS NULL OR', $qbFalse->getDQL());
        $this->assertSame(EtatJustificatifEnum::VALIDE, $qbFalse->getParameter('justifiee_p1')?->getValue());

        $qbEmpty = $this->createQueryBuilder();
        $filter->apply(
            $qbEmpty,
            new QueryNameGenerator(),
            EtudiantAbsence::class,
            null,
            ['filters' => ['justifiee' => '']]
        );
        $this->assertNull($qbEmpty->getDQLPart('where'));
    }
}

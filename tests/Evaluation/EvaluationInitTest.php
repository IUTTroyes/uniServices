<?php

namespace App\Tests\Evaluation;

use ApiPlatform\Metadata\Patch;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Structure\StructureSemestre;
use App\Enum\EtatEvaluationEnum;
use App\Enum\TypeGroupeEnum;
use App\Repository\EtudiantNoteRepository;
use App\Repository\Structure\StructureGroupeRepository;
use App\State\Processor\Evaluation\ScolEvaluationInitProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class EvaluationInitTest extends TestCase
{
    public function testUneEvaluationPasseeAuxNotesIncompletesRestePlanifiee(): void
    {
        $evaluation = $this->createMock(ScolEvaluation::class);
        $evaluation->method('getCoeff')->willReturn(1.0);
        $evaluation->method('getTypeGroupe')->willReturn(TypeGroupeEnum::cases()[0]);
        $evaluation->method('getPersonnelAutorise')->willReturn(new ArrayCollection([new \stdClass()]));
        $evaluation->method('getDate')->willReturn(new \DateTime('yesterday'));
        $evaluation->method('getSemestre')->willReturn($this->createStub(StructureSemestre::class));
        $etats = [];
        $evaluation->method('setEtat')->willReturnCallback(function (EtatEvaluationEnum $etat) use (&$etats, $evaluation) {
            $etats[] = $etat;

            return $evaluation;
        });

        $groupes = $this->createStub(StructureGroupeRepository::class);
        $groupes->method('findBySemestreEtType')->willReturn([]);
        // Une note existe déjà, aucune n'est saisie.
        $notes = $this->createStub(EtudiantNoteRepository::class);
        $notes->method('countByEvaluation')->willReturn(1);
        $notes->method('countCompletedByEvaluation')->willReturn(0);

        (new ScolEvaluationInitProcessor($this->createStub(EntityManagerInterface::class), $groupes, $notes))
            ->process($evaluation, new Patch());

        self::assertSame(EtatEvaluationEnum::ETAT_PLANIFIEE, end($etats));
    }
}

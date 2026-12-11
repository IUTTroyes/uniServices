<?php

namespace IntranetBundle\Doctrine;

use App\Doctrine\AssociationsModuleListener;
use App\Entity\Edt\EdtEvent;
use App\Entity\Edt\EdtProgression;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use IntranetBundle\Entity\Edt\EdtAppel;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Previsionnel\Previsionnel;

/** Côtés inverses des relations entre les entités du noyau et celles d'Intranet. */
#[AsDoctrineListener(event: Events::loadClassMetadata)]
final class AssociationsNoyauListener extends AssociationsModuleListener
{
    protected function associations(): array
    {
        return [
            Personnel::class => [
                ['type' => 'oneToMany', 'fieldName' => 'absences', 'targetEntity' => EtudiantAbsence::class, 'mappedBy' => 'personnel'],
                ['type' => 'oneToMany', 'fieldName' => 'previsionnels', 'targetEntity' => Previsionnel::class, 'mappedBy' => 'personnel'],
            ],
            ScolEnseignement::class => [
                ['type' => 'oneToMany', 'fieldName' => 'previsionnels', 'targetEntity' => Previsionnel::class, 'mappedBy' => 'enseignement', 'cascade' => ['remove'], 'orphanRemoval' => true],
            ],
            StructureAnneeUniversitaire::class => [
                ['type' => 'oneToMany', 'fieldName' => 'previsionnels', 'targetEntity' => Previsionnel::class, 'mappedBy' => 'anneeUniversitaire'],
            ],
            EdtEvent::class => [
                ['type' => 'oneToMany', 'fieldName' => 'absences', 'targetEntity' => EtudiantAbsence::class, 'mappedBy' => 'event'],
                ['type' => 'oneToOne', 'fieldName' => 'appel', 'targetEntity' => EdtAppel::class, 'mappedBy' => 'edtEvent'],
            ],
            EdtProgression::class => [
                ['type' => 'oneToOne', 'fieldName' => 'previsionnel', 'targetEntity' => Previsionnel::class, 'mappedBy' => 'progression'],
            ],
            EtudiantScolariteSemestre::class => [
                ['type' => 'oneToMany', 'fieldName' => 'absence', 'targetEntity' => EtudiantAbsence::class, 'mappedBy' => 'scolariteSemestre'],
            ],
        ];
    }
}

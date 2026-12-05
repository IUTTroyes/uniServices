<?php

namespace App\Organisation;

/** Périmètres explicites de l'API pédagogique ; les bundles transversaux ont leurs propres requêtes. */
final class PerimetreOrganisationRegistry
{
    public const PATHS = [
        'Personnel' => 'etablissementsPersonnel.etablissement',
        'Etudiant' => 'scolarites.departement.etablissement',
        'StructureDepartement' => 'etablissement',
        'StructureService' => 'etablissement',
        'StructureDepartementPersonnel' => 'departement.etablissement',
        'StructureDiplome' => 'departement.etablissement',
        'StructurePn' => 'diplome.departement.etablissement',
        'StructureAnnee' => 'pn.diplome.departement.etablissement',
        'StructureSemestre' => 'annee.pn.diplome.departement.etablissement',
        'StructureUe' => 'semestre.annee.pn.diplome.departement.etablissement',
        'StructureGroupe' => 'semestres.annee.pn.diplome.departement.etablissement',
        'EtudiantScolarite' => 'departement.etablissement',
        'EtudiantScolariteSemestre' => 'scolarite.departement.etablissement',
        'EtudiantNote' => 'scolariteSemestre.scolarite.departement.etablissement',
        'ScolEvaluation' => 'semestre.annee.pn.diplome.departement.etablissement',
        'ScolEvaluationRattrapage' => 'evaluation.semestre.annee.pn.diplome.departement.etablissement',
        'EdtProgression' => 'previsionnel.enseignement.enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'EdtEvent' => 'semestre.annee.pn.diplome.departement.etablissement',
        'EdtAppel' => 'edtEvent.semestre.annee.pn.diplome.departement.etablissement',
        'ScolEnseignement' => 'enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'ScolEnseignementUe' => 'ue.semestre.annee.pn.diplome.departement.etablissement',
        'Previsionnel' => 'enseignement.enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'PlanCours' => 'enseignement.enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'SousCommission' => 'semestre.annee.pn.diplome.departement.etablissement',
        'SousCommissionRevision' => 'sousCommission.semestre.annee.pn.diplome.departement.etablissement',
        'ResultatSousCommission' => 'inscription.scolarite.departement.etablissement',
        'EtudiantAbsence' => 'scolariteSemestre.scolarite.departement.etablissement',
        'EtudiantAbsenceJustificatif' => 'scolariteSemestre.scolarite.departement.etablissement',
        'DepartementActualite' => 'departement.etablissement',
        'ApcNiveau' => 'competence.referentiel.departement.etablissement',
        'ApcApprentissageCritique' => 'niveau.competence.referentiel.departement.etablissement',
        'ApcParcours' => 'diplome.departement.etablissement',
        'PersonnelEnseignantHrs' => 'diplome.departement.etablissement',
        'AvancementEnseignement' => 'enseignement.enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'PlanCoursSequence' => 'planCours.enseignement.enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'PlanCoursRealise' => 'planCours.enseignement.enseignementUes.ue.semestre.annee.pn.diplome.departement.etablissement',
        'StageEvaluationCritere' => 'stagePeriode.semestreProgramme.annee.pn.diplome.departement.etablissement',
        'StagePeriodeSoutenance' => 'stagePeriode.semestreProgramme.annee.pn.diplome.departement.etablissement',
        'StagePeriodeInterruption' => 'stagePeriode.semestreProgramme.annee.pn.diplome.departement.etablissement',
        'ApcReferentiel' => 'departement.etablissement',
        'ApcCompetence' => 'referentiel.departement.etablissement',
        'StagePeriode' => 'semestreProgramme.annee.pn.diplome.departement.etablissement',
        'StageEtudiant' => 'stagePeriode.semestreProgramme.annee.pn.diplome.departement.etablissement',
        'StageAvenant' => 'stageEtudiant.stagePeriode.semestreProgramme.annee.pn.diplome.departement.etablissement',
        'StageSoutenance' => 'stagePeriode.semestreProgramme.annee.pn.diplome.departement.etablissement',
        'Campagne' => 'diplome.departement.etablissement',
        'CampagneAffectation' => 'campagne.diplome.departement.etablissement',
        'Portfolio' => 'scolarite.departement.etablissement',
        'PortfolioPage' => 'portfolio.scolarite.departement.etablissement',
        'PortfolioPublication' => 'portfolio.scolarite.departement.etablissement',
        'PortfolioModele' => 'departement.etablissement',
        'Trace' => 'scolarite.departement.etablissement',
        'TraceMedia' => 'trace.scolarite.departement.etablissement',
        'TraceRattachement' => 'trace.scolarite.departement.etablissement',
        'AutoEvaluation' => 'scolarite.departement.etablissement',
        'Questionnaire' => 'departement.etablissement',
        'QuestionnaireSection' => 'questionnaire.departement.etablissement',
        'QuestionnaireQuestion' => 'section.questionnaire.departement.etablissement',
        'QuestionnaireInvitation' => 'questionnaire.departement.etablissement',
        'HelpdeskCategorie' => 'service.etablissement',
        'HelpdeskTicket' => 'helpdeskCategorie.service.etablissement',
        'HelpdeskMessage' => 'ticket.helpdeskCategorie.service.etablissement',
    ];

    public function chemin(string $class): ?string
    {
        return self::PATHS[substr($class, strrpos($class, '\\') + 1)] ?? null;
    }
}

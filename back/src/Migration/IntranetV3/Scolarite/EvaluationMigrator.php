<?php

namespace App\Migration\IntranetV3\Scolarite;

use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use App\Enum\EtatEvaluationEnum;
use App\Enum\TypeEnseignementEnum;
use App\Enum\TypeGroupeEnum;
use App\Migration\IntranetV3\IdentifiantV3;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\Apc\ApcRessourceMigrator;
use App\Migration\IntranetV3\Apc\ApcSaeMigrator;
use App\Migration\IntranetV3\Contract\MigratorInterface;
use App\Migration\IntranetV3\Maquette\MatiereMigrator;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use App\Migration\IntranetV3\Structure\AnneeUniversitaireMigrator;
use App\Migration\IntranetV3\Users\PersonnelMigrator;

final class EvaluationMigrator extends AbstractMigrator
{
    private const MAX_DIAGNOSTIC_SAMPLES = 20;

    public function getName(): string
    {
        return 'evaluations';
    }

    /** @return list<class-string<MigratorInterface>> */
    public function getDependencies(): array
    {
        return [
            MatiereMigrator::class,
            ApcRessourceMigrator::class,
            ApcSaeMigrator::class,
            AnneeUniversitaireMigrator::class,
            PersonnelMigrator::class,
        ];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = $failed = $processed = 0;
        $messages = [];
        $diagnostics = [
            'typeMatiere' => 0,
            'anneeUniversitaire' => 0,
            'semestre' => 0,
            'enseignement' => 0,
        ];
        $sampleCount = 0;
        // Les années passées ne sont reprises qu'en moyennes, avec les scolarités.
        $excludedHistoricalEvaluations = (int) $this->source->fetchOne(<<<'SQL'
SELECT COUNT(*)
FROM evaluation e
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
  AND NOT EXISTS (SELECT 1 FROM annee_universitaire au WHERE au.id = e.annee_universitaire_id AND au.annee = 2026)
SQL);

        $sql = <<<'SQL'
SELECT
    e.id,
    e.personnel_auteur_id,
    e.annee_universitaire_id,
    e.semestre_id,
    e.parent_id,
    e.type_groupe_id,
    e.type_matiere,
    e.id_matiere,
    e.date_evaluation,
    e.visible,
    e.modifiable,
    e.coefficient,
    e.commentaire,
    e.libelle
FROM evaluation e
INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id AND au.annee = 2026
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
ORDER BY e.id
SQL;

        foreach ($this->source->executeQuery($sql)->iterateAssociative() as $row) {
            try {
                $enseignementType = $this->mapEnseignementType((string) $row['type_matiere']);
                if (null === $enseignementType) {
                    ++$skipped;
                    ++$diagnostics['typeMatiere'];
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $uuid = IdentifiantV3::uuid('evaluation', (int) $row['id']);
                $anneeUniversitaire = null !== $row['annee_universitaire_id']
                    ? $this->entityManager->getRepository(StructureAnneeUniversitaire::class)
                        ->findOneBy(['oldId' => (int) $row['annee_universitaire_id']])
                    : null;

                if (null === $anneeUniversitaire) {
                    ++$skipped;
                    ++$diagnostics['anneeUniversitaire'];
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Evaluation V3 #%s ignorée: année universitaire #%s non résolue.',
                        $row['id'],
                        $row['annee_universitaire_id'] ?? 'NULL',
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $semestre = $this->findSnapshotSemestre((int) $row['semestre_id'], $anneeUniversitaire);
                if (null === $semestre) {
                    ++$skipped;
                    ++$diagnostics['semestre'];
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Evaluation V3 #%s ignorée: semestre V3 #%s non résolu dans le snapshot de l\'année #%s.',
                        $row['id'],
                        $row['semestre_id'],
                        $row['annee_universitaire_id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $enseignement = $this->findSnapshotEnseignement((int) $row['id_matiere'], $semestre, $enseignementType);
                if (null === $enseignement) {
                    ++$skipped;
                    ++$diagnostics['enseignement'];
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Evaluation V3 #%s ignorée: enseignement %s V3 #%s non résolu dans le semestre snapshot.',
                        $row['id'],
                        $row['type_matiere'],
                        $row['id_matiere'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $evaluation = $this->entityManager->getRepository(ScolEvaluation::class)
                    ->findOneBy(['uuid' => $uuid]);
                $isNew = null === $evaluation;
                $evaluation ??= new ScolEvaluation();

                $evaluation->setUuid($uuid);
                $evaluation
                    ->setLibelle($row['libelle'] ?: sprintf('Evaluation #%s', $row['id']))
                    ->setCommentaire($row['commentaire'] ?: null)
                    ->setCoeff(null !== $row['coefficient'] ? (float) $row['coefficient'] : null)
                    ->setDate(null !== $row['date_evaluation'] ? new \DateTime((string) $row['date_evaluation']) : null)
                    ->setVisible((bool) $row['visible'])
                    ->setModifiable((bool) $row['modifiable'])
                    ->setTypeGroupe($this->mapTypeGroupe($row['type_groupe'] ?? null))
                    ->setAnneeUniversitaire($anneeUniversitaire)
                    ->setSemestre($semestre)
                    ->setEnseignement($enseignement)
                    ->setLegacyContext(null)
                    ->setEtat((bool) $row['visible'] ? EtatEvaluationEnum::ETAT_PUBLIEE : EtatEvaluationEnum::ETAT_INITIALISEE);

                if (null !== $row['personnel_auteur_id']) {
                    $auteur = $this->entityManager->getRepository(Personnel::class)
                        ->findOneBy(['oldId' => (int) $row['personnel_auteur_id']]);
                    if (null !== $auteur) {
                        $evaluation->addPersonnelAutorise($auteur);
                    }
                }

                if ($isNew) {
                    $this->entityManager->persist($evaluation);
                    ++$created;
                } else {
                    ++$updated;
                }
            } catch (\Throwable $e) {
                ++$failed;
                $this->addSample($messages, $sampleCount, sprintf(
                    'Evaluation V3 #%s: %s',
                    $row['id'],
                    $e->getMessage(),
                ));
            }

            ++$processed;
            $this->flushBatch($context, $processed);
        }

        $this->flushAndClear($context);

        $parentSql = <<<'SQL'
SELECT e.id, parent.id AS parent_id
FROM evaluation e
INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id AND au.annee = 2026
INNER JOIN evaluation parent ON parent.id = e.parent_id
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
SQL;

        foreach ($this->source->executeQuery($parentSql)->iterateAssociative() as $row) {
            try {
                $evaluation = $this->entityManager->getRepository(ScolEvaluation::class)
                    ->findOneBy(['uuid' => IdentifiantV3::uuid('evaluation', (int) $row['id'])]);
                $parent = $this->entityManager->getRepository(ScolEvaluation::class)
                    ->findOneBy(['uuid' => IdentifiantV3::uuid('evaluation', (int) $row['parent_id'])]);

                if (null !== $evaluation && null !== $parent) {
                    $evaluation->setParent($parent);
                }
            } catch (\Throwable) {
                // Une relation parent invalide ne doit pas bloquer les évaluations déjà migrées.
            }
        }

        $this->flushAndClear($context);

        if (array_sum($diagnostics) > 0) {
            $messages[] = sprintf(
                'Résumé évaluations non migrées: types non supportés=%d, années universitaires=%d, semestres=%d, enseignements=%d.',
                $diagnostics['typeMatiere'],
                $diagnostics['anneeUniversitaire'],
                $diagnostics['semestre'],
                $diagnostics['enseignement'],
            );
        }

        if ($excludedHistoricalEvaluations > 0) {
            $messages[] = sprintf(
                'Évaluations antérieures à 2026 non reprises (moyennes conservées avec les scolarités): %d.',
                $excludedHistoricalEvaluations,
            );
        }

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }

    private function findSnapshotSemestre(int $oldId, StructureAnneeUniversitaire $anneeUniversitaire): ?StructureSemestre
    {
        return $this->entityManager->createQueryBuilder()
            ->select('sem')
            ->from(StructureSemestre::class, 'sem')
            ->innerJoin('sem.annee', 'an')
            ->innerJoin('an.pn', 'pn')
            ->andWhere('sem.oldId = :oldId')
            ->andWhere('pn.anneeUniversitaire = :anneeUniversitaire')
            ->setParameter('oldId', $oldId)
            ->setParameter('anneeUniversitaire', $anneeUniversitaire)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function findSnapshotEnseignement(
        int $oldId,
        StructureSemestre $semestre,
        TypeEnseignementEnum $type,
    ): ?ScolEnseignement {
        return $this->entityManager->createQueryBuilder()
            ->select('ens')
            ->from(ScolEnseignement::class, 'ens')
            ->innerJoin('ens.enseignementUes', 'ensUe')
            ->innerJoin('ensUe.ue', 'ue')
            ->andWhere('ens.oldId = :oldId')
            ->andWhere('ens.type = :type')
            ->andWhere('ue.semestre = :semestre')
            ->setParameter('oldId', $oldId)
            ->setParameter('type', $type)
            ->setParameter('semestre', $semestre)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function mapTypeGroupe(?string $type): ?TypeGroupeEnum
    {
        if (null === $type || '' === trim($type)) {
            return null;
        }

        return match (strtoupper(trim($type))) {
            'CM' => TypeGroupeEnum::TYPE_GROUPE_CM,
            'TD' => TypeGroupeEnum::TYPE_GROUPE_TD,
            'TP' => TypeGroupeEnum::TYPE_GROUPE_TP,
            'SPECIAL', 'SPÉCIAL' => TypeGroupeEnum::TYPE_GROUPE_SPECIAL,
            'AUTRE' => TypeGroupeEnum::TYPE_GROUPE_AUTRE,
            default => TypeGroupeEnum::TYPE_GROUPE_AUTRE,
        };
    }

    private function mapEnseignementType(string $type): ?TypeEnseignementEnum
    {
        return match ($type) {
            'matiere' => TypeEnseignementEnum::TYPE_MATIERE,
            'ressource' => TypeEnseignementEnum::TYPE_RESSOURCE,
            'sae' => TypeEnseignementEnum::TYPE_SAE,
            default => null,
        };
    }

    /** @param list<string> $messages */
    private function addSample(array &$messages, int &$sampleCount, string $message): void
    {
        if ($sampleCount >= self::MAX_DIAGNOSTIC_SAMPLES) {
            return;
        }

        $messages[] = $message;
        ++$sampleCount;
    }
}

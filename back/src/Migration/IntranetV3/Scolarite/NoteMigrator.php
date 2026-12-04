<?php

namespace App\Migration\IntranetV3\Scolarite;

use App\Entity\Etudiant\EtudiantNote;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Users\Etudiant;
use App\Migration\IntranetV3\IdentifiantV3;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\Contract\MigratorInterface;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;

final class NoteMigrator extends AbstractMigrator
{
    private const MAX_DIAGNOSTIC_SAMPLES = 20;
    private const SOURCE_PAGE_SIZE = 2000;

    public function getName(): string
    {
        return 'notes';
    }

    /** @return list<class-string<MigratorInterface>> */
    public function getDependencies(): array
    {
        return [EvaluationMigrator::class, ScolariteMigrator::class];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = $failed = $processed = 0;
        $messages = [];
        $diagnostics = [
            'evaluation' => 0,
            'etudiant' => 0,
            'scolarite' => 0,
        ];
        $partial = [
            'scolariteSemestre' => 0,
        ];
        $sourceEligible = (int) $this->source->fetchOne(<<<'SQL'
SELECT COUNT(*)
FROM note n
INNER JOIN evaluation e ON e.id = n.evaluation_id
INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id AND au.annee = 2026
INNER JOIN etudiant etu ON etu.id = n.etudiant_id
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
  AND etu.annee_sortie = 0
SQL);
        $excludedFormerStudents = (int) $this->source->fetchOne(<<<'SQL'
SELECT COUNT(*)
FROM note n
INNER JOIN evaluation e ON e.id = n.evaluation_id
INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id AND au.annee = 2026
INNER JOIN etudiant etu ON etu.id = n.etudiant_id
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
  AND etu.annee_sortie <> 0
SQL);
        // Les années passées ne sont reprises qu'en moyennes, avec les scolarités.
        $excludedPastYears = (int) $this->source->fetchOne(<<<'SQL'
SELECT COUNT(*)
FROM note n
INNER JOIN evaluation e ON e.id = n.evaluation_id
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
  AND NOT EXISTS (SELECT 1 FROM annee_universitaire au WHERE au.id = e.annee_universitaire_id AND au.annee = 2026)
SQL);
        $sampleCount = 0;

        // Do not stream the whole note table through one PDO result set.
        // With MySQL/PDO the driver may buffer the complete result (~500k rows)
        // before iterateAssociative() can yield the first row. Keyset pagination
        // keeps the source result bounded without OFFSET degradation.
        $lastId = 0;

        do {
            $sql = <<<'SQL'
SELECT
    n.id,
    n.etudiant_id,
    n.evaluation_id,
    n.note,
    n.commentaire,
    n.absence_justifie
FROM note n
INNER JOIN evaluation e ON e.id = n.evaluation_id
INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id AND au.annee = 2026
INNER JOIN etudiant etu ON etu.id = n.etudiant_id
WHERE e.type_matiere IN ('matiere', 'ressource', 'sae')
  AND etu.annee_sortie = 0
  AND n.id > :last_id
ORDER BY n.id
LIMIT :page_size
SQL;

            $pageCount = 0;
            $result = $this->source->executeQuery($sql, [
                'last_id' => $lastId,
                'page_size' => self::SOURCE_PAGE_SIZE,
            ], [
                'last_id' => \Doctrine\DBAL\ParameterType::INTEGER,
                'page_size' => \Doctrine\DBAL\ParameterType::INTEGER,
            ]);

            foreach ($result->iterateAssociative() as $row) {
                ++$pageCount;
                $lastId = (int) $row['id'];
            try {
                $evaluation = $this->entityManager->getRepository(ScolEvaluation::class)
                    ->findOneBy(['uuid' => IdentifiantV3::uuid('evaluation', (int) $row['evaluation_id'])]);

                if (null === $evaluation) {
                    ++$skipped;
                    ++$diagnostics['evaluation'];
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Note V3 #%s ignorée: évaluation V3 #%s non résolue.',
                        $row['id'],
                        $row['evaluation_id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $etudiant = $this->entityManager->getRepository(Etudiant::class)
                    ->findOneBy(['oldId' => (int) $row['etudiant_id']]);

                if (null === $etudiant) {
                    ++$skipped;
                    ++$diagnostics['etudiant'];
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Note V3 #%s ignorée: étudiant V3 #%s non résolu.',
                        $row['id'],
                        $row['etudiant_id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $anneeUniversitaire = $evaluation->getAnneeUniversitaire();
                $semestre = $evaluation->getSemestre();

                $scolarite = null !== $anneeUniversitaire
                    ? $this->entityManager->getRepository(EtudiantScolarite::class)->findOneBy([
                        'etudiant' => $etudiant,
                        'anneeUniversitaire' => $anneeUniversitaire,
                    ])
                    : null;

                if (null === $scolarite) {
                    ++$skipped;
                    ++$diagnostics['scolarite'];
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Note V3 #%s ignorée: scolarité annuelle de l\'étudiant non résolue.',
                        $row['id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $scolariteSemestre = null !== $semestre
                    ? $this->entityManager->getRepository(EtudiantScolariteSemestre::class)->findOneBy([
                        'scolarite' => $scolarite,
                        'semestre' => $semestre,
                    ])
                    : null;

                if (null === $scolariteSemestre) {
                    ++$partial['scolariteSemestre'];
                    ++$skipped;
                    ++$processed;
                    $this->addSample($messages, $sampleCount, sprintf('Note V3 #%s non importée : inscription semestrielle non résolue.', $row['id']));
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $note = $this->entityManager->getRepository(EtudiantNote::class)->findOneBy([
                    'evaluation' => $evaluation,
                    'scolariteSemestre' => $scolariteSemestre,
                ]);
                $isNew = null === $note;
                $note ??= new EtudiantNote();

                $note
                    ->setUuid(IdentifiantV3::uuid('note', (int) $row['id']))
                    ->setEvaluation($evaluation)
                    ->setScolariteSemestre($scolariteSemestre)
                    ->setCommentaire($row['commentaire'] ?: null)
                    ->setPubliee($evaluation->isVisible());

                $noteValue = null !== $row['note'] ? (float) $row['note'] : null;

                if ((bool) $row['absence_justifie']) {
                    $note->setPresenceStatut(EtudiantNote::STATUT_ABSENT_JUSTIFIE);
                    if (null !== $noteValue && $noteValue >= -0.01 && $noteValue <= 20) {
                        $note->setNote($noteValue);
                    } else {
                        $note->setNote(-0.01);
                    }
                } elseif (null !== $noteValue && $noteValue < 0) {
                    $note
                        ->setPresenceStatut(EtudiantNote::STATUT_ABSENT_INJUSTIFIE)
                        ->setNote(0.0);
                } else {
                    $note->setPresenceStatut(EtudiantNote::STATUT_PRESENT);
                    if (null !== $noteValue && $noteValue >= 0 && $noteValue <= 20) {
                        $note->setNote($noteValue);
                    }
                }

                if ($isNew) {
                    $this->entityManager->persist($note);
                    ++$created;
                } else {
                    ++$updated;
                }
            } catch (\Throwable $e) {
                ++$failed;
                $this->addSample($messages, $sampleCount, sprintf(
                    'Note V3 #%s: %s',
                    $row['id'],
                    $e->getMessage(),
                ));
            }

                ++$processed;
                $this->flushBatch($context, $processed);
            }

            $result->free();
            // flushBatch already bounds the ORM UnitOfWork; this additionally
            // releases the PDO page before asking the source for the next one.
            gc_collect_cycles();
        } while ($pageCount === self::SOURCE_PAGE_SIZE);

        $this->flushAndClear($context);

        if (array_sum($diagnostics) > 0) {
            $messages[] = sprintf(
                'Résumé notes non migrées: évaluations=%d, étudiants=%d, scolarités annuelles=%d.',
                $diagnostics['evaluation'],
                $diagnostics['etudiant'],
                $diagnostics['scolarite'],
            );
        }

        $accounted = $created + $updated + $skipped + $failed;
        if ($accounted !== $sourceEligible) {
            $messages[] = sprintf(
                'ALERTE comptage notes: source éligible=%d, comptabilisées=%d (created=%d, updated=%d, skipped=%d, failed=%d).',
                $sourceEligible,
                $accounted,
                $created,
                $updated,
                $skipped,
                $failed,
            );
        } else {
            $messages[] = sprintf('Contrôle notes: %d/%d lignes source comptabilisées.', $accounted, $sourceEligible);
        }

        if ($excludedFormerStudents > 0) {
            $messages[] = sprintf(
                'Notes 2026 volontairement exclues pour les étudiants sortis (annee_sortie != 0): %d.',
                $excludedFormerStudents,
            );
        }

        if ($partial['scolariteSemestre'] > 0) {
            $messages[] = sprintf(
                'Notes écartées faute de rattachement semestriel: %d (aucune note créée sans inscription semestrielle).',
                $partial['scolariteSemestre'],
            );
        }

        if ($excludedPastYears > 0) {
            $messages[] = sprintf('Notes antérieures à 2026 non reprises (moyennes conservées avec les scolarités): %d.', $excludedPastYears);
        }

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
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

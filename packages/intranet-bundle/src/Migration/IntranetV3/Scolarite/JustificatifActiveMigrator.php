<?php

namespace IntranetBundle\Migration\IntranetV3\Scolarite;

use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Users\Etudiant;
use App\Migration\IntranetV3\IdentifiantV3;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\Contract\MigratorInterface;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use IntranetBundle\Enum\EtatJustificatifEnum;

final class JustificatifActiveMigrator extends AbstractMigrator
{
    private const MAX_DIAGNOSTIC_SAMPLES = 20;

    public function getName(): string
    {
        return 'justificatifs-actifs';
    }

    /** @return list<class-string<MigratorInterface>> */
    public function getDependencies(): array
    {
        return [AbsenceActiveMigrator::class];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = $failed = $processed = 0;
        $messages = [];
        $sampleCount = 0;
        $linkedAbsences = 0;
        $diagnostics = [
            'etudiant' => 0,
            'scolariteSemestre' => 0,
        ];

        // Comme les notes, les justificatifs des étudiants sortis ne sont pas repris.
        $excludedFormerStudents = (int) $this->source->fetchOne(<<<'SQL'
SELECT COUNT(*)
FROM absence_justificatif x
INNER JOIN annee_universitaire au ON au.id = x.annee_universitaire_id AND au.annee = 2026
INNER JOIN etudiant etu ON etu.id = x.etudiant_id
WHERE etu.annee_sortie <> 0
SQL);

        $sql = <<<'SQL'
SELECT
    j.id,
    j.date_heure_debut,
    j.date_heure_fin,
    j.motif,
    j.etat,
    j.etudiant_id,
    j.fichier_name,
    j.annee_universitaire_id,
    j.semestre_id
FROM absence_justificatif j
INNER JOIN annee_universitaire au ON au.id = j.annee_universitaire_id
INNER JOIN etudiant etu ON etu.id = j.etudiant_id
WHERE au.annee = 2026
  AND etu.annee_sortie = 0
ORDER BY j.id
SQL;

        foreach ($this->source->executeQuery($sql)->iterateAssociative() as $row) {
            try {
                $etudiant = $this->entityManager->getRepository(Etudiant::class)
                    ->findOneBy(['oldId' => (int) $row['etudiant_id']]);
                if (null === $etudiant) {
                    ++$skipped;
                    ++$diagnostics['etudiant'];
                    $this->addSample($messages, $sampleCount, sprintf('Justificatif V3 #%s ignoré: étudiant non résolu.', $row['id']));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $scolariteSemestre = $this->findScolariteSemestre(
                    $etudiant,
                    (int) $row['annee_universitaire_id'],
                    (int) $row['semestre_id'],
                );
                if (null === $scolariteSemestre) {
                    ++$skipped;
                    ++$diagnostics['scolariteSemestre'];
                    $this->addSample($messages, $sampleCount, sprintf('Justificatif V3 #%s ignoré: scolarité semestrielle active non résolue.', $row['id']));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $uuid = IdentifiantV3::uuid('absence_justificatif', (int) $row['id']);
                $justificatif = $this->entityManager->getRepository(EtudiantAbsenceJustificatif::class)
                    ->findOneBy(['uuid' => $uuid]);
                $isNew = null === $justificatif;
                $justificatif ??= new EtudiantAbsenceJustificatif();
                $justificatif->setUuid($uuid);

                $debut = new \DateTime((string) $row['date_heure_debut']);
                $fin = new \DateTime((string) $row['date_heure_fin']);
                $justificatif->setDebut($debut);
                $justificatif->setFin($fin);
                $justificatif
                    ->setMotif($row['motif'] ?: null)
                    ->setEtat($this->mapEtat((string) $row['etat']))
                    ->setScolariteSemestre($scolariteSemestre);
                $justificatif->setFichier($row['fichier_name'] ?: null);

                if ($isNew) {
                    $this->entityManager->persist($justificatif);
                    ++$created;
                } else {
                    ++$updated;
                }

                foreach ($this->entityManager->getRepository(EtudiantAbsence::class)->findBy([
                    'scolariteSemestre' => $scolariteSemestre,
                ]) as $absence) {
                    $event = $absence->getEvent();
                    if (null !== $event?->getDate() && null !== $event->getDebut()) {
                        $eventDebut = $this->combineDateTime($event->getDate(), $event->getDebut());
                        $eventFin = null !== $event->getFin()
                            ? $this->combineDateTime($event->getDate(), $event->getFin())
                            : clone $eventDebut;
                    } elseif (null !== $absence->getDateReference()) {
                        // Source V3 sans EDT : conserver les justificatifs grâce
                        // à l'instant réel de l'absence, sans événement inventé.
                        $eventDebut = \DateTime::createFromInterface($absence->getDateReference());
                        $eventFin = clone $eventDebut;
                    } else {
                        continue;
                    }

                    if ($justificatif->couvre($eventDebut, $eventFin)) {
                        if ($absence->getAbsenceJustificatif() !== $justificatif) {
                            $absence->setAbsenceJustificatif($justificatif);
                            // La date de justification V3 appartient à l'absence ;
                            // ne pas la remplacer par la fin de période du justificatif.
                            ++$linkedAbsences;
                        }
                    }
                }
            } catch (\Throwable $e) {
                ++$failed;
                $this->addSample($messages, $sampleCount, sprintf('Justificatif V3 #%s: %s', $row['id'], $e->getMessage()));
            }

            ++$processed;
            $this->flushBatch($context, $processed);
        }

        $this->flushAndClear($context);

        if (0 === $processed) {
            $messages[] = 'Aucun justificatif V3 trouvé pour 2026-2027. Répartition V3: '.$this->sourceYearDistribution();
        }

        if (array_sum($diagnostics) > 0) {
            $messages[] = sprintf(
                'Résumé justificatifs actifs non migrés: étudiants=%d, scolarités semestrielles=%d.',
                $diagnostics['etudiant'],
                $diagnostics['scolariteSemestre'],
            );
        }
        $messages[] = sprintf('Absences actives rattachées à un justificatif: %d.', $linkedAbsences);
        if ($excludedFormerStudents > 0) {
            $messages[] = sprintf('Justificatifs 2026 volontairement exclus pour les étudiants sortis (annee_sortie != 0): %d.', $excludedFormerStudents);
        }

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }

    private function mapEtat(string $etat): EtatJustificatifEnum
    {
        return match (strtoupper($etat)) {
            'A' => EtatJustificatifEnum::VALIDE,
            'R' => EtatJustificatifEnum::REFUSE,
            default => EtatJustificatifEnum::EN_ATTENTE,
        };
    }

    private function findScolariteSemestre(Etudiant $etudiant, int $anneeOldId, int $semestreOldId): ?EtudiantScolariteSemestre
    {
        return $this->entityManager->createQueryBuilder()
            ->select('ss')
            ->from(EtudiantScolariteSemestre::class, 'ss')
            ->innerJoin('ss.scolarite', 'sc')
            ->innerJoin('sc.anneeUniversitaire', 'au')
            ->innerJoin('ss.semestre', 'sem')
            ->andWhere('sc.etudiant = :etudiant')
            ->andWhere('au.oldId = :anneeOldId')
            ->andWhere('sem.oldId = :semestreOldId')
            ->setParameter('etudiant', $etudiant)
            ->setParameter('anneeOldId', $anneeOldId)
            ->setParameter('semestreOldId', $semestreOldId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function combineDateTime(\DateTimeInterface $date, \DateTimeInterface $time): \DateTime
    {
        return new \DateTime($date->format('Y-m-d') . ' ' . $time->format('H:i:s'));
    }

    private function sourceYearDistribution(): string
    {
        $rows = $this->source->fetchAllAssociative(<<<'SQL'
SELECT au.annee, COUNT(*) AS total
FROM absence_justificatif j
INNER JOIN annee_universitaire au ON au.id = j.annee_universitaire_id
GROUP BY au.annee
ORDER BY au.annee
SQL);

        if ([] === $rows) {
            return 'aucun justificatif dans la table source';
        }

        return implode(', ', array_map(
            static fn (array $row): string => sprintf('%s=%d', $row['annee'], $row['total']),
            $rows,
        ));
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

<?php

namespace IntranetBundle\Migration\IntranetV3\Scolarite;

use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Personnel;
use App\Enum\TypeEnseignementEnum;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\Apc\ApcRelationMigrator;
use App\Migration\IntranetV3\Contract\MigratorInterface;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use App\Migration\IntranetV3\Structure\AnneeUniversitaireMigrator;
use App\Migration\IntranetV3\Users\PersonnelMigrator;
use App\Migration\IntranetV3\Scolarite\CumulPrevisionnelV3;
use IntranetBundle\Entity\Previsionnel\Previsionnel;

final class PrevisionnelMigrator extends AbstractMigrator
{
    private const MAX_DIAGNOSTIC_SAMPLES = 20;

    public function getName(): string
    {
        return 'previsionnels-actifs';
    }

    /** @return list<class-string<MigratorInterface>> */
    public function getDependencies(): array
    {
        return [
            ApcRelationMigrator::class,
            PersonnelMigrator::class,
            AnneeUniversitaireMigrator::class,
        ];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = $failed = $processed = 0;
        $messages = [];
        $sampleCount = 0;
        $diagnostics = [
            'personnel' => 0,
            'annee' => 0,
            'enseignement' => 0,
            'enseignementAmbigu' => 0,
            'type' => 0,
        ];

        $sql = <<<'SQL'
SELECT
    p.id,
    p.personnel_id,
    p.annee,
    p.referent,
    p.nb_hcm,
    p.nb_htd,
    p.nb_htp,
    p.nb_gr_cm,
    p.nb_gr_td,
    p.nb_gr_tp,
    p.type_matiere,
    p.id_matiere
FROM previsionnel p
INNER JOIN annee_universitaire au ON au.annee = p.annee
WHERE au.annee = 2026
ORDER BY p.id
SQL;

        // La V3 additionne les lignes d'un même enseignant sur un même
        // enseignement ; la V4 n'en a qu'une, qui doit porter leur cumul.
        $sourceRows = $this->source->fetchAllAssociative($sql);
        $sourceEligible = count($sourceRows);
        $grouped = [];
        $mergedRows = 0;
        foreach ($sourceRows as $row) {
            $grouped[implode('|', [
                (int) $row['personnel_id'],
                (int) $row['annee'],
                (string) $row['type_matiere'],
                (int) $row['id_matiere'],
            ])][] = $row;
        }
        unset($sourceRows);

        foreach ($grouped as $lignes) {
            $row = $lignes[0];
            $count = count($lignes);

            try {
                $personnel = $this->entityManager->getRepository(Personnel::class)
                    ->findOneBy(['oldId' => (int) $row['personnel_id']]);
                if (null === $personnel) {
                    $skipped += $count;
                    ++$diagnostics['personnel'];
                    $this->sample($messages, $sampleCount, sprintf('Prévisionnel V3 #%s ignoré: personnel #%s non résolu.', $row['id'], $row['personnel_id']));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $anneeUniversitaire = $this->entityManager->getRepository(StructureAnneeUniversitaire::class)
                    ->findOneBy(['annee' => 2026]);
                if (null === $anneeUniversitaire) {
                    $skipped += $count;
                    ++$diagnostics['annee'];
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $type = TypeEnseignementEnum::tryFrom(strtolower((string) $row['type_matiere']));
                if (null === $type) {
                    $skipped += $count;
                    ++$diagnostics['type'];
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $enseignements = $this->findActiveTeachings((int) $row['id_matiere'], $type, $anneeUniversitaire);
                if ([] === $enseignements) {
                    $skipped += $count;
                    ++$diagnostics['enseignement'];
                    $this->sample($messages, $sampleCount, sprintf(
                        'Prévisionnel V3 #%s ignoré: enseignement %s #%s non résolu dans l’année active.',
                        $row['id'],
                        $type->value,
                        $row['id_matiere'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                if (1 !== count($enseignements)) {
                    $skipped += $count;
                    ++$diagnostics['enseignementAmbigu'];
                    $this->sample($messages, $sampleCount, sprintf(
                        'Prévisionnel V3 #%s ignoré: enseignement %s #%s correspond à %d snapshots actifs.',
                        $row['id'],
                        $type->value,
                        $row['id_matiere'],
                        count($enseignements),
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $enseignement = $enseignements[0];
                $entity = $this->entityManager->getRepository(Previsionnel::class)->findOneBy([
                    'personnel' => $personnel,
                    'anneeUniversitaire' => $anneeUniversitaire,
                    'enseignement' => $enseignement,
                ]);
                $isNew = null === $entity;
                $entity ??= new Previsionnel();

                $cumul = CumulPrevisionnelV3::cumuler($lignes);
                $entity
                    ->setPersonnel($personnel)
                    ->setAnneeUniversitaire($anneeUniversitaire)
                    ->setEnseignement($enseignement)
                    ->setReferent($cumul['referent'])
                    ->setHeures($cumul['heures'])
                    ->setGroupes($cumul['groupes']);

                if ($isNew) {
                    $this->entityManager->persist($entity);
                    ++$created;
                } else {
                    ++$updated;
                }
                // Les lignes suivantes complètent la même affectation.
                $updated += $count - 1;
                $mergedRows += $count - 1;
            } catch (\Throwable $e) {
                $failed += $count;
                $this->sample($messages, $sampleCount, sprintf('Prévisionnel V3 #%s: %s', $row['id'], $e->getMessage()));
            }

            ++$processed;
            $this->flushBatch($context, $processed);
        }

        $this->flushAndClear($context);

        $messages[] = sprintf(
            'Prévisionnels V3 2026-2027 : lignes source=%d, lignes cumulées dans une affectation existante=%d.',
            $sourceEligible,
            $mergedRows,
        );
        if ($created + $updated + $skipped + $failed !== $sourceEligible) {
            $messages[] = sprintf(
                'ALERTE : prévisionnels comptabilisés=%d / source=%d.',
                $created + $updated + $skipped + $failed,
                $sourceEligible,
            );
        }

        if (array_sum($diagnostics) > 0) {
            $messages[] = sprintf(
                'Résumé prévisionnels actifs non migrés: personnels=%d, années=%d, enseignements=%d, enseignements ambigus=%d, types=%d.',
                $diagnostics['personnel'],
                $diagnostics['annee'],
                $diagnostics['enseignement'],
                $diagnostics['enseignementAmbigu'],
                $diagnostics['type'],
            );
        }

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }

    /** @return list<ScolEnseignement> */
    private function findActiveTeachings(
        int $oldId,
        TypeEnseignementEnum $type,
        StructureAnneeUniversitaire $anneeUniversitaire,
    ): array {
        return $this->entityManager->createQueryBuilder()
            ->select('DISTINCT e')
            ->from(ScolEnseignement::class, 'e')
            ->innerJoin('e.enseignementUes', 'eu')
            ->innerJoin('eu.ue', 'ue')
            ->innerJoin('ue.semestre', 's')
            ->innerJoin('s.annee', 'a')
            ->innerJoin('a.pn', 'pn')
            ->andWhere('e.oldId = :oldId')
            ->andWhere('e.type = :type')
            ->andWhere('pn.anneeUniversitaire = :anneeUniversitaire')
            ->setParameter('oldId', $oldId)
            ->setParameter('type', $type)
            ->setParameter('anneeUniversitaire', $anneeUniversitaire)
            ->getQuery()
            ->getResult();
    }

    /** @param list<string> $messages */
    private function sample(array &$messages, int &$sampleCount, string $message): void
    {
        if ($sampleCount >= self::MAX_DIAGNOSTIC_SAMPLES) {
            return;
        }

        $messages[] = $message;
        ++$sampleCount;
    }
}

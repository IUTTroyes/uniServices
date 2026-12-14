<?php

namespace App\Migration\IntranetV3\Scolarite;

use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Etudiant;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\Contract\MigratorInterface;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use IntranetBundle\Commission\Service\CommissionWriteContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ScolariteDetailsMigrator extends AbstractMigrator
{
    private const MAX_DIAGNOSTIC_SAMPLES = 20;

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.copy_connection')]
        Connection $source,
        EntityManagerInterface $entityManager,
        // Absent (null) sans IntranetBundle : aucun garde de commission à lever.
        private readonly ?CommissionWriteContext $resultsWriteContext = null,
    ) {
        parent::__construct($source, $entityManager);
    }

    /**
     * La reprise V3 renseigne moyenne, rang et décision, réservés en V4 à la
     * validation en sous-commission : l'écriture est autorisée le temps du flush.
     */
    protected function flush(MigrationContext $context): void
    {
        $this->resultsWriteContext
            ? $this->resultsWriteContext->run(fn () => parent::flush($context))
            : parent::flush($context);
    }

    public function getName(): string
    {
        return 'scolarite-details';
    }

    /** @return list<class-string<MigratorInterface>> */
    public function getDependencies(): array
    {
        return [ScolariteMigrator::class];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $processed = 0;
        $messages = [];
        $sampleCount = 0;
        $propositionsNonMigrees = 0;
        $propositionsMigrees = 0;

        $sql = <<<'SQL'
SELECT
    sc.id,
    sc.etudiant_id,
    sc.semestre_id,
    sc.annee_universitaire_id,
    a.diplome_id,
    sc.decision,
    sc.proposition,
    sc.moyennes_matieres,
    sc.moyennes_ues,
    sc.rang
FROM (
    SELECT original.*,
           ROW_NUMBER() OVER (
               PARTITION BY original.etudiant_id, original.annee_universitaire_id, original.semestre_id
               ORDER BY original.id DESC
           ) AS source_rank
    FROM scolarite original
) sc
INNER JOIN semestre s ON s.id = sc.semestre_id
INNER JOIN annee a ON a.id = s.annee_id
WHERE sc.source_rank = 1
ORDER BY sc.id
SQL;

        $libelles = new LibellesMoyennesV3($this->source);
        $etudiantRepository = $this->entityManager->getRepository(Etudiant::class);
        $anneeUniversitaireRepository = $this->entityManager->getRepository(StructureAnneeUniversitaire::class);
        $diplomeRepository = $this->entityManager->getRepository(StructureDiplome::class);
        $pnRepository = $this->entityManager->getRepository(StructurePn::class);

        foreach ($this->source->executeQuery($sql)->iterateAssociative() as $row) {
            try {
                if (null === $row['annee_universitaire_id']) {
                    ++$skipped;
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $etudiant = $etudiantRepository->findOneBy(['oldId' => (int) $row['etudiant_id']]);
                $anneeUniversitaire = $anneeUniversitaireRepository->findOneBy(['oldId' => (int) $row['annee_universitaire_id']]);
                $diplome = $diplomeRepository->findOneBy(['oldId' => (int) $row['diplome_id']]);

                if (null === $etudiant || null === $anneeUniversitaire || null === $diplome) {
                    ++$skipped;
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Scolarite V3 #%s ignorée: étudiant, année universitaire ou diplôme non résolu.',
                        $row['id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $isNativeV4Year = 2026 === $anneeUniversitaire->getAnnee();
                $pn = $isNativeV4Year ? $pnRepository->findOneBy([
                    'diplome' => $diplome,
                    'anneeUniversitaire' => $anneeUniversitaire,
                ]) : null;
                $semestre = null !== $pn ? $this->findSnapshotSemestre((int) $row['semestre_id'], $pn) : null;

                if ($isNativeV4Year && (null === $pn || null === $semestre)) {
                    ++$skipped;
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Scolarite V3 #%s ignorée: structure 2026-2027 non résolue.',
                        $row['id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                $scolarite = $this->entityManager->getRepository(\App\Entity\Etudiant\EtudiantScolarite::class)
                    ->findOneBy(['etudiant' => $etudiant, 'anneeUniversitaire' => $anneeUniversitaire]);
                $scolariteSemestre = null;
                if (null !== $scolarite) {
                    foreach ($scolarite->getScolariteSemestre() as $candidate) {
                        if (null !== $semestre && $candidate->getSemestre()?->getId() === $semestre->getId()) {
                            $scolariteSemestre = $candidate;
                            break;
                        }
                        if (null === $semestre && (int) ($candidate->getLegacyContext()['semestre']['oldId'] ?? 0) === (int) $row['semestre_id']) {
                            $scolariteSemestre = $candidate;
                            break;
                        }
                    }
                }

                if (null === $scolariteSemestre) {
                    ++$skipped;
                    $this->addSample($messages, $sampleCount, sprintf(
                        'Scolarite V3 #%s ignorée: scolarité semestrielle cible non résolue.',
                        $row['id'],
                    ));
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    continue;
                }

                // Ces résultats précèdent les révisions V4 et restent dans l’historique V3.
                $legacyContext = $scolariteSemestre->getLegacyContext() ?? [];
                $legacyContext['resultatsV3'] = [
                    'decision' => $this->mapDecision($row['decision']),
                    'codeDecision' => $row['decision'],
                    'rang' => null !== $row['rang'] ? (int) $row['rang'] : null,
                    'moyennesMatieres' => $libelles->enseignements($this->decodeLegacyArray($row['moyennes_matieres'])),
                    'moyennesUes' => $libelles->ues($this->decodeLegacyArray($row['moyennes_ues'])),
                ];
                $scolariteSemestre->setLegacyContext($legacyContext);
                $scolariteSemestre->setDecision($this->mapDecision($row['decision']));
                $scolariteSemestre->setRang((int) ($row['rang'] ?? 0) > 0 ? (int) $row['rang'] : null);

                if (null !== $row['proposition'] && '' !== trim((string) $row['proposition'])) {
                    $proposition = null !== $pn ? $this->resolveProposition((string) $row['proposition'], $pn) : null;
                    if (null !== $proposition) {
                        $scolariteSemestre->setProposition($proposition);
                        ++$propositionsMigrees;
                    } elseif (!in_array(strtoupper(trim((string) $row['proposition'])), ['?', 'E.C.', 'EC'], true)) {
                        ++$propositionsNonMigrees;
                        $legacyContext = $scolariteSemestre->getLegacyContext() ?? ['source' => 'intranet-v3'];
                        $legacyContext['proposition'] = (string) $row['proposition'];
                        $scolariteSemestre->setLegacyContext($legacyContext);
                        $this->addSample($messages, $sampleCount, sprintf(
                            'Scolarite V3 #%s: proposition "%s" non résolue vers un semestre du même snapshot.',
                            $row['id'],
                            (string) $row['proposition'],
                        ));
                    }
                }

                ++$updated;
            } catch (\Throwable $e) {
                ++$failed;
                $this->addSample($messages, $sampleCount, sprintf(
                    'Scolarite V3 #%s: %s',
                    $row['id'],
                    $e->getMessage(),
                ));
            }

            ++$processed;
            $this->flushBatch($context, $processed);
        }

        $this->flushAndClear($context);

        if ($propositionsMigrees > 0) {
            $messages[] = sprintf('Propositions V3 résolues vers StructureSemestre: %d.', $propositionsMigrees);
        }

        if ($propositionsNonMigrees > 0) {
            $messages[] = sprintf(
                'Propositions V3 non migrées automatiquement: %d. Valeurs laissées à null car aucun semestre du snapshot ne correspond.',
                $propositionsNonMigrees,
            );
        }

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }

    private function findSnapshotSemestre(int $oldId, StructurePn $pn): ?StructureSemestre
    {
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(StructureSemestre::class, 's')
            ->innerJoin('s.annee', 'a')
            ->andWhere('s.oldId = :oldId')
            ->andWhere('a.pn = :pn')
            ->setParameter('oldId', $oldId)
            ->setParameter('pn', $pn)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function resolveProposition(string $value, StructurePn $pn): ?StructureSemestre
    {
        $normalized = mb_strtoupper(trim($value));
        if ('' === $normalized || in_array($normalized, ['?', 'E.C.', 'EC'], true)) {
            return null;
        }

        foreach ($pn->getAnnees() as $annee) {
            foreach ($annee->getSemestres() as $semestre) {
                if ($normalized === mb_strtoupper(trim((string) $semestre->getLibelle()))) {
                    return $semestre;
                }
            }
        }

        return null;
    }

    private function mapDecision(mixed $decision): ?bool
    {
        return match ((string) $decision) {
            'V', 'VCJ', 'VCA' => true,
            'NV', 'DEF' => false,
            default => null,
        };
    }

    private function decodeLegacyArray(mixed $value): ?array
    {
        if (null === $value || '' === $value) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        $decoded = @unserialize((string) $value, ['allowed_classes' => false]);
        if (is_array($decoded)) {
            return $decoded;
        }

        try {
            $decoded = json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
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

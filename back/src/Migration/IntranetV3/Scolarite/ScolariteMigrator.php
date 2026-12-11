<?php

namespace App\Migration\IntranetV3\Scolarite;

use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Etudiant;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use App\Migration\IntranetV3\Structure\AnneeUniversitaireMigrator;
use App\Migration\IntranetV3\Structure\SemestreMigrator;
use App\Migration\IntranetV3\Users\EtudiantMigrator;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use IntranetBundle\Commission\Service\CommissionWriteContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ScolariteMigrator extends AbstractMigrator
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
        return 'scolarites';
    }

    public function getDependencies(): array
    {
        return [EtudiantMigrator::class, AnneeUniversitaireMigrator::class, SemestreMigrator::class];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = $failed = $processed = 0;
        $messages = [];
        $diagnostics = [
            'etudiant' => 0,
            'anneeUniversitaire' => 0,
            'diplome' => 0,
            'pn' => 0,
            'semestre' => 0,
        ];
        $sampleCount = 0;
        // SQL findOneBy() cannot see a newly persisted annual scolarity until flush().
        // Several V3 semester rows belong to one V4 annual scolarity: reuse the
        // managed object inside each UnitOfWork batch.
        /** @var array<string, EtudiantScolarite> $pendingAnnual */
        $pendingAnnual = [];
        // Collisions V3 sur (étudiant, année universitaire, semestre).
        // Retenir l'id V3 le plus récent avant le calcul des totaux annuels,
        // sinon le SUM des absences compterait deux fois certains semestres.
        $duplicateSemesterRows = (int) $this->source->fetchOne(<<<'SQL'
SELECT COALESCE(SUM(duplicate_count - 1), 0) FROM (
    SELECT COUNT(*) AS duplicate_count
    FROM scolarite
    WHERE annee_universitaire_id IS NOT NULL
    GROUP BY etudiant_id, annee_universitaire_id, semestre_id
    HAVING COUNT(*) > 1
) duplicate_keys
SQL);

        $sql = sprintf(<<<'SQL'
SELECT
    sc.id,
    sc.etudiant_id,
    sc.semestre_id,
    sc.annee_universitaire_id,
    a.diplome_id,
    sc.ordre,
    sc.moyenne,
    sc.nb_absences,
    sc.commentaire,
    sc.diffuse,
    sc.origine,
    au.annee AS annee_universitaire,
    s.libelle AS semestre_libelle,
    s.ordre_annee AS semestre_ordre,
    a.libelle AS annee_libelle,
    SUM(sc.nb_absences) OVER (PARTITION BY sc.etudiant_id, sc.annee_universitaire_id) AS total_nb_absences,
    MIN(sc.diffuse) OVER (PARTITION BY sc.etudiant_id, sc.annee_universitaire_id) AS public_annee
FROM (
    SELECT original.*,
           ROW_NUMBER() OVER (
               PARTITION BY original.etudiant_id, original.annee_universitaire_id, original.semestre_id
               ORDER BY original.id DESC
           ) AS source_rank
    FROM (%s) original
) sc
INNER JOIN semestre s ON s.id = sc.semestre_id
INNER JOIN annee_universitaire au ON au.id = sc.annee_universitaire_id
INNER JOIN annee a ON a.id = s.annee_id
WHERE sc.source_rank = 1
ORDER BY sc.annee_universitaire_id, sc.etudiant_id, sc.ordre, sc.id
SQL, InscriptionsCourantesV3::lignesScolariteSql());

        foreach ($this->source->executeQuery($sql)->iterateAssociative() as $row) {
            // Une inscription courante n'a pas de ligne `scolarite` en V3.
            $inscriptionCourante = null === $row['id'];
            $reference = $inscriptionCourante
                ? sprintf('courante (étudiant V3 #%s, semestre #%s)', $row['etudiant_id'], $row['semestre_id'])
                : '#'.$row['id'];
            try {
                $etudiantRepository = $this->entityManager->getRepository(Etudiant::class);
                $anneeRepository = $this->entityManager->getRepository(StructureAnneeUniversitaire::class);
                $diplomeRepository = $this->entityManager->getRepository(StructureDiplome::class);
                $pnRepository = $this->entityManager->getRepository(StructurePn::class);
                $scolariteRepository = $this->entityManager->getRepository(EtudiantScolarite::class);
                $scolariteSemestreRepository = $this->entityManager->getRepository(EtudiantScolariteSemestre::class);

                $etudiant = $etudiantRepository->findOneBy(['oldId' => (int) $row['etudiant_id']]);
                $anneeUniversitaire = $anneeRepository->findOneBy(['oldId' => (int) $row['annee_universitaire_id']]);
                $diplome = $diplomeRepository->findOneBy(['oldId' => (int) $row['diplome_id']]);
                $pn = null;
                $semestre = null;

                if (null !== $diplome && null !== $anneeUniversitaire) {
                    $pn = $pnRepository->findOneBy([
                        'diplome' => $diplome,
                        'anneeUniversitaire' => $anneeUniversitaire,
                    ]);
                }

                if (null !== $pn) {
                    $semestre = $this->entityManager->createQueryBuilder()
                        ->select('sem')
                        ->from(StructureSemestre::class, 'sem')
                        ->innerJoin('sem.annee', 'an')
                        ->andWhere('sem.oldId = :oldId')
                        ->andWhere('an.pn = :pn')
                        ->setParameter('oldId', (int) $row['semestre_id'])
                        ->setParameter('pn', $pn)
                        ->orderBy('sem.id', 'ASC')
                        ->setMaxResults(1)
                        ->getQuery()
                        ->getOneOrNullResult();
                }

                $missing = [];
                if (null === $etudiant) {
                    ++$diagnostics['etudiant'];
                    $missing[] = sprintf('étudiant V3 #%s', $row['etudiant_id']);
                }
                if (null === $anneeUniversitaire) {
                    ++$diagnostics['anneeUniversitaire'];
                    $missing[] = sprintf('année universitaire V3 #%s', $row['annee_universitaire_id']);
                }
                if (null === $diplome) {
                    ++$diagnostics['diplome'];
                    $missing[] = sprintf('diplôme V3 #%s', $row['diplome_id']);
                }
                $isNativeV4Year = null !== $anneeUniversitaire && 2026 === $anneeUniversitaire->getAnnee();
                if ($isNativeV4Year && null !== $diplome && null === $pn) {
                    ++$diagnostics['pn'];
                    $missing[] = sprintf('PN 2026-2027 diplôme #%s', $row['diplome_id']);
                }
                if ($isNativeV4Year && null !== $pn && null === $semestre) {
                    ++$diagnostics['semestre'];
                    $missing[] = sprintf('semestre 2026-2027 V3 #%s', $row['semestre_id']);
                }

                if ([] !== $missing) {
                    ++$skipped;
                    if ($sampleCount < self::MAX_DIAGNOSTIC_SAMPLES) {
                        $messages[] = sprintf('Scolarite %s ignorée: %s.', $reference, implode(', ', $missing));
                        ++$sampleCount;
                    }
                    ++$processed;
                    $this->flushBatch($context, $processed);
                    if (0 === $processed % self::BATCH_SIZE) $pendingAnnual = [];
                    continue;
                }

                $annualKey = $etudiant->getId().'|'.$anneeUniversitaire->getId();
                $scolarite = $pendingAnnual[$annualKey] ?? $scolariteRepository->findOneBy([
                    'etudiant' => $etudiant,
                    'anneeUniversitaire' => $anneeUniversitaire,
                ]);

                if (null === $scolarite) {
                    $scolarite = new EtudiantScolarite();
                    $scolarite
                        ->setUuid($this->resolveUuid($row['uuid'] ?? null))
                        ->setEtudiant($etudiant)
                        ->setAnneeUniversitaire($anneeUniversitaire)
                        ->setDepartement($diplome->getDepartement())
                        ->setOrdre((int) $row['ordre']);
                    $this->entityManager->persist($scolarite);
                    ++$created;
                } else {
                    ++$updated;
                }

                $pendingAnnual[$annualKey] = $scolarite;

                // Sans ligne V3, rien à reprendre : ne pas écraser les valeurs V4.
                if (!$inscriptionCourante) {
                    $scolarite
                        ->setNbAbsences((int) $row['total_nb_absences'])
                        ->setPublic((bool) $row['public_annee']);
                }
                $scolarite->setActif($anneeUniversitaire->isActif() ?? false);

                if (null === $scolarite->getDepartement()) {
                    $scolarite->setDepartement($diplome->getDepartement());
                }

                // Group membership is intentionally restarted in 2026-2027. Historical
                // scolarities remain readable, but no group relation is reconstructed.
                // Newly created annual scolarities do not yet have an ID.
                // Querying by the pending entity would not be a reliable
                // identifier for a not-yet-flushed semester registration.
                $scolariteSemestre = null;
                if (null !== $semestre && null !== $scolarite->getId()) {
                    $scolariteSemestre = $scolariteSemestreRepository->findOneBy([
                        'scolarite' => $scolarite,
                        'semestre' => $semestre,
                    ]);
                }

                if (null === $scolariteSemestre) {
                    // Réutiliser aussi une inscription créée avant la résolution du snapshot.
                    foreach ($scolarite->getScolariteSemestre() as $candidate) {
                        $candidateOldId = $candidate->getSemestre()?->getOldId()
                            ?? $candidate->getLegacyContext()['semestre']['oldId'] ?? null;
                        if (null !== $candidateOldId && (int) $candidateOldId === (int) $row['semestre_id']) {
                            $scolariteSemestre = $candidate;
                            break;
                        }
                    }
                }

                if (null === $scolariteSemestre) {
                    $scolariteSemestre = new EtudiantScolariteSemestre();
                    $scolarite->addScolariteSemestre($scolariteSemestre);
                    $this->entityManager->persist($scolariteSemestre);
                }

                if (null !== $semestre) {
                    $scolariteSemestre->setSemestre($semestre);
                }

                $legacy = $scolariteSemestre->getLegacyContext() ?? [];
                unset($legacy['source'], $legacy['annee'], $legacy['semestre'], $legacy['diplome']);
                $legacy = array_replace($legacy, null === $scolariteSemestre->getSemestre() ? [
                    'source' => 'intranet-v3',
                    'annee' => ['libelle' => $row['annee_libelle'] ?: null],
                    'semestre' => [
                        'oldId' => (int) $row['semestre_id'],
                        'libelle' => $row['semestre_libelle'] ?: null,
                        'ordre' => null !== $row['semestre_ordre'] ? (int) $row['semestre_ordre'] : null,
                    ],
                    'diplome' => ['oldId' => (int) $row['diplome_id']],
                ] : []);
                if ($inscriptionCourante) {
                    $legacy['inscriptionCouranteV3'] = (string) $row['origine'];
                    $scolariteSemestre->setLegacyContext($legacy);
                } else {
                    // Les anciennes diffusions étaient par semestre ; le drapeau
                    // V4 annuel reste privé si un seul semestre V3 était privé.
                    $legacy['scolariteV3Id'] = (int) $row['id'];
                    $legacy['diffuseV3'] = (bool) $row['diffuse'];
                    $legacy['commentaireV3'] = $row['commentaire'] ?: null;
                    $legacy['moyenneV3'] = null !== $row['moyenne'] ? (float) $row['moyenne'] : null;
                    $scolariteSemestre->setLegacyContext($legacy);
                    $scolariteSemestre->setMoyenne(null !== $row['moyenne'] ? (float) $row['moyenne'] : null);
                    $scolariteSemestre->setNbAbsences((int) ($row['nb_absences'] ?? 0));

                    if (!empty($row['commentaire']) && empty($scolarite->getCommentaire())) {
                        $scolarite->setCommentaire((string) $row['commentaire']);
                    }
                }
            } catch (\Throwable $e) {
                ++$failed;
                if ($sampleCount < self::MAX_DIAGNOSTIC_SAMPLES) {
                    $messages[] = sprintf('Scolarite %s: %s', $reference, $e->getMessage());
                    ++$sampleCount;
                }
            }

            ++$processed;
            $this->flushBatch($context, $processed);
            if (0 === $processed % self::BATCH_SIZE) $pendingAnnual = [];
        }

        if ($duplicateSemesterRows > 0) {
            $messages[] = sprintf('Doublons étudiant-année-semestre V3 neutralisés avant agrégation : %d (id V3 le plus récent retenu).', $duplicateSemesterRows);
        }

        if ($skipped > 0) {
            $messages[] = sprintf(
                'Résumé des références non résolues: étudiants=%d, années universitaires=%d, diplômes=%d, PN snapshots=%d, semestres snapshots=%d.',
                $diagnostics['etudiant'],
                $diagnostics['anneeUniversitaire'],
                $diagnostics['diplome'],
                $diagnostics['pn'],
                $diagnostics['semestre'],
            );
        }

        $this->flushAndClear($context);

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }
}

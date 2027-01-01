<?php

namespace DocumentBundle\Migration\IntranetV3;

use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureSemestre;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentCategory;

final class DocumentMigrator extends AbstractMigrator
{
    public function getName(): string { return 'documents'; }
    public function getDependencies(): array { return [DocumentCategoryMigrator::class]; }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = $failed = $processed = $missingCategory = $unknownVisibility = 0;
        $sansSemestre = [];
        $messages = [];
        $total = (int) $this->source->fetchOne('SELECT COUNT(*) FROM document');
        $this->startProgress($context, 'Documents', $total);

        $sql = 'SELECT id, taille, type_fichier, type_document_id, description, libelle, document_name, type_destinataire, created, updated FROM document ORDER BY id';
        foreach ($this->source->executeQuery($sql)->iterateAssociative() as $row) {
            try {
                $entity = $this->entityManager->getRepository(Document::class)->findOneBy(['oldId' => (int) $row['id']]);
                $isNew = null === $entity;
                $entity ??= new Document();

                $mime = trim((string) ($row['type_fichier'] ?? '')) ?: 'application/octet-stream';
                $filename = trim((string) ($row['document_name'] ?? ''));
                if ('' === $filename) {
                    ++$skipped;
                    if (count($messages) < 20) $messages[] = sprintf('Document #%s ignoré : document_name vide.', $row['id']);
                    $context->advanceProgress(); ++$processed;
                    continue;
                }

                $category = null;
                if (null !== $row['type_document_id']) {
                    $category = $this->entityManager->getRepository(DocumentCategory::class)->findOneBy(['oldId' => (int) $row['type_document_id']]);
                    if (null === $category) ++$missingCategory;
                }

                $visibility = match ($row['type_destinataire'] ?? null) {
                    'ETU' => 'ETUDIANT',
                    'PERS' => 'PERSONNEL',
                    null, '' => 'PUBLIC',
                    default => null,
                };
                if (null === $visibility) {
                    ++$unknownVisibility;
                    ++$skipped;
                    if (count($messages) < 20) {
                        $messages[] = sprintf(
                            'Document #%s ignoré : type_destinataire V3 inconnu "%s".',
                            $row['id'],
                            $row['type_destinataire'],
                        );
                    }
                    $context->advanceProgress();
                    ++$processed;
                    continue;
                }

                $departement = $category?->getDepartement();
                $etablissement = EtablissementRepris::pour($this->entityManager, $departement);
                // Un document rangé dans une catégorie de département reste dans ce département.
                if ('PUBLIC' === $visibility && null !== $departement) $visibility = 'DEPARTEMENT';

                $semestres = [];
                if ('ETUDIANT' === $visibility) {
                    [$semestres, $vises] = $this->semestres((int) $row['id'], $departement, $etablissement);
                    // Sans les semestres visés, « aucun » voudrait dire « tous les étudiants » : on réserve aux personnels.
                    if ($vises > 0 && [] === $semestres) {
                        $visibility = 'PERSONNEL';
                        $sansSemestre[] = (int) $row['id'];
                    }
                }

                $entity->setOldId((int) $row['id'])
                    ->setTitre((string) ($row['libelle'] ?: $filename))
                    ->setDescription($row['description'])
                    ->setFilename($filename)
                    ->setMimeType($mime)
                    ->setFileSize(max(0, (int) round((float) ($row['taille'] ?? 0))))
                    ->setType(self::typeFromMime($mime))
                    ->setVisibility($visibility)
                    ->setCategory($category)
                    ->setDepartement($departement)
                    ->setEtablissement($etablissement);
                $entity->getSemestres()->clear();
                foreach ($semestres as $semestre) $entity->addSemestre($semestre);

                if (!empty($row['created'])) {
                    $entity->setCreatedAt(new \DateTimeImmutable((string) $row['created']));
                }
                if (!empty($row['updated'])) {
                    $entity->setUpdatedAt(new \DateTimeImmutable((string) $row['updated']));
                } elseif (!empty($row['created'])) {
                    $entity->setUpdatedAt(new \DateTimeImmutable((string) $row['created']));
                }

                if ($isNew) { $this->entityManager->persist($entity); ++$created; } else { ++$updated; }
            } catch (\Throwable $e) {
                ++$failed;
                if (count($messages) < 20) $messages[] = sprintf('Document #%s: %s', $row['id'], $e->getMessage());
            }
            ++$processed; $context->advanceProgress();
            if (0 === $processed % self::BATCH_SIZE) $this->flushAndClear($context);
        }
        $this->flushAndClear($context); $this->finishProgress($context);

        if ($missingCategory > 0) $messages[] = sprintf('%d document(s) avec une catégorie V3 introuvable ont été importés sans catégorie.', $missingCategory);
        if ($unknownVisibility > 0) $messages[] = sprintf('%d document(s) avec un typeDestinataire V3 inconnu ont été ignorés pour éviter une exposition PUBLIC accidentelle.', $unknownVisibility);
        if ([] !== $sansSemestre) $messages[] = sprintf('%d document(s) dont aucun semestre visé n’a été retrouvé sont réservés aux personnels : %s.', count($sansSemestre), implode(', ', array_slice($sansSemestre, 0, 30)));
        $messages[] = 'Cette étape migre les métadonnées. Les fichiers physiques sont contrôlés séparément.';

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }

    /**
     * Semestres V4 (toutes années) repris d'un des semestres V3 visés, dans le périmètre du document.
     *
     * @return array{list<StructureSemestre>, int} les semestres retrouvés et le nombre de semestres visés en V3
     */
    private function semestres(int $documentV3, ?StructureDepartement $departement, Etablissement $etablissement): array
    {
        $vises = array_map('intval', $this->source->fetchFirstColumn('SELECT semestre_id FROM document_semestre WHERE document_id = ?', [$documentV3]));
        if ([] === $vises) return [[], 0];

        $retrouves = array_values(array_filter(
            $this->entityManager->getRepository(StructureSemestre::class)->findBy(['oldId' => $vises]),
            static function (StructureSemestre $semestre) use ($departement, $etablissement): bool {
                $sien = $semestre->getAnnee()?->getDepartement();

                return null !== $sien && $sien->getEtablissement() === $etablissement && (null === $departement || $sien === $departement);
            },
        ));

        return [$retrouves, count($vises)];
    }

    private static function typeFromMime(string $mime): string
    {
        return match (true) {
            'application/pdf' === $mime => 'pdf',
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            str_contains($mime, 'spreadsheet'), str_contains($mime, 'excel') => 'excel',
            str_contains($mime, 'presentation'), str_contains($mime, 'powerpoint') => 'powerpoint',
            str_contains($mime, 'word'), str_contains($mime, 'opendocument.text') => 'word',
            str_starts_with($mime, 'text/') => 'text',
            str_contains($mime, 'zip'), str_contains($mime, 'archive'), str_contains($mime, 'compressed') => 'archive',
            default => 'file',
        };
    }
}

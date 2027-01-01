<?php

namespace DocumentBundle\Migration\IntranetV3;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentFavori;

/** Favoris V3, propres à chaque étudiant ou personnel. Rejouable : un favori déjà repris n'est pas doublé. */
final class DocumentFavoriMigrator extends AbstractMigrator
{
    public function getName(): string { return 'document-favoris'; }
    public function getDependencies(): array { return [DocumentMigrator::class]; }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $skipped = 0;
        $messages = [];
        $lignes = $this->source->fetchAllAssociative('SELECT id, document_id, etudiant_id, personnel_id FROM DocumentFavori ORDER BY id');
        $context->startProgress('Favoris de documents', count($lignes));

        foreach ($lignes as $ligne) {
            $document = $this->entityManager->getRepository(Document::class)->findOneBy(['oldId' => (int) $ligne['document_id']]);
            $compte = null !== $ligne['etudiant_id']
                ? $this->entityManager->getRepository(Etudiant::class)->findOneBy(['oldId' => (int) $ligne['etudiant_id']])
                : $this->entityManager->getRepository(Personnel::class)->findOneBy(['oldId' => (int) $ligne['personnel_id']]);

            if (null === $document || null === $compte) {
                ++$skipped;
                if (count($messages) < 20) $messages[] = sprintf('Favori V3 #%s ignoré : document ou compte introuvable.', $ligne['id']);
            } elseif (null !== $this->entityManager->getRepository(DocumentFavori::class)->trouver($document, $compte)) {
                ++$updated;
            } else {
                $this->entityManager->persist(DocumentFavori::pour($document, $compte));
                // Deux lignes V3 identiques ne doivent pas heurter la contrainte d'unicité.
                $this->flush($context);
                ++$created;
            }
            $context->advanceProgress();
        }
        $this->flushAndClear($context);
        $context->finishProgress();

        return new MigrationResult($created, $updated, $skipped, 0, $messages);
    }
}

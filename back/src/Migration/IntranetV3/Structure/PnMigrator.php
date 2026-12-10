<?php

namespace App\Migration\IntranetV3\Structure;

use App\Entity\Apc\ApcReferentiel;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\Apc\ApcDiplomeLinkMigrator;
use App\Migration\IntranetV3\Contract\MigratorInterface;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;
use App\Migration\IntranetV3\Scolarite\InscriptionsCourantesV3;

final class PnMigrator extends AbstractMigrator
{
    public function getName(): string
    {
        return 'pns';
    }

    /** @return list<class-string<MigratorInterface>> */
    public function getDependencies(): array
    {
        return [DiplomeMigrator::class, AnneeUniversitaireMigrator::class, ApcDiplomeLinkMigrator::class];
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $repository = $this->entityManager->getRepository(StructurePn::class);
        $diplomeRepository = $this->entityManager->getRepository(StructureDiplome::class);
        $anneeUniversitaireRepository = $this->entityManager->getRepository(StructureAnneeUniversitaire::class);
        $created = $updated = $skipped = $failed = 0;
        $messages = [];
        $apcLinked = 0;
        $apcMissing = 0;

        // V4 starts its trustworthy structural history with 2026-2027.
        // V3 did not version the maquette, therefore cloning today's structure
        // into older academic years would manufacture a false history.
        $anneeUniversitaire = $anneeUniversitaireRepository->findOneBy(['annee' => 2026]);
        if (null === $anneeUniversitaire) {
            return new MigrationResult(0, 0, 0, 1, [
                'PN 2026-2027 non migré: année universitaire 2026 introuvable.',
            ]);
        }

        // Les maquettes V3 ne sont pas historisées. Reprendre seulement les
        // diplômes ouverts, plus ceux ayant une inscription attestée en 2026-2027,
        // même si leur drapeau "actif" V3 n'est plus à jour.
        $diplomeOldIds = $this->source->fetchFirstColumn(sprintf(<<<'SQL'
SELECT DISTINCT a.diplome_id
FROM annee a
INNER JOIN diplome d ON d.id = a.diplome_id
WHERE a.diplome_id IS NOT NULL
  AND (
      d.actif = 1
      OR EXISTS (
          SELECT 1
          FROM semestre s
          INNER JOIN scolarite sc ON sc.semestre_id = s.id
          INNER JOIN annee_universitaire au ON au.id = sc.annee_universitaire_id
          WHERE s.annee_id = a.id AND au.annee = 2026
      )
      OR EXISTS (
          SELECT 1
          FROM semestre s
          INNER JOIN (%s) i ON i.semestre_id = s.id
          WHERE s.annee_id = a.id
      )
  )
ORDER BY a.diplome_id
SQL, InscriptionsCourantesV3::SQL));

        foreach ($diplomeOldIds as $diplomeOldId) {
            try {
                $diplome = $diplomeRepository->findOneBy(['oldId' => (int) $diplomeOldId]);
                if (null === $diplome) {
                    ++$skipped;
                    $messages[] = sprintf('PN 2026-2027 ignoré: diplôme V3 #%s introuvable.', $diplomeOldId);
                    continue;
                }

                $entity = $repository->findOneBy([
                    'diplome' => $diplome,
                    'anneeUniversitaire' => $anneeUniversitaire,
                ]);
                $isNew = null === $entity;
                $entity ??= new StructurePn($diplome);

                $entity
                    ->setDiplome($diplome)
                    ->setAnneeUniversitaire($anneeUniversitaire)
                    ->setAnneePublication(2026)
                    ->setLibelle(sprintf('%s — %s', $diplome->getLibelle(), $anneeUniversitaire->getLibelle()));

                // Le référentiel APC est stable et porté par le diplôme. Le PN annuel
                // doit néanmoins mémoriser explicitement le référentiel utilisé.
                $referentiel = $diplome->getReferentiel();
                if ($referentiel instanceof ApcReferentiel) {
                    $entity->setApcReferentiel($referentiel);
                    ++$apcLinked;
                } elseif ($diplome->getTypeDiplome()?->isApc()) {
                    ++$apcMissing;
                    $messages[] = sprintf(
                        'PN 2026-2027 diplôme V3 #%s: diplôme APC sans référentiel associé.',
                        $diplomeOldId,
                    );
                } else {
                    $entity->setApcReferentiel(null);
                }

                if ($isNew) {
                    $this->entityManager->persist($entity);
                    ++$created;
                } else {
                    ++$updated;
                }
            } catch (\Throwable $e) {
                ++$failed;
                $messages[] = sprintf('PN 2026-2027 diplôme #%s: %s', $diplomeOldId, $e->getMessage());
            }
        }

        $this->flush($context);

        $messages[] = sprintf(
            'Référentiels APC des PN: associés=%d, diplômes APC sans référentiel=%d.',
            $apcLinked,
            $apcMissing,
        );

        return new MigrationResult($created, $updated, $skipped, $failed, $messages);
    }
}

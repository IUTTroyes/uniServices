<?php

namespace App\Migration\IntranetV3\Users;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Users\Personnel;
use App\Enum\StatutEnum;
use App\Migration\IntranetV3\AbstractMigrator;
use App\Migration\IntranetV3\MigrationContext;
use App\Migration\IntranetV3\MigrationResult;

final class PersonnelMigrator extends AbstractMigrator
{
    public function getName(): string
    {
        return 'personnels';
    }

    public function migrate(MigrationContext $context): MigrationResult
    {
        $created = $updated = $failed = $processed = 0;
        $messages = [];
        $unknownStatuses = [];
        $deletedCount = 0;

        // Cible explicitement choisie pour la reprise V3.
        if (null === $this->entityManager->find(Etablissement::class, 1)) {
            throw new \RuntimeException('L’établissement #1 doit exister avant la migration des personnels.');
        }

        $sql = <<<'SQL'
SELECT
    id, username, mail_univ, mail_perso, prenom, nom, photo_name,
    statut, poste_interne, tel_bureau, responsabilites, domaines, entreprise,
    bureau1, bureau2, numero_harpege, initiales, nb_heures_service,
    site_perso, site_univ, id_edu_sign, deleted
FROM personnel
ORDER BY id
SQL;
        $rows = $this->source->executeQuery($sql)->iterateAssociative();

        foreach ($rows as $row) {
            try {
                $repository = $this->entityManager->getRepository(Personnel::class);

                $entity = $repository->findOneBy(['oldId' => (int) $row['id']]);
                $isNew = null === $entity;
                $entity ??= new Personnel();

                $entity
                    ->setOldId((int) $row['id'])
                    ->setUsername((string) $row['username'])
                    ->setMailUniv((string) $row['mail_univ'])
                    ->setPrenom((string) $row['prenom'])
                    ->setNom((string) $row['nom'])
                    ->setPhotoName($row['photo_name'])
                    ->setPosteInterne($row['poste_interne'])
                    ->setTelBureau($row['tel_bureau'])
                    ->setResponsabilites($row['responsabilites'])
                    ->setEntreprise($row['entreprise'])
                    ->setBureau($this->mergeBureaux($row['bureau1'], $row['bureau2']))
                    ->setNumeroHarpege(null !== $row['numero_harpege'] && '' !== trim((string) $row['numero_harpege']) ? (int) $row['numero_harpege'] : null)
                    ->setInitiales(null !== $row['initiales'] && '' !== trim((string) $row['initiales']) ? mb_substr(trim((string) $row['initiales']), 0, 10) : null)
                    ->setNbHeuresService(null !== $row['nb_heures_service'] ? (int) round((float) $row['nb_heures_service']) : null)
                    ->setSitePerso($row['site_perso'])
                    ->setSiteUniv($row['site_univ'])
                    ->setCategorie(null !== $row['statut'] && '' !== trim((string) $row['statut']) ? \App\Enum\CategoriePersonnelEnum::depuisStatut($this->mapStatut($row['statut'])) : null)
                    ->setDomaines($this->legacyTextToArray($row['domaines']));

                $statut = $this->mapStatut($row['statut']);
                if (null !== $statut) {
                    $entity->setStatut($statut);
                    // Catégorie déduite du statut seulement si elle n'a pas encore été renseignée.
                    if (null === $entity->getCategorie()) {
                        $entity->setCategorie(\App\Enum\CategoriePersonnelEnum::depuisStatut($statut));
                    }
                } elseif (null !== $row['statut'] && '' !== trim((string) $row['statut'])) {
                    $unknownStatuses[(string) $row['statut']] = ($unknownStatuses[(string) $row['statut']] ?? 0) + 1;
                }

                if (null !== $row['id_edu_sign'] && '' !== trim((string) $row['id_edu_sign'])) {
                    $decodedEduSign = json_decode((string) $row['id_edu_sign'], true);
                    if (is_array($decodedEduSign)) {
                        $entity->setIdEduSign($decodedEduSign);
                    }
                }

                if ((bool) $row['deleted']) {
                    ++$deletedCount;
                }

                if (method_exists($entity, 'setMailPerso')) {
                    $entity->setMailPerso($row['mail_perso']);
                }

                // Recharger après les clear() effectués entre les lots.
                $etablissement = $this->entityManager->find(Etablissement::class, 1);
                if (null === $etablissement) {
                    throw new \RuntimeException('L’établissement #1 est introuvable.');
                }

                if (!$entity->appartientAEtablissement($etablissement)) {
                    $rattachement = (new PersonnelEtablissement())->setEtablissement($etablissement);
                    $entity->addEtablissementPersonnel($rattachement);
                    $this->entityManager->persist($rattachement);
                }

                if ($isNew) {
                    $this->entityManager->persist($entity);
                    ++$created;
                } else {
                    ++$updated;
                }
            } catch (\Throwable $e) {
                ++$failed;
                $messages[] = sprintf('Personnel #%s: %s', $row['id'], $e->getMessage());
            }

            ++$processed;
            $this->flushBatch($context, $processed);
        }

        $this->flushAndClear($context);

        if ([] !== $unknownStatuses) {
            ksort($unknownStatuses);
            $messages[] = 'Statuts V3 non reconnus et laissés à null: '.implode(', ', array_map(
                static fn (string $status, int $count): string => sprintf('%s=%d', $status, $count),
                array_keys($unknownStatuses),
                array_values($unknownStatuses),
            )).'.';
        }

        if ($deletedCount > 0) {
            $messages[] = sprintf(
                'Personnels V3 marqués deleted=true: %d. La V4 ne possède pas de champ deleted; ils sont importés pour préserver les références historiques. Leur politique d’accès doit être traitée explicitement.',
                $deletedCount,
            );
        }

        return new MigrationResult($created, $updated, 0, $failed, $messages);
    }

    private function mapStatut(mixed $value): ?StatutEnum
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }

        $value = trim((string) $value);

        return StatutEnum::tryFrom($value) ?? match (mb_strtolower($value)) {
            'permanent' => StatutEnum::AUTRE,
            default => null,
        };
    }

    /** @return list<string>|null */
    private function legacyTextToArray(mixed $value): ?array
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }

        $decoded = json_decode((string) $value, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded), static fn (string $item): bool => '' !== trim($item)));
        }

        return [trim((string) $value)];
    }

    private function mergeBureaux(mixed $bureau1, mixed $bureau2): ?string
    {
        $parts = array_values(array_filter(
            [null !== $bureau1 ? trim((string) $bureau1) : '', null !== $bureau2 ? trim((string) $bureau2) : ''],
            static fn (string $value): bool => '' !== $value,
        ));

        if ([] === $parts) {
            return null;
        }

        return mb_substr(implode(' / ', array_unique($parts)), 0, 100);
    }
}

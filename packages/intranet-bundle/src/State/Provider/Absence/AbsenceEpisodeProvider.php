<?php

namespace IntranetBundle\State\Provider\Absence;

use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\ArrayPaginator;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Enum\TypeGroupeEnum;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;

class AbsenceEpisodeProvider implements ProviderInterface
{
    public function __construct(
        private CollectionProvider $collectionProvider,
        private ?Pagination $pagination = null,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if (!$operation instanceof GetCollection) {
            return null;
        }

        $unpaginatedOperation = $operation->withPaginationEnabled(false);
        $absencesResult = $this->collectionProvider->provide($unpaginatedOperation, $uriVariables, $context);
        $absences = is_array($absencesResult)
            ? $absencesResult
            : iterator_to_array($absencesResult);

        usort($absences, function (EtudiantAbsence $a, EtudiantAbsence $b) {
            $studentA = $a->getScolariteSemestre()?->getId() ?? 0;
            $studentB = $b->getScolariteSemestre()?->getId() ?? 0;

            if ($studentA !== $studentB) {
                return $studentA <=> $studentB;
            }

            $dateA = $a->getDateReference()?->format('Y-m-d') ?? '0000-00-00';
            $dateB = $b->getDateReference()?->format('Y-m-d') ?? '0000-00-00';
            if ($dateA !== $dateB) {
                return $dateA <=> $dateB;
            }

            $debutA = ($a->getEvent()?->getDebut()?->format('H:i:s') ?? $a->getDateReference()?->format('H:i:s')) ?? '00:00:00';
            $debutB = ($b->getEvent()?->getDebut()?->format('H:i:s') ?? $b->getDateReference()?->format('H:i:s')) ?? '00:00:00';

            return $debutA <=> $debutB;
        });

        $groupesCache = [];

        if ($this->isFlatMode($context)) {
            $flatRows = array_map(fn(EtudiantAbsence $absence) => $this->buildFlatRow($absence, $groupesCache), $absences);

            return $this->paginateRows($flatRows, $operation, $context);
        }

        $episodes = $this->buildEpisodes($absences, $groupesCache);

        return $this->paginateRows($episodes, $operation, $context);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>|ArrayPaginator
     */
    private function paginateRows(array $rows, Operation $operation, array $context): array|ArrayPaginator
    {
        if ($this->pagination !== null) {
            if (!$this->pagination->isEnabled($operation, $context)) {
                return $rows;
            }

            [, $offset, $limit] = $this->pagination->getPagination($operation, $context);

            return new ArrayPaginator($rows, $offset, $limit);
        }

        $filters = $context['filters'] ?? [];
        if (isset($filters['pagination']) && false === filter_var($filters['pagination'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
            return $rows;
        }

        $page = max(1, (int)($filters['page'] ?? 1));
        $itemsPerPage = (int)($filters['itemsPerPage'] ?? 0);

        if ($itemsPerPage <= 0) {
            return $rows;
        }

        $offset = ($page - 1) * $itemsPerPage;

        return new ArrayPaginator($rows, $offset, $itemsPerPage);
    }

    private function isFlatMode(array $context): bool
    {
        $filters = $context['filters'] ?? [];

        return isset($filters['event']) || isset($filters['personnel']);
    }

    /**
     * @param EtudiantAbsence[] $absences
     * @param array<int, array<int, array{id: int|null, libelle: string|null, type: string}>> $groupesCache
     * @return array<int, array<string, mixed>>
     */
    private function buildEpisodes(array $absences, array &$groupesCache = []): array
    {
        $episodes = [];
        $currentEpisode = null;

        foreach ($absences as $absence) {
            $currentDate = $absence->getDateReference();
            if (!$currentDate) {
                continue;
            }

            $studentId = $absence->getScolariteSemestre()?->getId();
            $status = (bool)$absence->isJustifiee();

            if ($currentEpisode === null || !$this->canJoinEpisode($currentEpisode, $studentId, $currentDate, $status)) {
                if ($currentEpisode !== null) {
                    $episodes[] = $currentEpisode;
                }

                $currentEpisode = $this->newEpisode($absence, $groupesCache);
                continue;
            }

            $currentEpisode['dateFin'] = $currentDate->format('Y-m-d');
            $currentEpisode['creneauxCount']++;
            $currentEpisode['events'][] = $this->mapEvent($absence);
            $currentEpisode['absences'][] = $this->mapAbsence($absence);
            $currentEpisode['absenceIds'][] = $absence->getId();
            $currentEpisode['jours'][(int)$currentDate->format('Ymd')] = true;
            $currentEpisode['joursCount'] = count($currentEpisode['jours']);
        }

        if ($currentEpisode !== null) {
            $episodes[] = $currentEpisode;
        }

        return array_map(function (array $episode) {
            unset($episode['jours']);

            return $episode;
        }, $episodes);
    }

    /**
     * @param array<string, mixed> $episode
     */
    private function canJoinEpisode(array $episode, ?int $studentId, \DateTimeInterface $date, bool $status): bool
    {
        if ($episode['scolariteSemestreId'] !== $studentId || $episode['justifiee'] !== $status) {
            return false;
        }

        $lastDate = new \DateTimeImmutable($episode['dateFin']);
        $currentDay = new \DateTimeImmutable($date->format('Y-m-d'));
        $diffDays = (int)$lastDate->diff($currentDay)->format('%r%a');

        return $diffDays >= 0 && $diffDays <= 1;
    }

    /**
     * @param array<int, array<int, array{id: int|null, libelle: string|null, type: string}>> $groupesCache
     * @return array<string, mixed>
     */
    private function newEpisode(EtudiantAbsence $absence, array &$groupesCache = []): array
    {
        $date = $absence->getDateReference()?->format('Y-m-d');
        $scolariteSemestre = $absence->getScolariteSemestre();
        $student = $scolariteSemestre?->getScolarite()?->getEtudiant();

        return [
            'id' => sprintf(
                'episode-%s-%s-%s',
                $scolariteSemestre?->getId() ?? 'none',
                $absence->isJustifiee() ? 'justifiee' : 'non-justifiee',
                $date ?? 'unknown'
            ),
            'mode' => 'episode',
            'justifiee' => (bool)$absence->isJustifiee(),
            'scolariteSemestreId' => $scolariteSemestre?->getId(),
            'etudiantDisplay' => $student?->getDisplay() ?? '-',
            'groupes' => $this->resolveGroupes($scolariteSemestre, $groupesCache),
            'dateDebut' => $date,
            'dateFin' => $date,
            'joursCount' => 1,
            'creneauxCount' => 1,
            'absenceIds' => [$absence->getId()],
            'events' => [$this->mapEvent($absence)],
            'absences' => [$this->mapAbsence($absence)],
            'jours' => [$date ? (int)str_replace('-', '', $date) : 0 => true],
        ];
    }

    /**
     * @param array<int, array<int, array{id: int|null, libelle: string|null, type: string}>> $groupesCache
     * @return array<string, mixed>
     */
    private function buildFlatRow(EtudiantAbsence $absence, array &$groupesCache = []): array
    {
        $date = $absence->getDateReference()?->format('Y-m-d');
        $scolariteSemestre = $absence->getScolariteSemestre();
        $student = $scolariteSemestre?->getScolarite()?->getEtudiant();

        return [
            'id' => sprintf('absence-%s', $absence->getId()),
            'mode' => 'flat',
            'justifiee' => (bool)$absence->isJustifiee(),
            'scolariteSemestreId' => $scolariteSemestre?->getId(),
            'etudiantDisplay' => $student?->getDisplay() ?? '-',
            'groupes' => $this->resolveGroupes($scolariteSemestre, $groupesCache),
            'dateDebut' => $date,
            'dateFin' => $date,
            'joursCount' => 1,
            'creneauxCount' => 1,
            'absenceIds' => [$absence->getId()],
            'events' => [$this->mapEvent($absence)],
            'absences' => [$this->mapAbsence($absence)],
        ];
    }

    /**
     * @param array<int, array<int, array{id: int|null, libelle: string|null, type: string}>> $groupesCache
     * @return array<int, array{id: int|null, libelle: string|null, type: string}>
     */
    private function resolveGroupes(?EtudiantScolariteSemestre $scolariteSemestre, array &$groupesCache): array
    {
        $scolariteSemestreId = $scolariteSemestre?->getId();
        if ($scolariteSemestre === null || $scolariteSemestreId === null) {
            return [];
        }

        if (isset($groupesCache[$scolariteSemestreId])) {
            return $groupesCache[$scolariteSemestreId];
        }

        $groupes = [];
        foreach ($scolariteSemestre->getGroupes()->toArray() as $groupe) {
            if (!$groupe instanceof \App\Entity\Structure\StructureGroupe) {
                continue;
            }
            $type = $groupe->getType();
            if (!in_array($type, [TypeGroupeEnum::TYPE_GROUPE_TD, TypeGroupeEnum::TYPE_GROUPE_TP], true)) {
                continue;
            }
            $groupes[] = [
                'id' => $groupe->getId(),
                'libelle' => $groupe->getLibelle(),
                'type' => $type->value,
            ];
        }

        usort($groupes, static function (array $a, array $b): int {
            $order = ['TD' => 0, 'TP' => 1];
            $typeDiff = $order[$a['type']] <=> $order[$b['type']];
            if ($typeDiff !== 0) {
                return $typeDiff;
            }

            return strnatcasecmp((string) ($a['libelle'] ?? ''), (string) ($b['libelle'] ?? ''));
        });

        $groupesCache[$scolariteSemestreId] = $groupes;

        return $groupes;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEvent(EtudiantAbsence $absence): array
    {
        $event = $absence->getEvent();
        $legacy = $absence->getLegacyContext() ?? [];
        $legacyStart = $absence->getDateReference()?->format(DATE_ATOM);

        return [
            'id' => $event?->getId(),
            'date' => $absence->getDateReference()?->format('Y-m-d'),
            'debut' => $event?->getDebut()?->format(DATE_ATOM) ?? $legacyStart,
            'fin' => $event?->getFin()?->format(DATE_ATOM) ?? $legacyStart,
            'codeModule' => $event?->getCodeModule(),
            'libModule' => $event?->getLibModule() ?? (isset($legacy['typeMatiere'])
                ? sprintf('%s #%s (V3)', $legacy['typeMatiere'], $legacy['enseignementOldId'] ?? '?')
                : null),
            'libGroupe' => $event?->getLibGroupe(),
            'codeGroupe' => $event?->getCodeGroupe(),
            'salle' => $event?->getSalle(),
            'couleur' => $event?->getCouleur(),
            'intervenant' => $event?->getPersonnel()?->getDisplay() ?? '-',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAbsence(EtudiantAbsence $absence): array
    {
        $personnel = $absence->getPersonnel();

        return [
            'id' => $absence->getId(),
            'justifiee' => (bool)$absence->isJustifiee(),
            'personnelDisplay' => $personnel?->getDisplay() ?? '-',
            'created' => $absence->getCreatedAt()?->format(DATE_ATOM),
            'updated' => $absence->getUpdatedAt()?->format(DATE_ATOM),
            'event' => $this->mapEvent($absence),
        ];
    }
}

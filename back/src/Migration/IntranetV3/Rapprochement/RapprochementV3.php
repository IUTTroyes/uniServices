<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3\Rapprochement;

use App\Entity\Etudiant\EtudiantNote;
use App\Migration\IntranetV3\IdentifiantV3;
use App\Migration\IntranetV3\Scolarite\InscriptionsCourantesV3;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rapproche en lecture seule les données V3 attendues et les données V4.
 *
 * Les requêtes sont volontairement distinctes de celles des migrateurs : le
 * contrôle doit pouvoir contredire l'import. Les clés des rapports sont des
 * identifiants V3.
 */
final readonly class RapprochementV3
{
    private const ANNEE = 2026;

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.copy_connection')]
        private Connection $source,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return iterable<ResultatControle> */
    public function controler(): iterable
    {
        yield $this->etudiants();
        yield $this->inscriptions();
        yield $this->resultatsSemestriels();
        yield $this->evaluations();
        yield $this->notes();
        yield $this->absences();
        yield $this->justificatifs();
        yield $this->affectationsGroupes();
        yield $this->previsionnels();
    }

    private function etudiants(): ResultatControle
    {
        $requete = 'SELECT %s AS cle, nom, prenom FROM etudiant WHERE %s IS NOT NULL';
        $normaliser = static fn (array $l): array => ['nom' => mb_strtoupper(trim((string) $l['nom'])), 'prenom' => mb_strtoupper(trim((string) $l['prenom']))];

        return Comparateur::comparer(
            'Étudiants',
            $this->indexer($this->source->iterateAssociative(sprintf($requete, 'id', 'id')), $normaliser),
            $this->indexer($this->cible()->iterateAssociative(sprintf($requete, 'old_id', 'old_id')), $normaliser),
            static fn (): string => 'étudiant non importé',
        );
    }

    private function inscriptions(): ResultatControle
    {
        $attendus = $this->indexer($this->source->iterateAssociative(sprintf(
            "SELECT DISTINCT CONCAT(l.etudiant_id, '|', l.semestre_id) AS cle FROM (%s) l INNER JOIN annee_universitaire au ON au.id = l.annee_universitaire_id WHERE au.annee = %d",
            InscriptionsCourantesV3::lignesScolariteSql(),
            self::ANNEE,
        )), static fn (): array => []);

        return Comparateur::comparer(
            'Inscriptions semestrielles '.self::ANNEE,
            $attendus,
            $this->inscriptionsV4(),
            $this->motifEtudiant('structure du semestre non résolue'),
        );
    }

    /** Moyennes de toutes les années, telles que stockées par la V3. */
    private function resultatsSemestriels(): ResultatControle
    {
        $attendus = [];
        $sql = <<<'SQL'
SELECT sc.etudiant_id, au.annee, sc.semestre_id, sc.moyenne, sc.nb_absences, sc.moyennes_matieres, sc.moyennes_ues
FROM scolarite sc
INNER JOIN annee_universitaire au ON au.id = sc.annee_universitaire_id
INNER JOIN semestre s ON s.id = sc.semestre_id
ORDER BY sc.id
SQL;
        foreach ($this->source->iterateAssociative($sql) as $ligne) {
            // Les doublons V3 sont départagés par l'id le plus récent.
            $attendus[$ligne['etudiant_id'].'|'.$ligne['annee'].'|'.$ligne['semestre_id']] = [
                'moyenne' => null !== $ligne['moyenne'] ? (float) $ligne['moyenne'] : null,
                'absences' => (int) $ligne['nb_absences'],
                ...$this->resumeMoyennes('enseignements', $this->decoder($ligne['moyennes_matieres'])),
                ...$this->resumeMoyennes('ue', $this->decoder($ligne['moyennes_ues'])),
            ];
        }

        $obtenus = [];
        foreach ($this->cible()->iterateAssociative($this->sqlInscriptionsV4()) as $ligne) {
            $contexte = json_decode((string) $ligne['legacy_context'], true) ?: [];
            $obtenus[$ligne['etudiant'].'|'.$ligne['annee'].'|'.($ligne['semestre'] ?? $contexte['semestre']['oldId'] ?? '')] = [
                'moyenne' => null !== $ligne['moyenne'] ? (float) $ligne['moyenne'] : null,
                'absences' => (int) $ligne['nb_absences'],
                ...$this->resumeMoyennes('enseignements', $contexte['resultatsV3']['moyennesMatieres'] ?? null),
                ...$this->resumeMoyennes('ue', $contexte['resultatsV3']['moyennesUes'] ?? null),
            ];
        }

        return Comparateur::comparer('Moyennes semestrielles (toutes années)', $attendus, $obtenus, $this->motifEtudiant('inscription non importée'));
    }

    private function evaluations(): ResultatControle
    {
        $attendus = $this->indexer($this->source->iterateAssociative(sprintf(
            "SELECT e.id AS cle, e.coefficient, e.semestre_id, e.id_matiere FROM evaluation e INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id WHERE au.annee = %d AND e.type_matiere IN ('matiere', 'ressource', 'sae')",
            self::ANNEE,
        )), static fn (array $l): array => $l);

        $parUuid = $this->indexer($this->cible()->iterateAssociative(
            'SELECT HEX(e.uuid) AS cle, e.coeff, s.old_id AS semestre, en.old_id AS enseignement FROM scol_evaluation e LEFT JOIN structure_semestre s ON s.id = e.semestre_id LEFT JOIN scol_enseignement en ON en.id = e.enseignement_id'
        ), static fn (array $l): array => [
            'coefficient' => null !== $l['coeff'] ? (float) $l['coeff'] : null,
            'semestre' => $l['semestre'],
            'enseignement' => $l['enseignement'],
        ]);

        return $this->parIdentifiant('Évaluations '.self::ANNEE, 'evaluation', $attendus, $parUuid, static fn (array $l): array => [
            'coefficient' => null !== $l['coefficient'] ? (float) $l['coefficient'] : null,
            'semestre' => $l['semestre_id'],
            'enseignement' => $l['id_matiere'],
        ], static fn (): string => 'évaluation non importée');
    }

    private function notes(): ResultatControle
    {
        $attendus = [];
        $sql = sprintf(<<<'SQL'
SELECT n.id, n.etudiant_id, n.note, n.absence_justifie, e.id AS evaluation, e.semestre_id
FROM note n
INNER JOIN evaluation e ON e.id = n.evaluation_id
INNER JOIN annee_universitaire au ON au.id = e.annee_universitaire_id
INNER JOIN etudiant etu ON etu.id = n.etudiant_id
WHERE au.annee = %d AND etu.annee_sortie = 0 AND e.type_matiere IN ('matiere', 'ressource', 'sae')
SQL, self::ANNEE);
        $cles = [];
        foreach ($this->source->iterateAssociative($sql) as $ligne) {
            $valeur = null !== $ligne['note'] ? (float) $ligne['note'] : null;
            [$statut, $note] = match (true) {
                (bool) $ligne['absence_justifie'] => [EtudiantNote::STATUT_ABSENT_JUSTIFIE, null !== $valeur && $valeur >= -0.01 && $valeur <= 20 ? $valeur : -0.01],
                null !== $valeur && $valeur < 0 => [EtudiantNote::STATUT_ABSENT_INJUSTIFIE, 0.0],
                default => [EtudiantNote::STATUT_PRESENT, $valeur],
            };
            $attendus[$ligne['id']] = ['note' => $note, 'statut' => $statut];
            $cles[$ligne['id']] = [$this->hexUuid('evaluation', (int) $ligne['evaluation']).'|'.$ligne['etudiant_id'], $ligne['etudiant_id'].'|'.$ligne['semestre_id']];
        }

        $v4 = $this->indexer($this->cible()->iterateAssociative(<<<'SQL'
SELECT CONCAT(HEX(ev.uuid), '|', et.old_id) AS cle, n.note, n.presence_statut
FROM etudiant_note n
INNER JOIN scol_evaluation ev ON ev.id = n.evaluation_id
INNER JOIN etudiant_scolarite_semestre ss ON ss.id = n.scolarite_semestre_id
INNER JOIN etudiant_scolarite sc ON sc.id = ss.scolarite_id
INNER JOIN etudiant et ON et.id = sc.etudiant_id
SQL), static fn (array $l): array => ['note' => null !== $l['note'] ? (float) $l['note'] : null, 'statut' => $l['presence_statut']]);
        $obtenus = [];
        foreach ($cles as $id => [$cle]) {
            if (isset($v4[$cle])) {
                $obtenus[$id] = $v4[$cle];
            }
        }
        $inscriptions = $this->inscriptionsV4();

        return Comparateur::comparer('Notes '.self::ANNEE, $attendus, $obtenus, static fn (string $id): string => isset($inscriptions[$cles[$id][1]])
            ? 'inscription présente, note non importée'
            : 'étudiant sans inscription sur le semestre de l’évaluation');
    }

    private function absences(): ResultatControle
    {
        $attendus = $this->indexer($this->source->iterateAssociative(sprintf(
            'SELECT a.id AS cle, a.etudiant_id, a.semestre_id, a.date_justifie FROM absence a INNER JOIN annee_universitaire au ON au.id = a.annee_universitaire_id INNER JOIN etudiant etu ON etu.id = a.etudiant_id WHERE au.annee = %d AND etu.annee_sortie = 0',
            self::ANNEE,
        )), static fn (array $l): array => $l);

        $parUuid = $this->indexer($this->cible()->iterateAssociative($this->sqlRattachementV4('a.date_justification', 'etudiant_absence')), static fn (array $l): array => [
            'etudiant' => $l['etudiant'],
            'semestre' => $l['semestre'],
            'justification' => $l['date_justification'] ? substr((string) $l['date_justification'], 0, 19) : null,
        ]);
        $inscriptions = $this->inscriptionsV4();

        return $this->parIdentifiant('Absences '.self::ANNEE, 'absence', $attendus, $parUuid, static fn (array $l): array => [
            'etudiant' => $l['etudiant_id'],
            'semestre' => $l['semestre_id'],
            'justification' => $l['date_justifie'] ? substr((string) $l['date_justifie'], 0, 19) : null,
        ], static fn (array $l): string => isset($inscriptions[$l['etudiant_id'].'|'.$l['semestre_id']])
            ? 'inscription présente, absence non importée'
            : 'étudiant sans inscription sur le semestre de l’absence');
    }

    private function justificatifs(): ResultatControle
    {
        $attendus = $this->indexer($this->source->iterateAssociative(sprintf(
            'SELECT j.id AS cle, j.etudiant_id, j.semestre_id, j.date_heure_debut, j.date_heure_fin, j.etat FROM absence_justificatif j INNER JOIN annee_universitaire au ON au.id = j.annee_universitaire_id INNER JOIN etudiant etu ON etu.id = j.etudiant_id WHERE au.annee = %d AND etu.annee_sortie = 0',
            self::ANNEE,
        )), static fn (array $l): array => $l);

        $parUuid = $this->indexer($this->cible()->iterateAssociative($this->sqlRattachementV4('a.debut, a.fin, a.etat', 'etudiant_absence_justificatif')), static fn (array $l): array => [
            'etudiant' => $l['etudiant'],
            'semestre' => $l['semestre'],
            'debut' => substr((string) $l['debut'], 0, 19),
            'fin' => substr((string) $l['fin'], 0, 19),
            'etat' => $l['etat'],
        ]);
        $inscriptions = $this->inscriptionsV4();

        return $this->parIdentifiant('Justificatifs '.self::ANNEE, 'absence_justificatif', $attendus, $parUuid, static fn (array $l): array => [
            'etudiant' => $l['etudiant_id'],
            'semestre' => $l['semestre_id'],
            'debut' => substr((string) $l['date_heure_debut'], 0, 19),
            'fin' => substr((string) $l['date_heure_fin'], 0, 19),
            // Valeurs de IntranetBundle\Enum\EtatJustificatifEnum, recopiées : le rapprochement ne dépend pas du module.
            'etat' => match (strtoupper((string) $l['etat'])) {
                'A' => 1, // VALIDE
                'R' => 2, // REFUSE
                default => 0, // EN_ATTENTE
            },
        ], static fn (array $l): string => isset($inscriptions[$l['etudiant_id'].'|'.$l['semestre_id']])
            ? 'inscription présente, justificatif non importé'
            : 'étudiant sans inscription sur le semestre du justificatif');
    }

    private function affectationsGroupes(): ResultatControle
    {
        $attendus = $this->indexer($this->source->iterateAssociative(
            "SELECT CONCAT(etudiant_id, '|', groupe_id) AS cle FROM etudiant_groupe"
        ), static fn (): array => []);
        $obtenus = $this->indexer($this->cible()->iterateAssociative(<<<'SQL'
SELECT CONCAT(et.old_id, '|', g.old_id) AS cle
FROM etudiant_scolarite_semestre_structure_groupe l
INNER JOIN structure_groupe g ON g.id = l.structure_groupe_id
INNER JOIN etudiant_scolarite_semestre ss ON ss.id = l.etudiant_scolarite_semestre_id
INNER JOIN etudiant_scolarite sc ON sc.id = ss.scolarite_id
INNER JOIN etudiant et ON et.id = sc.etudiant_id
SQL), static fn (): array => []);
        $inscrits = [];
        foreach (array_keys($this->inscriptionsV4()) as $cle) {
            $inscrits[strtok($cle, '|')] = true;
        }

        return Comparateur::comparer('Affectations aux groupes', $attendus, $obtenus, static fn (string $cle): string => isset($inscrits[strtok($cle, '|')])
            ? 'groupe étranger aux semestres de l’étudiant en '.self::ANNEE
            : 'étudiant sans inscription '.self::ANNEE);
    }

    private function previsionnels(): ResultatControle
    {
        $valeurs = static fn (array $l): array => ['CM' => (float) $l['cm'], 'TD' => (float) $l['td'], 'TP' => (float) $l['tp']];
        $attendus = $this->indexer($this->source->iterateAssociative(sprintf(<<<'SQL'
SELECT CONCAT(COALESCE(personnel_id, 0), '|', COALESCE(type_matiere, ''), '|', COALESCE(id_matiere, 0)) AS cle,
       SUM(nb_hcm * nb_gr_cm) AS cm, SUM(nb_htd * nb_gr_td) AS td, SUM(nb_htp * nb_gr_tp) AS tp
FROM previsionnel WHERE annee = %d
GROUP BY personnel_id, type_matiere, id_matiere
SQL, self::ANNEE)), $valeurs);
        $obtenus = $this->indexer($this->cible()->iterateAssociative(sprintf(<<<'SQL'
SELECT CONCAT(pe.old_id, '|', en.type, '|', en.old_id) AS cle,
       SUM(JSON_VALUE(p.heures, '$.CM')) AS cm, SUM(JSON_VALUE(p.heures, '$.TD')) AS td, SUM(JSON_VALUE(p.heures, '$.TP')) AS tp
FROM previsionnel p
INNER JOIN structure_annee_universitaire au ON au.id = p.annee_universitaire_id AND au.annee = %d
INNER JOIN personnel pe ON pe.id = p.personnel_id
INNER JOIN scol_enseignement en ON en.id = p.enseignement_id
GROUP BY pe.old_id, en.type, en.old_id
SQL, self::ANNEE)), $valeurs);
        $personnels = $this->indexer($this->cible()->iterateAssociative('SELECT old_id AS cle FROM personnel WHERE old_id IS NOT NULL'), static fn (): array => []);

        return Comparateur::comparer('Prévisionnels '.self::ANNEE.' (heures)', $attendus, $obtenus, static fn (string $cle): string => match (true) {
            str_starts_with($cle, '0|') => 'ligne sans enseignant en V3',
            isset($personnels[strtok($cle, '|')]) => 'matière, ressource ou SAÉ sans correspondance',
            default => 'enseignant introuvable',
        });
    }

    /**
     * Rapprochement ligne à ligne : l'UUID V4 attendu se calcule depuis l'id V3.
     *
     * @param array<string, array<string, mixed>>                          $lignesV3 indexées par id V3
     * @param array<string, array<string, scalar|null>>                    $parUuid  indexées par UUID V4 en hexadécimal
     * @param callable(array<string, mixed>): array<string, scalar|null>   $valeurs
     * @param callable(array<string, mixed>): string                       $motif
     */
    private function parIdentifiant(string $domaine, string $table, array $lignesV3, array $parUuid, callable $valeurs, callable $motif): ResultatControle
    {
        $attendus = $obtenus = [];
        foreach ($lignesV3 as $id => $ligne) {
            $attendus[$id] = $valeurs($ligne);
            $uuid = $this->hexUuid($table, (int) $id);
            if (isset($parUuid[$uuid])) {
                $obtenus[$id] = $parUuid[$uuid];
            }
        }

        return Comparateur::comparer($domaine, $attendus, $obtenus, static fn (string $id): string => $motif($lignesV3[$id]));
    }

    private function hexUuid(string $table, int $id): string
    {
        return strtoupper(bin2hex(IdentifiantV3::uuid($table, $id)->toBinary()));
    }

    /**
     * @param iterable<array<string, mixed>>                     $lignes
     * @param callable(array<string, mixed>): array<mixed>       $valeurs
     *
     * @return array<string, array<mixed>>
     */
    private function indexer(iterable $lignes, callable $valeurs): array
    {
        $index = [];
        foreach ($lignes as $ligne) {
            $cle = (string) $ligne['cle'];
            unset($ligne['cle']);
            $index[$cle] = $valeurs($ligne);
        }

        return $index;
    }

    /** @return array<string, array<never>> inscriptions V4 de l'année, clé « étudiant|semestre » V3 */
    private function inscriptionsV4(): array
    {
        $index = [];
        foreach ($this->cible()->iterateAssociative($this->sqlInscriptionsV4()) as $ligne) {
            if (self::ANNEE === (int) $ligne['annee']) {
                $index[$ligne['etudiant'].'|'.$ligne['semestre']] = [];
            }
        }

        return $index;
    }

    private function sqlInscriptionsV4(): string
    {
        return <<<'SQL'
SELECT et.old_id AS etudiant, au.annee, s.old_id AS semestre, ss.moyenne, ss.nb_absences, ss.legacy_context
FROM etudiant_scolarite_semestre ss
INNER JOIN etudiant_scolarite sc ON sc.id = ss.scolarite_id
INNER JOIN etudiant et ON et.id = sc.etudiant_id
INNER JOIN structure_annee_universitaire au ON au.id = sc.annee_universitaire_id
LEFT JOIN structure_semestre s ON s.id = ss.semestre_id
SQL;
    }

    private function sqlRattachementV4(string $colonnes, string $table): string
    {
        return sprintf(<<<'SQL'
SELECT HEX(a.uuid) AS cle, et.old_id AS etudiant, s.old_id AS semestre, %s
FROM %s a
INNER JOIN etudiant_scolarite_semestre ss ON ss.id = a.scolarite_semestre_id
INNER JOIN etudiant_scolarite sc ON sc.id = ss.scolarite_id
INNER JOIN etudiant et ON et.id = sc.etudiant_id
LEFT JOIN structure_semestre s ON s.id = ss.semestre_id
SQL, $colonnes, $table);
    }

    /** @return callable(string): string */
    private function motifEtudiant(string $defaut): callable
    {
        $etudiants = $this->indexer($this->cible()->iterateAssociative('SELECT old_id AS cle FROM etudiant WHERE old_id IS NOT NULL'), static fn (): array => []);

        return static fn (string $cle): string => isset($etudiants[strtok($cle, '|')]) ? $defaut : 'étudiant non importé';
    }

    /**
     * @param array<mixed>|null $moyennes
     *
     * @return array<string, int|float>
     */
    private function resumeMoyennes(string $prefixe, ?array $moyennes): array
    {
        $valeurs = array_map(static fn (mixed $m): float => (float) (\is_array($m) ? $m['moyenne'] ?? 0 : 0), $moyennes ?? []);

        return ['nombre_'.$prefixe => \count($valeurs), 'somme_'.$prefixe => (float) array_sum($valeurs)];
    }

    /** @return array<mixed>|null */
    private function decoder(mixed $valeur): ?array
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }
        $decode = @unserialize((string) $valeur, ['allowed_classes' => false]);
        if (!\is_array($decode)) {
            $decode = json_decode((string) $valeur, true);
        }

        return \is_array($decode) ? $decode : null;
    }

    private function cible(): Connection
    {
        return $this->entityManager->getConnection();
    }
}

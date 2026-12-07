<?php

declare(strict_types=1);

namespace App\Organisation;

use App\Entity\Etablissement;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;

/**
 * Suppression définitive d'un établissement et de toutes ses données (super administrateur).
 *
 * Les lignes à supprimer sont calculées table par table (identifiants), puis supprimées en SQL par lots,
 * des feuilles vers la racine, dans une seule transaction. L'ordre est déduit des clés étrangères du mapping
 * Doctrine. Une ligne conservée qui référence une ligne supprimée est détachée (colonne mise à null)
 * si la colonne l'accepte et que la base ne le fait pas déjà ; sinon la transaction est annulée.
 *
 * Données communes conservées : années universitaires, référentiels APC sans département, parcours APC,
 * types de diplôme, bacs, salles, fournisseurs, entreprises de stage, modèles d'e-mails sans département,
 * configuration d'instance. Les questionnaires du département sont conservés sans département (SET NULL).
 * Comptes : un personnel est supprimé seulement s'il n'a plus aucun rattachement, aucune affectation de
 * département ni habilitation d'instance, et qu'aucune donnée conservée ne l'exige ; un étudiant seulement
 * s'il n'a plus aucune scolarité ailleurs. Les autres sont détachés. Les fichiers déposés sur le disque
 * (documents, logos) ne sont pas supprimés.
 */
final class SuppressionEtablissement
{
    /** Au-delà, la suppression passe par la commande console (durée d'une requête HTTP). */
    public const SEUIL_API = 20000;

    private const LOT = 2000;

    /** Libellés des tables supprimées, dans l'ordre d'affichage de l'inventaire. */
    public const LIBELLES = [
        'structure_departement' => 'Départements',
        'structure_service' => 'Services',
        'structure_diplome' => 'Diplômes',
        'structure_pn' => 'Programmes nationaux',
        'structure_annee' => 'Années de formation',
        'structure_semestre' => 'Semestres',
        'structure_ue' => 'UE',
        'scol_enseignement' => 'Enseignements',
        'scol_enseignement_ue' => 'Liens enseignement / UE',
        'structure_groupe' => 'Groupes',
        'etudiant_scolarite' => 'Scolarités étudiantes',
        'etudiant_scolarite_semestre' => 'Inscriptions semestrielles',
        'scol_evaluation' => 'Évaluations',
        'etudiant_note' => 'Notes',
        'scol_evaluation_rattrapage' => 'Rattrapages',
        'moyenne_enseignement' => 'Moyennes d’enseignement',
        'moyenne_ue' => 'Moyennes d’UE',
        'edt_event' => 'Créneaux d’emploi du temps',
        'edt_appel' => 'Appels',
        'edt_contraintes_semestre' => 'Contraintes EDT',
        'etudiant_absence' => 'Absences',
        'etudiant_absence_justificatif' => 'Justificatifs d’absence',
        'intranet_sous_commission' => 'Sous-commissions',
        'intranet_sous_commission_revision' => 'Révisions de sous-commission',
        'intranet_resultat_sous_commission' => 'Résultats de sous-commission',
        'previsionnel' => 'Prévisionnel',
        'plan_cours' => 'Plans de cours',
        'intranet_avancement_enseignement' => 'Avancements d’enseignement',
        'personnel_enseignant_hrs' => 'Heures complémentaires (HRS)',
        'stage_periode' => 'Périodes de stage',
        'stage_etudiant' => 'Stages étudiants',
        'unifolio_campagne' => 'Campagnes Unifolio',
        'unifolio_parametrage_formation' => 'Paramétrages Unifolio',
        'unifolio_grille' => 'Grilles Unifolio',
        'unifolio_grille_version' => 'Versions de grille',
        'unifolio_grille_critere' => 'Critères de grille',
        'unifolio_grille_echelon' => 'Échelons de grille',
        'unifolio_portfolio_modele' => 'Modèles de portfolio',
        'unifolio_evaluation' => 'Évaluations Unifolio',
        'unifolio_auto_evaluation' => 'Auto-évaluations Unifolio',
        'unifolio_reponse_critere' => 'Réponses aux critères',
        'apc_referentiel' => 'Référentiels APC du département',
        'apc_competence' => 'Compétences APC',
        'apc_niveau' => 'Niveaux APC',
        'apc_apprentissage_critique' => 'Apprentissages critiques',
        'departement_actualite' => 'Actualités',
        'email_template' => 'Modèles d’e-mails du département',
        'document_category' => 'Catégories de documents',
        'document' => 'Documents',
        'finance_bon_commande' => 'Bons de commande',
        'message' => 'Messages',
        'helpdesk_categorie' => 'Catégories helpdesk',
        'helpdesk_ticket' => 'Tickets helpdesk',
        'helpdesk_message' => 'Messages helpdesk',
        'parcauto_vehicule' => 'Véhicules',
        'parcauto_reservation' => 'Réservations de véhicules',
        'parcauto_journal_vehicule' => 'Journal des véhicules',
        'parcauto_echeance_entretien' => 'Échéances d’entretien',
        'structure_departement_personnel' => 'Affectations de département',
        'personnel_service' => 'Affectations de service',
        'personnel_etablissement' => 'Rattachements de personnels',
        'reset_token' => 'Jetons de réinitialisation',
        'personnel' => 'Personnels supprimés',
        'etudiant' => 'Étudiants supprimés',
        'etablissement' => 'Établissement',
    ];

    public const COMMANDE = 'php bin/console app:etablissement:supprimer';

    public function __construct(private readonly EntityManagerInterface $em) {}

    /** Motif qui interdit la suppression (hors droits), ou null : établissement actif ou dernier établissement. */
    public function raisonRefus(Etablissement $etablissement): ?string
    {
        if ($etablissement->isActif()) return 'Désactivez d’abord l’établissement : la désactivation coupe l’accès sans rien supprimer.';
        return $this->em->getRepository(Etablissement::class)->count([]) <= 1 ? 'Le dernier établissement de l’installation ne peut pas être supprimé.' : null;
    }

    /**
     * Nombre de lignes supprimées par table, et comptes conservés mais détachés.
     *
     * @return array{supprimes: list<array{table: string, libelle: string, nombre: int}>, conserves: list<array{cle: string, libelle: string, nombre: int}>, total: int}
     */
    public function inventaire(Etablissement $etablissement, ?int $utilisateurCourant = null): array
    {
        $plan = $this->plan((int) $etablissement->getId(), $utilisateurCourant);
        $supprimes = [];
        foreach (self::LIBELLES as $table => $libelle) {
            $nombre = count($plan['ids'][$table] ?? []);
            if ($nombre > 0) $supprimes[] = ['table' => $table, 'libelle' => $libelle, 'nombre' => $nombre];
        }
        return [
            'supprimes' => $supprimes,
            'conserves' => [
                ['cle' => 'personnels_detaches', 'libelle' => 'Personnels conservés (rattachés ailleurs, habilitation d’instance ou données conservées)', 'nombre' => count($plan['personnelsConserves'])],
                ['cle' => 'etudiants_detaches', 'libelle' => 'Étudiants conservés (scolarité ailleurs ou données conservées)', 'nombre' => count($plan['etudiantsConserves'])],
            ],
            'total' => array_sum(array_column($supprimes, 'nombre')),
        ];
    }

    /**
     * Supprime l'établissement et ses données dans une transaction ; tout est annulé en cas d'erreur.
     *
     * @return array<string, int> lignes supprimées par table
     */
    public function supprimer(Etablissement $etablissement, ?int $utilisateurCourant = null): array
    {
        $db = $this->connexion();
        $resultat = $db->transactional(function () use ($etablissement, $utilisateurCourant, $db): array {
            $plan = $this->plan((int) $etablissement->getId(), $utilisateurCourant);
            $usernames = array_merge(
                $this->colonne('SELECT username FROM personnel WHERE id IN ({ids})', $plan['ids']['personnel'] ?? []),
                $this->colonne('SELECT username FROM etudiant WHERE id IN ({ids})', $plan['ids']['etudiant'] ?? []),
            );
            $supprimes = [];
            foreach ($this->ordre(array_keys(array_filter($plan['ids']))) as $table) {
                $supprimes[$table] = $this->supprimerTable($table, $plan['ids'][$table]);
            }
            foreach (array_chunk($usernames, self::LOT) as $lot) {
                $db->executeStatement('DELETE FROM refresh_token WHERE username IN (?)', [$lot], [\Doctrine\DBAL\ArrayParameterType::STRING]);
            }
            return $supprimes;
        });
        $this->em->clear();
        return $resultat;
    }

    /**
     * Identifiants à supprimer par table et comptes conservés.
     *
     * @return array{ids: array<string, list<int>>, personnelsConserves: list<int>, etudiantsConserves: list<int>}
     */
    private function plan(int $e, ?int $utilisateurCourant): array
    {
        $ids = [];
        $q = function (string $table, string $sql) use (&$ids): void {
            $ids[$table] = array_values(array_unique(array_merge($ids[$table] ?? [], $this->selection($sql, $ids))));
        };

        $q('etablissement', "SELECT id FROM etablissement WHERE id = $e");
        $q('structure_departement', "SELECT id FROM structure_departement WHERE etablissement_id = $e");
        $q('structure_service', "SELECT id FROM structure_service WHERE etablissement_id = $e");
        $q('personnel_etablissement', "SELECT id FROM personnel_etablissement WHERE etablissement_id = $e");
        $q('personnel_service', 'SELECT id FROM personnel_service WHERE service_id IN ({structure_service}) OR rattachement_id IN ({personnel_etablissement})');
        $q('structure_departement_personnel', 'SELECT id FROM structure_departement_personnel WHERE departement_id IN ({structure_departement})');

        // Formation : diplômes du département (et sous-diplômes), puis PN, années, semestres, UE.
        $q('structure_diplome', 'SELECT id FROM structure_diplome WHERE departement_id IN ({structure_departement})');
        $this->descendants($ids, 'structure_diplome', 'parent_id');
        $q('structure_pn', 'SELECT id FROM structure_pn WHERE diplome_id IN ({structure_diplome})');
        $q('structure_annee', 'SELECT id FROM structure_annee WHERE pn_id IN ({structure_pn})');
        $q('structure_semestre', 'SELECT id FROM structure_semestre WHERE annee_id IN ({structure_annee})');
        $q('structure_ue', 'SELECT id FROM structure_ue WHERE semestre_id IN ({structure_semestre})');
        // Enseignements et groupes : seulement ceux qui ne servent à aucune UE ou aucun semestre conservé.
        $q('scol_enseignement', 'SELECT enseignement_id FROM scol_enseignement_ue WHERE ue_id IN ({structure_ue}) AND enseignement_id NOT IN (SELECT enseignement_id FROM scol_enseignement_ue WHERE enseignement_id IS NOT NULL AND (ue_id IS NULL OR ue_id NOT IN ({structure_ue})))');
        $this->descendants($ids, 'scol_enseignement', 'parent_id');
        $q('scol_enseignement_ue', 'SELECT id FROM scol_enseignement_ue WHERE ue_id IN ({structure_ue}) OR enseignement_id IN ({scol_enseignement})');
        $q('structure_groupe', 'SELECT structure_groupe_id FROM structure_groupe_structure_semestre WHERE structure_semestre_id IN ({structure_semestre}) AND structure_groupe_id NOT IN (SELECT structure_groupe_id FROM structure_groupe_structure_semestre WHERE structure_semestre_id NOT IN ({structure_semestre}))');
        $this->descendants($ids, 'structure_groupe', 'parent_id');

        // Scolarité.
        $q('etudiant_scolarite', 'SELECT id FROM etudiant_scolarite WHERE departement_id IN ({structure_departement})');
        $q('etudiant_scolarite_semestre', 'SELECT id FROM etudiant_scolarite_semestre WHERE scolarite_id IN ({etudiant_scolarite}) OR (scolarite_id IS NULL AND semestre_id IN ({structure_semestre}))');
        $q('scol_evaluation', 'SELECT id FROM scol_evaluation WHERE semestre_id IN ({structure_semestre}) OR enseignement_id IN ({scol_enseignement})');
        $this->descendants($ids, 'scol_evaluation', 'parent_id');
        $q('etudiant_note', 'SELECT id FROM etudiant_note WHERE scolarite_semestre_id IN ({etudiant_scolarite_semestre}) OR evaluation_id IN ({scol_evaluation})');
        $q('scol_evaluation_rattrapage', 'SELECT id FROM scol_evaluation_rattrapage WHERE evaluation_id IN ({scol_evaluation})');
        $q('moyenne_enseignement', 'SELECT id FROM moyenne_enseignement WHERE etudiant_scolarite_semestre_id IN ({etudiant_scolarite_semestre}) OR enseignement_id IN ({scol_enseignement})');
        $q('moyenne_ue', 'SELECT id FROM moyenne_ue WHERE etudiant_scolarite_semestre_id IN ({etudiant_scolarite_semestre}) OR ue_id IN ({structure_ue})');
        $q('edt_event', 'SELECT id FROM edt_event WHERE semestre_id IN ({structure_semestre}) OR groupe_id IN ({structure_groupe}) OR enseignement_id IN ({scol_enseignement})');
        $q('edt_appel', 'SELECT id FROM edt_appel WHERE edt_event_id IN ({edt_event})');
        $q('edt_contraintes_semestre', 'SELECT id FROM edt_contraintes_semestre WHERE semestre_id IN ({structure_semestre})');
        $q('etudiant_absence', 'SELECT id FROM etudiant_absence WHERE event_id IN ({edt_event}) OR scolarite_semestre_id IN ({etudiant_scolarite_semestre})');
        $q('etudiant_absence_justificatif', 'SELECT id FROM etudiant_absence_justificatif WHERE scolarite_semestre_id IN ({etudiant_scolarite_semestre})');
        $q('intranet_sous_commission', 'SELECT id FROM intranet_sous_commission WHERE semestre_id IN ({structure_semestre})');
        $q('intranet_sous_commission_revision', 'SELECT id FROM intranet_sous_commission_revision WHERE sous_commission_id IN ({intranet_sous_commission})');
        $q('intranet_resultat_sous_commission', 'SELECT id FROM intranet_resultat_sous_commission WHERE inscription_id IN ({etudiant_scolarite_semestre}) OR revision_id IN ({intranet_sous_commission_revision})');
        $q('previsionnel', 'SELECT id FROM previsionnel WHERE enseignement_id IN ({scol_enseignement})');
        $q('plan_cours', 'SELECT id FROM plan_cours WHERE enseignement_id IN ({scol_enseignement})');
        $q('intranet_avancement_enseignement', 'SELECT id FROM intranet_avancement_enseignement WHERE enseignement_id IN ({scol_enseignement}) OR groupe_id IN ({structure_groupe})');
        $q('personnel_enseignant_hrs', 'SELECT id FROM personnel_enseignant_hrs WHERE semestre_id IN ({structure_semestre}) OR diplome_id IN ({structure_diplome})');
        $q('stage_periode', 'SELECT id FROM stage_periode WHERE semestre_programme_id IN ({structure_semestre})');
        $q('stage_etudiant', 'SELECT id FROM stage_etudiant WHERE stage_periode_id IN ({stage_periode})');

        // Unifolio.
        $q('unifolio_campagne', 'SELECT id FROM unifolio_campagne WHERE diplome_id IN ({structure_diplome}) OR annee_formation_id IN ({structure_annee})');
        $q('unifolio_parametrage_formation', 'SELECT id FROM unifolio_parametrage_formation WHERE diplome_id IN ({structure_diplome})');
        $q('unifolio_grille', 'SELECT id FROM unifolio_grille WHERE departement_id IN ({structure_departement}) OR diplome_id IN ({structure_diplome})');
        $q('unifolio_grille_version', 'SELECT id FROM unifolio_grille_version WHERE grille_id IN ({unifolio_grille})');
        $q('unifolio_grille_critere', 'SELECT id FROM unifolio_grille_critere WHERE version_id IN ({unifolio_grille_version})');
        $q('unifolio_grille_echelon', 'SELECT id FROM unifolio_grille_echelon WHERE version_id IN ({unifolio_grille_version})');
        $q('unifolio_portfolio_modele', 'SELECT id FROM unifolio_portfolio_modele WHERE departement_id IN ({structure_departement}) OR diplome_id IN ({structure_diplome})');
        $q('unifolio_evaluation', 'SELECT id FROM unifolio_evaluation WHERE scolarite_id IN ({etudiant_scolarite}) OR campagne_id IN ({unifolio_campagne})');
        $q('unifolio_auto_evaluation', 'SELECT id FROM unifolio_auto_evaluation WHERE scolarite_id IN ({etudiant_scolarite})');
        $q('unifolio_reponse_critere', 'SELECT id FROM unifolio_reponse_critere WHERE evaluation_id IN ({unifolio_evaluation}) OR auto_evaluation_id IN ({unifolio_auto_evaluation}) OR critere_id IN ({unifolio_grille_critere})');

        // Référentiels APC propres au département (les référentiels sans département sont communs).
        $q('apc_referentiel', 'SELECT id FROM apc_referentiel WHERE departement_id IN ({structure_departement})');
        $q('apc_competence', 'SELECT id FROM apc_competence WHERE referentiel_id IN ({apc_referentiel})');
        $q('apc_niveau', 'SELECT id FROM apc_niveau WHERE competence_id IN ({apc_competence})');
        $q('apc_apprentissage_critique', 'SELECT id FROM apc_apprentissage_critique WHERE niveau_id IN ({apc_niveau})');

        // Données de département, de service et d'établissement.
        $q('departement_actualite', 'SELECT id FROM departement_actualite WHERE departement_id IN ({structure_departement})');
        $q('email_template', 'SELECT id FROM email_template WHERE departement_id IN ({structure_departement})');
        $q('document_category', "SELECT id FROM document_category WHERE etablissement_id = $e OR departement_id IN ({structure_departement})");
        $q('document', "SELECT id FROM document WHERE etablissement_id = $e OR departement_id IN ({structure_departement}) OR category_id IN ({document_category})");
        $q('finance_bon_commande', 'SELECT id FROM finance_bon_commande WHERE departement_id IN ({structure_departement}) OR service_id IN ({structure_service})');
        $q('message', 'SELECT id FROM message WHERE departement_id IN ({structure_departement})');
        $q('helpdesk_categorie', 'SELECT id FROM helpdesk_categorie WHERE service_id IN ({structure_service})');
        $this->descendants($ids, 'helpdesk_categorie', 'parent_id');
        $q('helpdesk_ticket', 'SELECT id FROM helpdesk_ticket WHERE helpdesk_categorie_id IN ({helpdesk_categorie})');
        $q('helpdesk_message', 'SELECT id FROM helpdesk_message WHERE ticket_id IN ({helpdesk_ticket})');
        $q('parcauto_vehicule', "SELECT id FROM parcauto_vehicule WHERE etablissement_id = $e");
        $q('parcauto_reservation', "SELECT id FROM parcauto_reservation WHERE etablissement_demandeur_id = $e OR vehicule_id IN ({parcauto_vehicule})");
        $q('parcauto_journal_vehicule', 'SELECT id FROM parcauto_journal_vehicule WHERE vehicule_id IN ({parcauto_vehicule})');
        $q('parcauto_echeance_entretien', 'SELECT id FROM parcauto_echeance_entretien WHERE vehicule_id IN ({parcauto_vehicule})');

        // Comptes rattachés seulement à cet établissement.
        $personnelsCandidats = $this->selection("SELECT personnel_id FROM personnel_etablissement WHERE id IN ({personnel_etablissement})
            UNION SELECT personnel_id FROM structure_departement_personnel WHERE id IN ({structure_departement_personnel})
            UNION SELECT personnel_id FROM structure_service_personnel WHERE structure_service_id IN ({structure_service})", $ids);
        $ailleurs = $this->selection("SELECT personnel_id FROM personnel_etablissement WHERE etablissement_id <> $e
            UNION SELECT personnel_id FROM structure_departement_personnel WHERE departement_id IS NULL OR departement_id NOT IN ({structure_departement})
            UNION SELECT id FROM personnel WHERE JSON_LENGTH(COALESCE(instance_permissions, '[]')) > 0", $ids);
        $personnels = array_diff($personnelsCandidats, $ailleurs, $utilisateurCourant !== null ? [$utilisateurCourant] : []);
        $ids['personnel'] = array_values(array_diff($personnels, $this->exigesParDesDonneesConservees('personnel', $personnels, $ids)));

        $etudiantsCandidats = $this->selection('SELECT etudiant_id FROM etudiant_scolarite WHERE id IN ({etudiant_scolarite})', $ids);
        $etudiants = array_diff($etudiantsCandidats, $this->selection('SELECT etudiant_id FROM etudiant_scolarite WHERE id NOT IN ({etudiant_scolarite})', $ids));
        $ids['etudiant'] = array_values(array_diff($etudiants, $this->exigesParDesDonneesConservees('etudiant', $etudiants, $ids)));
        // Données propres aux comptes supprimés que la base ne supprime pas d'elle-même.
        $q('scol_evaluation_rattrapage', 'SELECT id FROM scol_evaluation_rattrapage WHERE etudiant_id IN ({etudiant})');
        $q('stage_etudiant', 'SELECT id FROM stage_etudiant WHERE etudiant_id IN ({etudiant})');
        $q('reset_token', 'SELECT id FROM reset_token WHERE personnel_id IN ({personnel}) OR etudiant_id IN ({etudiant})');

        return [
            'ids' => $ids,
            'personnelsConserves' => array_values(array_diff($personnelsCandidats, $ids['personnel'])),
            'etudiantsConserves' => array_values(array_diff($etudiantsCandidats, $ids['etudiant'])),
        ];
    }

    /**
     * Comptes candidats qu'une ligne conservée référence par une colonne obligatoire sans suppression en cascade.
     *
     * @param list<int>|array<int> $candidats
     * @param array<string, list<int>> $ids
     * @return list<int>
     */
    private function exigesParDesDonneesConservees(string $table, array $candidats, array $ids): array
    {
        if ($candidats === []) return [];
        $exiges = [];
        foreach ($this->references($table) as [$source, $colonne, $nullable, $onDelete]) {
            if ($nullable || $onDelete === 'CASCADE') continue;
            $exclus = $source === $table ? [] : ($ids[$source] ?? []);
            $exiges = array_merge($exiges, $this->selection(sprintf(
                'SELECT DISTINCT %1$s FROM %2$s WHERE %1$s IN (%3$s) AND id NOT IN (%4$s)',
                $colonne, $source, $this->liste($candidats), $this->liste($exclus),
            ), $ids));
        }
        return array_values(array_unique($exiges));
    }

    /** Ajoute les descendants (colonne parent) d'un ensemble jusqu'à stabilité. */
    private function descendants(array &$ids, string $table, string $parent): void
    {
        $nouveaux = $ids[$table] ?? [];
        while ($nouveaux !== []) {
            $enfants = array_diff($this->selection("SELECT id FROM $table WHERE $parent IN (".$this->liste($nouveaux).')', $ids), $ids[$table]);
            $ids[$table] = array_values(array_merge($ids[$table], $enfants));
            $nouveaux = array_values($enfants);
        }
    }

    /** Détache les lignes conservées qui référencent les lignes supprimées, puis supprime par lots. */
    private function supprimerTable(string $table, array $ids): int
    {
        $db = $this->connexion();
        $total = 0;
        foreach (array_chunk($ids, self::LOT) as $lot) {
            $liste = $this->liste($lot);
            foreach ($this->references($table) as [$source, $colonne, $nullable, $onDelete]) {
                if ($onDelete === 'CASCADE' || $onDelete === 'SET NULL') continue;
                if ($nullable) {
                    $db->executeStatement("UPDATE $source SET $colonne = NULL WHERE $colonne IN ($liste)");
                } elseif ($source !== $table && $db->fetchOne("SELECT 1 FROM $source WHERE $colonne IN ($liste) LIMIT 1")) {
                    throw new \RuntimeException(sprintf('Suppression impossible : des données conservées de « %s » (%s) dépendent de « %s ».', $source, $colonne, $table));
                }
            }
            $total += (int) $db->executeStatement("DELETE FROM $table WHERE id IN ($liste)");
        }
        return $total;
    }

    /**
     * Ordre de suppression : une table passe après toutes les tables du plan qui la référencent.
     *
     * @param list<string> $tables
     * @return list<string>
     */
    private function ordre(array $tables): array
    {
        $dependances = array_fill_keys($tables, []);
        foreach ($tables as $cible) {
            foreach ($this->references($cible) as [$source]) {
                if ($source !== $cible && isset($dependances[$source])) $dependances[$cible][$source] = true;
            }
        }
        $ordre = [];
        while ($dependances !== []) {
            $prets = array_keys(array_filter($dependances, static fn (array $d) => $d === []));
            if ($prets === []) throw new \LogicException('Dépendances circulaires entre : '.implode(', ', array_keys($dependances)));
            foreach ($prets as $table) {
                $ordre[] = $table;
                unset($dependances[$table]);
                foreach ($dependances as &$d) unset($d[$table]);
                unset($d);
            }
        }
        return $ordre;
    }

    /** @var array<string, list<array{0: string, 1: string, 2: bool, 3: ?string}>>|null */
    private ?array $references = null;

    /**
     * Colonnes (table source, colonne, nullable, onDelete) qui référencent une table, d'après le mapping Doctrine.
     * Les tables de jointure ManyToMany sont en ON DELETE CASCADE et ne sont pas listées.
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: ?string}>
     */
    private function references(string $table): array
    {
        if ($this->references === null) {
            $this->references = [];
            foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
                /** @var ClassMetadata<object> $metadata */
                if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) continue;
                foreach ($metadata->getAssociationMappings() as $mapping) {
                    if (!$mapping->isToOneOwningSide()) continue;
                    $cible = $this->em->getClassMetadata($mapping->targetEntity)->getTableName();
                    foreach ($mapping->joinColumns as $colonne) {
                        $this->references[$cible][] = [$metadata->getTableName(), $colonne->name, $colonne->nullable ?? true, $colonne->onDelete !== null ? strtoupper($colonne->onDelete) : null];
                    }
                }
            }
        }
        return $this->references[$table] ?? [];
    }

    /** Exécute une requête d'identifiants ; `{table}` est remplacé par les identifiants déjà retenus pour cette table. */
    private function selection(string $sql, array $ids): array
    {
        $sql = preg_replace_callback('/\{(\w+)\}/', fn (array $m) => $this->liste($ids[$m[1]] ?? []), $sql);
        return array_values(array_unique(array_map('intval', array_filter($this->connexion()->fetchFirstColumn($sql), static fn ($v) => $v !== null))));
    }

    /** @return list<string> */
    private function colonne(string $sql, array $ids): array
    {
        $resultat = [];
        foreach (array_chunk($ids, self::LOT) as $lot) {
            $resultat = array_merge($resultat, $this->connexion()->fetchFirstColumn(str_replace('{ids}', $this->liste($lot), $sql)));
        }
        return $resultat;
    }

    /** Liste SQL d'entiers ; `-1` (aucun identifiant) pour une liste vide, valable avec IN comme avec NOT IN. */
    private function liste(array $ids): string
    {
        return $ids === [] ? '-1' : implode(',', array_map('intval', $ids));
    }

    private function connexion(): Connection
    {
        return $this->em->getConnection();
    }
}

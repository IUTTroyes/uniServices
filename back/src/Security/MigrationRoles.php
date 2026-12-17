<?php

namespace App\Security;

use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Users\Personnel;

/**
 * Passage des habilitations stockées au catalogue des rôles (docs/ROLES_ET_ACCES.md §5), pour la commande
 * app:roles:migrer. Les quatre niveaux d'un personnel sont traités ensemble :
 * 1. chaque ancien nom est remplacé par son équivalent (CORRESPONDANCES), ou retiré s'il n'en a pas ;
 * 2. un rôle placé à un niveau qu'il ne déclare pas est déplacé s'il figure dans DEPLACES_VERS_ETABLISSEMENT (vers le
 *    rattachement d'établissement de la structure, créé si besoin) ou s'il ne s'attribue qu'à l'instance (SUPER_ADMIN) ;
 *    sinon il est retiré et signalé. SCOLARITE et RELAI_COMM déplacés valent ensuite dans tous les départements de
 *    l'établissement (décision du 14/12/2026) : ces élargissements sont listés à part (« elargis ») ;
 * 3. le module du rôle est ajouté aux modules de l'habilitation qui le reçoit, sans quoi il resterait sans effet.
 * Les entités sont modifiées en mémoire : l'appelant décide d'enregistrer. Une seconde passe ne change rien.
 */
final readonly class MigrationRoles
{
    /** Ancien nom => rôle du catalogue, ou null : retiré sans équivalent. Seule table de correspondance. */
    public const CORRESPONDANCES = [
        'ROLE_ADMIN' => 'ROLE_CHEF_DEPARTEMENT',
        'ROLE_CHEF_DEPT' => 'ROLE_CHEF_DEPARTEMENT',
        'ROLE_SUPER_ADMIN' => 'SUPER_ADMIN',
        'ROLE_NOTE' => 'ROLE_NOTES_MANAGER',
        'ROLE_RESP_NOTES' => 'ROLE_NOTES_MANAGER',
        'ROLE_STAGE' => 'ROLE_STAGE_MANAGER',
        'ROLE_COMPTA' => 'ROLE_PREVISIONNEL_HRS',
        'ROLE_COMPTABILITE' => 'ROLE_PREVISIONNEL_HRS',
        'ROLE_QUALITE' => 'ROLE_QUESTIONNAIRE_MANAGER',
        'ROLE_CHEF_SERVICE_GENERAL' => 'ROLE_PARCAUTO_ENTRETIEN',
        // Retirés sans équivalent : sans effet serveur, ou remplacés par un rôle plus large qu'on n'accorde pas d'office.
        'ROLE_DIRECTION' => null,
        'ROLE_DIRECTEUR_ADJOINT_IUT' => null,
        'ROLE_INFORMATIQUE' => null,
        'ROLE_REFERENT' => null,
        'ROLE_REFERENT_INTRANET' => null,
        'ROLE_REFERENT_PROJET' => null,
        'ROLE_EMAIL_ADMIN' => null,
        'ROLE_PERMANENT' => null,
        'ROLE_PERSONNEL' => null,
        'ROLE_ETUDIANT' => null,
    ];

    /** Rôles qui ne s'attribuent qu'à l'établissement : trouvés sur un département ou un service, ils passent au rattachement d'établissement. */
    public const DEPLACES_VERS_ETABLISSEMENT = ['ROLE_ETAB_ADMIN', 'ROLE_DIRECTEUR_IUT', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', 'ROLE_SCOLARITE', 'ROLE_RELAI_COMM'];

    /** Rôles dont le déplacement vers l'établissement élargit le périmètre à tous ses départements : signalés dans le rapport. */
    public const DEPLACEMENTS_ELARGISSANTS = ['ROLE_SCOLARITE', 'ROLE_RELAI_COMM'];

    public function __construct(private PermissionRegistry $registry) {}

    /**
     * Migre les habilitations d'un personnel.
     *
     * @param callable(Personnel, \App\Entity\Etablissement): PersonnelEtablissement $nouveauRattachement
     * @return array{changements: list<array{niveau: string, avant: list<string>, apres: list<string>}>, retires: list<array{role: string, niveau: string, motif: string}>, elargis: list<array{role: string, niveau: string}>, rattachementsCrees: int}
     */
    public function migrer(Personnel $personnel, callable $nouveauRattachement): array
    {
        $retires = [];
        $elargis = [];
        $crees = 0;
        // Habilitations de travail : niveau, libellé du rapport, rôles, modules et fonction d'écriture.
        $instance = ['niveau' => PermissionDefinition::INSTANCE, 'libelle' => 'instance', 'roles' => array_values($personnel->getInstancePermissions()), 'packages' => array_values($personnel->getInstancePackages()),
            'ecrire' => static fn (array $r, array $p) => $personnel->setInstancePermissions($r)->setInstancePackages($p)];
        $rattachements = [];
        foreach ($personnel->getEtablissementsPersonnel() as $rattachement) {
            $rattachements[$rattachement->getEtablissement()?->getId() ?? spl_object_id($rattachement)] = $this->habilitation(PermissionDefinition::ETABLISSEMENT, 'établissement '.$rattachement->getEtablissement()?->getId(), $rattachement);
        }
        $autres = [];
        foreach ($personnel->getEtablissementsPersonnel() as $rattachement) {
            foreach ($rattachement->getServices() as $service) {
                $autres[] = $this->habilitation(PermissionDefinition::SERVICE, 'service '.$service->getService()?->getId(), $service) + ['etablissement' => $rattachement->getEtablissement()];
            }
        }
        foreach ($personnel->getDepartementsPersonnel() as $affectation) {
            $autres[] = $this->habilitation(PermissionDefinition::DEPARTEMENT, 'département '.$affectation->getDepartement()?->getId(), $affectation) + ['etablissement' => $affectation->getDepartement()?->getEtablissement()];
        }

        $avant = [];
        $sorties = ['instance' => ['roles' => [], 'packages' => $instance['packages']]];
        foreach ($rattachements as $cle => $h) $sorties['e'.$cle] = ['roles' => [], 'packages' => $h['packages']];
        foreach ($autres as $i => $h) $sorties['a'.$i] = ['roles' => [], 'packages' => $h['packages']];
        $sources = ['instance' => $instance];
        foreach ($rattachements as $cle => $h) $sources['e'.$cle] = $h;
        foreach ($autres as $i => $h) $sources['a'.$i] = $h;

        foreach ($sources as $cle => $h) {
            $avant[$cle] = $h['roles'];
            foreach ($h['roles'] as $role) {
                $cible = is_string($role) && array_key_exists($role, self::CORRESPONDANCES) ? self::CORRESPONDANCES[$role] : $role;
                $definition = is_string($cible) ? $this->registry->getPermissionByRole($cible) : null;
                if ($cible === null || $definition === null || $definition->isCalcule() || $definition->isDefaultAccess()) {
                    $retires[] = ['role' => (string) $role, 'niveau' => $h['libelle'], 'motif' => $cible === null ? 'sans équivalent' : ($definition === null ? 'inconnu du registre' : ($definition->isCalcule() ? 'rôle calculé' : 'accordé avec le module'))];
                    continue;
                }
                $destination = null;
                if ($definition->sAttribueA($h['niveau'])) {
                    $destination = $cle;
                } elseif ($definition->sAttribueA(PermissionDefinition::INSTANCE)) {
                    $destination = 'instance';
                } elseif (in_array($cible, self::DEPLACES_VERS_ETABLISSEMENT, true) && ($h['etablissement'] ?? null) !== null) {
                    $etablissement = $h['etablissement'];
                    $id = $etablissement->getId() ?? spl_object_id($etablissement);
                    if (!isset($sources['e'.$id]) && !isset($sorties['e'.$id])) {
                        $nouveau = $nouveauRattachement($personnel, $etablissement);
                        ++$crees;
                        $rattachements[$id] = $this->habilitation(PermissionDefinition::ETABLISSEMENT, 'établissement '.$etablissement->getId(), $nouveau);
                        $sorties['e'.$id] = ['roles' => [], 'packages' => $nouveau->getPackages()];
                        $avant['e'.$id] = $nouveau->getPermissions();
                    }
                    $destination = 'e'.$id;
                    if (in_array($cible, self::DEPLACEMENTS_ELARGISSANTS, true)) {
                        $elargis[] = ['role' => $cible, 'niveau' => $h['libelle']];
                    }
                }
                if ($destination === null) {
                    $retires[] = ['role' => $cible, 'niveau' => $h['libelle'], 'motif' => 'niveau non autorisé ('.implode(', ', $definition->getNiveaux()).')'];
                    continue;
                }
                $sorties[$destination]['roles'][] = $cible;
                if ($definition->getPackage() !== 'auth') $sorties[$destination]['packages'][] = $definition->getPackage();
            }
        }

        $toutes = $sources;
        foreach ($rattachements as $id => $h) $toutes['e'.$id] ??= $h;
        $changements = [];
        foreach ($toutes as $cle => $h) {
            $roles = array_values(array_unique($sorties[$cle]['roles']));
            $packages = array_values(array_unique($sorties[$cle]['packages']));
            if ($roles === array_values($avant[$cle] ?? []) && $packages === array_values($h['packages'])) continue;
            ($h['ecrire'])($roles, $packages);
            if ($roles !== array_values($avant[$cle] ?? [])) {
                $changements[] = ['niveau' => $h['libelle'], 'avant' => array_values($avant[$cle] ?? []), 'apres' => $roles];
            }
        }

        return ['changements' => $changements, 'retires' => $retires, 'elargis' => $elargis, 'rattachementsCrees' => $crees];
    }

    /** @return array{niveau: string, libelle: string, roles: list<string>, packages: list<string>, ecrire: callable} */
    private function habilitation(string $niveau, string $libelle, object $affectation): array
    {
        return [
            'niveau' => $niveau,
            'libelle' => $libelle,
            'roles' => array_values($affectation->getPermissions()),
            'packages' => array_values($affectation->getPackages()),
            'ecrire' => static fn (array $r, array $p) => $affectation->setPermissions($r)->setPackages($p),
        ];
    }
}

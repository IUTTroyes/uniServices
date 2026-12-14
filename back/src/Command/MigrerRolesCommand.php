<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Users\Personnel;
use App\Security\MigrationRoles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Passe les habilitations stockées au catalogue des rôles (MigrationRoles) : personnel.instance_permissions,
 * personnel_etablissement, personnel_service, structure_departement_personnel, et retire les anciens types de compte
 * (ROLE_PERSONNEL, ROLE_ETUDIANT) de etudiant.roles. Simulation par défaut ; --execute enregistre. Idempotente.
 */
#[AsCommand(name: 'app:roles:migrer', description: 'Migre les habilitations vers le catalogue des rôles (simulation par défaut).')]
final class MigrerRolesCommand extends Command
{
    private const TYPES_DE_COMPTE = ['ROLE_PERSONNEL', 'ROLE_ETUDIANT'];

    public function __construct(private readonly EntityManagerInterface $em, private readonly MigrationRoles $migration)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('execute', null, InputOption::VALUE_NONE, 'Enregistre les changements (sans cette option : simulation, rien n’est écrit).')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulation (comportement par défaut).')
            ->addOption('detail', null, InputOption::VALUE_NONE, 'Affiche le détail avant/après par personnel et par niveau.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $executer = (bool) $input->getOption('execute');
        if ($executer && $input->getOption('dry-run')) {
            $io->error('Choisir --dry-run ou --execute.');
            return Command::INVALID;
        }

        $nouveauRattachement = function (Personnel $personnel, Etablissement $etablissement) use ($executer): PersonnelEtablissement {
            $rattachement = (new PersonnelEtablissement())->setPersonnel($personnel)->setEtablissement($etablissement);
            $personnel->addEtablissementPersonnel($rattachement);
            if ($executer) $this->em->persist($rattachement);
            return $rattachement;
        };

        $personnes = 0;
        $parNiveau = [];
        $retires = [];
        $elargis = [];
        $crees = 0;
        $lignes = [];
        foreach ($this->em->getRepository(Personnel::class)->findBy([], ['id' => 'ASC']) as $personnel) {
            $resultat = $this->migration->migrer($personnel, $nouveauRattachement);
            $crees += $resultat['rattachementsCrees'];
            if ($resultat['changements'] !== []) ++$personnes;
            foreach ($resultat['changements'] as $changement) {
                $niveau = strtok($changement['niveau'], ' ');
                $parNiveau[$niveau] = ($parNiveau[$niveau] ?? 0) + 1;
                $lignes[] = [$personnel->getId(), $changement['niveau'], implode(', ', $changement['avant']) ?: '—', implode(', ', $changement['apres']) ?: '—'];
            }
            foreach ($resultat['elargis'] as $deplace) {
                $elargis[$deplace['role']][$personnel->getId()] = true;
            }
            foreach ($resultat['retires'] as $retire) {
                $cle = $retire['role'].' — '.$retire['motif'];
                $retires[$cle] = ($retires[$cle] ?? 0) + 1;
            }
        }

        // etudiant.roles : anciens types de compte seulement (aucun rôle métier n'y est lu).
        $connexion = $this->em->getConnection();
        $etudiants = 0;
        foreach ($connexion->fetchAllAssociative("SELECT id, roles FROM etudiant WHERE roles LIKE '%ROLE_PERSONNEL%' OR roles LIKE '%ROLE_ETUDIANT%'") as $ligne) {
            $roles = json_decode((string) $ligne['roles'], true) ?: [];
            $restants = array_values(array_diff($roles, self::TYPES_DE_COMPTE));
            if ($restants === $roles) continue;
            ++$etudiants;
            foreach (array_intersect($roles, self::TYPES_DE_COMPTE) as $role) {
                $cle = $role.' — ancien type de compte (etudiant.roles)';
                $retires[$cle] = ($retires[$cle] ?? 0) + 1;
            }
            if ($executer) $connexion->update('etudiant', ['roles' => json_encode($restants)], ['id' => $ligne['id']]);
        }

        if ($input->getOption('detail') && $lignes !== []) {
            $io->table(['Personnel', 'Niveau', 'Avant', 'Après'], $lignes);
        }
        $io->section('Décompte');
        $io->listing([
            sprintf('%d personnel(s) modifié(s), %d habilitation(s) : %s', $personnes, array_sum($parNiveau), $parNiveau === [] ? 'aucune' : implode(', ', array_map(static fn ($n, $c) => "$n $c", array_keys($parNiveau), $parNiveau))),
            sprintf('%d rattachement(s) d’établissement à créer', $crees),
            sprintf('%d étudiant(s) avec un ancien type de compte', $etudiants),
        ]);
        if ($retires !== []) {
            ksort($retires);
            $io->section('Rôles retirés (à attribuer de nouveau si besoin)');
            $io->table(['Rôle — motif', 'Occurrences'], array_map(null, array_keys($retires), array_values($retires)));
        }

        if ($elargis !== []) {
            ksort($elargis);
            $io->section('Rôles passés à l’établissement : valent désormais dans tous ses départements');
            $io->table(['Rôle', 'Personnes concernées'], array_map(static fn ($role, $ids) => [$role, count($ids)], array_keys($elargis), array_values($elargis)));
        }

        if (!$executer) {
            $io->note('Simulation : rien n’a été enregistré. Relancer avec --execute pour appliquer.');
            return Command::SUCCESS;
        }
        $this->em->flush();
        $io->success('Habilitations migrées.');
        return Command::SUCCESS;
    }
}

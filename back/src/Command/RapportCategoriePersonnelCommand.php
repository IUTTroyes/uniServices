<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\CategoriePersonnelEnum;
use App\Enum\StatutEnum;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lecture seule : liste les personnels dont la catégorie reste à renseigner
 * et ceux dont le statut contredit les anciens rôles ROLE_TEACHER / ROLE_BIATSS des affectations.
 */
#[AsCommand(name: 'app:personnel:categorie-rapport', description: 'Liste les personnels sans catégorie et les contradictions entre statut et anciens rôles (lecture seule).')]
final class RapportCategoriePersonnelCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $roles = $this->anciensRoles();
        $sansCategorie = $contradictions = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, nom, prenom, statut, categorie, instance_permissions FROM personnel ORDER BY nom, prenom') as $row) {
            $id = (int) $row['id'];
            $anciens = array_values(array_unique([...($roles[$id] ?? []), ...$this->roles($row['instance_permissions'])]));
            $categorieRoles = match (true) {
                $anciens === ['ROLE_TEACHER'] => CategoriePersonnelEnum::ENSEIGNANT,
                $anciens === ['ROLE_BIATSS'] => CategoriePersonnelEnum::BIATSS,
                default => null,
            };
            $categorieStatut = CategoriePersonnelEnum::depuisStatut(StatutEnum::tryFrom((string) $row['statut']));
            $ligne = [$id, trim($row['nom'].' '.$row['prenom']), $row['statut'] ?? '-', $row['categorie'] ?? '-', $anciens === [] ? '-' : implode(', ', $anciens)];

            if ($row['categorie'] === null) {
                $sansCategorie[] = $ligne;
            }
            if ($categorieRoles !== null && $categorieStatut !== null && $categorieRoles !== $categorieStatut) {
                $contradictions[] = $ligne;
            }
        }

        $entetes = ['ID', 'Personnel', 'Statut', 'Catégorie', 'Anciens rôles'];
        $io->section(sprintf('Catégorie à renseigner : %d', count($sansCategorie)));
        if ($sansCategorie !== []) {
            $io->table($entetes, $sansCategorie);
        }
        $io->section(sprintf('Statut contredit par les anciens rôles : %d', count($contradictions)));
        if ($contradictions !== []) {
            $io->table($entetes, $contradictions);
        }

        return Command::SUCCESS;
    }

    /** @return array<int, list<string>> Anciens rôles de catégorie par personnel, toutes affectations confondues. */
    private function anciensRoles(): array
    {
        $roles = [];
        $sql = 'SELECT personnel_id, permissions FROM structure_departement_personnel UNION ALL SELECT personnel_id, permissions FROM personnel_etablissement';
        foreach ($this->connection->fetchAllAssociative($sql) as $row) {
            $id = (int) $row['personnel_id'];
            $roles[$id] = array_values(array_unique([...($roles[$id] ?? []), ...$this->roles($row['permissions'])]));
        }

        return $roles;
    }

    /** @return list<string> */
    private function roles(?string $json): array
    {
        $permissions = json_decode((string) $json, true);

        return is_array($permissions)
            ? array_values(array_intersect(['ROLE_TEACHER', 'ROLE_BIATSS'], $permissions))
            : [];
    }
}

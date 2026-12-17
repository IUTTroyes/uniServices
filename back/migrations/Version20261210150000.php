<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catégorie statutaire du personnel (ENSEIGNANT / BIATSS).
 *
 * Reprise : 1) le statut lorsqu'il est univoque ; 2) sinon (statut ambigu ou absent), un seul des anciens rôles
 * ROLE_TEACHER / ROLE_BIATSS dans les affectations de département, les rattachements d'établissement ou les
 * permissions d'instance. Sinon null. app:personnel:categorie-rapport liste les catégories à renseigner
 * et, pour information, les statuts contredits par les anciens rôles.
 * Les anciens rôles restent dans les colonnes JSON : ils sont ignorés par le calcul des droits.
 */
final class Version20261210150000 extends AbstractMigration
{
    private const STATUTS_ENSEIGNANT = ['MCF', 'PU', 'PR', 'ATER', 'PRAG', 'PRCE', 'ENSAM', 'DO', 'vacataire', 'PRO', 'Profession', 'PEPS', 'PRCACDD'];
    private const STATUTS_BIATSS = ['BIATSS', 'IE', 'TEC', 'ADM'];

    public function getDescription(): string
    {
        return 'Ajoute personnel.categorie et la renseigne depuis le statut, puis les anciens rôles.';
    }

    public function up(Schema $schema): void
    {
        // La colonne est aussi créée par Version20261210143108 : ne l'ajouter que si elle manque encore
        // (installation depuis zéro ou base où seule l'une des deux migrations a été jouée).
        if (!$schema->getTable('personnel')->hasColumn('categorie')) {
            $this->addSql('ALTER TABLE personnel ADD categorie VARCHAR(15) DEFAULT NULL');
        }

        $teacher = $this->aRole('ROLE_TEACHER');
        $biatss = $this->aRole('ROLE_BIATSS');
        $this->addSql(sprintf(
            "UPDATE personnel p SET p.categorie = CASE
                WHEN p.statut IN (%3\$s) THEN 'ENSEIGNANT'
                WHEN p.statut IN (%4\$s) THEN 'BIATSS'
                WHEN %1\$s AND NOT %2\$s THEN 'ENSEIGNANT'
                WHEN %2\$s AND NOT %1\$s THEN 'BIATSS'
                ELSE NULL END",
            $teacher,
            $biatss,
            $this->liste(self::STATUTS_ENSEIGNANT),
            $this->liste(self::STATUTS_BIATSS),
        ));
    }

    public function down(Schema $schema): void
    {
        if ($schema->getTable('personnel')->hasColumn('categorie')) {
            $this->addSql('ALTER TABLE personnel DROP categorie');
        }
    }

    private function aRole(string $role): string
    {
        $json = sprintf("'\"%s\"'", $role);

        return sprintf(
            '(JSON_CONTAINS(p.instance_permissions, %1$s)'
            .' OR EXISTS (SELECT 1 FROM structure_departement_personnel sdp WHERE sdp.personnel_id = p.id AND JSON_CONTAINS(sdp.permissions, %1$s))'
            .' OR EXISTS (SELECT 1 FROM personnel_etablissement pe WHERE pe.personnel_id = p.id AND JSON_CONTAINS(pe.permissions, %1$s)))',
            $json,
        );
    }

    /** @param list<string> $valeurs */
    private function liste(array $valeurs): string
    {
        return implode(', ', array_map(static fn (string $valeur): string => "'".$valeur."'", $valeurs));
    }
}

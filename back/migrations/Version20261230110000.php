<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Résultat de la dernière exécution et date du dernier échec des tâches planifiées (page de pilotage).
 */
final class Version20261230110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le dernier résultat et la date du dernier échec des tâches planifiées.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scheduler_task ADD last_status VARCHAR(10) DEFAULT NULL, ADD last_failure DATETIME(6) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scheduler_task DROP last_status, DROP last_failure');
    }
}

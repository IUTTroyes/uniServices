<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute personnel_jeton_mcp (jetons personnels du serveur MCP, empreinte seule)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE personnel_jeton_mcp (id INT AUTO_INCREMENT NOT NULL, libelle VARCHAR(80) NOT NULL, empreinte CHAR(64) NOT NULL, cree_le DATETIME(6) NOT NULL, expire_le DATETIME(6) NOT NULL, utilise_le DATETIME(6) DEFAULT NULL, personnel_id INT NOT NULL, UNIQUE INDEX uniq_personnel_jeton_mcp_empreinte (empreinte), INDEX IDX_BB61FB0B1C109075 (personnel_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE personnel_jeton_mcp ADD CONSTRAINT FK_BB61FB0B1C109075 FOREIGN KEY (personnel_id) REFERENCES personnel (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE personnel_jeton_mcp');
    }
}

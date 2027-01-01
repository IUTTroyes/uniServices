<?php

declare(strict_types=1);

namespace MessageBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Messagerie : ciblage mémorisé, file des copies e-mail et sa tâche planifiée.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message ADD ciblage JSON DEFAULT NULL');
        // Défaut à 0 : les messages existants, déjà expédiés, ne sont pas renvoyés.
        $this->addSql('ALTER TABLE message_destinataire ADD email_aenvoyer TINYINT DEFAULT 0 NOT NULL, ADD email_tentatives SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE INDEX idx_message_dest_email ON message_destinataire (email_aenvoyer)');
        // Sans cette tâche, les copies resteraient en attente : elle est créée avec les colonnes.
        $this->addSql("INSERT INTO scheduler_task (name, command, arguments, cron_expression, active, description) SELECT 'Messagerie — envoi des e-mails', 'app:message:envoyer-emails', '[]', '* * * * *', 1, 'Chaque minute : copies e-mail des messages.' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scheduler_task WHERE command = 'app:message:envoyer-emails')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM scheduler_task WHERE command = 'app:message:envoyer-emails'");
        $this->addSql('DROP INDEX idx_message_dest_email ON message_destinataire');
        $this->addSql('ALTER TABLE message_destinataire DROP email_aenvoyer, DROP email_tentatives');
        $this->addSql('ALTER TABLE message DROP ciblage');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Default attachments of a template: an attachment may belong to a template (copied for the user each time it is used).
 */
final class Version20261007120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Default attachments of an e-mail template';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attachment ADD template_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BB5DA0FB8 FOREIGN KEY (template_id) REFERENCES email_template (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_795FD9BB5DA0FB8 ON attachment (template_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BB5DA0FB8');
        $this->addSql('DROP INDEX IDX_795FD9BB5DA0FB8');
        $this->addSql('ALTER TABLE attachment DROP template_id');
    }
}

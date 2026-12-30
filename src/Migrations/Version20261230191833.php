<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve immutable ownership and byte evidence for new private uploads.
 */
final class Version20261230191833 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Register immutable stored private file ownership and verified byte metadata';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE stored_private_file (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, category VARCHAR(30) NOT NULL, stored_name VARCHAR(255) NOT NULL, byte_size INT NOT NULL, digest VARCHAR(64) NOT NULL, mime VARCHAR(100) NOT NULL, actor_user_id INT NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_834BC2C032516FE2 (bureau_id), INDEX idx_private_file_company (company_id), UNIQUE INDEX uniq_private_file_key (category, stored_name), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE stored_private_file ADD CONSTRAINT FK_834BC2C0979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE stored_private_file ADD CONSTRAINT FK_834BC2C032516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM stored_private_file)'), 'Refusing to discard private file ownership evidence.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE stored_private_file DROP FOREIGN KEY FK_834BC2C0979B1AD6');
        $this->addSql('ALTER TABLE stored_private_file DROP FOREIGN KEY FK_834BC2C032516FE2');
        $this->addSql('DROP TABLE stored_private_file');
    }
}

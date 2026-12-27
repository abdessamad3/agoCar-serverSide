<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222190000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain private expense attachments independently of financial amounts';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE expense_attachment (id INT AUTO_INCREMENT NOT NULL, expense_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) DEFAULT NULL, stored_name VARCHAR(40) NOT NULL, original_name VARCHAR(255) NOT NULL, mime VARCHAR(32) NOT NULL, size INT NOT NULL, digest VARCHAR(64) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_C94BE6B2F395DB7B (expense_id), UNIQUE INDEX uniq_expense_attachment_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE expense_attachment ADD CONSTRAINT FK_C94BE6B2F395DB7B FOREIGN KEY (expense_id) REFERENCES depense (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM expense_attachment)'), 'Refusing to discard private expense attachment evidence.');$this->addSql('DROP TABLE expense_attachment');
    }
}

<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222250000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain reviewed cash corrections that need no settlement reversal entry';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void{$this->addSql('ALTER TABLE cash_settlement_correction CHANGE entry_id entry_id INT DEFAULT NULL');}
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM cash_settlement_correction WHERE entry_id IS NULL)'), 'Refusing to discard reviewed corrections without a reversal posting.');
        $this->addSql('ALTER TABLE cash_settlement_correction CHANGE entry_id entry_id INT NOT NULL');
    }
}

<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222240000 extends AbstractMigration
{
    public function getDescription(): string{return 'Bind mistaken-payment voids to approved cash correction groups and counted source heads';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rental_payment_void ADD cash_correction_id INT DEFAULT NULL, ADD source_correction_id INT DEFAULT NULL, ADD settlement_portion NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE rental_payment_void ADD CONSTRAINT FK_17EF7DA7F49F93F FOREIGN KEY (cash_correction_id) REFERENCES cash_settlement_correction (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_void ADD CONSTRAINT FK_17EF7DA751C2D909 FOREIGN KEY (source_correction_id) REFERENCES rental_payment_correction (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_17EF7DA7F49F93F ON rental_payment_void (cash_correction_id)');
        $this->addSql('CREATE INDEX IDX_17EF7DA751C2D909 ON rental_payment_void (source_correction_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM rental_payment_void WHERE cash_correction_id IS NOT NULL OR source_correction_id IS NOT NULL OR settlement_portion IS NOT NULL)'), 'Refusing to discard linked cash void evidence.');
        $this->addSql('ALTER TABLE rental_payment_void DROP FOREIGN KEY FK_17EF7DA7F49F93F');
        $this->addSql('ALTER TABLE rental_payment_void DROP FOREIGN KEY FK_17EF7DA751C2D909');
        $this->addSql('DROP INDEX IDX_17EF7DA7F49F93F ON rental_payment_void');
        $this->addSql('DROP INDEX IDX_17EF7DA751C2D909 ON rental_payment_void');
        $this->addSql('ALTER TABLE rental_payment_void DROP cash_correction_id, DROP source_correction_id, DROP settlement_portion');
    }
}

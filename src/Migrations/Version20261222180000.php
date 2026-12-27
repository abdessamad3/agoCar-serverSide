<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222180000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain versioned supplier archive and reactivation evidence';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE supplier_state_change (id INT AUTO_INCREMENT NOT NULL, supplier_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, action VARCHAR(12) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_23FAB6D62ADD6D8C (supplier_id), UNIQUE INDEX uniq_supplier_state_version (supplier_id, source_version), UNIQUE INDEX uniq_supplier_state_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE supplier_state_change ADD CONSTRAINT FK_23FAB6D62ADD6D8C FOREIGN KEY (supplier_id) REFERENCES fournisseur (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE fournisseur ADD state_version INT DEFAULT 1 NOT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM supplier_state_change) OR EXISTS(SELECT 1 FROM fournisseur WHERE state_version<>1)'), 'Refusing to discard supplier state history or an advanced state version.');
        $this->addSql('DROP TABLE supplier_state_change');$this->addSql('ALTER TABLE fournisseur DROP state_version');
    }
}

<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20270102132500 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain immutable idempotent seasonal pricing acknowledgements';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE seasonal_price_command (id INT AUTO_INCREMENT NOT NULL, rule_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, operation VARCHAR(16) NOT NULL, request_key VARCHAR(80) NOT NULL, request_input JSON NOT NULL COMMENT '(DC2Type:json)', accepted_result JSON NOT NULL COMMENT '(DC2Type:json)', recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX idx_seasonal_command_rule (rule_id), UNIQUE INDEX uniq_seasonal_command_request (company_id, bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE seasonal_price_command ADD CONSTRAINT FK_SEASONAL_COMMAND_RULE FOREIGN KEY (rule_id) REFERENCES tarif_saisonnier (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM seasonal_price_command)'),'Refusing to discard accepted seasonal price command evidence.');
        $this->addSql('ALTER TABLE seasonal_price_command DROP FOREIGN KEY FK_SEASONAL_COMMAND_RULE');$this->addSql('DROP TABLE seasonal_price_command');
    }
}

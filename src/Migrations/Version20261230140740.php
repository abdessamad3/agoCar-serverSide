<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve explicit bank closure evidence.
 */
final class Version20261230140740 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record explicit scoped bank financing closure confirmation';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE vehicle_bank_closure (id INT AUTO_INCREMENT NOT NULL, financing_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, source_schedule_version INT NOT NULL, source_payment_sequence INT NOT NULL, actor_user_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, bank_reference VARCHAR(150) NOT NULL, confirmed_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reviewed_closure JSON NOT NULL COMMENT \'(DC2Type:json)\', UNIQUE INDEX uniq_vehicle_bank_closure_financing (financing_id), UNIQUE INDEX uniq_vehicle_bank_closure_request (company_id, bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE vehicle_bank_closure ADD CONSTRAINT FK_DF7B0A0B5A22A6C9 FOREIGN KEY (financing_id) REFERENCES vehicle_bank_financing (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_closure)'), 'Refusing to discard bank closure evidence.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_closure DROP FOREIGN KEY FK_DF7B0A0B5A22A6C9');
        $this->addSql('DROP TABLE vehicle_bank_closure');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Preserve immutable bank financing and schedule versions without posting money. */
final class Version20261230124430 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record scoped vehicle bank financing and immutable bank schedule versions';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE vehicle_bank_financing (id INT AUTO_INCREMENT NOT NULL, vehicle_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, bank_name VARCHAR(150) NOT NULL, contract_reference VARCHAR(100) DEFAULT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_76C1C381545317D1 (vehicle_id), INDEX IDX_76C1C381979B1AD6 (company_id), INDEX IDX_76C1C38132516FE2 (bureau_id), UNIQUE INDEX uniq_bank_financing_request (company_id, bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE vehicle_bank_schedule_version (id INT AUTO_INCREMENT NOT NULL, financing_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, version_number INT NOT NULL, actor_user_id INT NOT NULL, snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_C10A24B25A22A6C9 (financing_id), UNIQUE INDEX uniq_vehicle_bank_schedule_version (financing_id, version_number), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE vehicle_bank_financing ADD CONSTRAINT FK_76C1C381545317D1 FOREIGN KEY (vehicle_id) REFERENCES voiture (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_financing ADD CONSTRAINT FK_76C1C381979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_financing ADD CONSTRAINT FK_76C1C38132516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_schedule_version ADD CONSTRAINT FK_C10A24B25A22A6C9 FOREIGN KEY (financing_id) REFERENCES vehicle_bank_financing (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_financing)')||(bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_schedule_version)'), 'Refusing to discard recorded bank financing or schedule history.');
        $this->addSql('ALTER TABLE vehicle_bank_financing DROP FOREIGN KEY FK_76C1C381545317D1');
        $this->addSql('ALTER TABLE vehicle_bank_financing DROP FOREIGN KEY FK_76C1C381979B1AD6');
        $this->addSql('ALTER TABLE vehicle_bank_financing DROP FOREIGN KEY FK_76C1C38132516FE2');
        $this->addSql('ALTER TABLE vehicle_bank_schedule_version DROP FOREIGN KEY FK_C10A24B25A22A6C9');
        $this->addSql('DROP TABLE vehicle_bank_financing');
        $this->addSql('DROP TABLE vehicle_bank_schedule_version');
    }
}

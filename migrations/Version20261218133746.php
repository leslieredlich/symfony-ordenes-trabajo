<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261218133746 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crea las tablas user y work_order';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, name VARCHAR(120) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE work_order (id INT AUTO_INCREMENT NOT NULL, customer_name VARCHAR(120) NOT NULL, vehicle_plate VARCHAR(6) NOT NULL, description LONGTEXT NOT NULL, status VARCHAR(255) NOT NULL, labor_cost INT NOT NULL, created_at DATETIME NOT NULL, assigned_to_id INT DEFAULT NULL, INDEX IDX_DDD2E8B7F4BD7827 (assigned_to_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE work_order ADD CONSTRAINT FK_DDD2E8B7F4BD7827 FOREIGN KEY (assigned_to_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE work_order DROP FOREIGN KEY FK_DDD2E8B7F4BD7827');
        $this->addSql('DROP TABLE `user`');
        $this->addSql('DROP TABLE work_order');
    }
}

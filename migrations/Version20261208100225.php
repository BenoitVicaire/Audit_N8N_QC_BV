<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208100225 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE profil_icon (id INT AUTO_INCREMENT NOT NULL, url VARCHAR(255) NOT NULL, name VARCHAR(50) DEFAULT NULL, alt VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user ADD profil_icon_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD CONSTRAINT FK_8D93D649D1AD1863 FOREIGN KEY (profil_icon_id) REFERENCES profil_icon (id)');
        $this->addSql('CREATE INDEX IDX_8D93D649D1AD1863 ON user (profil_icon_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE profil_icon');
        $this->addSql('ALTER TABLE user DROP FOREIGN KEY FK_8D93D649D1AD1863');
        $this->addSql('DROP INDEX IDX_8D93D649D1AD1863 ON user');
        $this->addSql('ALTER TABLE user DROP profil_icon_id');
    }
}

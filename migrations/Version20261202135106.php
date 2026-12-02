<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202135106 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conserve les décomptes officiels et la date d’import des scrutins.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE texte ADD pour_officiel INT DEFAULT NULL');
        $this->addSql('ALTER TABLE texte ADD contre_officiel INT DEFAULT NULL');
        $this->addSql('ALTER TABLE texte ADD abstentions_officielles INT DEFAULT NULL');
        $this->addSql('ALTER TABLE texte ADD importe_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE texte DROP pour_officiel');
        $this->addSql('ALTER TABLE texte DROP contre_officiel');
        $this->addSql('ALTER TABLE texte DROP abstentions_officielles');
        $this->addSql('ALTER TABLE texte DROP importe_at');
    }
}

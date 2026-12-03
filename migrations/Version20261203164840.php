<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261203164840 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE orders ADD contact_name VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD contact_email VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD ship_address VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD ship_city VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD ship_state VARCHAR(2) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD ship_zip VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD payment_status VARCHAR(255) DEFAULT \'demo\' NOT NULL');
        $this->addSql('ALTER TABLE orders ADD stripe_session_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE orders ADD paid_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE orders DROP contact_name');
        $this->addSql('ALTER TABLE orders DROP contact_email');
        $this->addSql('ALTER TABLE orders DROP ship_address');
        $this->addSql('ALTER TABLE orders DROP ship_city');
        $this->addSql('ALTER TABLE orders DROP ship_state');
        $this->addSql('ALTER TABLE orders DROP ship_zip');
        $this->addSql('ALTER TABLE orders DROP payment_status');
        $this->addSql('ALTER TABLE orders DROP stripe_session_id');
        $this->addSql('ALTER TABLE orders DROP paid_at');
    }
}

<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261218130000 extends AbstractMigration
{
    public function getDescription(): string { return 'Preparar el desafío común de Plataforma y conservar la evidencia documental.'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql('ALTER TABLE personal.tbd_incorporacion_verificacion ALTER COLUMN challenge_id DROP NOT NULL, ALTER COLUMN challenge_expires_at DROP NOT NULL');
        $this->addSql('ALTER TABLE personal.tbd_incorporacion_institucional ADD COLUMN contact_idempotency_key UUID, ADD COLUMN contact_challenge_id UUID, ADD COLUMN contact_delivery_status VARCHAR(32), ADD COLUMN contact_expires_at TIMESTAMPTZ, ADD COLUMN contact_last_error VARCHAR(64)');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Conservar claves, desafíos y evidencias institucionales.'); }
}

<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261218120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Evidencia protegida de identidad y control de correo para incorporación.'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql("CREATE TABLE personal.tbd_incorporacion_verificacion (
            evidence_ref UUID PRIMARY KEY, persona_id INT NOT NULL REFERENCES personal.tbd_persona(id),
            actor_id INT NOT NULL, source_type VARCHAR(128) NOT NULL, source_ref VARCHAR(255) NOT NULL,
            given_name VARCHAR(128) NOT NULL, family_name VARCHAR(255) NOT NULL, email VARCHAR(254) NOT NULL,
            identity_checked_at TIMESTAMPTZ NOT NULL, contact_authorized_at TIMESTAMPTZ NOT NULL,
            challenge_id UUID NOT NULL UNIQUE, challenge_hash VARCHAR(255), challenge_expires_at TIMESTAMPTZ NOT NULL,
            challenge_attempts INT NOT NULL DEFAULT 0, email_verified_at TIMESTAMPTZ, revoked_at TIMESTAMPTZ,
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $this->addSql('CREATE INDEX idx_incorp_verif_persona ON personal.tbd_incorporacion_verificacion (persona_id, created_at DESC)');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Conservar la evidencia de las verificaciones institucionales.'); }
}

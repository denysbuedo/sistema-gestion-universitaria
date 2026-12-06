<?php
declare(strict_types=1);
namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206090000 extends AbstractMigration
{
    public function getDescription(): string { return 'Persistencia previa al envío, evidencia y vínculo person_id de incorporación institucional (deshabilitada por defecto).'; }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql("CREATE TABLE personal.tbd_incorporacion_institucional (
            persona_id INT PRIMARY KEY REFERENCES personal.tbd_persona(id),
            source_ref UUID NOT NULL UNIQUE, idempotency_key UUID NOT NULL UNIQUE,
            evidence_ref UUID NOT NULL UNIQUE, payload JSONB NOT NULL,
            created_by INT NOT NULL, created_at TIMESTAMPTZ NOT NULL,
            request_id UUID UNIQUE, status VARCHAR(30), correlation_id UUID NOT NULL,
            remote_updated_at TIMESTAMPTZ, person_id UUID UNIQUE, account_ref VARCHAR(200),
            action VARCHAR(100), last_error VARCHAR(64), last_attempt_at TIMESTAMPTZ,
            attempt_count INT NOT NULL DEFAULT 0, history JSONB NOT NULL DEFAULT '[]'
        )");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Conservar las claves idempotentes, evidencias y vínculos institucionales. Revertir código deshabilitando la integración.');
    }
}

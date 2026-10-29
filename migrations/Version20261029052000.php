<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029052000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vincula el coordinador de un programa de posgrado con una persona registrada.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa ADD coordinador_persona_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_POSGRADO_COORDINADOR_PERSONA ON postgrado.tbd_solicitud_programa (coordinador_persona_id)');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa ADD CONSTRAINT FK_POSGRADO_COORDINADOR_PERSONA FOREIGN KEY (coordinador_persona_id) REFERENCES personal.tbd_persona (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa DROP CONSTRAINT FK_POSGRADO_COORDINADOR_PERSONA');
        $this->addSql('DROP INDEX postgrado.IDX_POSGRADO_COORDINADOR_PERSONA');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa DROP coordinador_persona_id');
    }
}

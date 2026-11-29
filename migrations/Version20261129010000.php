<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Autoría y nombre original del PDF de convenios; institución responsable de las acciones.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE convenio.tbd_convenio ADD documento_nombre_original VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE convenio.tbd_convenio ADD creado_por_cuenta VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE convenio.tbr_convenio_accion ADD responsable VARCHAR(20) DEFAULT NULL');
        $this->addSql("ALTER TABLE convenio.tbr_convenio_accion ADD CONSTRAINT convenio_accion_responsable_check CHECK (responsable IS NULL OR responsable IN ('cubana', 'extranjera', 'ambas'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE convenio.tbr_convenio_accion DROP CONSTRAINT convenio_accion_responsable_check');
        $this->addSql('ALTER TABLE convenio.tbr_convenio_accion DROP responsable');
        $this->addSql('ALTER TABLE convenio.tbd_convenio DROP documento_nombre_original, DROP creado_por_cuenta');
    }
}

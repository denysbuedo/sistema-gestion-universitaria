<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Permite varias instituciones cubanas y extranjeras por convenio, preservando las existentes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql('LOCK TABLE convenio.tbd_convenio IN SHARE ROW EXCLUSIVE MODE');
        foreach (['cubana' => 'estructura.tbd_estructura', 'extranjera' => 'tramite.tbd_institucion_extranjera'] as $side => $target) {
            $table = 'tbr_convenio_institucion_'.$side;
            $this->addSql("CREATE TABLE convenio.$table (convenio_id INT NOT NULL, institucion_id INT NOT NULL, PRIMARY KEY (convenio_id, institucion_id), CONSTRAINT fk_{$table}_convenio FOREIGN KEY (convenio_id) REFERENCES convenio.tbd_convenio (id) ON DELETE CASCADE, CONSTRAINT fk_{$table}_institucion FOREIGN KEY (institucion_id) REFERENCES $target (id))");
            $this->addSql("CREATE INDEX idx_{$table}_institucion ON convenio.$table (institucion_id)");
            $this->addSql("INSERT INTO convenio.$table (convenio_id, institucion_id) SELECT id, institucion_{$side}_id FROM convenio.tbd_convenio WHERE institucion_{$side}_id IS NOT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('No eliminar participantes múltiples de convenios. La reversión de código conserva las tablas y sus datos.');
    }
}

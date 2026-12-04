<?php
declare(strict_types=1);
namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204210000 extends AbstractMigration
{
    public function getDescription(): string { return 'Registra las instituciones responsables de cada acción de convenio.'; }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql('LOCK TABLE convenio.tbr_convenio_accion IN SHARE ROW EXCLUSIVE MODE');
        foreach (['cubana' => 'estructura.tbd_estructura', 'extranjera' => 'tramite.tbd_institucion_extranjera'] as $side => $target) {
            $table = 'tbr_accion_responsable_'.$side;
            $this->addSql("CREATE TABLE convenio.$table (accion_id INT NOT NULL, institucion_id INT NOT NULL, PRIMARY KEY (accion_id, institucion_id), CONSTRAINT fk_{$table}_accion FOREIGN KEY (accion_id) REFERENCES convenio.tbr_convenio_accion (id) ON DELETE CASCADE, CONSTRAINT fk_{$table}_institucion FOREIGN KEY (institucion_id) REFERENCES $target (id))");
            $this->addSql("CREATE INDEX idx_{$table}_institucion ON convenio.$table (institucion_id)");
            $this->addSql("INSERT INTO convenio.$table (accion_id,institucion_id) SELECT a.id,r.institucion_id FROM convenio.tbr_convenio_accion a JOIN convenio.tbr_convenio_institucion_$side r ON r.convenio_id=a.convenio_id WHERE a.responsable IN ('$side','ambas')");
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Conservar las asignaciones individuales de responsables.');
    }
}

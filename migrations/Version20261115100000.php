<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261115100000 extends AbstractMigration
{
    public function getDescription(): string { return 'Preparación de carga inicial de estructuras por entidad, sin cierre automático.'; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE rrhh.tbd_preparacion_estructura (entidad_id INTEGER PRIMARY KEY REFERENCES estructura.tbd_estructura(id) ON DELETE RESTRICT, estado VARCHAR(20) NOT NULL DEFAULT 'en_carga' CHECK (estado IN ('en_carga','lista_revision')), observaciones TEXT NOT NULL DEFAULT '', actualizado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $this->addSql("CREATE TABLE rrhh.tbd_preparacion_estructura_evento (id BIGSERIAL PRIMARY KEY, entidad_id INTEGER NOT NULL REFERENCES rrhh.tbd_preparacion_estructura(entidad_id) ON DELETE RESTRICT, usuario_id INTEGER NOT NULL REFERENCES seguridad.tbd_usuario(id) ON DELETE RESTRICT, estado_anterior VARCHAR(20) NOT NULL, estado_nuevo VARCHAR(20) NOT NULL, motivo TEXT NOT NULL, creado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((int)$this->connection->fetchOne('SELECT COUNT(*) FROM rrhh.tbd_preparacion_estructura_evento') > 0, 'Hay historial de preparación: no se elimina automáticamente.');
        $this->addSql('DROP TABLE rrhh.tbd_preparacion_estructura_evento');
        $this->addSql('DROP TABLE rrhh.tbd_preparacion_estructura');
    }
}

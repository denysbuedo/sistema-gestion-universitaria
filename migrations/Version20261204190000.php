<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vincula fichas y documentos de salida con entidades, conservando las referencias universitarias históricas.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        foreach (['tbd_ficha_salida', 'tbd_documento_salida'] as $table) {
            $this->addSql("LOCK TABLE tramite.$table IN SHARE ROW EXCLUSIVE MODE");
            $this->addSql("DO \$\$ BEGIN IF EXISTS (SELECT 1 FROM tramite.$table t LEFT JOIN institucion.tbd_institucion i ON i.id=t.institucion_cubana_id WHERE t.institucion_cubana_id IS NOT NULL AND i.estructura_id IS NULL) THEN RAISE EXCEPTION 'Referencia institucional sin estructura en $table; revisar antes de migrar'; END IF; END \$\$");
            $this->addSql("ALTER TABLE tramite.$table ADD entidad_cubana_id INT DEFAULT NULL");
            $this->addSql("UPDATE tramite.$table t SET entidad_cubana_id=i.estructura_id FROM institucion.tbd_institucion i WHERE t.institucion_cubana_id=i.id");
            $this->addSql("ALTER TABLE tramite.$table ADD CONSTRAINT fk_{$table}_entidad_cubana FOREIGN KEY (entidad_cubana_id) REFERENCES estructura.tbd_estructura (id) NOT DEFERRABLE INITIALLY IMMEDIATE");
            $this->addSql("CREATE INDEX idx_{$table}_entidad_cubana ON tramite.$table (entidad_cubana_id)");
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Las fichas nuevas pueden pertenecer a entidades sin equivalente universitario. No eliminar sus vínculos.');
    }
}

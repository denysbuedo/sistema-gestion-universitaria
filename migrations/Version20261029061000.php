<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029061000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Permite al Director de Posgrado gestionar el directorio de personas de su entidad.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO seguridad.tbr_rol_funcionalidad (rol_id, funcionalidad_id) SELECT r.id, f.id FROM seguridad.tbd_rol r CROSS JOIN seguridad.tbd_funcionalidad f WHERE r.nombre = 'Director de Posgrado' AND f.role_key = 'ROLE_GEST_PERSON' AND NOT EXISTS (SELECT 1 FROM seguridad.tbr_rol_funcionalidad rf WHERE rf.rol_id = r.id AND rf.funcionalidad_id = f.id)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM seguridad.tbr_rol_funcionalidad rf USING seguridad.tbd_rol r, seguridad.tbd_funcionalidad f WHERE rf.rol_id = r.id AND rf.funcionalidad_id = f.id AND r.nombre = 'Director de Posgrado' AND f.role_key = 'ROLE_GEST_PERSON'");
    }
}

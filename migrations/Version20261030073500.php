<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261030073500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Unifica los roles de miembro COPEP y permite el acceso a la portada de Posgrado.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO seguridad.tbr_rol_funcionalidad (rol_id, funcionalidad_id)
            SELECT r.id, f.id
              FROM seguridad.tbd_rol r
              CROSS JOIN seguridad.tbd_funcionalidad f
             WHERE r.role_key = 'ROL_MIEMBRO_COPEP'
               AND f.role_key = 'ROLE_HOME_POSTG'
            ON CONFLICT DO NOTHING
        SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO seguridad.tbr_user_rol (user_id, rol_id)
            SELECT ur.user_id, nuevo.id
              FROM seguridad.tbr_user_rol ur
              JOIN seguridad.tbd_rol anterior ON anterior.id = ur.rol_id
              CROSS JOIN seguridad.tbd_rol nuevo
             WHERE lower(anterior.nombre) = lower('Miembro_COPEP')
               AND anterior.role_key IS NULL
               AND nuevo.role_key = 'ROL_MIEMBRO_COPEP'
            ON CONFLICT DO NOTHING
        SQL);

        $this->addSql(<<<'SQL'
            DELETE FROM seguridad.tbr_user_rol ur
             USING seguridad.tbd_rol r
             WHERE ur.rol_id = r.id
               AND lower(r.nombre) = lower('Miembro_COPEP')
               AND r.role_key IS NULL
        SQL);

        $this->addSql(<<<'SQL'
            UPDATE seguridad.tbd_rol
               SET activo = FALSE,
                   nombre = 'Miembro_COPEP (obsoleto)',
                   descripcion = 'Rol heredado sustituido por Miembro de la COPEP',
                   actualizado = NOW()
             WHERE lower(nombre) = lower('Miembro_COPEP')
               AND role_key IS NULL
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE seguridad.tbd_rol
               SET activo = TRUE,
                   nombre = 'Miembro_COPEP',
                   descripcion = 'Miembro de la COPEP',
                   actualizado = NOW()
             WHERE nombre = 'Miembro_COPEP (obsoleto)'
               AND role_key IS NULL
        SQL);

        $this->addSql(<<<'SQL'
            DELETE FROM seguridad.tbr_rol_funcionalidad rf
             USING seguridad.tbd_rol r, seguridad.tbd_funcionalidad f
             WHERE rf.rol_id = r.id
               AND rf.funcionalidad_id = f.id
               AND r.role_key = 'ROL_MIEMBRO_COPEP'
               AND f.role_key = 'ROLE_HOME_POSTG'
        SQL);
    }
}

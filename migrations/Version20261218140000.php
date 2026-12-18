<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261218140000 extends AbstractMigration
{
    public function getDescription(): string { return 'Crear rol explícito de cotejo de identidad sin asignarlo a usuarios.'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql("DO \$\$ BEGIN IF EXISTS (SELECT 1 FROM seguridad.tbr_user_rol ur JOIN seguridad.tbd_rol r ON r.id=ur.rol_id WHERE r.role_key='ROL_COTEJO_IDENTIDAD') THEN RAISE EXCEPTION 'El rol de cotejo ya tiene usuarios asignados; revisar antes de migrar'; END IF; END \$\$");
        $this->addSql("INSERT INTO seguridad.tbd_funcionalidad (id,modulo_id,nombre,descripcion,role_key,activo,creado,actualizado) SELECT nextval('seguridad.tbd_funcionalidad_id_seq'),m.id,'Cotejar identidad','Cotejar identidad documental en la entidad del operador','ROLE_COTEJAR_IDENTIDAD',true,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP FROM seguridad.tbd_modulo m WHERE m.module_key='MODULE_PERSON' ON CONFLICT (role_key) DO NOTHING");
        $this->addSql("INSERT INTO seguridad.tbd_rol (id,nombre,descripcion,role_key,activo,creado,actualizado) VALUES (nextval('seguridad.tbd_rol_id_seq'),'Responsable de cotejo de identidad','Cotejo documental de personas de su entidad','ROL_COTEJO_IDENTIDAD',true,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON CONFLICT (role_key) DO NOTHING");
        $this->addSql("INSERT INTO seguridad.tbr_rol_funcionalidad (rol_id,funcionalidad_id) SELECT r.id,f.id FROM seguridad.tbd_rol r CROSS JOIN seguridad.tbd_funcionalidad f WHERE r.role_key='ROL_COTEJO_IDENTIDAD' AND f.role_key='ROLE_COTEJAR_IDENTIDAD' AND NOT EXISTS (SELECT 1 FROM seguridad.tbr_rol_funcionalidad rf WHERE rf.rol_id=r.id AND rf.funcionalidad_id=f.id)");
        $this->addSql("DO \$\$ BEGIN IF NOT EXISTS (SELECT 1 FROM seguridad.tbr_rol_funcionalidad rf JOIN seguridad.tbd_rol r ON r.id=rf.rol_id JOIN seguridad.tbd_funcionalidad f ON f.id=rf.funcionalidad_id WHERE r.role_key='ROL_COTEJO_IDENTIDAD' AND f.role_key='ROLE_COTEJAR_IDENTIDAD') THEN RAISE EXCEPTION 'Falta la funcionalidad requerida para el rol de cotejo'; END IF; END \$\$");
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Conservar asignaciones y permisos de auditoría.'); }
}

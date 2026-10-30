<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029224500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crea el rol Miembro de la COPEP, sincroniza su membresía y hace definitivo cada voto.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO seguridad.tbd_funcionalidad (id, modulo_id, nombre, descripcion, role_key, activo, creado, actualizado) SELECT nextval('seguridad.tbd_funcionalidad_id_seq'), f.modulo_id, 'Participar en votaciones de la COPEP', 'Consultar expedientes elevados y emitir voto como integrante de la COPEP activa', 'ROLE_COPEP_VOTAR', TRUE, NOW(), NOW() FROM seguridad.tbd_funcionalidad f WHERE f.role_key = 'ROLE_GEST_COPEP' ON CONFLICT (role_key) DO NOTHING");
        $this->addSql("INSERT INTO seguridad.tbd_rol (id, nombre, descripcion, role_key, activo, creado, actualizado) VALUES (nextval('seguridad.tbd_rol_id_seq'), 'Miembro de la COPEP', 'Integrante con acceso a la bandeja y las votaciones de la COPEP', 'ROL_MIEMBRO_COPEP', TRUE, NOW(), NOW()) ON CONFLICT (role_key) DO NOTHING");
        $this->addSql("INSERT INTO seguridad.tbr_rol_funcionalidad (rol_id, funcionalidad_id) SELECT r.id, f.id FROM seguridad.tbd_rol r CROSS JOIN seguridad.tbd_funcionalidad f WHERE r.role_key='ROL_MIEMBRO_COPEP' AND f.role_key='ROLE_COPEP_VOTAR' ON CONFLICT DO NOTHING");
        $this->addSql("CREATE OR REPLACE FUNCTION postgrado.sincronizar_rol_miembro_copep() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN DELETE FROM seguridad.tbr_user_rol ur USING seguridad.tbd_rol r WHERE ur.rol_id=r.id AND r.role_key='ROL_MIEMBRO_COPEP' AND NOT EXISTS (SELECT 1 FROM postgrado.tbr_miembros_copep mc JOIN postgrado.tbd_copep c ON c.id=mc.copep_id AND c.activo=TRUE JOIN personal.tbd_persona p ON p.id=mc.miembro_id WHERE p.usuario_id=ur.user_id); INSERT INTO seguridad.tbr_user_rol (user_id,rol_id) SELECT DISTINCT p.usuario_id,r.id FROM postgrado.tbr_miembros_copep mc JOIN postgrado.tbd_copep c ON c.id=mc.copep_id AND c.activo=TRUE JOIN personal.tbd_persona p ON p.id=mc.miembro_id CROSS JOIN seguridad.tbd_rol r WHERE r.role_key='ROL_MIEMBRO_COPEP' ON CONFLICT DO NOTHING; RETURN NULL; END $$");
        $this->addSql('CREATE TRIGGER trg_sync_copep_miembros AFTER INSERT OR UPDATE OR DELETE ON postgrado.tbr_miembros_copep FOR EACH STATEMENT EXECUTE FUNCTION postgrado.sincronizar_rol_miembro_copep()');
        $this->addSql('CREATE TRIGGER trg_sync_copep_activa AFTER INSERT OR UPDATE OR DELETE ON postgrado.tbd_copep FOR EACH STATEMENT EXECUTE FUNCTION postgrado.sincronizar_rol_miembro_copep()');
        $this->addSql("INSERT INTO seguridad.tbr_user_rol (user_id,rol_id) SELECT DISTINCT p.usuario_id,r.id FROM postgrado.tbr_miembros_copep mc JOIN postgrado.tbd_copep c ON c.id=mc.copep_id AND c.activo=TRUE JOIN personal.tbd_persona p ON p.id=mc.miembro_id CROSS JOIN seguridad.tbd_rol r WHERE r.role_key='ROL_MIEMBRO_COPEP' ON CONFLICT DO NOTHING");
        $this->addSql('CREATE UNIQUE INDEX UNIQ_VOTO_MIEMBRO_PROGRAMA ON postgrado.tbr_solicitud_programa_votacion (miembros_copep_id, solicitud_programa_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS postgrado.UNIQ_VOTO_MIEMBRO_PROGRAMA');
        $this->addSql('DROP TRIGGER IF EXISTS trg_sync_copep_miembros ON postgrado.tbr_miembros_copep');
        $this->addSql('DROP TRIGGER IF EXISTS trg_sync_copep_activa ON postgrado.tbd_copep');
        $this->addSql('DROP FUNCTION IF EXISTS postgrado.sincronizar_rol_miembro_copep()');
        $this->addSql("DELETE FROM seguridad.tbr_user_rol ur USING seguridad.tbd_rol r WHERE ur.rol_id=r.id AND r.role_key='ROL_MIEMBRO_COPEP'");
        $this->addSql("DELETE FROM seguridad.tbd_rol WHERE role_key='ROL_MIEMBRO_COPEP'");
        $this->addSql("DELETE FROM seguridad.tbd_funcionalidad WHERE role_key='ROLE_COPEP_VOTAR'");
    }
}

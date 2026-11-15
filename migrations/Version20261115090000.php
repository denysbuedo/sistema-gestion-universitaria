<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261115090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Base aditiva para versiones de estructura y plantilla; sin migrar ni modificar datos vigentes.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'postgresql', 'Requiere PostgreSQL.');
        $this->addSql(<<<'SQL'
            CREATE TABLE rrhh.tbd_version_organizacion (
                id BIGSERIAL PRIMARY KEY,
                entidad_id INTEGER NOT NULL REFERENCES estructura.tbd_estructura(id) ON DELETE RESTRICT,
                numero INTEGER NOT NULL CHECK (numero > 0),
                estado VARCHAR(30) NOT NULL DEFAULT 'borrador'
                    CHECK (estado IN ('inicial_migrada','borrador','presentada','en_revision','devuelta','aprobada','vigente','sustituida','rechazada','retirada')),
                alcance VARCHAR(20) NOT NULL CHECK (alcance IN ('estructura','plantilla','ambas')),
                version_base_id BIGINT REFERENCES rrhh.tbd_version_organizacion(id) ON DELETE RESTRICT,
                justificacion TEXT NOT NULL,
                reeup VARCHAR(30),
                autoridad_aprobadora TEXT,
                acto_aprobatorio TEXT,
                fecha_aprobacion DATE,
                vigente_desde DATE,
                vigente_hasta DATE,
                creado_por_id INTEGER NOT NULL REFERENCES seguridad.tbd_usuario(id) ON DELETE RESTRICT,
                creado TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (entidad_id, numero),
                CHECK (vigente_hasta IS NULL OR (vigente_desde IS NOT NULL AND vigente_hasta >= vigente_desde)),
                CHECK (estado NOT IN ('aprobada','vigente','sustituida') OR
                    (fecha_aprobacion IS NOT NULL AND NULLIF(BTRIM(autoridad_aprobadora),'') IS NOT NULL AND NULLIF(BTRIM(acto_aprobatorio),'') IS NOT NULL)),
                CHECK (estado NOT IN ('vigente','sustituida') OR vigente_desde IS NOT NULL)
            )
            SQL);
        $this->addSql("CREATE UNIQUE INDEX uniq_organizacion_vigente ON rrhh.tbd_version_organizacion (entidad_id) WHERE estado = 'vigente'");
        $this->addSql(<<<'SQL'
            CREATE TABLE rrhh.tbd_version_unidad (
                id BIGSERIAL PRIMARY KEY,
                version_id BIGINT NOT NULL REFERENCES rrhh.tbd_version_organizacion(id) ON DELETE RESTRICT,
                estructura_origen_id INTEGER REFERENCES estructura.tbd_estructura(id) ON DELETE RESTRICT,
                clave VARCHAR(80) NOT NULL,
                padre_clave VARCHAR(80),
                nombre VARCHAR(255) NOT NULL,
                siglas VARCHAR(30),
                tipo_nombre VARCHAR(255),
                categoria_nombre VARCHAR(255),
                activo BOOLEAN NOT NULL DEFAULT TRUE,
                orden INTEGER NOT NULL DEFAULT 0,
                datos_originales JSONB NOT NULL DEFAULT '{}',
                UNIQUE (version_id, clave),
                FOREIGN KEY (version_id, padre_clave) REFERENCES rrhh.tbd_version_unidad(version_id, clave) DEFERRABLE INITIALLY DEFERRED,
                CHECK (padre_clave IS NULL OR padre_clave <> clave)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE rrhh.tbd_version_cargo (
                id BIGSERIAL PRIMARY KEY,
                version_id BIGINT NOT NULL REFERENCES rrhh.tbd_version_organizacion(id) ON DELETE RESTRICT,
                unidad_clave VARCHAR(80) NOT NULL,
                codigo VARCHAR(80),
                denominacion VARCHAR(255) NOT NULL,
                categoria_ocupacional CHAR(1) NOT NULL CHECK (categoria_ocupacional IN ('C','T','A','S','O')),
                nivel_directivo VARCHAR(20) CHECK (nivel_directivo IN ('superior','intermedio','ejecutivo')),
                cantidad INTEGER NOT NULL CHECK (cantidad > 0),
                requisitos_calificacion TEXT NOT NULL,
                grupo_escala VARCHAR(30) NOT NULL,
                salario_escala NUMERIC(14,2) CHECK (salario_escala >= 0),
                funciones TEXT,
                FOREIGN KEY (version_id, unidad_clave) REFERENCES rrhh.tbd_version_unidad(version_id, clave) ON DELETE RESTRICT,
                CHECK (nivel_directivo IS NULL OR categoria_ocupacional = 'C')
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE rrhh.tbd_version_evento (
                id BIGSERIAL PRIMARY KEY,
                version_id BIGINT NOT NULL REFERENCES rrhh.tbd_version_organizacion(id) ON DELETE RESTRICT,
                usuario_id INTEGER NOT NULL REFERENCES seguridad.tbd_usuario(id) ON DELETE RESTRICT,
                accion VARCHAR(80) NOT NULL,
                detalle JSONB NOT NULL DEFAULT '{}',
                creado TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);
        $this->addSql('CREATE INDEX idx_version_evento ON rrhh.tbd_version_evento (version_id, creado, id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM rrhh.tbd_version_organizacion') > 0,
            'Hay versiones registradas: no se permite eliminar su historial mediante rollback.');
        $this->addSql('DROP TABLE rrhh.tbd_version_evento');
        $this->addSql('DROP TABLE rrhh.tbd_version_cargo');
        $this->addSql('DROP TABLE rrhh.tbd_version_unidad');
        $this->addSql('DROP TABLE rrhh.tbd_version_organizacion');
    }
}

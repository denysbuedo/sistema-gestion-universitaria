<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029013000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Formaliza los estados DEP, COPEP y resolución ministerial, y añade subsanación.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Pendiente de revisión DEP' WHERE id = 1");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'En evaluación técnica DEP' WHERE id = 2");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Dictámenes técnicos completados' WHERE id = 3");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Pendiente de decisión COPEP' WHERE id = 4");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Pendiente de resolución ministerial' WHERE id = 5");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Dictamen no favorable de COPEP' WHERE id = 6");
        $this->addSql("INSERT INTO postgrado.tbn_estado_programa (id, nombre, activo, creado, actualizado) SELECT 8, 'Subsanación requerida', true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP WHERE NOT EXISTS (SELECT 1 FROM postgrado.tbn_estado_programa WHERE id = 8)");
        $this->addSql("SELECT setval('postgrado.tbn_estado_programa_id_seq', GREATEST((SELECT MAX(id) FROM postgrado.tbn_estado_programa), 8), true)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM postgrado.tbn_estado_programa WHERE id = 8 AND NOT EXISTS (SELECT 1 FROM postgrado.tbd_solicitud_programa WHERE estado_programa_id = 8)");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Nuevo' WHERE id = 1");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'En revisión' WHERE id = 2");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Analizado por comisión' WHERE id = 3");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Revisado' WHERE id = 4");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Pendiente de aprobación' WHERE id = 5");
        $this->addSql("UPDATE postgrado.tbn_estado_programa SET nombre = 'Rechazado' WHERE id = 6");
    }
}

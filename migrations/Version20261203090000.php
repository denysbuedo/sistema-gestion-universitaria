<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sincroniza la secuencia de instituciones extranjeras sin retroceder ni alterar registros.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql('LOCK TABLE tramite.tbd_institucion_extranjera IN ACCESS EXCLUSIVE MODE');
        $this->addSql(<<<'SQL'
DO $$
DECLARE seq text; highest bigint; current_value bigint;
BEGIN
    seq := pg_get_serial_sequence('tramite.tbd_institucion_extranjera', 'id');
    -- El legado usa esta secuencia explícita de Doctrine sin OWNED BY.
    IF seq IS NULL THEN
        seq := to_regclass('tramite.tbd_institucion_extranjera_id_seq')::text;
    END IF;
    IF seq IS NULL THEN RAISE EXCEPTION 'No se encontró la secuencia de instituciones extranjeras'; END IF;
    SELECT MAX(id) INTO highest FROM tramite.tbd_institucion_extranjera;
    IF highest IS NOT NULL THEN
        EXECUTE format('SELECT last_value FROM %s', seq::regclass) INTO current_value;
        PERFORM setval(seq::regclass, GREATEST(highest, current_value), true);
    END IF;
END $$
SQL);
    }

    public function down(Schema $schema): void
    {
        // No retroceder secuencias: podría reutilizar identificadores existentes.
    }
}

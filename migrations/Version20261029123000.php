<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Añade CINE-F 2013 y la generación estable de códigos nacionales de posgrado.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SEQUENCE postgrado.tbn_campo_cine_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE SEQUENCE postgrado.programa_codigo_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql("CREATE TABLE postgrado.tbn_campo_cine (id INT NOT NULL DEFAULT nextval('postgrado.tbn_campo_cine_id_seq'), codigo VARCHAR(4) NOT NULL, nombre VARCHAR(255) NOT NULL, descripcion TEXT DEFAULT NULL, activo BOOLEAN NOT NULL, creado TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, actualizado TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))");
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CAMPO_CINE_CODIGO ON postgrado.tbn_campo_cine (codigo)');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa ADD campo_cine_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa ADD nivel_cine SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa ADD CONSTRAINT FK_SOL_PROG_CAMPO_CINE FOREIGN KEY (campo_cine_id) REFERENCES postgrado.tbn_campo_cine (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_SOL_PROG_CAMPO_CINE ON postgrado.tbd_solicitud_programa (campo_cine_id)');
        $this->addSql("CREATE UNIQUE INDEX UNIQ_CODIGO_NACIONAL_GENERADO ON postgrado.tbd_solicitud_programa (codigo_programa) WHERE codigo_programa ~ '^(MAE|ESP|DOC)-[0-9]{4}-[0-9]{6}$'");

        $campos = [
            '0011'=>'Programas y certificaciones básicos','0021'=>'Alfabetización y aritmética','0031'=>'Competencias personales y desarrollo',
            '0111'=>'Ciencias de la educación','0112'=>'Formación de docentes de preescolar','0113'=>'Formación docente sin especialización','0114'=>'Formación docente con especialización','0188'=>'Programas interdisciplinarios de educación',
            '0211'=>'Técnicas audiovisuales y producción para medios','0212'=>'Diseño industrial, de modas e interiores','0213'=>'Bellas artes','0214'=>'Artesanía','0215'=>'Música y artes escénicas','0221'=>'Religión y teología','0222'=>'Historia y arqueología','0223'=>'Filosofía y ética','0231'=>'Adquisición del lenguaje','0232'=>'Literatura y lingüística','0288'=>'Programas interdisciplinarios de artes y humanidades',
            '0311'=>'Economía','0312'=>'Ciencias políticas y educación cívica','0313'=>'Psicología','0314'=>'Sociología y estudios culturales','0321'=>'Periodismo y reportajes','0322'=>'Bibliotecología, información y archivología','0388'=>'Programas interdisciplinarios de ciencias sociales, periodismo e información',
            '0411'=>'Contabilidad e impuestos','0412'=>'Finanzas, banca y seguros','0413'=>'Gestión y administración','0414'=>'Mercadotecnia y publicidad','0415'=>'Secretariado y trabajo de oficina','0416'=>'Ventas al por mayor y al por menor','0417'=>'Competencias laborales','0421'=>'Derecho','0488'=>'Programas interdisciplinarios de negocios, administración y derecho',
            '0511'=>'Biología','0512'=>'Bioquímica','0521'=>'Ciencias del medio ambiente','0522'=>'Medio ambiente natural y vida silvestre','0531'=>'Química','0532'=>'Ciencias de la Tierra','0533'=>'Física','0541'=>'Matemáticas','0588'=>'Programas interdisciplinarios de ciencias naturales, matemáticas y estadística',
            '0611'=>'Uso de computadores','0612'=>'Diseño y administración de redes y bases de datos','0613'=>'Desarrollo y análisis de software y aplicaciones','0688'=>'Programas interdisciplinarios de tecnologías de la información y la comunicación',
            '0711'=>'Ingeniería y procesos químicos','0712'=>'Tecnología de protección ambiental','0713'=>'Electricidad y energía','0714'=>'Electrónica y automatización','0715'=>'Mecánica y profesiones afines a la metalistería','0716'=>'Vehículos, barcos y aeronaves motorizadas','0721'=>'Procesamiento de alimentos','0722'=>'Materiales','0723'=>'Productos textiles','0724'=>'Minería y extracción','0731'=>'Arquitectura y urbanismo','0732'=>'Construcción e ingeniería civil','0788'=>'Programas interdisciplinarios de ingeniería, industria y construcción',
            '0811'=>'Producción agrícola y ganadera','0812'=>'Horticultura','0821'=>'Silvicultura','0831'=>'Pesca','0841'=>'Veterinaria','0888'=>'Programas interdisciplinarios de agricultura, silvicultura, pesca y veterinaria',
            '0911'=>'Odontología','0912'=>'Medicina','0913'=>'Enfermería y obstetricia','0914'=>'Tecnología de diagnóstico y tratamiento médico','0915'=>'Terapia y rehabilitación','0916'=>'Farmacia','0917'=>'Medicina y terapia tradicional y complementaria','0921'=>'Asistencia a adultos mayores y discapacitados','0922'=>'Servicios de atención a la infancia y la juventud','0923'=>'Trabajo social y orientación','0988'=>'Programas interdisciplinarios de salud y bienestar',
            '1011'=>'Servicios domésticos','1012'=>'Peluquería y tratamientos de belleza','1013'=>'Hotelería, restaurantes y servicios de banquetes','1014'=>'Deportes','1015'=>'Viajes, turismo y actividades recreativas','1022'=>'Salud y seguridad en el trabajo','1031'=>'Educación militar y de defensa','1032'=>'Protección de las personas y de la propiedad','1041'=>'Servicios de transporte','1088'=>'Programas interdisciplinarios de servicios',
        ];
        foreach ($campos as $codigo => $nombre) {
            $codigoSql = str_pad((string) $codigo, 4, '0', STR_PAD_LEFT);
            $nombreSql = str_replace("'", "''", $nombre);
            $this->addSql("INSERT INTO postgrado.tbn_campo_cine (codigo, nombre, descripcion, activo, creado, actualizado) VALUES ('$codigoSql', '$nombreSql', 'CINE-F 2013', TRUE, NOW(), NOW())");
        }
        $this->addSql("UPDATE postgrado.tbd_solicitud_programa sp SET nivel_cine = CASE WHEN LOWER(tp.nombre) LIKE '%doctor%' THEN 8 ELSE 7 END FROM postgrado.tbn_tipo_programa tp WHERE sp.tipo_programa_id = tp.id");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS postgrado.UNIQ_CODIGO_NACIONAL_GENERADO');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa DROP CONSTRAINT IF EXISTS FK_SOL_PROG_CAMPO_CINE');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa DROP COLUMN campo_cine_id');
        $this->addSql('ALTER TABLE postgrado.tbd_solicitud_programa DROP COLUMN nivel_cine');
        $this->addSql('DROP TABLE postgrado.tbn_campo_cine');
        $this->addSql('DROP SEQUENCE postgrado.tbn_campo_cine_id_seq CASCADE');
        $this->addSql('DROP SEQUENCE postgrado.programa_codigo_seq CASCADE');
    }
}

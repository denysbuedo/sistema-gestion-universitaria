<?php
namespace App\Tests\Functional;

use App\Repository\Evaluacion\SolicitudRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EvaluacionDashboardTest extends KernelTestCase
{
    private function insert(Connection $db, string $table, array $data): int
    {
        // Fixtures transaccionales: las tablas heredadas no tienen DEFAULT en id.
        $db->executeStatement('LOCK TABLE '.$table.' IN SHARE ROW EXCLUSIVE MODE');
        $data += ['id' => (int) $db->fetchOne('SELECT COALESCE(MAX(id),0)+1 FROM '.$table)];
        $columns = array_keys($data);
        $types = array_map(static fn ($value) => is_bool($value) ? \Doctrine\DBAL\ParameterType::BOOLEAN : ($value === null ? \Doctrine\DBAL\ParameterType::NULL : \Doctrine\DBAL\ParameterType::STRING), array_values($data));
        return (int) $db->fetchOne('INSERT INTO '.$table.' ('.implode(',', $columns).') VALUES ('.implode(',', array_fill(0, count($columns), '?')).') RETURNING id', array_values($data), $types);
    }

    public function testSummarySeparatesInstitutionsAndBothProgramTypesWithoutLeakingOtherEntities(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $db = $em->getConnection();
        self::assertSame('gestion_universitaria_test', $db->fetchOne('SELECT current_database()'));
        $repo = static::getContainer()->get(SolicitudRepository::class);
        $before = $repo->getDashboardSummary();
        $db->beginTransaction();
        try {
            $now = '2026-12-05 12:00:00';
            $nom = ['nombre' => 'QA Evaluacion '.bin2hex(random_bytes(4)), 'activo' => true, 'creado' => $now, 'actualizado' => $now];
            $reference = $db->fetchAssociative('SELECT municipio_id,provincia_id FROM estructura.tbd_estructura LIMIT 1');
            self::assertNotFalse($reference);
            $entities = [];
            for ($i = 0; $i < 2; ++$i) {
                $entities[] = $this->insert($db, 'estructura.tbd_estructura', ['nombre' => $nom['nombre'].' '.$i, 'activo' => true, 'es_entidad' => true, 'direccion' => 'QA', 'fecha_activacion' => $now, 'creado' => $now, 'actualizado' => $now] + $reference);
            }
            $beforeOwn = $repo->getDashboardSummary($entities[0]);
            $convocatoria = $this->insert($db, 'evaluacion.tbd_convocatoria', $nom);
            if (!$db->fetchOne('SELECT id FROM evaluacion.tbn_estado_solicitud WHERE id=1')) {
                $this->insert($db, 'evaluacion.tbn_estado_solicitud', ['id' => 1] + $nom);
            }
            $tipoPg = $this->insert($db, 'postgrado.tbn_tipo_programa', $nom);
            $rama = $this->insert($db, 'postgrado.tbn_rama_ciencia', $nom);
            $modalidad = $this->insert($db, 'postgrado.tbn_modalidad_programa', $nom);
            $tipoPre = $this->insert($db, 'pregrado.tbn_tipo_programa_academico', $nom);
            $organismo = $this->insert($db, 'pregrado.tbn_organismo_demandante', $nom + ['siglas' => 'QA']);
            foreach ($entities as $index => $entityId) {
                $institution = $this->insert($db, 'institucion.tbd_institucion', $nom + [
                    'estructura_id' => $entityId, 'logo' => '', 'siglas' => 'QAE'.$index, 'rector' => 'QA', 'fecha_fundacion' => $now,
                    'mision' => 'QA', 'vision' => 'QA', 'direccion_sede_principal' => 'QA',
                ]);
                $pregrado = $this->insert($db, 'pregrado.tbd_solicitud_programa_academico', $nom + ['tipo_programa_academico_id' => $tipoPre, 'organismo_demandante_id' => $organismo, 'centro_rector_id' => $institution]);
                $posgrado = $this->insert($db, 'postgrado.tbd_solicitud_programa', $nom + ['tipo_programa_id' => $tipoPg, 'rama_ciencia_id' => $rama, 'modalidad_programa_id' => $modalidad, 'universidad_id' => $entityId, 'nombre_coordinador' => 'QA', 'correo_coordinador' => 'qa@example.invalid']);
                foreach (['institucion' => ['institucion_id' => $institution, 'informe_autoevaluacion' => 'qa.pdf'], 'programa_pregrado' => ['programa_pregrado_id' => $pregrado], 'programa_posgrado' => ['programa_posgrado_id' => $posgrado, 'plan_trabajo' => 'qa-plan.pdf']] as $type => $fields) {
                    $this->insert($db, 'evaluacion.tbd_solicitud', $fields + ['tipo_solicitud' => $type, 'convocatoria_id' => $convocatoria, 'estado_solicitud_id' => 1, 'fecha_propuesta' => $now, 'carta_solicitud' => 'qa.pdf', 'creado' => $now, 'actualizado' => $now]);
                }
            }
            $national = $repo->getDashboardSummary(); $own = $repo->getDashboardSummary((int) $entities[0]);
            self::assertSame($before['kpis']['total'] + 6, $national['kpis']['total']);
            self::assertSame($beforeOwn['kpis']['total'] + 3, $own['kpis']['total']);
            self::assertSame($beforeOwn['kpis']['pendientes'] + 3, $own['kpis']['pendientes']);
            self::assertSame($beforeOwn['kpis']['informes'] + 1, $own['kpis']['informes']);
            self::assertSame($beforeOwn['kpis']['planes'] + 1, $own['kpis']['planes']);
            self::assertCount(3, $own['types']);
            self::assertSame(0, $repo->getDashboardSummary(-1)['kpis']['total']);
            self::assertCount(0, $repo->getDashboardSummary(-1)['recent']);
        } finally { $db->rollBack(); $em->clear(); }
    }

    public function testExistingEvaluationRecordsCanBeModifiedWithCurrentDoctrine(): void
    {
        self::bootKernel(); $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class); $db = $em->getConnection();
        self::assertSame('gestion_universitaria_test', $db->fetchOne('SELECT current_database()'));
        $db->beginTransaction();
        try {
            foreach (['Convocatoria', 'Comision', 'EstadoSolicitud', 'EstadoAplazamiento', 'RolComision'] as $name) {
                $class = 'App\\Entity\\Evaluacion\\'.$name;
                $metadata = $em->getClassMetadata($class); $table = $metadata->getSchemaName().'.'.$metadata->getTableName();
                $label = 'QA modificacion '.bin2hex(random_bytes(4));
                $id = $this->insert($db, $table, ['nombre' => $label, 'activo' => true, 'creado' => '2026-12-05 12:00:00', 'actualizado' => '2026-12-05 12:00:00']);
                $record = $em->find($class, $id); $record->setNombre($label.' revisada');
                $container->get('App\\Repository\\Evaluacion\\'.$name.'Repository')->edit($record);
                self::assertSame($label.' revisada', $db->fetchOne('SELECT nombre FROM '.$table.' WHERE id=?', [$id]));
            }
        } finally { $db->rollBack(); $em->clear(); }
    }

    public function testAccreditationCountsSubjectsOnceAndSeparatesUniversityAndDoctorate(): void
    {
        self::bootKernel(); $em = static::getContainer()->get(EntityManagerInterface::class); $db = $em->getConnection();
        self::assertSame('gestion_universitaria_test', $db->fetchOne('SELECT current_database()'));
        $service = new \App\Services\EvaluacionAccreditationDashboard($db); $before = $service->getSummary();
        $db->beginTransaction();
        try {
            $time = ['creado' => '2026-12-05 12:00:00', 'actualizado' => '2026-12-05 12:00:00'];
            $nom = ['nombre' => 'QA Acreditacion '.bin2hex(random_bytes(4)), 'activo' => true] + $time;
            $reference = $db->fetchAssociative('SELECT municipio_id,provincia_id FROM estructura.tbd_estructura LIMIT 1');
            $cats = [];
            foreach (['Calificada','Certificada','Excelencia'] as $name) $cats[] = $this->insert($db,'institucion.tbn_categoria_acreditacion',['nombre'=>$name.' '.$nom['nombre']] + $nom);
            $master = $this->insert($db,'postgrado.tbn_tipo_programa',['nombre'=>'Maestría '.$nom['nombre']] + $nom);
            $doctor = $this->insert($db,'postgrado.tbn_tipo_programa',['nombre'=>'Doctorado '.$nom['nombre']] + $nom);
            $rama = $this->insert($db,'postgrado.tbn_rama_ciencia',$nom); $modalidad = $this->insert($db,'postgrado.tbn_modalidad_programa',$nom);
            $tipoPre = $this->insert($db,'pregrado.tbn_tipo_programa_academico',$nom); $organismo = $this->insert($db,'pregrado.tbn_organismo_demandante',$nom+['siglas'=>'QA']);
            foreach ([1,7] as $state) if (!$db->fetchOne('SELECT id FROM postgrado.tbn_estado_programa WHERE id=?',[$state])) $this->insert($db,'postgrado.tbn_estado_programa',['id'=>$state]+$nom);
            $entities = [];
            for ($index=0;$index<2;++$index) {
                $entity = $this->insert($db,'estructura.tbd_estructura',['nombre'=>$nom['nombre'].' '.$index,'activo'=>true,'es_entidad'=>true,'direccion'=>'QA','fecha_activacion'=>'2026-12-05']+$time+$reference); $entities[]=$entity;
                $institution = $this->insert($db,'institucion.tbd_institucion',$nom+['estructura_id'=>$entity,'categoria_acreditacion_id'=>$index===0?$cats[1]:null,'logo'=>'','siglas'=>'QA'.$index,'rector'=>'QA','fecha_fundacion'=>'2026-12-05','mision'=>'QA','vision'=>'QA','direccion_sede_principal'=>'QA']);
                foreach (['2024-01-01'=>$cats[0],'2025-01-01'=>$cats[2]] as $date=>$cat) $this->insert($db,'evaluacion.temp_categoria_acreditacion_ies',['institucion_id'=>$institution,'categoria_acreditacion_id'=>$cat,'fecha_emision'=>$date]+$time);
                $pre = $this->insert($db,'pregrado.tbd_solicitud_programa_academico',$nom+['tipo_programa_academico_id'=>$tipoPre,'organismo_demandante_id'=>$organismo]);
                // Dos filas heredadas/modalidades siguen representando una oferta.
                for ($n=0;$n<2;++$n) $this->insert($db,'pregrado.tbr_solicitud_programa_academico_institucion',['institucion_id'=>$institution,'solicitud_programa_academico_id'=>$pre,'categoria_acreditacion_id'=>$index===0?$cats[0]:null]+$time);
                foreach (['2024-01-01'=>$cats[1],'2025-01-01'=>$cats[2]] as $date=>$cat) $this->insert($db,'evaluacion.temp_categoria_acreditacion_pregrado',['institucion_id'=>$institution,'solicitud_programa_academico_id'=>$pre,'categoria_acreditacion_id'=>$cat,'fecha_emision'=>$date]+$time);
                $base = $nom+['universidad_id'=>$entity,'rama_ciencia_id'=>$rama,'modalidad_programa_id'=>$modalidad,'nombre_coordinador'=>'QA','correo_coordinador'=>'qa@example.invalid'];
                $pg = $this->insert($db,'postgrado.tbd_solicitud_programa',$base+['tipo_programa_id'=>$master,'estado_programa_id'=>7,'categoria_acreditacion_id'=>$index===0?$cats[1]:null]);
                $this->insert($db,'evaluacion.temp_categoria_acreditacion_posgrado',['solicitud_programa_id'=>$pg,'categoria_acreditacion_id'=>$cats[1],'fecha_emision'=>'2025-01-01']+$time);
                $this->insert($db,'postgrado.tbd_solicitud_programa',$base+['tipo_programa_id'=>$doctor,'estado_programa_id'=>7,'categoria_acreditacion_id'=>$index===0?$cats[2]:null]);
                $this->insert($db,'postgrado.tbd_solicitud_programa',$base+['tipo_programa_id'=>$master,'estado_programa_id'=>1,'categoria_acreditacion_id'=>$cats[2]]);
                $this->insert($db,'postgrado.tbd_solicitud_programa',['activo'=>false]+$base+['tipo_programa_id'=>$master,'estado_programa_id'=>7,'categoria_acreditacion_id'=>$cats[2]]);
            }
            $national = $service->getSummary(); $own = $service->getSummary($entities[0]); $other = $service->getSummary($entities[1]); $empty = $service->getSummary(-1);
            foreach (['ies','pregrado','posgrado','doctorado'] as $domain) {
                self::assertSame($before[$domain]['total']+2,$national[$domain]['total']);
                self::assertSame(1,$own[$domain]['total']); self::assertSame(1,$other[$domain]['total']); self::assertSame(0,$empty[$domain]['total']);
            }
            self::assertSame($cats[1],$own['ies']['rows'][0]['categoryId']);
            self::assertSame($cats[0],$own['pregrado']['rows'][0]['categoryId']);
            self::assertSame($cats[2],$other['pregrado']['rows'][0]['categoryId']);
            self::assertSame($cats[1],$other['posgrado']['rows'][0]['categoryId']);
            self::assertSame(0,$other['doctorado']['withCategory']);
            self::assertNull($other['doctorado']['rows'][0]['categoryId']);
        } finally { $db->rollBack(); $em->clear(); }
    }
}

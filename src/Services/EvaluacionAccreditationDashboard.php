<?php

namespace App\Services;

use Doctrine\DBAL\Connection;

final class EvaluacionAccreditationDashboard
{
    public function __construct(private Connection $db) {}

    public function getSummary(?int $entityId = null): array
    {
        $institutionScope = $entityId === null ? '' : ' AND i.estructura_id = :entity';
        $programScope = $entityId === null ? '' : ' AND p.universidad_id = :entity';
        // Una categoría por sujeto; los antecedentes no multiplican las cifras.
        $sql = <<<SQL
            WITH ies_last AS (
                SELECT DISTINCT ON (institucion_id) institucion_id,categoria_acreditacion_id
                FROM evaluacion.temp_categoria_acreditacion_ies
                ORDER BY institucion_id,fecha_emision DESC NULLS LAST,id DESC
            ), pre_last AS (
                SELECT DISTINCT ON (solicitud_programa_academico_id,institucion_id)
                    solicitud_programa_academico_id,institucion_id,categoria_acreditacion_id
                FROM evaluacion.temp_categoria_acreditacion_pregrado
                ORDER BY solicitud_programa_academico_id,institucion_id,fecha_emision DESC NULLS LAST,id DESC
            ), pg_last AS (
                SELECT DISTINCT ON (solicitud_programa_id) solicitud_programa_id,categoria_acreditacion_id
                FROM evaluacion.temp_categoria_acreditacion_posgrado
                ORDER BY solicitud_programa_id,fecha_emision DESC NULLS LAST,id DESC
            ), offers AS (
                SELECT DISTINCT ON (solicitud_programa_academico_id,institucion_id)
                    solicitud_programa_academico_id,institucion_id,categoria_acreditacion_id
                FROM pregrado.tbr_solicitud_programa_academico_institucion
                ORDER BY solicitud_programa_academico_id,institucion_id,actualizado DESC NULLS LAST,id DESC
            ), subjects AS (
                SELECT 'ies' AS domain,COALESCE(i.categoria_acreditacion_id,a.categoria_acreditacion_id) AS category_id
                FROM institucion.tbd_institucion i
                LEFT JOIN ies_last a ON a.institucion_id=i.id
                WHERE i.activo=TRUE $institutionScope
                UNION ALL
                SELECT 'pregrado',COALESCE(o.categoria_acreditacion_id,a.categoria_acreditacion_id)
                FROM offers o
                JOIN institucion.tbd_institucion i ON i.id=o.institucion_id
                JOIN pregrado.tbd_solicitud_programa_academico p ON p.id=o.solicitud_programa_academico_id
                LEFT JOIN pre_last a ON a.solicitud_programa_academico_id=p.id AND a.institucion_id=i.id
                WHERE i.activo=TRUE AND p.activo=TRUE $institutionScope
                UNION ALL
                SELECT CASE WHEN LOWER(t.nombre) LIKE '%doctor%' THEN 'doctorado' ELSE 'posgrado' END,
                    COALESCE(p.categoria_acreditacion_id,a.categoria_acreditacion_id)
                FROM postgrado.tbd_solicitud_programa p
                JOIN postgrado.tbn_tipo_programa t ON t.id=p.tipo_programa_id
                LEFT JOIN pg_last a ON a.solicitud_programa_id=p.id
                WHERE p.activo=TRUE AND p.estado_programa_id=7
                    AND (LOWER(t.nombre) LIKE '%maestr%' OR LOWER(t.nombre) LIKE '%especial%' OR LOWER(t.nombre) LIKE '%doctor%')
                    $programScope
            )
            SELECT s.domain,s.category_id,COALESCE(c.nombre,'Sin categoría registrada') AS label,COUNT(*) AS value
            FROM subjects s
            LEFT JOIN institucion.tbn_categoria_acreditacion c ON c.id=s.category_id
            GROUP BY s.domain,s.category_id,c.nombre
            ORDER BY s.domain,value DESC,label
            SQL;
        $rows = $this->db->fetchAllAssociative($sql, $entityId === null ? [] : ['entity' => $entityId]);
        $result = [];
        foreach (['ies', 'pregrado', 'posgrado', 'doctorado'] as $domain) {
            $result[$domain] = ['total' => 0, 'withCategory' => 0, 'rows' => []];
        }
        foreach ($rows as $row) {
            $domain = $row['domain']; $value = (int) $row['value'];
            $result[$domain]['total'] += $value;
            if ($row['category_id'] !== null) { $result[$domain]['withCategory'] += $value; }
            $result[$domain]['rows'][] = ['label' => $row['label'], 'value' => $value, 'categoryId' => $row['category_id'] === null ? null : (int) $row['category_id']];
        }
        return $result;
    }
}

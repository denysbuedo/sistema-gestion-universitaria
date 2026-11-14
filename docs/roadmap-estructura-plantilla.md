# Roadmap: estructura y plantilla versionadas

Estado: plan acordado, pendiente de implementación. Fecha: 2026-11-14.

## Objetivo

Reconstruir la estructura y plantilla de una entidad en cualquier fecha, con autoridad, acto aprobatorio y documentos. Referencia: Ley 189/2026, artículos 182–185. Revisar previamente los modelos de la Resolución 59/2026.

| Bloque | Entrega | Impacto sobre lo existente |
| --- | --- | --- |
| 1. Versiones y migración | Versiones por entidad, estados y fechas de vigencia | Conservar IDs y relaciones. Registrar la situación inicial migrada sin atribuir aprobación documental inexistente. |
| 2. Organigrama versionado | Propuestas y comparación con la versión vigente | Crear, duplicar, mover y desactivar sobre propuestas; el árbol vigente continúa consultable. |
| 3. Plantilla de cargos | Cargo, unidad, plazas, categoría ocupacional, salario, requisitos y funciones | Sustituir el total editable por un total calculado; conservar el total anterior para conciliación. Separar plazas de ocupantes. |
| 4. Solicitudes y aprobación | Justificación, evidencias, revisión, devolución y acto aprobatorio | Activar Solicitudes de cambio. Diferenciar permisos técnicos de competencia para aprobar. Registrar acuerdo sindical y autoridad. |
| 5. Vigencia e integración | Activación de versiones y vinculación de personas a plazas | Conservar vínculos actuales; conciliar gradualmente. AE2 consulta la plantilla vigente para el período, sin alterar envíos históricos. |
| 6. Historial y reportes | Comparación, consulta por fecha, auditoría y exportaciones | Mostrar versión y vigencia; exportar conforme al modelo normativo revisado. |

## Flujo y permisos

Borrador → Presentada → En revisión → Aprobada → Vigente → Sustituida.
Estados alternativos: Devuelta, Rechazada y Retirada. Aprobación y entrada en vigor pueden tener fechas diferentes. Una solicitud puede afectar estructura, plantilla o ambas.

Director de RRHH: propuestas y consultas de su entidad. Administrador de RRHH: revisión y gestión nacional. Administrador del sistema: administración técnica. La autoridad competente debe identificarse con el acto aprobatorio; si opera directamente, requiere permiso específico.

Menú previsto: Estructura organizacional; Plantilla de cargos; Solicitudes de cambio; Historial de versiones.

Primera entrega: bloques 1 y 2 juntos. No modificar los datos productivos hasta implementar la migración y verificar la conservación de relaciones.

## Pendientes conceptuales relacionados

- Revisar tipo, categoría, denominación de unidad y cargo. Rectoría es una unidad organizativa, rector es un cargo y universidad es la entidad; revisar los nomencladores actuales antes de decidir su clasificación y migración.
- Revisar en una etapa posterior la restricción de correos al dominio MES en el alta de personas y su relación con la identidad institucional. Por ahora se conserva el comportamiento.
- Evaluación del profesorado (Resolución 56/2026): siguiente iniciativa dependiente de estructura, cargos y evaluadores correctamente identificados; fuera del alcance de estos seis bloques.

# Roadmap: estructura y plantilla versionadas

Estado: implementación local iniciada el 2026-11-15. Despliegue en producción expresamente pendiente de autorización del usuario.

## Avance local y alcance

- Disponible en local: `/rrhh/preparacion-estructura/`, menú Organización institucional → Preparación de estructura inicial. Migración `Version20261115100000` aplicada únicamente a PostgreSQL 127.0.0.1, base gestion_universitaria_real.
- Director con permiso de estructuras: solo su entidad, marcar lista para revisión. Administrador RRHH o sistema: todas las entidades, marcar lista o devolver a carga. Motivo obligatorio, CSRF y evento transaccional en cada transición. Sin fechas límite comunes ni cierre automático.
- Esta pantalla no bloquea el organigrama existente ni formaliza una aprobación. Cierre definitivo y reapertura excepcional pendientes junto con la captura inicial y controles de modificación; no deben habilitarse por separado.
- Verificado: sintaxis PHP, Twig, contenedor y registro de ruta. Pendiente: prueba funcional autenticada de los dos perfiles y denegación de acceso entre entidades.

- Preparada migración aditiva `Version20261115090000`: cabecera de versiones, instantáneas de unidades, cargos y eventos. No copia datos ni modifica tablas vigentes. Pendiente de ejecución y prueba de integración sobre una BD local verificada.
- Aún pendientes: captura de situación inicial, servicios de propuestas y comparación, interfaz, aprobaciones, documentos y activación. La migración por sí sola no impide editar versiones aprobadas: esas reglas deben implementarse y probarse en el servicio antes de habilitar la interfaz.
- No se ha aplicado esta migración ni desplegado este bloque en producción.

## Modelos complementarios revisados

Resolución 59/2026, GOC-2026-553-O78, modelos 17 y 17.1 (página 285 del PDF, impresa 2745) y 17.2 (página 286, impresa 2746):

- Modelo 17: REEUP, entidad/unidad/cargo, proponente y aprobador, categoría C/T/A/S/O, cantidad, requisitos y grupo de escala.
- Modelo 17.1: consolidación jerárquica por unidad, separando cuadros superiores, intermedios y ejecutivos y categorías T/A/S/O.
- Modelo 17.2: ocupantes, identificación y sexo, requisitos, grupo de escala y conceptos salariales diferenciados (escala, CLA, nocturnidad, maestría/doctorado, años de servicio y otros), además del registro de altas y bajas. Su implementación corresponde al bloque 5; no confundir cantidades de plazas con personas.
- Rectoría queda confirmada como tipo de unidad organizativa, igual que Dirección o Departamento. Se conserva; la separación entre tipos de entidad y de unidad sigue pendiente.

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

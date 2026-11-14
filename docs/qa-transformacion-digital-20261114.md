# Corrección de edición: Transformación Digital

Fecha: 2026-11-14. Entorno: VM SGU nueva 10.46.6.10.

## Causa y corrección

Los registros de Nginx confirmaron errores `Undefined property ...::$_em` al guardar Nauta, enlaces, líneas, modelos y servicios. Se sustituyó el acceso antiguo por `getEntityManager()` en los 20 repositorios del módulo. El mismo error observado en producción en Estructura y Responsabilidad se corrigió en esos dos repositorios.

La descripción en detalles de servicio/trámite se muestra justificada y ocupa todo el ancho, conservando saltos de línea y escapado de Twig.

## Verificación ejecutada

- Sintaxis PHP de los 22 repositorios y Twig del detalle: correcta.
- Edición, flush y lectura en 19 repositorios con datos: correctos. Cada prueba se revirtió mediante transacción. Recargas no tenía registros y no se ejercitó.
- Recorrido HTTP de Symfony con el usuario Director de Informatización asociado a UNAH: GET del formulario y POST con sus valores actuales y token CSRF. Kernel de comprobación y dependencias de navegador aislados en /tmp, sin cambios de configuración en la aplicación. Transacciones revertidas.

| Recurso | Abrir edición | Enviar formulario | Destino |
| --- | --- | --- | --- |
| Nauta Hogar | 200 | 303 | Listado |
| Líneas celulares | 200 | 303 | Listado |
| Teléfonos celulares | 200 | 303 | Listado |
| Enlaces de conectividad | 200 | 303 | Listado |
| Modelos | 200 | 303 | Listado |
| Servicios/trámites | 200 | 303 | Listado |

Respaldo previo de archivos: `/var/backups/akademos/td-edit-pre-20261114.tar.gz`.

## Límites

La prueba HTTP usa el kernel y formularios reales con el rol existente; no ejecuta JavaScript ni valida visualmente el navegador. Los POST reutilizan valores actuales; la prueba de persistencia separada verifica cambios de valores cuando procede. No se considera una certificación general del módulo ni cierra otras incidencias de altas, carga de archivos o permisos no ejercitadas. La comprobación visual de QA queda pendiente.

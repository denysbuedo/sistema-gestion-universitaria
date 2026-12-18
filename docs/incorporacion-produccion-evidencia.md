# Incorporación institucional: preparación de producción y datos de cuenta

Fecha: 18 de diciembre de 2026. Responsable: SGU. Estado: preparación local,
**intercambio adicional y habilitación pendientes de contrato y autorizaciones**.

## Estado de la interfaz existente

El formulario S1 envía los campos de A1: fuente y referencia opaca, nombre para
mostrar, procedencia (UUID de evidencia y fecha), propósito y necesidad de cuenta.
La solicitud y su idempotencia son persistentes; SGU administra membresía y roles.
El ensayo del caso de desarrollo quedó en `ACCOUNT_REVIEW / ACCOUNT_EVIDENCE_REQUIRED`
hasta que Plataforma incorporó evidencia de cuenta por su procedimiento protegido.

El contrato público actual A1 v0.1 no incluye datos para la cuenta. La implementación
local de Plataforma `incorporation.py` utiliza `extra="forbid"` en `Submission`;
por tanto, añadir campos no aprobados al POST actual hace que se rechace. El receptor
operativo de `AccountEvidence` en `incorporation_worker.py` es un comando administrativo
`record-account-evidence` que recibe un archivo protegido y un operador; no existe en
ese contrato una operación HTTP para que la aplicación entregue esa evidencia.
No convertir ese comando en endpoint ni escribir directamente en el almacén de
Plataforma: esa decisión corresponde a Plataforma y a los responsables del contrato.

## Insumos para el contrato que deben acordar Plataforma, Registro e Identidad

Solicitar a Plataforma una extensión versionada que permita al cliente autenticado
entregar evidencia de su propia solicitud con TLS y aserción RS256 de A2. Como mínimo,
definir la operación/ruta, permiso específico y propietario, esquema exacto, estados
admisibles, validación de procedencia/consentimiento de contacto, respuesta y errores,
semántica de idempotencia y conciliación, límites y retención. Preservar la aceptación
de solicitudes A1 previas que no incluyan evidencia adicional.

El receptor administrativo de referencia maneja `request_id`, `correlation_id`,
`evidence_ref`, `observed_at`, `given_name`, `family_name`, `email`,
`organization_ref` opcional, `account_policy` y `activation_assurance`. Esta lista
**no es** un contrato público aprobado. Identidad/Plataforma deben fijar qué datos
puede acreditar SGU y decidir políticas de cuenta y activación; A1 no autoriza al
cliente a escoger el directorio ni conceder permisos. Es necesario definir también
cómo se corrige evidencia rechazada, quién puede aprobarla y cómo se evita que un
reintento con contenido diferente cambie una solicitud ya aceptada.

Tras acordar el contrato, SGU debe completar formulario, validaciones, evidencia
recuperable por revisor, serialización y firma del cuerpo exacto, persistencia previa
y reintentos con la misma clave y contenido. Evitar logs del cuerpo, contacto,
credenciales, aserciones o enlaces. Pruebas aisladas necesarias: `requires_account`
verdadero/falso, datos faltantes/no autorizados, CSRF/entidad/roles, timeout y
conflicto idempotente, concurrencia, contacto no verificado, rechazo por propietario,
`person_id` coincidente y continuidad del caso existente. No simular un contrato
inexistente ni etiquetar el envío como completado antes de la aceptación conjunta.

## Perfil de producción preparado, sin habilitar

La plantilla [incorporacion-prod.env.example](../deploy/incorporacion-prod.env.example)
contiene `INTEROP_INCORPORATION_ENABLED=0`. Se propone origen HTTPS
`https://api.reduniv.edu.cu` sujeto al endpoint publicado y aprobado por Plataforma,
issuer/sub `sgu-incorporacion-prod`, audiencia `mes-incorporation-api` y kid
`sgu-incorporacion-prod-20261218-01`.

Clave nueva RSA-3072 y distinta de desarrollo, generada bajo custodia local SGU,
referencia `CUST-SGU-INCORPORACION-PROD-20261218-01`. El archivo privado no está en
Git ni en el expediente compartido y su ACL local se limitó a custodio/SYSTEM.
La parte pública y ficha están en el expediente bajo
`ENT-SGU-CLIENTE-PROD-20261218-01`; huella SHA-256 SPKI/DER:
`2d7229d69eebb5f7523a19a9c522e025043d711768c02385c8df4306d9af1a19`.
El par fue comprobado en memoria al generarse. No se instaló en PHP-FPM ni en ningún
servidor, ni se creó política, usuario, cuenta, flujo, credencial o acceso de Keycloak.

La aprobación y registro de fuente `sgu/persona` de R3 corresponden a **dev**, no a
producción. Antes de una puesta en servicio: Registro y responsables de datos
aprueban fuente/uso/evidencia y contacto para producción; Seguridad/Interoperabilidad
aprueban y registran aplicación/ambiente, issuer, kid, pública, permisos y límites;
TI configura custodia, TLS, red/NO_PROXY y realiza respaldo y reversión; DBA verifica
la migración y permisos; el equipo acuerda la prueba y criterios. Las pruebas MFA
independientes del piloto siguen pendientes de aceptación donde corresponda.
La plantilla y la clave pública son preparación, no una autorización de uso.

## Separación de responsabilidades

Una respuesta `COMPLETED` conserva la referencia de persona y cuenta opaca. SGU
mantiene su usuario local, membresía y roles; no asigna permisos automáticamente,
no envía contraseñas ni OTP y no enlaza identidad por nombre o correo. El enlace
OIDC requiere el proceso controlado y su correspondiente verificación.

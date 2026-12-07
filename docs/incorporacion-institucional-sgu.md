# S1 · Incorporación institucional desde SGU

Fecha: 6 de diciembre de 2026. Responsable: equipo SGU.
Estado: implementación local completada; integración deshabilitada, sin despliegue
ni pruebas contra servicios institucionales. Interoperabilidad confirma el cierre.

Contrato de referencia: `A1-contrato-comun-de-incorporacion.md`, versión 0.1, y
decisión consolidada RS256 de `A2-decision-seguridad-incorporacion.md`, en el
expediente compartido `Proyecto-Incorporacion-Institucional`.

## Uso y autorización

La opción **Incorporar persona** se encuentra en las acciones del Directorio de
personas cuando se autorice habilitar el flujo. Se aplica a una persona activa ya
registrada en SGU. El operador confirma su procedencia y decide si solicita también
una cuenta institucional. No introduce roles, contraseñas ni un directorio LDAP.

- `ROLE_ADMIN`: alcance general.
- `ROLE_GEST_PERSON`: solo personas de la entidad del operador, resuelta por
  `PersonaInstitutionResolver`. Sin entidad acreditada, se deniega.
- Otro usuario: 403. Todas las operaciones con efectos exigen POST y CSRF.
- Con el indicador deshabilitado, no aparece la opción y las rutas responden 404
  antes de buscar personas o consultar la tabla nueva.

Rutas locales:

| Ruta | Método | Operación |
| --- | --- | --- |
| `/personal/persona/{id}/incorporacion` | GET | Formulario o último estado persistido. No consulta la API remota. |
| La misma ruta | POST | Confirma y conserva el intento antes de enviar. |
| `/personal/persona/{id}/incorporacion/estado` | POST | Consulta remota explícita y persiste el resultado. |
| `/personal/persona/{id}/incorporacion/reintentar` | POST | Reenvía el mismo intento, sin cambiar su clave ni su contenido. |

No hay sondeo periódico ni reintentos automáticos. Las páginas de detalle no se
almacenan en caché. Las operaciones remotas son POST `/v1/incorporaciones` y GET
`/v1/incorporaciones/{requestId}`.

## Procedencia y recuperación

`personal.tbd_incorporacion_institucional` mantiene una fila por persona local:

- UUID opaco de origen, clave de idempotencia y UUID de evidencia, todos separados.
- Nombre para mostrar y contenido A1 original, inmutable; propósito
  `institutional_incorporation`, fuente `sgu/persona`, fecha UTC con zona y decisión
  original de `requires_account`.
- Persona local, actor que acreditó los datos y fecha de preparación. Esta
  confirmación y la instantánea son la evidencia SGU; no se afirma que sea evidencia
  emitida por FUC. La consulta protegida por `evidence_ref` permite al responsable
  revisar el origen y el actor. Su acreditación como fuente corresponde a
  Interoperabilidad/Registro antes de habilitarla.
- `request_id`, correlación, estado, fecha de actualización remota, `person_id`,
  referencia opaca de cuenta e indicación saneada cuando estén disponibles.
- Intentos, actor/operación, errores codificados e historial de cambios, sin JWT,
  claves, contraseñas, datos LDAP ni valores OIDC.

La fila se conserva en una transacción anterior a la llamada HTTP. El bloqueo de
la persona evita crear intentos distintos desde dos pestañas. Cada envío posterior
reutiliza la clave y la instantánea; una corrección del nombre local no cambia un
envío pendiente. Cambiar la intención de acceso requiere resolver el caso existente,
no reutilizar su clave con otro cuerpo. Un timeout conserva el intento, incluso si
la Plataforma pudo haberlo recibido. El siguiente envío concilia por idempotencia.

Se guarda `person_id` tan pronto llega, por ejemplo en `PENDING_ACCOUNT`, sin esperar
a `COMPLETED`. Una actualización antigua no sustituye una más reciente. No se acepta
otro `requestId` para el mismo intento, otro `person_id` para un vínculo resuelto ni
una regresión de un estado final. La unicidad de `person_id` impide vincularlo
silenciosamente a otra persona local: requiere revisión institucional.

No se sigue el `statusUrl` recibido para hacer peticiones: se comprueba y se construye
la ruta sobre el origen HTTPS configurado. Se limita la respuesta a 32 KiB y se
validan identificadores, estados, fecha con zona y la presencia de persona al completar.

## Membresía, cuentas y atributos adicionales

SGU conserva su persona y su usuario local existentes. Esta integración **no crea
usuarios, no concede roles y no modifica `iss` + `sub`**. El resultado institucional
no sustituye las autorizaciones locales. Un administrador de SGU sigue asignando la
membresía y los permisos mediante su administración vigente; el vínculo OIDC mantiene
su procedimiento controlado de `/oidc/link` después de autenticar al titular.

El alta local de personas y el login actual permanecen intactos. No hay búsqueda ni
vinculación por nombre/correo. El cuerpo A1 no envía CI, correo, cargo, estructura ni
atributos LDAP. SGU no aporta todavía atributos adicionales de cuenta: si Identidad
los necesita, la revisión debe acreditar su fuente y titularidad antes de incorporarlos
por el canal autorizado. Identidad conserva la activación y el acceso a LDAP.

## Configuración preparada, todavía deshabilitada

Los valores predeterminados están en `config/services.yaml`. No se han escrito claves
ni cambiado los archivos de entorno. Ejemplo de inventario, **no es una activación**:

```dotenv
INTEROP_INCORPORATION_ENABLED=0
INTEROP_INCORPORATION_BASE_URL=
INTEROP_INCORPORATION_ISSUER=
INTEROP_INCORPORATION_AUDIENCE=mes-incorporation-api
INTEROP_INCORPORATION_KEY_ID=
INTEROP_INCORPORATION_PRIVATE_KEY_FILE=
INTEROP_INCORPORATION_PRIVATE_KEY_PASSPHRASE=
```

| Variable | Valor que debe acordarse/provisionarse |
| --- | --- |
| `BASE_URL` | Origen HTTPS de Plataforma, sin ruta, consulta ni credenciales. No se asume una URL todavía no autorizada. |
| `ISSUER` | Identificador técnico registrado para SGU y ese ambiente; también se emite como `sub`. |
| `AUDIENCE` | Audiencia exacta registrada por P1; valor previsto `mes-incorporation-api`. |
| `KEY_ID` | `kid` registrado y habilitado por Plataforma. |
| `PRIVATE_KEY_FILE` | Ruta absoluta de una clave RSA propia de esta integración/ambiente, fuera del repositorio y del directorio público, RSA de al menos 2048 bits. |
| `PRIVATE_KEY_PASSPHRASE` | Solo si la clave está cifrada; se provisiona por el almacén protegido, nunca por Git o navegador. |

La clave no se comparte con OIDC, JWT de SGU ni Notificaciones. SGU custodia la privada;
Plataforma recibe únicamente la pública, y autoriza fuente `sgu/persona` y permisos
`incorporation.submit` / `incorporation.status.read`. Rotación mediante nuevo `kid`,
solapamiento autorizado y revocación de la clave anterior en Plataforma.

El proceso PHP-FPM necesita lectura de la clave: por ejemplo, archivo 0640 de
root/grupo de PHP-FPM y directorio restringido. Se rechazan claves legibles por otros
o escribibles por el grupo en Unix. Mantener TLS válido y configurar, si corresponde,
CA institucional y `NO_PROXY`/`no_proxy` en el runtime efectivo. No se usan las
credenciales Client Credentials de Notificaciones ni un cliente OIDC interactivo.

Cada petición genera una aserción RS256 nueva con `kid`, `iss`, `sub`, `aud`, `iat`,
`nbf`, vencimiento de 60 segundos y `jti` UUID nuevo. Se emiten `http_method`,
`http_path` y `body_sha256` para vincularla a la petición. El JSON A1 se serializa con
claves ordenadas recursivamente, UTF-8 sin escape de Unicode/barras ni espacios; sus
campos son cadenas y booleanos. GET firma SHA-256 del cuerpo vacío. Los reintentos
mantienen el cuerpo y `Idempotency-Key`, pero no la aserción. No se admiten redirecciones.

Se inyecta un cliente HTTP dedicado, sin decorador de reintento ni profiler/log de
peticiones. Timeout 10 s, duración máxima 15 s. Los errores mostrados y conservados son
códigos locales/HTTP; no incluyen el cuerpo remoto ni excepciones encadenadas sensibles.

### Antes de una futura habilitación autorizada

1. Interoperabilidad/Plataforma acuerdan origen HTTPS, issuer, audiencia, `kid`, fuente,
   permisos y límites. El P1 local examinado valida RS256, emisor, audiencia, vigencia
   y replay; todavía no exige ni comprueba `sub`, `http_method`, `http_path` y
   `body_sha256` en `incorporation_auth.py`. A2 exige la vinculación a la petición:
   Plataforma debe acordar estos nombres y verificar esos campos antes de activar.
   SGU ya los emite; esta entrega no modifica el repositorio de Plataforma.
2. Custodiar la clave y preparar su configuración protegida en el runtime acordado.
3. Respaldar y verificar la base autorizada y ejecutar exclusivamente la migración
   `Version20261206090000` conforme al procedimiento de despliegue acordado. No
   ejecutar indiscriminadamente otras migraciones pendientes.
4. Autorizar después una ventana y aceptación conjunta. Esta tarea no ejecuta ese
   paso, no cambia el indicador a 1 y no realiza consultas institucionales reales.

Reversión: deshabilitar el indicador y conservar tabla, evidencias y claves idempotentes.
No borrar solicitudes ni personas/cuentas para recuperarse de un fallo de red.
El respaldo de esta tabla contiene datos de perfil: custodia restringida y retención
por acordar con Interoperabilidad/Seguridad.

## Archivos de la entrega

- `src/Integration/Incorporation/`: cliente RS256, JSON/UUID, excepción saneada,
  persistencia y servicio de incorporación/consulta.
- `src/Controller/Personal/IncorporationController.php` y
  `src/Form/Personal/IncorporationType.php`.
- `templates/modules/personal/persona/incorporacion.html.twig`.
- `PersonaController.php` y su `index.html.twig`: disponibilidad condicionada de la opción.
- `config/services.yaml`: valores deshabilitados y cliente HTTP dedicado.
- `migrations/Version20261206090000.php`: persistencia preparada, no aplicada a la
  base de desarrollo ni a producción.
- `tests/Integration/Incorporation/InteroperabilityIncorporationClientTest.php`,
  `IncorporationServiceTest.php` y `tests/Functional/IncorporationAccessTest.php`.

## Evidencia local

39 pruebas aprobadas, 184 aserciones: 26 de cliente/servicio con transporte simulado,
7 de acceso/formulario/consulta, 3 de continuidad de login/JWT/edición de persona y
3 de Notificaciones. Se verifican firmas con clave pública, expiración, `jti` distinto,
idempotencia, timeout sin reenvío automático, errores 401/403/404/409/422/429/500/502/503,
rechazo de redirección, respuesta incoherente, persistencia previa al envío, consulta,
unicidad del vínculo, CSRF, permisos y deshabilitación antes de consultar el esquema.

Las pruebas de persistencia comprueban `gestion_universitaria_test`, crean la tabla
y sus datos sintéticos dentro de una transacción y revierten todos los cambios. Las
claves efímeras de pruebas se eliminan. No hay nuevas pruebas de piloto, llamadas a
Keycloak/LDAP/FUC/Registro/Plataforma ni envío de correo. Contenedor, YAML y Twig válidos.


## Actualización · Primer cliente de desarrollo (6 de diciembre de 2026)

Entrega pública: **ENT-S1-CLIENTE-SGU-DEV-20261206-01** en el expediente compartido,
archivo `S1-cliente-SGU-dev-20261206.md`, acompañado del PEM y JSON públicos.
Aplicación `sgu`, ambiente `dev`, emisor/sujeto `sgu-incorporacion-dev`,
`kid=sgu-incorporacion-dev-20261206-01`, audiencia `mes-incorporation-api`.
Clave nueva RSA-3072 bajo custodia local de SGU fuera de Git y del expediente,
con ACL restringida al custodio y SYSTEM. Solo se entregó la parte pública.
No hay instalación en PHP-FPM, configuración de políticas ni activación.

La huella SHA-256 de SPKI/DER es
`a6a25443dc2eb343838ea7fe2eb172096334c23e6575fbcabe02bc58607be313`.
Se verificó el par en memoria y se reimportó/cotejó el archivo público sin leer un
archivo privado. El usuario realizará la entrega manual a Registro; se preparó y
verificó el mensaje público completo en su portapapeles. El acuse de `sgu/persona`
y su procedencia sigue pendiente en R3; esto no equivale a una fuente autorizada.

La observación previa sobre P1 queda resuelta en código local: el TODO actualizado
de Interoperabilidad y `incorporation_auth.py` ahora exigen y verifican `sub`, `nbf`,
`http_method`, `http_path` y `body_sha256`. No se afirma que esté desplegado ni se
realizaron pruebas institucionales. Se mantiene `INTEROP_INCORPORATION_ENABLED=0`.


## Entrega para ALT-4 · 7 de diciembre de 2026

Tarea «Ahora · S1» completada en el TODO institucional. Release congelada
`bb5a7f930b6eac3a28c55e456b05dde63b7af3ed`, referencia
**ENT-S1-RELEASE-ALT4-20261207-01**. Entrega y procedimiento:
`Proyecto-Incorporacion-Institucional/S1-release-instalable-ALT4-20261207.md`.

Paquete `S1-release-bb5a7f9/sgu-s1-bb5a7f930b6e.tar.gz`:
SHA-256 `9a5de3bda0ad6f49b4d44e13747363eb0e5e6061e22a934d500bd2b268c0aca3`.
1.946 archivos cotejados contra manifiesto y blobs Git. Incluye las funciones
vigentes y S1, con la única migración solicitada `Version20261206090000`.
Se entrega el cotejo de las 17 rutas cambiadas respecto de `9ebc5b1`, como ayuda
para que TI preserve cualquier cambio posterior exclusivo del servidor.

Registro ya confirmó documentalmente `sgu/persona` y la suficiencia de procedencia
en `R3-confirmacion-fuente-SGU.md`; actualiza el pendiente histórico del 06/12.
Sigue siendo una autorización de fuente dev, no una habilitación de servicios.

Se repitieron 33 pruebas S1 con 155 aserciones y las 7 del verificador de paquetes:
todas aprobadas; contenedor y Twig válidos. El paquete mantiene el flag en 0.
No se aplicaron migraciones, cambios de entorno, altas, correo ni despliegues.

Operador técnico y validador local: equipo SGU, agente del hilo de SGU, preparado
para recibir el aviso de TI tras ALT-4. Acta reservada:
`S1-primer-alta-ficticia-20261207.md`, caso **CASO-SGU-INC-DEV-20261207-01**.
La ejecución integral no comenzó. TI debe acreditar destino/base, release activa,
respaldo y habilitación; Identidad/Plataforma preparan los atributos ficticios y
el canal de activación autorizados antes de ese inicio. No se reabre el piloto
previo de login/TOTP/SSO.

# Bitácora del proyecto

Contexto operativo para futuras sesiones de Codex y nuevas incorporaciones. Mantener este archivo breve, actualizado y libre de secretos.

## Identidad

- **Proyecto:** Sistema de Gestión Universitaria.
- **Repositorio:** `https://github.com/denysbuedo/sistema-gestion-universitaria.git`
- **Directorio local:** `D:\01.DEVOP\Proyectos\sistema-gestion-universitaria`
- **Rama de trabajo y predeterminada:** `dev`.
- **Rama estable:** `main`.
- **GitHub Project:** [Evolución del Sistema de Gestión Universitaria](https://github.com/users/denysbuedo/projects/2).

## Origen

El código procede de una copia saneada del proyecto legado `symfony_akademos`. Se creó este repositorio con historial independiente para evolucionar el sistema sin modificar el original.

Commit inicial:

```text
aba37e2 Initial sanitized import
```

No se importó el historial anterior porque contenía secretos versionados.

## Decisiones vigentes

1. El desarrollo se realiza sobre `dev`.
2. `main` representa la línea estable.
3. El despliegue objetivo será en una VM convencional, sin Docker.
4. No reincorporar Dockerfile ni CI orientada a imágenes salvo decisión expresa.
5. Nunca versionar secretos ni claves privadas.
6. Las migraciones de Doctrine sí deben versionarse.
7. Evolucionar progresivamente; no se plantea una reescritura completa.
8. Crear pruebas antes de refactorizaciones amplias.
9. No hacer commit, push o pull request sin autorización explícita del usuario.

## Estado técnico inicial

- Monolito Symfony 5.4.
- Doctrine ORM con anotaciones.
- Twig y formularios Symfony.
- Autenticación web y API JWT.
- PDF mediante Dompdf y Apache FOP.
- Aproximadamente 683 clases PHP, 152 controladores, 165 entidades, 162 repositorios, 139 formularios y 550 plantillas Twig.
- Sin suite de pruebas al momento de la importación.
- Sin migraciones versionadas al momento de la importación.
- La CI anterior solo construía una imagen Docker y no fue importada.
- La imagen anterior usaba PHP 7.4, ya fuera de soporte.

## Saneamiento realizado

- Se excluyó `.env` con credenciales reales.
- Se excluyeron las claves JWT anteriores.
- Se añadió `.env.example` con valores neutros.
- `config/jwt/*.pem` quedó protegido por `.gitignore`.
- `migrations/` dejó de estar ignorado.
- Se excluyeron Dockerfile y CI Docker.
- Se retiró un token Mapbox hardcodeado de cinco ubicaciones.
- Mapbox se configura mediante `MAPBOX_ACCESS_TOKEN` y Twig.

### Seguridad pendiente

Todo secreto presente alguna vez en el repositorio de origen debe considerarse comprometido y rotarse:

- Credenciales de base de datos.
- Par de claves y passphrase JWT.
- Token Mapbox.
- Credenciales de APIs externas.

No escribir valores reales en esta bitácora, issues, commits o conversaciones.

## Hallazgos arquitectónicos

- 146 de 152 controladores referenciaban repositorios.
- Varios controladores contienen lógica de negocio extensa.
- No existe una capa de aplicación consistente, aunque el README original indicaba que los controladores no debían acceder directamente a repositorios.
- Hay clases especialmente grandes en Institución, Posgrado, Pregrado, Trámites y RR. HH.
- Refactorizar por flujos verticales, con pruebas previas y sin cambios masivos simultáneos.

Patrón objetivo gradual:

```text
HTTP / Controller
        ↓
Servicio de aplicación
        ↓
Reglas de dominio
        ↓
Repositorios / Doctrine
```

## Trabajo inicial en GitHub

Issues vinculados al Project:

1. Rotar y externalizar secretos.
2. Documentar y preparar despliegue en VM.
3. Establecer estrategia y línea base de migraciones.
4. Crear pipeline de validación sin Docker.
5. Crear pruebas de humo de autenticación y autorización.
6. Actualizar Symfony 5.4 y preparar PHP moderno.
7. Seleccionar módulo piloto para extraer lógica de negocio.
8. Auditar binarios, frontend y distribución de FOP.

## Integración Akademos–SIGEP

Se realizó un levantamiento estático preliminar del módulo de Posgrado. El documento se mantiene deliberadamente fuera del repositorio:

```text
D:\01.DEVOP\Proyectos\levantamiento-modulo-posgrado-akademos-sigep.md
```

Conclusiones:

- Akademos gestiona solicitud, revisión, dictámenes, votación y aprobación de programas de posgrado.
- No existe una API específica de Posgrado.
- Las APIs actuales son genéricas y no tienen OpenAPI.
- No se encontraron ediciones/cohortes, matrícula, estudiantes, evaluaciones académicas, créditos obtenidos o graduación dentro de Posgrado.
- La frontera propuesta es que Akademos sea maestro del programa aprobado y SIGEP comience en sus ediciones.
- Antes de integrar hacen falta IDs públicos, versiones, estados estables y una regla explícita de autorización para abrir ediciones.

### Riesgo de estados de Posgrado

- Fixtures: IDs 1 a 6 para Nuevo, En revisión, Analizado por comisión, Revisado, Aprobado y Rechazado.
- El controlador y varias consultas usan el ID 7 como aprobado.
- Algunos tableros interpretan otros IDs como aprobados o rechazados.

No diseñar integraciones basadas en esos IDs. Primero verificar producción y adoptar códigos estables.

### Decisión sobre la plataforma de interoperabilidad

- El 2026-10-08 se decidió pausar el desarrollo de la plataforma de interoperabilidad y concentrar los esfuerzos en Akademos, por ser el sistema núcleo del Ministerio.
- Se retoma la hoja de ruta interna de estabilización, seguridad, pruebas, migraciones, despliegue y evolución gradual de Akademos.
- La interoperabilidad queda como requisito arquitectónico futuro, no como iniciativa activa inmediata.
- Las mejoras de Akademos deben favorecer una integración posterior: identificadores públicos estables, códigos funcionales en lugar de IDs internos, fechas/versiones confiables de actualización, contratos de solo lectura y separación de datos sensibles.
- No implementar todavía la API específica de Posgrado ni comprometer una especificación OpenAPI o un entorno piloto hasta que la base técnica y funcional de Akademos esté estabilizada y autorizada.

## Instrucciones para futuras sesiones de Codex

1. Confirmar que el directorio activo sea `D:\01.DEVOP\Proyectos\sistema-gestion-universitaria`.
2. Ejecutar `git status --short --branch`.
3. Confirmar `dev`, salvo instrucción expresa.
4. Leer esta bitácora antes de proponer cambios amplios.
5. Revisar el issue correspondiente antes de implementar una iniciativa.
6. Preservar cambios del usuario y archivos no relacionados.
7. No recuperar secretos desde el repositorio legado.
8. No publicar cambios sin autorización explícita.
9. Guardar aquí decisiones e hitos; dejar el detalle diario en issues y commits.

## Próximo paso recomendado

1. Ejecutar la UAT funcional P0/P1 definida en `docs/uat.md`, sin modificar
   datos reales fuera de una ventana y un conjunto controlado.
2. Confirmar con Identidad que Keycloak autentica y SGU administra de forma
   exclusiva sus roles y permisos; obtener la aprobación técnica.
3. Congelar el candidato, ensayar respaldo/restauración y promover `dev` a
   `main` mediante revisión.
4. Ejecutar el despliegue autorizado, humo posterior y observación reforzada.
5. Tratar rendimiento, módulo piloto e interoperabilidad como evolución
   posterior, según `docs/plan-cierre.md` y `docs/todo-rendimiento.md`.

## Historial

### 2026-09-29

- Creación del repositorio nuevo con historial saneado.
- Creación y publicación de `dev` como rama predeterminada.
- Creación del GitHub Project y ocho tareas iniciales.
- Levantamiento preliminar de Posgrado para SIGEP.
- Creación de esta bitácora.

### 2026-10-08

- Se pausó la iniciativa de plataforma de interoperabilidad para priorizar la evolución de Akademos como sistema núcleo del Ministerio.
- La interoperabilidad se conserva como condicionante de diseño futuro, sin alterar la prioridad inmediata de la hoja de ruta existente.
- Se inició la consolidación de la línea base de desarrollo en Windows.
- Se confirmó PostgreSQL como motor de la aplicación y se corrigió su configuración de ejemplo.
- Se documentó el procedimiento local validado y se retiró del README el procedimiento de producción no verificado.
- Se inició la actividad 1 de seguridad con un inventario de secretos y credenciales.
- Se externalizó el usuario administrador de fixtures y se reforzó la exclusión de backups.
- El escaneo del historial saneado no encontró claves privadas ni tokens reconocibles.
- `composer audit --locked` detectó 63 avisos en 19 paquetes y dos paquetes abandonados; la corrección queda como bloqueo de seguridad antes de cerrar la actividad.
- Se creó la base aislada `gestion_universitaria_test`, con configuración y claves JWT exclusivas para pruebas; la suite verifica el nombre de la base antes de cada caso.
- Se incorporaron 9 pruebas funcionales con 48 aserciones para arranque, autenticación web, sesiones, cierre de sesión, JWT y autorización por rol. La batería completa quedó en verde.
- Se corrigió el uso de sesiones nativas creadas manualmente en el autenticador y el servicio de trazas; ambos reutilizan ahora la sesión de la petición.
- Las validaciones de contenedor, YAML y Twig quedaron correctas. La validación Doctrine confirmó que el esquema está sincronizado, pero detectó ocho entidades con inconsistencias de tipos o asociaciones en sus metadatos.
- `composer validate` confirmó uso simple válido y señaló deuda existente: restricción abierta de `dompdf/dompdf` y metadatos de paquete ausentes.
- El procedimiento reproducible quedó documentado en `docs/pruebas.md`. Nunca ejecutar fixtures sobre la copia de la base real.
- Se actualizaron 65 dependencias directas y transitivas dentro de las restricciones compatibles, incluyendo Dompdf 3.1.6, Guzzle 7.15.5, PhpSpreadsheet 1.30.7, PHPUnit 9.6.38, Twig 3.30.0 y los últimos parches disponibles de Symfony 5.4.
- `composer audit --locked` pasó de 63 avisos en 19 paquetes a cero avisos conocidos. La suite permaneció en verde con 9 pruebas y 48 aserciones.
- Composer reporta ahora cinco paquetes abandonados: `behat/transliterator`, `doctrine/annotations`, `doctrine/cache`, `sensio/framework-extra-bundle` y `symfony/security-guard`; su sustitución forma parte de la evolución tecnológica.
- Se detectaron dos clases de exportación omitidas por el autoloader debido a que declaran `App\\Service` dentro de `src/Services`; deben corregirse con pruebas específicas del flujo de exportación.
- Se corrigieron las ocho inconsistencias detectadas por Doctrine: siete entidades alinearon sus tipos PHP con columnas enteras o de texto y la relación `Grupo`–`Estructura` quedó correctamente declarada y sincronizada en ambos sentidos.
- `doctrine:schema:validate` informa ahora mapeos correctos y esquema sincronizado. La suite creció a 11 pruebas y 61 aserciones.
- Se corrigieron los namespaces de `ExportListHeader` y `ExportListMultiple`; `composer dump-autoload --strict-psr` finaliza sin clases omitidas.
- Se añadieron pruebas reales de generación XLSX con PhpSpreadsheet y PDF con Dompdf. La regresión completa quedó en 14 pruebas y 68 aserciones.
- Se inició la actividad 2 con Ubuntu 24.04 LTS, Nginx y PHP 8.3-FPM como plataforma objetivo; Windows queda limitado al desarrollo.
- Se añadieron plantillas de Nginx, pool PHP-FPM, carga de entorno mediante systemd, configuración externa sin secretos y una comprobación operativa de requisitos.
- FOP dejó de depender de `cmd /c` y `fop.bat`: el ejecutable se configura mediante `FOP_EXECUTABLE` y se invoca con argumentos seguros en Windows o Linux.
- Los temporales de exportación se movieron fuera de `public/` hacia `var/tmp/export/`.
- La guía `docs/despliegue-ubuntu.md` define instalación, permisos, versiones inmutables, activación por enlace simbólico, validación y reversión. No autoriza todavía un despliegue productivo ni cambios de esquema.
- Se añadieron pruebas que mantienen sincronizadas las variables del entorno productivo y las plantillas Nginx/PHP-FPM. La suite queda en 16 pruebas y 74 aserciones.
- Se añadió una validación reproducible basada en Ubuntu 24.04 y PostgreSQL efímero para comprobar PHP 8.3, dependencias, esquema, fixtures, pruebas, FOP, Nginx y PHP-FPM sin acceder a datos reales.
- La validación Ubuntu se integró en GitHub Actions para `dev`, con permisos de solo lectura y sin secretos. La ejecución local quedó pendiente porque Docker Desktop entró en modo de solo lectura al agotarse completamente el espacio de `C:`.
- Las comprobaciones locales de la actividad 2 quedaron en 18 pruebas y 81 aserciones; también validan sintaxis de scripts, Compose y las plantillas de despliegue.
- Se adaptó el entorno efímero al diseño de datos de PostgreSQL 18 y se generó `.env` dentro de la imagen exclusivamente desde `.env.example`.
- La auditoría conserva el informe de cinco paquetes abandonados y falla ante avisos de seguridad, sin tratar ambas categorías como equivalentes en Composer 2.7 de Ubuntu.
- La ejecución `37913609338` de GitHub Actions completó correctamente la validación real sobre Ubuntu 24.04: PHP 8.3, PostgreSQL 18 efímero, fixtures, 18 pruebas con 86 aserciones, contenedor, 22 archivos YAML, 550 plantillas Twig, mapeo y esquema Doctrine, auditoría sin vulnerabilidades, PHP-FPM y Nginx.
- Con esta ejecución queda cerrada la preparación técnica reproducible de la actividad 2; el despliegue productivo continúa sujeto a aprovisionamiento, secretos rotados, respaldo y ventana de cambio autorizada.

### 2026-10-10

- Se inició y completó la actividad 3 con una línea base Doctrine versionada para PostgreSQL.
- El inventario DDL del respaldo autorizado se consultó solo en modo lectura, sin restaurar ni inspeccionar filas: contiene 164 tablas, las mismas que la línea base generada desde los metadatos.
- `DoctrineMigrations\\Version20261010004147` crea 164 tablas en 13 esquemas funcionales y `public`; la única diferencia nominal con el respaldo es la calificación explícita `public.` de dos tablas.
- La configuración de migraciones usa `all_or_nothing`, restringe la línea base a PostgreSQL y documenta por separado instalaciones nuevas y adopción segura en bases existentes.
- Se retiró `doctrine:schema:create` de la preparación de pruebas y despliegue; el flujo reproducible usa `doctrine:migrations:migrate`.
- La ejecución `38010418439` de GitHub Actions aplicó la línea base (833 consultas), ejecutó el rollback completo (580 consultas), la reaplicó y validó el esquema contra Doctrine.
- La validación Ubuntu finalizó con 21 pruebas y 124 aserciones, esquema sincronizado y cero vulnerabilidades conocidas.
- La actividad 3 queda cerrada técnicamente. No se ejecutó SQL ni se modificaron datos del respaldo real.
- Se completó la actividad 4 con un flujo `Fast validation` sin Docker para `main` y `dev`: Composer, sintaxis PHP incremental, 13 pruebas unitarias, contenedor, YAML, Twig y auditoría de dependencias.
- La primera ejecución rápida (`38010781870`) terminó correctamente en aproximadamente un minuto y se ejecutó en paralelo con la validación integral (`38010781895`), que también quedó en verde.
- La actividad 5 ya estaba materialmente cubierta por nueve pruebas funcionales repetibles de login web, sesión, logout, JWT, acceso anónimo y permisos por rol; la validación integral volvió a confirmarlas sobre PostgreSQL efímero.
- Se migró el login web al Authenticator Manager moderno de Symfony y se eliminó el almacenamiento de la contraseña en texto claro dentro de la sesión; las trazas se registran después de validar credenciales.
- Tras recibir los lineamientos institucionales, se descartó la implementación local de TOTP y códigos de recuperación. El commit preparatorio se revirtió antes de almacenar semillas o activar usuarios.
- `https://identidad.reduniv.edu.cu` respondió correctamente y redirigió a la consola administrativa de Keycloak.
- La decisión vigente es delegar login, 2FA, recuperación y logout en Keycloak mediante OpenID Connect Authorization Code Flow con cliente confidencial.
- `docs/identidad-institucional.md` contiene el expediente inicial, matriz pendiente, transición desde el legado y criterios de aceptación; la integración queda desactivada con `OIDC_ENABLED=0` hasta recibir realm, cliente, secreto y URLs aprobadas.
- Se implementó y validó en `dev` el cliente `sgu-dev` mediante Authorization Code Flow, PKCE S256 y vinculación estable `issuer + sub`. El recorrido real Keycloak → LDAP → contraseña → TOTP regresó correctamente a SGU con `ROLE_USER`; la suite quedó en 33 casos y 155 aserciones, sin vulnerabilidades conocidas.
- Se comprobó en navegador el logout OIDC de `sgu-dev`: Keycloak aceptó `id_token_hint`, regresó a la URL autorizada y SGU denegó el dashboard hasta una nueva autenticación.
- Se verificó el control negativo del segundo factor: Keycloak rechazó un TOTP incorrecto con `Invalid authenticator code` y solo completó el acceso al presentar un código válido.
- Se revocó de forma controlada la sesión piloto de `sgu-dev`; tras vencer el access token, Keycloak rechazó el refresh token y SGU invalidó correctamente la sesión Symfony, redirigió al login y no entró en un ciclo de renovación.
- Se mantuvo una sesión `sgu-dev` vigente durante más de la vida máxima de cinco minutos del access token; SGU renovó la sesión transparentemente y permitió continuar trabajando sin solicitar nuevamente contraseña o TOTP.
- La prueba dinámica de retirada de `ROLE_ADMIN` reveló una regresión al usar una copia temporal de la entidad `User`: Symfony no conservaba la sesión tras el callback. Se restauró el autenticador al estado estable `a1b84bc`, se limpió caché, se reinició el servidor y el login institucional volvió a validarse. La prueba de roles queda pendiente de una implementación cubierta por pruebas funcionales específicas.
- **PENDIENTE CRÍTICO / BLOQUEANTE DE PRODUCCIÓN:** resolver la autorización dinámica de `ROLE_USER` y `ROLE_ADMIN` desde Keycloak. Debe incluir pruebas automáticas de concesión y retirada, 403 administrativo, persistencia de sesión y convivencia con permisos funcionales locales. No activar OIDC productivo ni retirar el login de contingencia mientras este punto permanezca abierto.
- Se inició la actividad 6 de evolución tecnológica con un inventario de compatibilidad para Symfony 6.4. La primera corrección sustituye `UserPasswordEncoderInterface` y `encodePassword()` por `UserPasswordHasherInterface` y `hashPassword()` en controladores, comandos, fixtures y pruebas, manteniendo compatibilidad con Symfony 5.4.
- La regresión posterior quedó en 34 pruebas y 159 aserciones; el contenedor valida correctamente y `composer audit --locked` no informa vulnerabilidades conocidas.
- Se corrigieron también los tres primeros avisos propios de tipos de retorno en `CustomTwigExtension` y `CustomGrantedVoter`. Al desaparecer estos quedaron visibles seis avisos propios adicionales en fixtures, formularios y la función DQL `DateFormat`, además de seis avisos indirectos de configuración e inyección; se incorporan al inventario de la actividad 6.
- Se añadieron los tipos de retorno compatibles a `AppFixtures`, los formularios administrativos y `DateFormat`. La suite conserva 34 pruebas y 159 aserciones y ya no emite deprecaciones propias; permanecen seis avisos indirectos de Doctrine y de inyección del contenedor completo.
- Se activaron los lazy ghost objects de Doctrine, se eliminaron dependencias no utilizadas de `LoginFormAuthenticator` y `CustomLogoutListener`/`UserSessionInitializer` reciben ahora parámetros explícitos en lugar del contenedor completo. Los avisos indirectos bajaron de seis a dos, ambos concentrados en el servicio legado `HandlerFop`.
- La dependencia heredada de `HandlerFop` sobre el contenedor quedó declarada explícitamente para impedir el autowiring obsoleto. No se reescribió todavía el localizador dinámico usado por los reportes FOP; su sustitución requiere inventariar repositorios, traductor, usuario y servicios opcionales de cada reporte.
- Se añadió el alias explícito requerido por el localizador heredado y la suite quedó libre de avisos de deprecación propios e indirectos: 34 pruebas y 159 aserciones correctas. La modernización interna de los reportes FOP continúa como deuda separada, no como bloqueo para el siguiente incremento de compatibilidad.
- Se inició la migración gradual de rutas a atributos PHP con 11 declaraciones en seis controladores de menú, dashboard y portadas. `debug:router` confirmó los siete nombres públicos, URLs y métodos esperados; quedan 854 anotaciones `@Route` y ya existen 11 atributos `#[Route]`.
- Las anotaciones `@IsGranted` permanecen temporalmente durante Symfony 5.4. Su migración al atributo nativo se realizará al avanzar la base de Symfony, sin mezclarla con la autorización dinámica de Keycloak que continúa bloqueando producción.
- El segundo lote migró 16 declaraciones adicionales en ocho portadas funcionales. Las ocho rutas GET conservaron nombre y URL; el inventario queda en 27 atributos `#[Route]` y 838 anotaciones `@Route` pendientes.
- El tercer lote migró ocho declaraciones en dos endpoints API y dos controladores de Estructura. Se conservaron URLs, nombres, métodos `POST|OPTIONS`/`GET` y el formato JSON; el inventario queda en 35 atributos y 830 anotaciones pendientes.
- Tras los tres lotes, la regresión continúa en 34 pruebas y 159 aserciones, sin avisos de deprecación ni vulnerabilidades conocidas. Composer mantiene el inventario de cinco paquetes abandonados.
- Se completó la migración masiva de las 830 anotaciones restantes: los controladores contienen ahora 865 atributos `#[Route]` y cero usos de `@Route`. La huella SHA-256 del catálogo JSON de Symfony fue idéntica antes y después (`fd7ecbc70846a60851d77762b3e60705c3d91900252f2bf5409e66d3fff12be2`), por lo que se preservaron rutas, nombres, métodos, valores predeterminados y controladores.
- La validación posterior comprobó sintaxis de todos los controladores, contenedor, 22 archivos YAML, 550 plantillas Twig, 34 pruebas con 159 aserciones y auditoría sin vulnerabilidades. El conversor temporal se retiró del repositorio después de la migración.
- Se actualizó el núcleo completo de Symfony 5.4 a Symfony 6.4.47 LTS y el cargador de rutas quedó configurado explícitamente para atributos. Composer actualizó 65 paquetes, instaló dos y retiró cinco componentes obsoletos, incluido `symfony/security-guard`; los paquetes abandonados bajaron de cinco a cuatro.
- La única incompatibilidad de código encontrada fue la nueva firma de `PasswordUpgraderInterface`, corregida mediante `PasswordAuthenticatedUserInterface`. Tras limpiar las cachés de desarrollo y pruebas quedaron correctos el arranque, el contenedor, Doctrine mapping, YAML, Twig y las 34 pruebas con 159 aserciones.
- Symfony 6.4 hizo visibles deprecaciones concentradas en el mapeo Doctrine/Gedmo por anotaciones y en `SensioFrameworkExtraBundle`. Su retirada requiere migrar entidades y aclarar primero la semántica de las autorizaciones `@IsGranted` con múltiples argumentos; no deben convertirse literalmente porque varios usos cambiarían significado o provocarían errores de tipo.
- Se configuró PostgreSQL para preferir secuencias en la generación automática de identificadores, eliminando 83 avisos repetitivos sin modificar el esquema existente.
- **Cierre de la primera etapa de evolución tecnológica:** quedan consolidados Symfony 6.4 LTS, rutas por atributos, PasswordHasher, compatibilidad de firmas, pruebas limpias de fallos y auditoría sin vulnerabilidades. Las herramientas temporales usadas para evaluar la conversión masiva de entidades fueron retiradas sin modificar ninguna entidad.
- La siguiente etapa tecnológica queda delimitada a 162 entidades con 1.514 anotaciones ORM y 31 Gedmo, más la sustitución de `SensioFrameworkExtraBundle`. Debe ejecutarse con comparación de metadatos/esquema y después de resolver la semántica de las autorizaciones con múltiples roles.
- Quedan como próximos incrementos las 166 autorizaciones todavía gestionadas por `SensioFrameworkExtraBundle`, la migración controlada del mapeo de entidades y la retirada de los cuatro paquetes abandonados restantes. Estos cambios deben mantenerse separados de OIDC y de la autorización dinámica pendiente.
- **Migración tecnológica completada en bloque:** se convirtieron 1.524 anotaciones Doctrine ORM y 31 marcas Gedmo a atributos PHP, se configuró el driver de metadatos por atributos y se actualizó Doctrine ORM a 3.7.5 y DoctrineBundle a 2.19.1. Las 164 clases mapeadas validan correctamente y la base de desarrollo informa `Nothing to update`, por lo que no se requiere cambio de esquema.
- Las 166 autorizaciones de Sensio se sustituyeron por `Symfony\Component\Security\Http\Attribute\IsGranted`. Las listas de roles se expresan explícitamente con `Expression` y conservan la semántica OR verificada del lector anterior, incluidas las reglas de tres y cuatro roles.
- Se retiraron `SensioFrameworkExtraBundle`, Doctrine Annotations, Gedmo, Stof, Doctrine Cache y sus dependencias transitivas abandonadas. Las 31 fechas automáticas usan ahora el atributo local `Timestampable` y un listener Doctrine cubierto por una prueba específica.
- Se migraron los comandos a `#[AsCommand]`, se completaron las firmas `void` pendientes y se actualizaron configuraciones e inyecciones obsoletas. El catálogo de rutas mantiene exactamente la misma huella SHA-256 (`db9158353408ced5f0ed83bc73920397ff3b4e21d2a5321a7b3441466729bf2b`) y Composer no reporta vulnerabilidades ni paquetes abandonados.
- La regresión final de esta etapa queda en 35 pruebas y 162 aserciones, sin fallos ni deprecaciones. La herramienta temporal de conversión fue retirada. La autorización dinámica de roles de Keycloak continúa como bloqueo funcional independiente para producción.
- Se implementó la autorización dinámica de `ROLE_USER` y `ROLE_ADMIN` sin persistir los roles de Keycloak en la entidad `User`. Los roles institucionales viven en la sesión autenticada, sustituyen únicamente sus equivalentes locales y sobreviven a la recarga de usuario mediante un proveedor específico; los demás permisos funcionales locales se conservan.
- Las pruebas funcionales comprueban concesión de `ROLE_ADMIN`, acceso administrativo, 403 con solo `ROLE_USER`, retirada del privilegio en una sesión nueva y ausencia de cambios persistentes. La regresión completa queda en 38 pruebas y 183 aserciones correctas. Falta repetir el recorrido con roles reales en Keycloak y recibir aprobación de Identidad antes de habilitar OIDC en producción.

### 2026-10-13

- La prueba real de concesión y retirada de `ROLE_ADMIN` queda aplazada hasta que esté disponible el equipo de Identidad. El issue permanece abierto y OIDC productivo continúa condicionado a esa validación y aprobación.
- Se inició el bloque de UAT que sí puede ejecutar el equipo de SGU. `docs/uat.md` establece condiciones de entrada, evidencias seguras, 20 recorridos priorizados, validación de FOP/Dompdf/XLSX/archivos, controles de integridad y criterios de salida para la transición.
- La validación reproducible de Ubuntu pasó de comprobar únicamente la presencia de Apache FOP a generar un PDF real y validar su firma. Dompdf y XLSX continúan cubiertos con generación real en PHPUnit; las pruebas de archivos permanecen abiertas hasta endurecer las cargas heredadas.
- Se inició el endurecimiento de archivos por el flujo temporal de documentos de planes de estudio: se eliminó el acceso directo a `$_FILES`, se validan carga, tamaño máximo y MIME real, se impiden destinos relativos inseguros y el almacenamiento usa nombres aleatorios. Las pruebas cubren PDF permitido, contenido ejecutable, tamaño superior a 32 MB y escape de directorio.
- Se extendió centralmente la validación a los 37 campos de archivo de Symfony mediante una extensión de `FileType`: límite institucional de 32 MB y lista explícita de documentos e imágenes admitidos. La regla se aplica incluso a formularios heredados que ya declaran otras restricciones.
- El almacenamiento seguro se extendió a RRHH AE2/AE3, Convenios, logos institucionales y los ciclos documentales de solicitudes de Pregrado y Posgrado. Estos flujos ya no usan `$_FILES`, generan nombres internos aleatorios, reemplazan y eliminan ficheros anteriores mediante rutas controladas y mantienen el nombre original fuera de la ruta física. También se corrigieron rutas inconsistentes y un campo ajeno usado al modificar convenios.
- Se completó la migración de cargas activas del módulo Evaluación: cartas, informes de autoevaluación, planes de trabajo, motivos de rechazo y dictámenes de comisión, CTE y JAN. También se migraron los documentos principales, ejecutivos, modificaciones y adjuntos de Planes de Estudio; al eliminar adjuntos o modificaciones ahora se retiran sus archivos físicos de forma controlada. Los formularios que antes procesaban datos inválidos solo por estar enviados exigen ahora validación satisfactoria.
- Se cerró la migración de cargas heredadas en controladores: reapertura y desactivación de programas aprobados, pasaportes, fichas de salida firmadas e informes ejecutivos usan ahora el almacenamiento seguro central. No quedan usos activos de `$_FILES`, `move_uploaded_file` ni llamadas directas a `UploadedFile::move()` en `src/Controller`.
- Se desplegó `96fa418` en la VM SGU mediante release atómico. Antes se generó y verificó una salva PostgreSQL, se aplicó la identidad OIDC con privilegios del propietario de la tabla, se configuró `OIDC_PKCE_METHOD=S256` y se creó almacenamiento compartido persistente para `public/uploads`. Un primer 500 por la variable PKCE ausente activó la reversión prevista; tras respaldar y corregir el entorno, `/healthz` y `/login` respondieron 200 tanto en el backend como por HTTPS.
- Mientras Identidad no esté disponible, la UAT aislada utilizará el login local de contingencia; esto no sustituye las pruebas reales de Keycloak pendientes.
- La prevalidación automática P0 detectó que el login local no rechazaba cuentas con `User.activo=false`; se incorporó un `ActiveUserChecker` común a web y API y una prueba funcional de rechazo.
- El humo de las 16 portadas funcionales reveló errores 500 en Cooperación y Visitas por plantillas laterales ausentes. Se añadieron ambas plantillas y todas las portadas responden correctamente.
- La creación del usuario inactivo expuso una firma incompatible del listener `prePersist` con Doctrine ORM 3; se actualizó a `PrePersistEventArgs`. También se sustituyeron las direcciones de ordenamiento obsoletas ejecutadas por cinco portadas por `SortDirection`.
- La regresión queda en 55 pruebas y 237 aserciones, sin fallos ni deprecaciones. Los casos UAT-001 a UAT-005 tienen prevalidación automática, pero conservan estado pendiente hasta repetirse sobre la copia autorizada; UAT-006 (trazas) sigue sin prevalidación específica.
- Se endureció `TraceService`: ya no depende de `$_SERVER`, obtiene petición, IP y agente desde HttpFoundation, valida todas las referencias antes de persistir y registra fallos técnicos sin incluir cargas sensibles. El ambiente de pruebas usa los identificadores sintéticos correctos para inicio, cierre, autenticación y sesión.
- UAT-006 quedó prevalidado automáticamente: un login y logout generan exactamente dos trazas y la prueba comprueba que no contienen contraseña ni referencias a tokens. La UAT manual sobre la copia autorizada sigue siendo necesaria.

### 2026-10-14

- Se completó una verificación no destructiva del entorno desplegado: salud y
  login respondieron HTTP 200, Nginx/PHP-FPM/PostgreSQL estaban activos, las
  migraciones estaban al día y Doctrine confirmó el esquema sincronizado.
- PostgreSQL no informó índices inválidos ni restricciones sin validar; no se
  encontraron errores recientes de Nginx ni advertencias de los servicios.
- La regresión creció a 64 pruebas y 274 aserciones, con contenedor, YAML, Twig,
  mapeo, esquema y auditoría de dependencias correctos.
- Se documentó el diagnóstico de rendimiento. El cuello de botella comprobado
  está principalmente en recursos frontend grandes y sin caché/compresión; las
  estadísticas síncronas de las portadas son otro riesgo confirmado.
- `docs/plan-cierre.md` concentra los tres bloques restantes: UAT funcional,
  aprobación de Identidad y promoción/transición controlada.
- La UAT detectó un 500 en programas aprobados de Pregrado causado por dos
  controladores marcados accidentalmente como entidades Doctrine. El hotfix
  `6df51ad` retiró esos atributos, cubrió las tres rutas afectadas y se desplegó
  con salva previa; el usuario confirmó la corrección en producción.
- La regresión posterior quedó en 67 pruebas y 283 aserciones, sin
  vulnerabilidades conocidas. Symfony se actualizó a 6.4.48 y Doctrine
  Fixtures a 4.3.1 dentro de sus líneas compatibles.
- Se completaron los recorridos manuales P1 y P2 de consulta: los once flujos
  académicos principales y las diez rutas complementarias cargaron
  correctamente con la copia real y sin operaciones de escritura.
- Se corrigió el acceso directo a Notificaciones, que exponía un fragmento AJAX
  sin estilos. Los accesos normales redirigen ahora a la vista completa y la
  plantilla hereda los recursos globales; el release
  `20261014182200-1b75dae` quedó activo tras una salva verificada.
- La regresión queda en 68 pruebas y 292 aserciones. UAT-101 a UAT-105,
  UAT-201 a UAT-204 y UAT-301 a UAT-305 están correctos. Permanecen por cerrar
  las comprobaciones manuales P0, archivos/reportes, integridad comparativa y
  la aprobación de la integración por el equipo de Identidad.
- La validación manual de UAT-006 detectó que los identificadores de los
  catálogos de trazas estaban en cero y que el interruptor ocultaba un fallo al
  persistir. Se alineó el entorno con la copia autorizada, se corrigió el
  repositorio y el endpoint dejó de convertir excepciones en respuestas de
  éxito. El usuario confirmó las trazas nuevas de sesión tras desplegar
  `9eca9af`; la regresión quedó en 69 pruebas y 303 aserciones.
- **PENDIENTE DE TRANSICIÓN:** el respaldo PostgreSQL no incluía los archivos
  físicos. `/var/www/akademos/shared/uploads` está vacío, aunque la base
  conserva referencias a documentos de Convenios, fotos y otros adjuntos. Se
  debe copiar íntegramente `public/uploads` desde la instalación operativa,
  comprobar cantidad, tamaño e integridad y realizar una sincronización final
  antes de habilitar a los usuarios en la nueva VM. Los 404 de archivos no se
  resolverán corrigiendo URLs individuales.
- El 21 de octubre de 2026 se realizó la copia inicial de `public/uploads`
  desde la VM operativa, sin detener servicios, sin borrar el origen y con un
  límite aproximado de 10 MB/s. El destino persistente contiene 2.003 archivos
  y 1.039.182.804 bytes; la verificación por checksum no encontró diferencias.
  Dos PDF de Convenios respondieron HTTP 200 interna y externamente. Falta la
  validación visual y una sincronización incremental final durante la ventana
  de transición, ya que el servidor anterior continúa activo.

### 2026-10-21

- Se fijó la frontera definitiva de seguridad: Keycloak autentica mediante
  LDAP, contraseña y TOTP; SGU administra exclusivamente todos sus roles y
  permisos funcionales. La pareja `issuer + sub` sigue siendo el enlace estable.
- Se eliminó del usuario, proveedor y autenticador la sustitución de
  `ROLE_USER`/`ROLE_ADMIN` por claims OIDC. SGU tampoco solicita el scope
  `roles` ni exige roles en el token. Un claim administrativo inesperado no se
  incorpora a la identidad autorizada por SGU.
- La prueba pendiente con Identidad ya no consiste en conceder y retirar
  `ROLE_ADMIN`: debe confirmar esta separación de responsabilidades y aprobar
  el recorrido institucional de autenticación.
- La regresión completa queda en 68 pruebas y 301 aserciones; contenedor, YAML
  y 552 plantillas Twig validan correctamente. Se actualizó
  `symfony/expression-language` de 6.4.45 a 6.4.48 por CVE-2026-109449 y la
  auditoría de Composer no informa vulnerabilidades conocidas.
- `dev` se publicó en `e1747fc` y se preparó, sin activar, el release
  `/var/www/akademos/releases/20261021-e1747fc` en la VM nueva. Dependencias,
  caché de producción, contenedor, plataforma y esquema validan correctamente;
  el enlace activo continúa en `20261015011500-3bb11f9`.
- El almacenamiento compartido conserva 2.003 archivos y 1.039.182.804 bytes.
  Se corrigió el procedimiento para instalar el `.env` operativo no versionado
  y asignar `var/` a `www-data` antes de limpiar/calentar caché.
- No se aceptó sin verificación la nueva huella presentada por la VM operativa
  anterior (`10.46.6.9`). Antes del inventario diferencial, Infraestructura debe
  confirmar `SHA256:I6htL3NSG4SIdorPRkCpch4QCW/MCB64PMykroSfZBs`.
- La huella anterior fue confirmada directamente desde la consola de la VM y
  registrada. El inventario posterior fue estrictamente de solo lectura.
- Los 2.003 archivos del origen y destino coinciden completamente por SHA-256:
  no existen faltantes, extras ni contenidos diferentes. Dos fechas de
  modificación posteriores no representaban cambios de contenido; la diferencia
  observada por `du` correspondía a metadatos de directorios.
- La comparación exacta de conteos cubrió las 164 tablas operativas: 161
  coinciden, la fuente tiene 32 filas adicionales en `rrhh.tbd_ae2` y 27 en
  `rrhh.tbd_ae3`, y el destino conserva cuatro trazas generadas durante UAT.
  `public.doctrine_migration_versions` existe solo en el destino modernizado.
- Se definió que el corte final restaurará la base operativa en una base nueva,
  adoptará la línea base y ejecutará la migración OIDC antes de cambiar el
  release. Este diseño mantiene intacta la base validada para una reversión
  rápida y queda documentado en `docs/procedimiento-corte.md`.
- El `.env` no versionado del candidato quedó restringido a propietario
  `akademos`, grupo `www-data` y modo `0640`; el procedimiento de releases
  incorpora esos permisos.
- Se completó un ensayo de restauración sin modificar la VM ni la base
  operativas. El dump custom de PostgreSQL 10.17 ocupa 891.523 bytes y tiene
  SHA-256 `fd848e30f8730afa33716b964ddcd46866e18618f85b06ec3d6612a032744612`.
- La restauración aislada `akademos_rehearsal_20261022` adoptó la línea base y
  ejecutó la migración OIDC. Doctrine informa esquema sincronizado, dos
  migraciones ejecutadas y ninguna pendiente; las 164 tablas coinciden en
  conteo con la fuente, sin índices inválidos ni constraints sin validar.
- El humo HTTP temporal contra la restauración respondió 200 en `/login` y 302
  en `/`, tras lo cual el proceso y sus temporales fueron eliminados. El release
  y la base activos no cambiaron y `/healthz` y `/login` continuaron en 200
  tanto interna como externamente.
- El recorrido autenticado real sobre la restauración validó un administrador
  local en 19 rutas funcionales, logout e invalidación de sesión. Un usuario
  local sin roles funcionales obtuvo 403 en Administración; credenciales
  incorrectas y una cuenta temporalmente inactiva fueron rechazadas. Los hashes
  y estados originales se restauraron automáticamente al terminar cada caso.
- Se generaron y validaron un PDF FOP autenticado (61.236 bytes), un Excel
  heredado (26.004 bytes), un PDF Dompdf y un XLSX real. Las firmas `%PDF` y
  `PK` fueron correctas y no quedaron temporales de exportación.
- Terminado el ensayo, se eliminaron exclusivamente la base
  `akademos_rehearsal_20261022` y el dump
  `/var/backups/akademos/rehearsal-20261022.dump`. Son recreables desde la
  fuente operativa; la base activa, el candidato y los uploads no se tocaron.

### 2026-10-22

- Se atendieron de urgencia `CVE-2026-109618` y `CVE-2026-109619` únicamente
  en la VM nueva. Los 13 paquetes PHP 8.3 pasaron de la revisión Ubuntu
  `.11` a `8.3.6-0ubuntu0.24.04.13`; PHP-FPM, Nginx, salud y login quedaron
  correctos. La VM operativa anterior no fue modificada.
- El diagnóstico de lentitud descartó saturación: cuatro CPU, 14 GiB de RAM
  disponible y respuestas locales públicas de 4–10 ms. Se identificaron como
  causas principales consultas estadísticas repetidas y el sondeo completo de
  notificaciones cada 12,5 segundos.
- La primera optimización limitó el desplegable a diez notificaciones, conservó
  el conteo total, redujo el sondeo a 60 segundos y reemplazó cargas completas
  por conteos SQL en Convenios, Pregrado e Informatización. El usuario confirmó
  una mejora abismal.
- La segunda optimización consolidó en agregaciones únicas los gráficos de
  Instituciones, Personal, Administración, Trazas y Trámites. Se añadieron
  índices para fechas de trazas/fichas y notificaciones recientes, y se ejecutó
  `ANALYZE`.
- Nginx comprime las respuestas, cachea siete días los recursos versionables y
  registra `request_time`/`upstream_response_time`. PHP-FPM registra peticiones
  de más de dos segundos y usa OPcache de producción con 256 MiB, 30.000
  scripts y timestamps desactivados; cada release reinicia PHP-FPM.
- La regresión quedó en 69 pruebas y 308 aserciones. El release activo es
  `/var/www/akademos/releases/20261022012506-perf2`; salud y login responden 200,
  no existen unidades fallidas, errores nuevos ni respuestas 5xx. El respaldo
  verificado está en `/var/backups/sgu-performance-20261022012506` y la release
  previa permanece disponible para reversión.

### 2026-11-29 — Internacionalización en producción

- Autorización: el usuario solicitó desplegar los cambios revisados localmente.
- Código: `1b757fa5e993`, rama `dev`; no se modificó `main`.
- Release activa: `/var/www/akademos/releases/20261129-internacionalizacion-1b757fa5e993`.
- Se unificaron los accesos de Trámites internacionales, Convenios y Economía
  bajo Internacionalización, con dashboard, menú por subprocesos y configuración común.
  Se desplegaron los filtros y columnas del listado, formularios de instrumentos,
  descripción de hasta 2000 caracteres, PDF de hasta 10 MB con progreso al guardar,
  autoría, nombre original visible e institución responsable de las acciones.
  El formulario de acciones envía a su propia ruta, sin modificar el instrumento.
- Se corrigió el error de la consulta periódica de notificaciones cuando falta
  configuración externa, con integración desactivada por defecto y sin avisos vacíos.
- Paquete: 21 archivos; manifiesto cotejado contra la versión activa y verificado
  antes y después del despliegue. SHA-256 del archivo comprimido:
  `715159051980881e2fee87ab43a237b4c54c10b48b6a75f50b112e9d249505ed`.
- Respaldo: `/var/backups/akademos/20261129-internacionalizacion-1b757fa5e993`.
  Incluye dump completo de PostgreSQL, hash verificado, lectura completa con
  `pg_restore`, referencia a la release anterior y copias protegidas de configuración.
- Migración `Version20261129010000`: tres columnas opcionales y restricción de
  valores del responsable; aplicada en transacción como propietario de las tablas,
  registrada en Doctrine. Se comprobaron iguales cantidades de instrumentos y
  acciones antes y después. No se alteraron membresías ni datos históricos.
- Verificación local: 8 pruebas y 84 aserciones; 26 plantillas Twig y YAML válidos.
  En el servidor: PHP y 24 plantillas válidos; nueve rutas autenticadas respondieron
  200 mediante el kernel de producción con sesión en memoria y sin escrituras de negocio.
  Incluye registro, modificación, detalles, acciones, regiones y notificaciones.
  Se comprobó además el destino del formulario de acciones.
- Activación: cambio atómico de `current`, caché preparada y recarga de PHP-FPM
  por OPcache sin comprobación de timestamps. Nginx y PHP-FPM válidos y activos.
  HTTPS a través de HAProxy con TLS válido: `/healthz` y `/login` 200;
  `/dashboard` e `/internacionalizacion` sin sesión, y `/oidc/login`, 302 esperados.
  No se ejecutaron envíos ni altas de prueba en la base productiva.
- Reversión: restaurar atómicamente `current` a
  `/var/www/akademos/releases/20261124-piloto-reduniv-3723f93` y recargar PHP-FPM.
  Las columnas nuevas son compatibles con esa release; no requieren revertir el
  dump ni borrar datos nuevos. El dump se conserva para recuperación extraordinaria.
- Las funciones nuevas de estructura y tribunales de RRHH siguen deshabilitadas.
  La VM anterior no se modificó. Pendiente de revisión visual por el usuario en HTTPS.

### 2026-11-29 — Preparación del piloto LDAP MES

- El usuario autorizó preparar la membresía MES y desplegar la protección OIDC.
  Parche `426a6f4`: `/oidc/link` rechaza reemplazar un vínculo existente; permite
  enlaces nuevos y repetir la misma identidad. Pruebas OIDC: 18 y 46 aserciones;
  regresión local de roles/JWT: 4 y 24 aserciones.
- Release activa: `/var/www/akademos/releases/20261129-mes-pilot-426a6f4`, derivada
  directamente de la release productiva de Internacionalización. Solo se sustituyó
  `src/Security/OidcAuthenticator.php`; el diseño local de Trámites quedó fuera.
  Hash del archivo: `8700ee77d9fc90e8c28e7196023e95d5a6981c7972fe5afb98d5d8d1443defff`.
- Se verificó respaldo completo en `/var/backups/akademos/20261129-mes-pilot-426a6f4`
  antes de crear la membresía ficticia MES, separada de RedUniv, con ROLE_USER,
  entidad del piloto previo y sin vínculo OIDC. La referencia RedUniv conservó
  su vínculo y permisos. No se modificaron cuentas reales ni la federación LDAP.
- Credencial local nueva generada aleatoriamente, almacenada y verificada con
  DPAPI en el PC autorizado, sin texto plano en el expediente ni en el repositorio.
- Preflight HTTPS real: login local 302, dashboard de la cuenta MES 200, listado
  de usuarios 403 con ROLE_USER. `/oidc/link` redirige con 302 a Identidad,
  cliente sgu-test, callback acordado y PKCE S256. Se cerró la sesión técnica.
  Salud y login públicos 200; PHP-FPM activo tras recarga. Manifiestos verificados.
- Pendiente: enlace MES y login/TOTP interactivos, permisos 200/403 durante la
  ventana, SSO con Personas en ambos sentidos y repetición RedUniv. No se ejecutó
  el callback ni se afirma aceptación de estas pruebas.
- Reversión de código: restaurar `current` a la release de Internacionalización
  `20261129-internacionalizacion-1b757fa5e993` y recargar PHP-FPM. Si se cancela,
  deshabilitar solo la cuenta MES del informe protegido de membresía; no restaurar
  masivamente la base ni modificar el piloto RedUniv. Sin migraciones nuevas.


### Piloto MES — aceptación funcional reportada por el operador

- Login MES con contraseña y OTP, callback y nuevo acceso institucional completados.
- ROLE_GEST_USER temporal concedido solo a la membresía MES: el operador confirmó
  el listado permitido sin ROLE_ADMIN. Permiso retirado, ROLE_USER restaurado y
  403 confirmado; los vínculos MES/RedUniv y permisos RedUniv permanecieron intactos.
- SSO MES SGU → Personas sin repetir credenciales confirmado por el operador.
  Se repitió desde un contexto privado nuevo empezando por Personas y accediendo
  luego a SGU, también satisfactorio.
- Actualización registrada en UTC: 2026-11-30T02:55:19+00:00. Evidencia interactiva reportada;
  no se registran credenciales ni identificadores de identidad.
- Pendiente: regresión RedUniv posterior a la incorporación MES y consolidación
  del cierre por Interoperabilidad/Identidad. No se declara cerrada toda la etapa.


### Piloto MES/RedUniv — cierre funcional de los recorridos ejecutados

- El operador confirmó la regresión RedUniv: login institucional en SGU desde
  una ventana privada nueva y acceso posterior a Personas sin repetir credenciales.
- Completados por confirmación interactiva: MES/TOTP, vínculo local, autorización
  SGU 200/403 con ROLE_USER restaurado y SSO MES bidireccional. RedUniv SGU → Personas
  sigue funcionando. El sentido inverso RedUniv no se repitió en este último recorrido.
- Registro UTC: 2026-11-30T02:57:59+00:00. Roadmap compartido actualizado. La consolidación
  del cierre institucional corresponde a Interoperabilidad/Identidad. No se amplió
  el grupo LDAP ni se implementó aprovisionamiento automático.

### 2026-12-03 — Publicación de avances y pendientes de Internacionalización

- El usuario autorizó subir los cambios a GitHub ante la indisponibilidad del
  bastión (SSH devuelve `Connection reset`). Publicar únicamente en `dev`.
- Se incorporan las mejoras locales de diseño de Trámites internacionales,
  filtros por institución/país y adaptación móvil. Su revisión anterior incluyó
  26 pruebas, 210 aserciones y comprobaciones de navegador. No están desplegadas.
- Correcciones preparadas: puntuación Unicode en nombres de acciones y
  nomencladores, incluidos guiones tipográficos; selector de institución cubana
  de Convenios incluye el MES activo sin reclasificarlo como Órgano Central.
  Cinco pruebas de puntuación aprobadas.
- Migración `Version20261203090000` preparada para sincronizar la secuencia de
  instituciones extranjeras con bloqueo de tabla y sin retrocederla ni alterar
  registros. Pendiente de revisar y aplicar en producción con respaldo previo.
- Pendientes por falta de SSH: comprobar rol y permisos del usuario reportante,
  confirmar la secuencia remota, desplegar las correcciones y validar las altas
  reales. Las incidencias productivas no se consideran cerradas.
- Se añaden los dos informes PDF solicitados en `docs/informes`. Los archivos
  de acceso, credenciales, materiales temporales y paquetes de despliegue quedan
  fuera de la publicación.

### 2026-12-03 — Dos vías de despliegue preparadas

- Se preparó empaquetado por commit y SHA-256, verificación del manifiesto y
  un script manual para Ubuntu que crea respaldo completo, release separada,
  pruebas de lectura, cambio atómico y reversión de código ante fallo posterior.
  No restaura automáticamente la base ni ejecuta todas las migraciones pendientes.
- Workflow de producción para `main`, automático por push o manual por SHA
  aprobado, con runner interno Linux `sgu-production`. La variable
  `SGU_DEPLOY_ENABLED` debe activarse expresamente tras la instalación y pruebas.
  Los push a `dev` no despliegan; no se promovió ni modificó `main`.
- El runner recoge trabajos por HTTPS saliente; no depende de SSH entrante por
  el bastión. Requiere VM operativa y conectividad a GitHub. Su instalación inicial,
  autorización limitada y verificación real dependen de recuperar acceso por TI.
- Configuración protegida y credenciales permanecen en la VM; el código revisado
  del operador se instala fuera de las releases y no se autoactualiza desde ellas.
- Validación local: siete pruebas de integridad/extracción, rechazo de rutas
  protegidas y enlaces; empaquetado y extracción real de 1907 archivos del commit
  `dc0120d`; sintaxis Bash/PHP y YAML válidos. No prueba un deploy real en Ubuntu.
- Instrucciones de instalación, ejecución manual, migraciones expresas y reversión
  incorporadas a `docs/despliegue-ubuntu.md`. Estado: preparado, sin instalar ni
  habilitar y sin modificar producción durante este bloque.

### 2026-12-04 — Despliegue de pendientes de Internacionalización

- El usuario confirmó el restablecimiento del acceso y autorizó el despliegue.
  Release activa: `/var/www/akademos/releases/20261204-pending-370ae2a`.
  Revisión de cambios: `370ae2a0a5575b283a231f6caa8dd5abfcf6dce6` sobre la
  release previa `20261129-mes-pilot-426a6f4`, conservando dependencias, secretos,
  claves JWT y subidas. Se aplicó un paquete diferencial de 57 archivos.
- Incluye el diseño de Trámites, filtros, adaptación móvil, puntuación Unicode
  en los nomencladores y MES en el selector de institución cubana de Convenios,
  sin reclasificarlo ni confundirlo con Órgano Central.
- Diagnóstico productivo: máximo de instituciones extranjeras 292; secuencia
  en 93. Doctrine utiliza una secuencia explícita sin asociación OWNED BY.
  Se ajustó la migración `Version20261203090000` para contemplar ese legado;
  se aplicó su SQL en transacción como propietario y se registró en Doctrine.
  El siguiente ID se comprobó mayor al máximo; la prueba consumió un ID sin crear
  registros. La secuencia nunca retrocede.
- Respaldo completo verificado antes del cambio:
  `/var/backups/akademos/20261204-pending-370ae2a`. Incluye referencia a la release
  previa, configuración protegida, estado inicial de secuencia y comprobaciones
  de cantidades y huella de identidades. Las filas de instituciones, convenios y
  acciones se mantuvieron, igual que los vínculos OIDC y roles principales.
- Antes de activar: nueve lecturas del verificador y doce rutas adicionales de
  Convenios/Trámites respondieron 200 con sesión administrativa en memoria;
  selector MES/Órgano Central y tres variantes de puntuación validados.
  Se validaron 46 plantillas y se preparó la caché.
- Activación atómica y recarga de PHP-FPM. HTTPS con TLS válido a través del
  HAProxy: salud, login, CSS y JS nuevos 200; `/oidc/login` 302. Sin errores en el
  registro Nginx al finalizar. Los 57 archivos se cotejaron contra el manifiesto.
- Roles revisados: Administrador DRI y Especialista DRI tienen gestión de
  instituciones extranjeras; Director DRI_IES tiene gestión de Convenios, pero no
  esa funcionalidad. No se concedieron ni retiraron permisos durante el despliegue.
- Se instaló `/usr/local/sbin/sgu-deploy` y sus verificadores. No hay servicio de
  runner registrado, no se modificó sudoers y la automatización no está activa.
  Las nuevas funciones pendientes de RRHH continúan deshabilitadas.
- Se corrigió el empaquetador para forzar LF desde Windows; core.autocrlf podía
  producir scripts Bash con CRLF. Pruebas locales: siete de empaquetado y cinco
  de puntuación aprobadas. El paquete desplegado usa blobs Git sin conversión.
- Reversión de código: restaurar `current` a `20261129-mes-pilot-426a6f4` y recargar
  PHP-FPM. No retroceder la secuencia ni restaurar masivamente la base.
  Pendiente: validación del usuario de altas reales de institución y acciones.

### 2026-12-04 — Ficha de salida: entidad de la persona y cabecera plana

- Revisión `06b6c9d4a18a3a82ded869e62c6f5632c6f42de3`, desplegada en
  `/var/www/akademos/releases/20261204-travel-06b6c9d`. La foto y el nombre
  aparecen sin borde ni sombra; se muestra la estructura superior y sus siglas.
- El alta V2 preselecciona la entidad de la persona, con búsqueda de ancestro
  como alternativa. El selector admite entidades reales, incluido Órgano Central.
- Fichas y documentos de salida utilizan ahora `entidad_cubana_id`. La migración
  `Version20261204190000` conserva las columnas universitarias históricas y copia
  su correspondencia con estructuras; aborta ante referencias sin correspondencia.
  La aprobación continúa trasladando la entidad al documento de salida.
- Respaldo completo verificado con pg_restore antes del cambio:
  `/var/backups/akademos/20261204-travel-06b6c9d`. Incluye configuración protegida,
  referencia a la release anterior, SQL y resultados. Cantidades y huellas de
  referencias históricas de ambas tablas permanecieron iguales.
- Validación local: 24 pruebas, 140 aserciones; tres plantillas válidas.
  Producción: formulario de persona 205 y listados de fichas/documentos HTTP 200;
  entidad seleccionada, estructura superior y estilo plano comprobados mediante
  renderizado autenticado en memoria, sin crear fichas. Salud, login y CSS HTTP 200
  por HTTPS; inicio OIDC 302. Activación atómica y recarga de PHP-FPM.
- Reversión de código anterior a nuevas altas: apuntar current a
  `20261204-pending-370ae2a` y recargar PHP-FPM. No eliminar las columnas nuevas:
  las altas de entidades sin equivalente universitario necesitan sus vínculos y
  no son compatibles con el selector antiguo. No restaurar la base indiscriminadamente.
- Pendiente: revisión visual y registro funcional del usuario. Sin cambios en
  roles, vínculos OIDC, configuración de identidad ni funciones pendientes de RRHH.

### 2026-12-04 — Varias instituciones participantes por convenio

- Revisión `7ba9a812056c78ac920f527d2bcb47f5faee6585`, release activa
  `/var/www/akademos/releases/20261204-participants-7ba9a81`.
- Altas y modificaciones admiten varias instituciones cubanas y extranjeras,
  incluidas extranjeras de diferentes países. Los selectores conservan las
  selecciones al editar y no las borran al cambiar el país de referencia.
  Se exige al menos una institución de cada lado al guardar.
- Listados, detalles y acciones muestran todas las participantes. Los filtros
  consideran cualquier institución y los países de las participantes; cada
  convenio se cuenta una vez por institución o país en las estadísticas.
  Una entidad participante también encuentra el instrumento en su listado.
- La migración aditiva `Version20261204200000` crea dos relaciones múltiples y
  copia las asociaciones anteriores, sin eliminar columnas ni instituciones.
  Las referencias singulares se mantienen para compatibilidad. La edición usa
  getEntityManager(), corrigiendo el acceso a la propiedad eliminada $_em.
- Prueba funcional de alta con dos cubanas y tres extranjeras de dos países,
  reapertura, rechazo de selecciones vacías sin perder datos, filtros por la
  segunda participante/país y retirada de participantes. Las estadísticas no
  duplican el convenio cuando dos extranjeras pertenecen al mismo país.
- Producción: respaldo completo verificado con pg_restore, configuración y
  release anterior en `/var/backups/akademos/20261204-participants-7ba9a81`.
  Se cotejaron los 13 archivos del paquete y las huellas de las asociaciones
  históricas antes y después: sin cambios. Nueve lecturas autenticadas HTTP 200,
  selectores múltiples y selecciones anteriores comprobados; ocho plantillas
  válidas y JavaScript renderizado verificado con node --check.
- Activación atómica con recarga de PHP-FPM: salud y login HTTPS 200; OIDC 302.
  No se crearon convenios ni se modificaron participantes reales durante la
  verificación productiva. Las pruebas de escritura utilizan la base de pruebas.
- Reversión: restaurar current a `20261204-travel-06b6c9d` y recargar PHP-FPM,
  conservando las tablas nuevas. El código anterior solo presenta una institución
  por lado; no usarlo para editar participantes múltiples durante una reversión.
- Pendiente: validación visual y funcional del usuario en producción.

### 2026-12-04 — Responsables específicos de las acciones de convenios

- Revisión `b5875636351b28cd129aff79fa7f26b5b2d0dc1e`, release activa
  `/var/www/akademos/releases/20261204-actions-b587563`.
- Cada acción selecciona una o varias instituciones por nombre, agrupadas en
  cubanas y extranjeras y limitadas a las participantes de su convenio. No se
  preseleccionan todas. La validación del servidor rechaza instituciones ajenas
  y exige al menos una responsable.
- Las acciones y el detalle del instrumento muestran únicamente sus responsables
  guardadas. Se incorporó Modificar acción para corregir asignaciones existentes,
  con precarga de selección y cancelación de edición.
- La migración `Version20261204210000` añade dos tablas y conserva las acciones
  anteriores. Las asignaciones antiguas por parte cubana/extranjera/ambas se
  convierten en referencias explícitas de las participantes de ese momento.
  Incorporar nuevas instituciones al convenio no amplía las responsables de una
  acción ya guardada. Registros antiguos sin institución identificada se indican
  como tales, sin inventar una asociación.
- Validación local: 25 pruebas, 254 aserciones. Incluyen selección de una cubana
  y una extranjera de un convenio múltiple, rechazo de una ajena, edición de la
  acción para conservar solo una extranjera y preservación del instrumento.
  Ocho plantillas y contenedor válidos.
- Respaldo completo verificado con pg_restore y configuración protegida en
  `/var/backups/akademos/20261204-actions-b587563`. Los siete archivos del paquete
  se cotejaron por SHA-256. Cantidades y huella de acciones/atribución antigua sin
  cambios tras migración y activación.
- Siete lecturas autenticadas HTTP 200, incluida edición de una acción existente;
  opciones limitadas a participantes, selección nueva vacía y precarga anterior
  comprobadas. JavaScript renderizado válido. Salud/login HTTPS 200 y OIDC 302.
  No se crearon ni editaron acciones reales durante estas comprobaciones.
- Reversión de código a `20261204-participants-7ba9a81` con recarga de PHP-FPM,
  conservando las tablas nuevas. El código anterior solo interpreta partes; no
  utilizarlo para modificar estas asignaciones durante una reversión.
- Pendiente: comprobación visual y funcional del usuario en producción.

### 2026-12-05 — Rediseño de Administración

- Revisión `38065acef93fda3836f65596ed19cbf63b1b51d1`, release activa
  `/var/www/akademos/releases/20261205-admin-38065ac`. Paquete diferencial de
  27 archivos, cotejado mediante SHA-256 y manifiesto.
- Portada con cuatro indicadores planos, actividad de siete días y barras
  horizontales de usuarios por rol con cifras visibles. Azul institucional,
  sin tarjetas multicolores ni sombras. Gráficos servidos desde recursos locales;
  se eliminó la dependencia de Chart.js por CDN. Accesos rápidos según permisos.
- Estilo compartido para usuarios, roles, módulos, funcionalidades, idiomas y
  notificaciones: formularios, detalles, botones, exportaciones y estados.
  Los selectores de roles/permisos ocupan el ancho disponible; enlaces de regreso
  en formularios. Se retiraron estilos duplicados y manejadores de menú que
  trasladaban todos los desplegables al documento sin conservar su propietario.
- Los filtros de estado, módulo y lectura son desplegables debajo de la búsqueda
  general. Se reutiliza la instancia DataTables existente, sin reinicializarla.
  Menús con etiqueta Opciones, cierre por el mismo botón y tratamiento común al
  desplazar. Búsqueda y paginación adaptadas para evitar ensanchar la vista móvil.
- Validación: 33 plantillas válidas y JavaScript estático/renderizado válido.
  Cuatro pruebas de portada administrativa y autorización local: 19 aserciones.
  Verificador autenticado de solo lectura: 20 pantallas administrativas HTTP 200
  tanto localmente como en producción, incluidos formularios y detalles.
- Navegador local real: dos gráficos, cuatro indicadores, ausencia de sombras,
  filtro de roles, apertura/cierre de menú, formularios de usuario/rol y enlaces
  de regreso. Escritorio 1440 px y móvil 390 px; sin desbordamiento de página
  ni excepciones JavaScript. Sesión temporal de revisión retirada al terminar.
- Una ejecución más amplia aprobó 42 de 43 casos; Posgrado falló por ausencia de
  nivel_cine en la base local de pruebas. Se conserva como deuda de sincronización
  de fixtures/esquema de pruebas; no se modificó ese módulo ni su base productiva.
- La primera activación revirtió automáticamente por una aserción antigua del
  verificador de Convenios: responsables históricos que ya no participan en el
  instrumento. Se reprodujo en la release anterior y se cotejó que entidad,
  formulario, controlador y plantilla de acciones son idénticos entre releases.
  El verificador conserva la evidencia original y compara la selección visible
  con la intersección histórica/vigente. No se alteraron acciones ni participantes.
- Activación final: 20 lecturas administrativas y siete de Internacionalización
  HTTP 200; salud, login y recursos nuevos HTTPS 200, OIDC 302. Sin migraciones,
  cambios de roles, vínculos de identidad ni modificación funcional de permisos.
- Respaldo completo y configuración protegida verificados antes del despliegue:
  `/var/backups/akademos/20261205-admin-38065ac`. Reversión: restaurar current a
  `20261204-actions-b587563` y recargar PHP-FPM; no restaurar la base para revertir
  un cambio de presentación.
- Pendiente: revisión visual del usuario y decisión futura sobre la presentación
  de responsables históricos retirados de las participantes de un convenio.

### 2026-12-05 — Rediseño integral de Evaluación

- Revisión `d5e6d5b83317fb78aeb1fc2f86b03d5c23220850`, release activa
  `/var/www/akademos/releases/20261205-evaluacion-d5e6d5b`. Paquete diferencial de
  63 archivos verificados por manifiesto/SHA-256. Antes de copiar se cotejaron
  los archivos afectados contra la revisión anterior: ninguna diferencia de
  contenido exclusiva del servidor.
- Diseño institucional compartido con Administración: superficies planas, azul,
  tipografía moderada, iconos, acciones/exportaciones ordenadas, regreso desde
  formularios y filtros desplegables fuera del encabezado. Incluye solicitudes,
  plan anual, informes, planes de trabajo, aplazamientos, comisiones, convocatorias,
  categorías de acreditación y clasificadores. Se conservan los scripts propios
  de los formularios; se retiran manejadores de menú y estilos duplicados.
- Resumen de solicitud reorganizado en campos legibles; tamaños móviles y
  selección de miembros revisados. Archivo seleccionado con nombre y tamaño,
  eliminando la etiqueta superpuesta antigua. Fotos con alternativa predeterminada.
  Corrección de la referencia visual del organismo de las universidades de Posgrado.
- Portada con cuatro indicadores, solicitudes por estado/ámbito y cinco registros
  recientes. Tres consultas escalares, sin hidratar programas/documentos.
  ROLE_ADMIN y el rol activo ROL_EVALUACION tienen vista nacional; otros usuarios
  ven la entidad asociada a su persona, incluida la titularidad de programas de
  pregrado y posgrado. Sin entidad, los agregados están vacíos. Esta delimitación
  es de la portada nueva; no se redefine la autorización de las rutas heredadas.
- Producción tiene cero solicitudes de Evaluación; se muestran ceros y estados
  vacíos reales. No se crearon solicitudes para rellenar gráficas ni se cambió
  el estado de procesos durante la revisión.
- Se reemplazó el acceso obsoleto a $_em en los repositorios de Evaluación por
  getEntityManager(). Prueba transaccional de modificación de convocatoria,
  comisión y tres clasificadores. Otra prueba crea dos entidades con solicitudes
  institucionales, de pregrado y posgrado y verifica aislamiento y agregación.
- Ocho pruebas, 41 aserciones, aprobadas: agregados/ediciones y permisos
  administrativos/de Evaluación, incluidos 403 sin permisos. Fixtures protegidos
  por comprobación explícita de gestion_universitaria_test y reversión transaccional.
  Contenedor válido, 46 plantillas válidas y JavaScript estático/renderizado válido.
- Navegador local: portada, listado de solicitudes, convocatoria y comisión;
  cuatro vistas móviles a 390 px, sin desbordamiento ni errores JavaScript.
  Se verificaron cuatro indicadores, seis filtros, una sola fila de encabezado,
  iconos, regreso y ausencia de sombras. Sesión temporal retirada al terminar.
- Localmente siguen pendientes las migraciones históricas de CINE y modalidades
  de sede central. Bloquean tres formularios con la copia local antigua:
  registrar solicitud y modificar acreditación de posgrado/pregrado. Se verificó
  que los mismos formularios funcionan en producción; no se alteró ese esquema
  para este despliegue. La deuda local de CINE registrada anteriormente afecta
  también a la copia de desarrollo, además de la de pruebas.
- En el servidor se cotejaron 33 rutas disponibles antes/después y en la candidata,
  todas HTTP 200. Regresión de Administración: 20 lecturas HTTP 200. Salud/login
  y recursos nuevos HTTPS 200; OIDC 302; contenido del JS compartido servido por
  HAProxy cotejado byte a byte con el candidato. Activación atómica y recarga FPM.
- Respaldo completo verificado con pg_restore y configuración protegida en
  `/var/backups/akademos/20261205-evaluacion-d5e6d5b`. Sin migraciones ni cambios
  de roles/vínculos de identidad. Reversión: current a `20261205-admin-38065ac`
  y recarga PHP-FPM, conservando la base.
- Pendiente: revisión visual del usuario y recorrido de aprobación/dictámenes con
  una solicitud de prueba autorizada. Esas pantallas compilan, pero no existe una
  solicitud productiva sobre la que ejercerlas; no se ejecutaron acciones de cambio
  de estado por GET ni aprobaciones sobre datos reales.

### 2026-12-05 — Acreditación como eje principal del tablero de Evaluación

- Revisión `5ed8e32464ad0b983196b0faefce1f65e6e6ddeb`, release activa
  `/var/www/akademos/releases/20261205-accreditation-5ed8e32`.
- Cuatro gráficas de categorías y cuatro indicadores de cobertura: instituciones,
  ofertas de pregrado, maestrías/especialidades y doctorados. Cifras en las barras,
  azul institucional y gris para Sin categoría registrada. Las solicitudes y sus
  gráficas permanecen debajo, en una sección desplegable; se dibujan al abrirla.
- Los indicadores expresan con categoría registrada / total, sin equiparar
  Autorizada con otras categorías ni afirmar vigencia normativa. No se calculan
  vencimientos a partir de datos incompletos.
- Una consulta agregada independiente de las solicitudes de evaluación. Incluye
  instituciones activas, ofertas de programas de pregrado activos en instituciones
  activas y programas de maestría/especialidad/doctorado activos y aprobados
  (estado 7, coherente con los catálogos de Posgrado/Grado Científico).
- Pregrado cuenta una combinación programa/institución, no cada modalidad o fila
  repetida de oferta. La categoría actual del sujeto prevalece; cuando falta se
  utiliza el registro auxiliar más reciente por emisión e ID. Los antecedentes
  no multiplican los totales. Instituciones y programas sin categoría siguen
  visibles. Se mantiene el alcance nacional o por entidad de la portada.
- Prueba transaccional con dos entidades: modalidades/ofertas duplicadas,
  antecedentes repetidos, categoría actual frente a antecedente, recuperación
  desde auxiliares, programas pendientes/inactivos excluidos, doctorado separado,
  categoría ausente y aislamiento. Tres pruebas de datos/edición: 39 aserciones;
  dos pruebas de acceso/portada: seis aserciones. Total: cinco pruebas, 45 aserciones.
- Navegador local de escritorio y móvil a 390 px: cuatro gráficas, cuatro
  indicadores, solicitudes inicialmente recogidas y apertura correcta, sin
  desbordamiento ni excepciones JavaScript. Plantillas, contenedor y JS válidos.
- Candidata y versión activa: datos JSON de las cuatro gráficas reconciliados con
  el servicio y sus sumas; ámbito inexistente vacío. Durante la comprobación:
  instituciones 38/38 con categoría; pregrado 683/823; maestrías/especialidades
  242/435; doctorados 83/116. Son cifras del momento de verificación.
- Los 33 accesos de Evaluación siguieron respondiendo HTTP 200. Salud/login y
  recursos HTTPS 200, inicio OIDC 302. CSS y JS servidos por HAProxy cotejados
  byte a byte. Activación atómica y recarga PHP-FPM.
- Se verificaron los seis archivos del paquete y la ausencia de diferencias
  exclusivas del servidor antes de reemplazarlos. Respaldo completo/configuración
  protegida en `/var/backups/akademos/20261205-accreditation-5ed8e32`, comprobado
  con pg_restore. Sin migraciones ni cambios de datos o permisos productivos.
- Reversión de código: current a `20261205-evaluacion-d5e6d5b` y recargar FPM.
  Pendiente: revisión visual del usuario.

## 2026-12-05 — Diseño común de las portadas de procesos

- Activada en producción la revisión `06941f3`: una hoja de estilos y un tema de
  gráficas compartidos por las portadas. Tipografía Segoe UI/Arial, títulos de
  26 px, indicadores de 32 px, azul institucional, tarjetas planas de borde fino
  y radio de 8 px. Unificados también los paneles y las leyendas; se conserva la
  disposición y orientación funcional de las gráficas y los filtros de cada proceso.
- Incluye Pregrado, Posgrado, Grado Científico, RRHH, Transformación Digital,
  Internacionalización, Evaluación, Administración, Personal, Instituciones,
  Auditoría y las portadas heredadas. Las portadas sin resumen estadístico muestran
  un estado informativo coherente, sin inventar indicadores. La portada general
  comparte la familia tipográfica y el acabado de las tarjetas.
- Chart.js se sirve localmente, versión 4.6.2 y licencia MIT conservada. Se carga
  únicamente en las cinco portadas que lo usan. Las leyendas HTML y las gráficas
  utilizan la misma paleta. El tema mantiene datos, callbacks y ejes múltiples.
- Validación: 532 plantillas Twig válidas; 18 pruebas funcionales, 84 aserciones.
  Navegador a 1440 y 390 px en 13 portadas, más Posgrado/Grado Científico con HTML
  renderizado por la candidata contra la base vigente: sin desbordamientos ni
  excepciones JavaScript. Verificados ejes múltiples, callbacks, datos y orientación
  horizontal sin modificar las opciones de origen de Highcharts.
- Las 19 portadas devolvieron HTTP 200 tanto antes del cambio como en la candidata
  y tras activarla. Las cuatro gráficas de acreditación conservaron sus datos y
  el aislamiento por entidad. Salud/login HTTPS 200; inicio OIDC 302; CSS, JS y
  Chart.js servidos por HAProxy cotejados byte a byte con la release.
- La base local sigue pendiente de sincronizar columnas históricas de Posgrado;
  sus portadas y las de Grado Científico se comprobaron con la base productiva,
  sin aplicar migraciones como parte de este cambio visual.
- Paquete: 20 archivos de Git cotejados por tamaño y SHA-256. Sin diferencias
  exclusivas del servidor en las rutas sustituidas. Respaldo de base/configuración
  verificado con pg_restore en `/var/backups/akademos/20261205-dashboards-06941f3`.
  Sin cambios de datos, permisos ni esquema. Reversión: current a
  `20261205-accreditation-5ed8e32` y recargar PHP-FPM.
- Pendiente: conformidad visual del usuario.

## 2026-12-05 — Alineación vertical entre portadas

- Corregida la observación del usuario sobre saltos de altura. El contenedor base
  controla ahora el espacio exterior; se eliminan rellenos anidados y márgenes
  independientes de las cabeceras. Reserva común de cabecera en escritorio.
- Títulos de las doce portadas revisadas en navegador a 1440 px: coordenada Y=81;
  primera fila de indicadores Y=197 en las once que la tienen. En móvil los títulos
  comparten Y=73 y el contenido fluye según textos y controles, sin recortes.
- Se integró la nota contextual de Internacionalización en su cabecera y se conservó
  accesible el título de la sección de acreditación, evitando espacio adicional.
- Sin desbordamientos ni excepciones JS a 1440/390 px. Cuatro plantillas válidas;
  las 19 portadas responden 200 en la candidata. Salud/login HTTPS 200 y CSS servido
  cotejado con el paquete. Release `9ebc5b1`, respaldo verificado en
  `/var/backups/akademos/20261205-dashboard-alignment-9ebc5b1`.
- Reversión: current a `20261205-dashboards-06941f3` y recargar PHP-FPM.
  Sin cambios de datos, permisos ni esquema.

## 2026-12-06 — S1 · Incorporación institucional preparada, sin activar

- Implementadas «Incorporar persona» y consulta manual de estado según A1/A2.
  Permiso local ROLE_ADMIN o ROLE_GEST_PERSON; este último limitado a su entidad.
- Cliente backend RS256 por petición (TTL 60 s, jti nuevo, método/ruta/huella de
  cuerpo), TLS obligatorio, sin redirecciones ni reintento automático. Cliente
  HTTP dedicado fuera del profiler. No reutiliza credenciales OIDC/Notificaciones.
- Persistencia anterior a la red: UUID de origen, idempotencia, evidencia, contenido
  y actor originales; reintentos conservan clave y cuerpo. Se guarda person_id en
  cuanto se resuelve; se rechazan sustituciones, regresiones y vínculos duplicados.
- SGU conserva su membresía/roles y el vínculo OIDC controlado. Sin altas de usuario,
  permisos automáticos, cambios LDAP ni vinculación por correo/nombre.
- Migración Version20261206090000 preparada. No aplicada a desarrollo/producción;
  solo se ejercita transaccionalmente con reversión en gestion_universitaria_test.
  INTEROP_INCORPORATION_ENABLED=0 por defecto; rutas 404 y opción oculta antes de
  consultar el esquema nuevo. No se cambió configuración local protegida ni remota.
- 39 pruebas locales aprobadas, 184 aserciones: firma, idempotencia, timeout,
  respuesta incoherente, persistencia, consulta, CSRF, permisos y continuidad de
  login/JWT/edición de persona y Notificaciones. Contenedor, YAML, Twig y PHP válidos.
- Entrega/configuración: docs/incorporacion-institucional-sgu.md y S1-entrega-SGU.md
  en Proyecto-Incorporacion-Institucional. Actualizada solo la fila S1 del TODO.
- Antes de activar: Plataforma debe acordar/provisionar URL, issuer, kid y fuente,
  recibir clave pública y comprobar el vínculo firmado a método/ruta/cuerpo exigido
  por A2; su validador local actual aún no exige esos campos. Custodia de clave,
  migración y aceptación real pendientes de una ventana autorizada. Sin despliegue.


## 2026-12-06 — Entrega pública del primer cliente de incorporación SGU

- Referencia ENT-S1-CLIENTE-SGU-DEV-20261206-01, registrada en S1 del TODO común.
  Ambiente dev; emisor/sub sgu-incorporacion-dev; kid
  sgu-incorporacion-dev-20261206-01; audiencia mes-incorporation-api.
- Nueva clave RSA-3072. Par firmado/verificado en memoria; archivo público
  reimportado y huellas PEM/SPKI cotejadas. Privada en almacén local SGU fuera de
  Git/expediente, ACL custodio Windows/SYSTEM; sin leer/copiar una privada existente.
  Referencia de custodia CUST-SGU-INCORPORACION-DEV-20261206-01.
- Interoperabilidad verificó la ficha pública. No se identificó hilo/acuse de
  Registro. El usuario indicó que él realizará la entrega: mensaje completo con
  ficha, pública y solicitud documental sgu/persona copiado y verificado en el
  portapapeles, sin material privado. R3 permanece pendiente de acuse de Registro.
- P1 ya verifica sub/nbf/método/ruta/huella en código local. Sin cambios de ese repo.
- Estado local verificado: INTEROP_INCORPORATION_ENABLED=0 efectivo/predeterminado.
  Sin cambios de entorno, políticas, migraciones, acceso remoto ni activación.
- Entregas: S1-cliente-SGU-dev-20261206.md, S1-sgu-dev-20261206-01.public.pem,
  S1-sgu-dev-20261206-01.client.json y S1-mensaje-entrega-Registro-20261206.txt,
  todos en Proyecto-Incorporacion-Institucional. Salva documental local verificada
  bajo referencia BKP-S1-CLIENTE-DEV-20261206-01, sin claves privadas.


## 2026-12-07 — S1 entregada para ALT-4; ejecución integral aún no iniciada

- Ejecutada la tarea «Ahora · S1» del Orden de ejecución del TODO compartido.
  Release bb5a7f930b6eac3a28c55e456b05dde63b7af3ed, que incluye b08fad8.
  Referencia ENT-S1-RELEASE-ALT4-20261207-01. No se alteró código funcional.
- Artefacto y manifiestos en Proyecto-Incorporacion-Institucional/S1-release-bb5a7f9.
  SHA-256 del TAR.GZ: 9a5de3bda0ad6f49b4d44e13747363eb0e5e6061e22a934d500bd2b268c0aca3.
  Verificados 1.946 archivos contra manifiesto y blobs Git, rutas y contenido;
  migración puntual Version20261206090000 incluida. Composer.lock sin cambios.
- Publicadas instrucciones de TI/DBA, cotejo de 17 rutas frente a la base 9ebc5b1,
  permisos DML del nuevo almacenamiento y reversión sin borrar claves/solicitudes.
  TI coteja su respaldo actual antes de instalar; no se hizo auditoría remota aquí.
- 33 pruebas S1, 155 aserciones; 7 pruebas de verificación de paquetes; contenedor
  y Twig válidos. Configuración local y paquete mantienen incorporación apagada.
- Acuse de Registro R3 disponible: fuente/procedencia sgu/persona autorizadas para
  dev. Se conservan responsabilidades separadas sobre cuentas y roles locales.
- Operador técnico y validador local: equipo SGU, agente de este hilo. Caso reservado
  CASO-SGU-INC-DEV-20261207-01; acta S1-primer-alta-ficticia-20261207.md, no iniciada.
- Actualizadas solo las dos filas SGU del Orden 07/12, con salva documental local
  verificada en .codex/s1-release-doc-backup-20261207. Entrega notificada al hilo
  de Interoperabilidad, que señaló el TODO como punto de entrega a Despliegue/TI.
- Para ejecutar: TI completa ALT-4 y avisa con destino/base/versiones/habilitación;
  Identidad/Plataforma confirman datos ficticios y canal de activación. No se crean
  personas ni solicitudes antes de ello. Login/TOTP/SSO previo permanece cerrado.
- Sin despliegue, cambio de entorno, aplicación de migración, provisión de claves,
  alta institucional, correo ni activación en esta tarea. Privada SGU sin tocar.

## 2026-12-18 — Preparación de incorporación SGU en producción

- El usuario solicitó completar desde el formulario el envío de datos/evidencia de
  cuenta y preparar una revisión de producción. El receptor A1 actual solo acepta
  la solicitud básica y prohíbe campos adicionales; la evidencia de cuenta se ingresa
  en Plataforma mediante record-account-evidence con archivo protegido y operador.
  No hay operación pública aprobada para ese envío. Plataforma/Identidad/Registro
  deben cerrar contrato, procedencia, política, permisos e idempotencia antes de
  implementar y declarar completo el flujo automático de SGU.
- Preparadas propuesta de contrato y lista de pruebas en
  docs/incorporacion-produccion-evidencia.md y plantilla deshabilitada en
  deploy/incorporacion-prod.env.example. No se modificó el comportamiento de S1,
  membresías ni roles, ni se aplicó configuración en ningún servidor.
- Clave de producción RSA-3072 separada de dev, generada y comprobada en memoria,
  bajo custodia local SGU restringida, referencia CUST-SGU-INCORPORACION-PROD-20261218-01.
  Pública y ficha: ENT-SGU-CLIENTE-PROD-20261218-01 en expediente. Emisor/kid son
  propuestas pendientes de aprobación; R3 solo autorizó la fuente en dev.
- Verificación: 33 pruebas S1, 155 aserciones; contenedor válido. La revisión
  entregada contiene únicamente preparación documental/configuración de ejemplo;
  no se presenta como envío de evidencia implementado ni como autorización para
  activar producción. Sin despliegue, cambios de entorno o pruebas reales.

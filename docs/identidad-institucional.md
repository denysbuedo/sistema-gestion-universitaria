# Integración con la identidad institucional

Akademos debe delegar autenticación, segundo factor y recuperación de
credenciales en el Keycloak institucional publicado en
`https://identidad.reduniv.edu.cu`. La aplicación no implementará ni almacenará
semillas TOTP, códigos de recuperación o nuevas contraseñas.

## Decisión arquitectónica

- Aplicación web con backend: OpenID Connect Authorization Code Flow y cliente
  confidencial.
- PKCE obligatorio con `S256`, incluso para los clientes confidenciales.
- Realm: el realm institucional común que indique el equipo de Identidad.
- Segundo factor: flujo central de Keycloak; inicialmente TOTP.
- API: aceptar tokens Bearer emitidos por Keycloak, validando firma, `iss`,
  `aud`, expiración y tipo.
- Integraciones máquina a máquina: Client Credentials y cuentas de servicio.
- Autorización: SGU es la única autoridad de sus roles y permisos funcionales;
  iniciar sesión en Keycloak no concede privilegios dentro de SGU.
- Cierre de sesión: invalidar la sesión local y ejecutar el logout OIDC con
  redirección registrada.

No se usarán Implicit Flow, Password Grant, Direct Access Grants ni acceso a la
base de datos interna de Keycloak.

## Información para registrar el cliente

| Campo | Valor o responsable |
|---|---|
| Nombre | Akademos / Sistema de Gestión Universitaria |
| Descripción | Sistema núcleo para gestión universitaria del Ministerio |
| Tipo | Aplicación web con backend y APIs |
| Cliente | Confidencial |
| Flujo | Authorization Code Flow |
| Responsable técnico | Pendiente de confirmar institucionalmente |
| Responsable funcional | Pendiente de confirmar institucionalmente |
| Clasificación | Sistema núcleo; 2FA obligatorio según política del realm |
| Realm | `reduniv-institucional` |
| Client ID | `sgu-dev`, `sgu-test` y `sgu` según ambiente |

URLs que deben confirmarse antes de solicitar el alta:

| Ambiente | Inicio | Redirect URI | Post-logout | Origen web |
|---|---|---|---|---|
| Desarrollo local | `http://127.0.0.1:8000/` | `http://127.0.0.1:8000/oidc/check` | `http://127.0.0.1:8000/` | `http://127.0.0.1:8000` |
| Pruebas | Pendiente de DNS/HTTPS | Pendiente exacta | Pendiente exacta | Pendiente exacto |
| Producción | `https://sgu.mes.gob.cu/` | `https://sgu.mes.gob.cu/oidc/check` | `https://sgu.mes.gob.cu/` | `https://sgu.mes.gob.cu` |

No se solicitarán comodines en redirecciones u orígenes. Las credenciales del
cliente se intercambiarán mediante un canal seguro y se almacenarán fuera del
repositorio.

## Responsabilidad de autorización

Keycloak autentica al usuario mediante LDAP, contraseña y TOTP, pero no asigna
roles funcionales de SGU. `ROLE_USER`, `ROLE_ADMIN` y todas las authorities se
administran exclusivamente en la base local de SGU. La aplicación ignora
cualquier claim `roles` recibido para tomar decisiones de autorización; por
tanto, un `ROLE_ADMIN` emitido accidentalmente por Identidad no eleva
privilegios y su ausencia tampoco degrada a un administrador local.

El identificador estable de enlace será el claim `sub`, no el correo. El correo
puede cambiar y se utilizará únicamente como atributo informativo/verificado.
La clave de enlace local será la pareja `issuer + sub`; `sub` no se considerará
global fuera de su emisor.

## Transición desde el legado

1. Registrar clientes separados para desarrollo, pruebas y producción según la
   decisión del equipo de Identidad.
2. Implementar OIDC detrás de `OIDC_ENABLED=0` y probarlo en desarrollo.
3. Añadir el identificador `sub` a las cuentas locales necesarias para enlazar
   permisos de negocio durante la transición.
4. Probar login, enrolamiento TOTP, ausencia/errores de OTP, recuperación,
   expiración, renovación, revocación, logout y autorización local.
5. Activar primero en pruebas; conservar un procedimiento de reversión
   temporal y auditado.
6. Desactivar el login web local y la emisión JWT basada en contraseña cuando
   Keycloak sea aprobado para producción.

El endpoint actual `/api/login_check` recibe usuario y contraseña y emite JWT
local. Debe considerarse transitorio y retirarse: no cumple el modelo
institucional para nuevas integraciones.

## Criterios de aceptación

- Descubrimiento OIDC y JWKS desde el issuer aprobado.
- Validación estricta de firma, emisor, audiencia, expiración y tipo de token.
- Estado y nonce verificados en Authorization Code Flow.
- Los permisos locales insuficientes producen denegación aunque el usuario
  esté autenticado por Keycloak.
- Logout local y central comprobados.
- Ninguna contraseña, semilla TOTP, código, secreto de cliente o token aparece
  en logs, trazas o repositorio.
- Todos los casos exigidos por Identidad pasan y existe aprobación técnica.

## Estado del piloto de desarrollo

> **FRONTERA DE AUTENTICACIÓN/AUTORIZACIÓN CORREGIDA**
>
> OIDC se utiliza solo para autenticar y vincular mediante `issuer + sub`.
> SGU conserva la autoridad exclusiva de todos sus roles y permisos. Ya no se
> requiere conceder ni retirar `ROLE_ADMIN` en Keycloak; sigue pendiente la
> aprobación técnica del recorrido institucional completo.

Validado el 10 de octubre de 2026:

- [x] Redirección desde SGU al cliente `sgu-dev`.
- [x] Authorization Code Flow con PKCE S256, `state` y `nonce` de un solo uso.
- [x] Autenticación Keycloak → LDAP → contraseña → TOTP.
- [x] Callback exacto en `http://127.0.0.1:8000/oidc/check`.
- [x] Vinculación controlada mediante `issuer + sub`, sin enlace automático por correo.
- [x] Firma, emisor, audiencia, expiración, fecha de emisión y nonce cubiertos por pruebas automatizadas.
- [x] Comprobación local de que secretos y tokens no aparecen en los registros.
- [x] Rechazo interactivo de OTP incorrecto (`Invalid authenticator code`) y acceso únicamente tras presentar un TOTP válido.
- [x] Revocación real en Keycloak detectada al renovar: SGU invalidó la sesión local y redirigió al login sin bucles.
- [x] Renovación satisfactoria de una sesión no revocada durante un periodo superior al access token; el usuario continuó trabajando sin reautenticarse.
- [x] Logout central comprobado en navegador, con retorno autorizado y sesión local invalidada.
- [ ] Recuperación institucional del segundo factor.
- [x] Pruebas automáticas de autorización exclusivamente local y 403 para un usuario básico.
- [x] Prueba automática de que un claim OIDC `ROLE_ADMIN` no se incorpora a la identidad de SGU.
- [ ] Aprobación técnica del equipo de Identidad.

Los roles no forman parte de la identidad que devuelve `OidcClient` ni se
transfieren durante la recarga del usuario. Las pruebas comprueban que los
permisos locales sobreviven entre peticiones y controlan el acceso HTTP.

### Criterios para cerrar la integración

- La cuenta enlazada por `issuer + sub` inicia sesión sin depender de claims de roles.
- Un usuario básico local obtiene 403 en `/administracion/usuario/`.
- Un administrador local conserva el acceso aunque Keycloak no emita `ROLE_ADMIN`.
- Un claim administrativo inesperado no eleva a un usuario local básico.
- Una cuenta local inactiva es rechazada.
- Identidad aprueba el recorrido de autenticación y la separación de responsabilidades.

La aplicación conserva los tokens únicamente en la sesión del backend. Cuando
el access token se aproxima a su expiración, usa el refresh token contra el
token endpoint, valida criptográficamente el nuevo access token y reemplaza el
refresh token si Keycloak lo rota. Si la renovación falla por expiración o
revocación, invalida la sesión local y obliga a autenticarse nuevamente.

## Preparación de la ventana LDAP MES y SSO — 29/11/2026

Estado: preparación local; incorporación del grupo, ventana y aceptación real
pendientes de coordinación. El roadmap compartido acredita el cierre de RedUniv
y reporta SSO bidireccional; Identidad reporta recuperación asistida en laboratorio
LDAP MES sin modificar la cuenta ni la contraseña. Estas evidencias no sustituyen
la prueba MES en el realm común.

- Destino SGU vigente: `https://sgu.mes.gob.cu/`; callback
  `https://sgu.mes.gob.cu/oidc/check`; retorno `https://sgu.mes.gob.cu/`.
  Cliente piloto: `sgu-test`; realm `reduniv-institucional`.
- La release desplegada el 29/11 es `1b757fa5e993`, posterior al cierre de la Tarea 2.
  TI debe acreditar un respaldo actualizado para la nueva ventana y precisar la
  base y los datos autorizados: compartir URL con el piloto anterior no acredita
  que el destino siga siendo una base aislada de desarrollo.
- Identidad/LDAP MES confirman filtro, ACL y ausencia de colisiones para todo el
  grupo antes de incorporarlo con Import Users OFF, READ_ONLY y Sync Registrations OFF.
- SGU admite un único vínculo OIDC por usuario local. Se necesita una membresía
  MES distinta del usuario piloto ya vinculado a RedUniv. No reutilizar el vínculo
  del laboratorio: el enlace se realiza con la identidad del realm común.
- Revisar primero que la cuenta local MES esté activa, con la entidad y permisos
  autorizados y sin vínculo previo. Enlazar mediante login local y `/oidc/link`,
  con Identidad acompañando la selección de la cuenta. No vincular por correo.
- Se desplegó el parche `426a6f4`, que rechaza sustituir un vínculo existente
  por otra identidad y permite el enlace inicial y repetir el mismo enlace. La
  release `20261129-mes-pilot-426a6f4` conserva como base `1b757fa5e993`.
  La cuenta local MES quedó preparada con ROLE_USER y credencial protegida,
  pendiente del enlace interactivo; el vínculo RedUniv permanece intacto.

| Prueba conjunta | Resultado requerido | Responsable |
| --- | --- | --- |
| MES → SGU | Login con TOTP y llegada a la membresía local aprobada | Identidad + SGU |
| Permisos SGU | `/administracion/usuario/` 200 con ROLE_GEST_USER sin ROLE_ADMIN; 403 con sesión iniciada al faltar ambos; restaurar permisos al terminar | SGU funcional + operador autorizado |
| SGU → Personas | Misma sesión del realm, sin repetir credenciales salvo política explícita; permisos propios de Personas | SGU + Personas + Identidad |
| Personas → SGU | Recorrido inverso desde sesión limpia, conservando la membresía y permisos de SGU | Personas + SGU + Identidad |
| Continuidad RedUniv | Repetir login/TOTP y SSO bidireccional en otro contexto de navegador; vínculo histórico intacto | Los tres equipos |
| Accesos existentes | Login local, emisión JWT y lectura protegida siguen funcionando | SGU + TI |
| Cierre y recuperación | Comportamiento conforme a política; recuperación solo mediante operador autorizado y verificación institucional | Identidad + operador |

Registrar hora y zona, aplicación de origen/destino, estado HTTP y referencia de
la membresía autorizada; nunca contraseñas, tokens, valores de `sub` ni datos
personales. Las pruebas automatizadas locales no acreditan TOTP o SSO reales.
Si hay colisión o regresión, detener la secuencia. Identidad revierte el proveedor
nuevo según su respaldo, preservando RedUniv; SGU revierte únicamente sus cambios
autorizados de la ventana, sin restauraciones masivas ni reemplazo de vínculos.

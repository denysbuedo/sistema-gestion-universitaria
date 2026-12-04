# Despliegue de Akademos en Ubuntu

## Vías de despliegue preparadas — diciembre de 2026

Se incorpora un procedimiento compartido para ejecución manual y GitHub Actions.
**Preparado en código; todavía no instalado ni probado en la VM.** El bastión no
está disponible. GitHub no puede reparar una VM caída: el runner interno solo
ayuda si la VM y su salida HTTPS a GitHub siguen operativas.

### Flujo de versiones

- `dev`: desarrollo y validación. Un push no despliega producción.
- `main`: versiones promovidas y aprobadas. Actualmente está atrasada; antes
  de activar la automatización hay que conciliarla y promover una release válida.
- `SGU_DEPLOY_ENABLED`: variable de repositorio; por defecto ausente/desactivada.
  Solo al ponerla en `true` se habilitan los jobs de producción.
- Workflow `.github/workflows/deploy-production.yml`: push a `main` o ejecución
  manual desde `main`, con SHA completo aprobado y migraciones expresas opcionales.
  Solo acepta commits alcanzables desde `origin/main`; no usa eventos de PR.
- Configurar el environment `production` para permitir únicamente `main` y
  establecer los controles de aprobación que TI y coordinación acuerden. Configurar
  las validaciones existentes como checks obligatorios antes de fusionar a `main`.

### Instalación inicial por TI, cuando haya acceso

1. Revisar estos scripts y ejecutar en la VM desde la copia aprobada:

   ```bash
   sudo bash deploy/install-deployer.sh
   ```

2. Confirmar usuarios `akademos`, `www-data` y `postgres`, PostgreSQL local con
   base `gestion_universitaria`, Composer, PHP 8.3, Nginx, `flock` y Python 3.
   El script es específico de esta instalación; rechaza otro destino de base.
3. Conservar `/etc/akademos/akademos.env` protegido, propiedad root y sin escritura
   de grupo/otros. Los secretos no se copian al repositorio ni a GitHub.
4. Registrar un runner **de este repositorio** con Linux x64 y etiqueta
   `sgu-production`, instalado como servicio con usuario propio sin privilegios.
   El runner necesita salida HTTPS/443 a los destinos oficiales de GitHub; no
   requiere abrir SSH entrante ni compartir la clave del bastión.
5. TI debe revisar y autorizar el uso por ese usuario de **solo**
   `/usr/local/sbin/sgu-deploy` mediante sudo sin interacción. El instalador no
   cambia sudoers ni habilita sudo general. Verificar el permiso con TI antes de
   activar el workflow; no ejecutar el servicio del runner como root ni añadir
   su usuario al grupo que puede leer los secretos de PHP-FPM.
6. Probar primero el procedimiento en una copia aislada. Después realizar una
   primera ventana supervisada y, con su evidencia, habilitar la variable.

### Despliegue manual desde una terminal autorizada

En Windows o Linux con Python 3 y Git, generar el paquete desde el SHA aprobado:

```text
python deploy/package-release.py --ref <SHA_COMPLETO> --output dist/sgu-release.tar.gz
```

El comando informa commit y SHA-256 y crea el fichero de hash. Incluye únicamente
archivos versionados de esa revisión; no incorpora modificaciones locales,
dependencias, subidas de usuarios, cachés ni archivos de acceso. Se detiene si
detecta rutas protegidas versionadas. Transferir el paquete por el canal disponible
y comparar su hash en destino. En la VM, con el procedimiento ya instalado:

```bash
sudo /usr/local/sbin/sgu-deploy /ruta/sgu-release.tar.gz <SHA256_PAQUETE> <SHA_COMPLETO>
```

El mismo artefacto se puede generar y transferir desde otro equipo autorizado.
Ejecutarlo requiere una terminal o canal de gestión operativo en la VM; el script
manual no elimina esa dependencia.

### Migraciones, respaldo y reversión

- No se ejecuta `doctrine:migrations:migrate` de forma indiscriminada. Por defecto
  se aplican **cero migraciones**. El operador debe aprobar sus versiones para
  cada release, teniendo en cuenta las columnas que su código necesita.
- Para una lista aprobada, suministrar el cuarto argumento, por ejemplo
  `Version20261203090000`. Varias versiones se separan con coma, en orden.
- El DBA debe provisionar `/etc/akademos/migrations.env` con propietario root,
  modo 0600 y `MIGRATIONS_DATABASE_URL` del destino autorizado con permisos de
  migración. Nunca incluir su valor en tickets, logs, repositorio o workflow.
  Una lista vacía no necesita esa configuración.
- El procedimiento verifica artefacto, manifiesto y SHA; bloquea despliegues
  simultáneos; crea un dump completo y comprueba su lectura; instala dependencias
  sin scripts/plugins como usuario sin privilegios; valida plantillas, plataforma
  PHP y lecturas autenticadas en memoria antes del cambio de release.
- Las subidas permanecen en `shared/uploads`. Las claves JWT se reutilizan desde
  la release anterior; **no borrar releases antiguas que todavía sostengan esas
  claves**. Antes de automatizar retención, TI debe moverlas a almacenamiento
  compartido y ajustar las rutas protegidas.
- La activación cambia `current` atómicamente y recarga PHP-FPM. Se comprueban
  `/healthz` y `/login` por HTTPS a través del HAProxy, con certificado validado.
- Si falla tras activar, vuelve al código anterior y recarga PHP-FPM. **No revierte
  automáticamente la base ni elimina datos nuevos.** Solo aprobar migraciones
  compatibles con la versión anterior; cambios destructivos requieren otra ventana.
- Si falla una fase anterior, la versión activa no se cambia. Una migración ya
  ejecutada puede permanecer aplicada aunque falle una fase posterior: revisar el
  resultado antes de reintentar, sin repetir automáticamente migraciones aplicadas.
- El resultado y el respaldo quedan en `/var/backups/akademos/<release>`.
  Los checks de lectura no acreditan TOTP real, envío de correos ni todo el flujo
  funcional: repetir la aceptación correspondiente al alcance de cada cambio.

Referencia de conectividad del runner:
https://docs.github.com/en/actions/reference/runners/self-hosted-runners

## Alcance y plataforma objetivo

Esta guía define la línea base para un entorno no productivo y, después de su
validación, para producción. Windows se utiliza solamente para desarrollo.

- Ubuntu Server 24.04 LTS, arquitectura `amd64`.
- Nginx y un pool dedicado de PHP 8.3-FPM.
- PostgreSQL en un servidor administrado o nodo separado; el cliente se instala
  en el servidor de aplicación.
- Composer 2.
- Apache FOP y Java para los reportes heredados.
- Código desplegado en `/var/www/akademos/releases/<identificador>` y enlace
  `/var/www/akademos/current` a la versión activa.

Ubuntu 24.04 recibe mantenimiento estándar hasta mayo de 2029. PHP 8.3 es la
versión nativa de esa edición. La aplicación está validada actualmente con PHP
8.1; por eso PHP 8.3 debe pasar esta misma suite en el piloto antes de promoverse.

## Paquetes del sistema

```bash
sudo apt update
sudo apt install --no-install-recommends \
  nginx postgresql-client fop default-jre-headless unzip ca-certificates git \
  php8.3-cli php8.3-fpm php8.3-pgsql php8.3-xml php8.3-gd php8.3-intl \
  php8.3-curl php8.3-zip php8.3-mbstring php8.3-bcmath
```

Composer debe instalarse mediante el procedimiento oficial y verificando la
firma del instalador. No ejecutar Composer como `root` dentro del proyecto.

## Cuenta y estructura

```bash
sudo adduser --system --group --home /var/www/akademos akademos
sudo install -d -o akademos -g www-data -m 0750 /var/www/akademos/releases
sudo install -d -o www-data -g www-data -m 0770 /var/www/akademos/shared/uploads
sudo install -d -o root -g www-data -m 0750 /etc/akademos/jwt
sudo install -d -o root -g www-data -m 0750 /etc/akademos
```

El código pertenece a `akademos:www-data`. Solo `var/` necesita escritura por
el proceso web. No dar permisos de escritura a `config/`, `src/` ni `vendor/`.

## Secretos y configuración

1. Copiar `deploy/akademos.env.example` a `/etc/akademos/akademos.env`.
2. Sustituir todos los valores de ejemplo y ajustar los IDs funcionales con el
   responsable de Akademos.
3. Proteger el archivo con `root:www-data` y modo `0640`.
4. Guardar las claves JWT en `/etc/akademos/jwt`, con clave privada `0640` y
   clave pública `0644` como máximo.
5. No ejecutar fixtures en producción.

El `DATABASE_URL` debe usar un usuario propio de la aplicación, sin privilegios
de superusuario ni creación de bases. La versión declarada, si se añade a la
URL, debe coincidir exactamente con el servidor PostgreSQL real.

## Preparación de una versión

Ejemplo con el identificador de un commit:

```bash
release_id=848e05d
release_dir="/var/www/akademos/releases/$release_id"

sudo -u akademos git clone --branch dev --single-branch \
  https://github.com/denysbuedo/sistema-gestion-universitaria.git "$release_dir"
cd "$release_dir"
sudo -u akademos git checkout "$release_id"

# El archivo no se versiona. Instalarlo desde la configuración operativa
# aprobada (o conservar el del release activo si no cambió el ambiente).
sudo install -o akademos -g www-data -m 0640 \
  /var/www/akademos/current/.env "$release_dir/.env"

set -a
source /etc/akademos/akademos.env
set +a

sudo -u akademos --preserve-env composer install \
  --no-dev --classmap-authoritative --no-interaction
sudo install -d -o www-data -g www-data -m 0770 "$release_dir/var"
sudo chown -R www-data:www-data "$release_dir/var"
sudo chmod -R u+rwX,g+rwX,o-rwx "$release_dir/var"
sudo rm -d "$release_dir/public/uploads"
sudo ln -s /var/www/akademos/shared/uploads "$release_dir/public/uploads"
sudo -u www-data --preserve-env php bin/console cache:clear --env=prod --no-debug
sudo -u www-data --preserve-env php bin/console cache:warmup --env=prod --no-debug
```

No ejecutar `doctrine:schema:update --force`. En una instalación nueva, aplicar
las migraciones y validar el resultado:

```bash
sudo -u www-data --preserve-env php bin/console doctrine:migrations:migrate --env=prod --no-interaction
sudo -u www-data --preserve-env php bin/console doctrine:schema:validate --env=prod
```

Una instalación existente debe adoptar la línea base sin ejecutar su SQL,
siguiendo `docs/migraciones.md` y después de validar una copia no productiva.

## PHP-FPM, systemd y Nginx

```bash
sudo cp deploy/php-fpm/akademos.conf /etc/php/8.3/fpm/pool.d/akademos.conf
sudo install -d /etc/systemd/system/php8.3-fpm.service.d
sudo cp deploy/systemd/php8.3-fpm-akademos.conf \
  /etc/systemd/system/php8.3-fpm.service.d/akademos.conf
sudo cp deploy/nginx/akademos.conf /etc/nginx/sites-available/akademos
sudo ln -s /etc/nginx/sites-available/akademos /etc/nginx/sites-enabled/akademos

sudo systemctl daemon-reload
sudo php-fpm8.3 -t
sudo nginx -t
sudo systemctl restart php8.3-fpm
sudo systemctl reload nginx
```

La plantilla Nginx escucha HTTP en el puerto interno `8080`. El HAProxy
institucional `10.46.4.22` termina TLS y es el único origen autorizado hacia
ese puerto. Debe reenviar `Host`, `X-Forwarded-For`, `X-Forwarded-Proto: https`
y `X-Forwarded-Port: 443`. Symfony confía en esas cabeceras exclusivamente
cuando proceden de la IP declarada en `TRUSTED_PROXIES`.
El nombre canónico de la aplicación es `sgu.mes.gob.cu` y su URL externa es
`https://sgu.mes.gob.cu`.

En la VM, limitar el backend y conservar el acceso administrativo:

```bash
sudo ufw allow OpenSSH
sudo ufw allow from 10.46.4.22 to any port 8080 proto tcp
sudo ufw allow from 10.46.4.32 to any port 8080 proto tcp
sudo ufw allow from 10.46.4.130 to any port 8080 proto tcp
sudo ufw enable
```

No habilitar Nginx antes de completar la configuración y las pruebas locales.
HAProxy puede comprobar la conectividad del backend mediante `GET /healthz`;
este endpoint no consulta PHP ni la base de datos.
Las IP `10.46.4.32` (bastión) y `10.46.4.130` (Certbot) tienen acceso de red
para verificación, pero no son proxies confiables para las cabeceras HTTP.
Mientras el release no esté activado, usar `deploy/nginx/akademos-maintenance.conf`
para conservar `/healthz` y responder `503` sin enviar solicitudes a PHP-FPM.

## Activación y reversión

Realizar primero backup y una prueba de restauración. La activación cambia un
enlace simbólico, lo que permite volver a la versión anterior:

```bash
previous_release="$(readlink -f /var/www/akademos/current || true)"
sudo ln -sfn "$release_dir" /var/www/akademos/current
sudo systemctl reload php8.3-fpm nginx
```

Si falla la comprobación posterior:

```bash
sudo ln -sfn "$previous_release" /var/www/akademos/current
sudo systemctl reload php8.3-fpm nginx
```

Una reversión de código no revierte automáticamente cambios de base de datos.
Cada migración futura debe definir su compatibilidad y procedimiento de retorno.

## Validación

Con el entorno exportado, ejecutar:

```bash
sudo -u www-data --preserve-env bash deploy/check-requirements.sh \
  /var/www/akademos/current
sudo nginx -t
```

Luego verificar desde otra máquina:

- inicio de sesión web y cierre de sesión;
- autenticación JWT y endpoint protegido;
- descarga de un reporte PDF mediante FOP;
- exportación XLSX;
- permisos, logs y ausencia de secretos en respuestas;
- restauración de un backup en el entorno no productivo.

## Operación pendiente de acuerdo institucional

- dominio, certificado y terminación TLS;
- ubicación y versión exacta de PostgreSQL;
- retención, cifrado y destino de backups;
- comandos periódicos autorizados y sus horarios;
- integración de logs con el sistema institucional;
- monitoreo de disponibilidad, disco, PHP-FPM y base de datos;
- ventana de mantenimiento y responsables de aprobación/reversión.

No se programan tareas periódicas hasta revisar individualmente los comandos de
sincronización existentes y acordar su idempotencia, credenciales y frecuencia.

## Validación reproducible con Docker

Desde el entorno de desarrollo puede ejecutarse la misma base Ubuntu 24.04 con
una base PostgreSQL efímera. No utiliza ni modifica las bases locales o reales:

```powershell
docker compose -f deploy/validation/compose.yaml up \
  --build --abort-on-container-exit --exit-code-from app
docker compose -f deploy/validation/compose.yaml down --volumes
```

La imagen valida PHP 8.3, extensiones, Composer, FOP, esquema, fixtures, pruebas,
Nginx y PHP-FPM. El almacenamiento PostgreSQL es `tmpfs` y desaparece al detener
el entorno.

El mismo procedimiento se ejecuta en GitHub Actions mediante
`.github/workflows/ubuntu-validation.yml` en cada actualización de `dev` y en
los pull requests dirigidos a esa rama.

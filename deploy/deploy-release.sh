#!/usr/bin/env bash
# Instalar esta copia revisada en /usr/local/sbin/sgu-deploy (root:root, 0755).
set -Eeuo pipefail
umask 027
usage() { echo 'Uso: sgu-deploy PAQUETE SHA256 COMMIT [MIGRACIONES_CSV]'; }
if [[ ${1:-} == --help ]]; then usage; exit 0; fi
[[ $# -ge 3 && $# -le 4 && $EUID == 0 ]] || { usage >&2; exit 1; }
artifact=$(realpath -e -- "$1")
digest=$2
commit=$3
migrations=${4:-}
[[ $digest =~ ^[a-f0-9]{64}$ && $commit =~ ^[a-f0-9]{40}$ ]] || exit 1
[[ -z $migrations || $migrations =~ ^Version[0-9]{14}(,Version[0-9]{14})*$ ]] || exit 1
root=/var/www/akademos
env_file=/etc/akademos/akademos.env
verifier=/usr/local/lib/sgu-deploy/verify-release.py
smoke=/usr/local/lib/sgu-deploy/validate-release.php
for required in "$env_file" "$verifier" "$smoke"; do
    [[ -f $required && $(stat -c %u "$required") == 0 ]] || { echo 'Falta configuración instalada por TI.' >&2; exit 1; }
    [[ $((8#$(stat -c %a "$required") & 8#022)) == 0 ]] || exit 1
done
for tool in flock python3 runuser pg_dump pg_restore psql php composer curl; do command -v "$tool" >/dev/null; done
exec 9>/run/lock/sgu-deploy.lock
flock -n 9 || { echo 'Ya existe un despliegue en curso.' >&2; exit 1; }
previous=$(readlink -f "$root/current")
[[ -L $root/current && $previous == "$root/releases/"* && -d $previous ]] || { echo 'Release activa no válida.' >&2; exit 1; }
name="$(date -u +%Y%m%dT%H%M%SZ)-${commit:0:12}"
candidate="$root/releases/$name"
backup="/var/backups/akademos/$name"
[[ ! -e $candidate && ! -e $backup ]] || exit 1
install -d -m 700 -o postgres -g postgres "$backup"
install -m 600 "$artifact" "$backup/release.tar.gz"
printf '%s\n' "$previous" > "$backup/previous-release.txt"
printf '%s\n' "$migrations" > "$backup/requested-migrations.txt"
cp -a "$env_file" "$backup/akademos.env"
mkdir -m 750 "$candidate"
python3 "$verifier" "$backup/release.tar.gz" "$digest" "$commit" "$candidate"
# No se heredan ni empaquetan secretos: siguen en el almacenamiento protegido.
ln -s "$root/shared/uploads" "$candidate/public/uploads"
mkdir -p "$candidate/var/cache" "$candidate/var/log"
if [[ -d $previous/config/jwt ]]; then
    ln -s "$previous/config/jwt" "$candidate/config/jwt"
fi
chown -R akademos:www-data "$candidate"
chown www-data:www-data "$candidate/var/cache" "$candidate/var/log"
set -a
source "$env_file"
set +a
export APP_ENV=prod APP_DEBUG=0
# La instalación actual utiliza PostgreSQL local; detener si el destino cambia.
cd "$previous"
db_name=$(php -r 'require "vendor/autoload.php"; $k=new App\Kernel("prod",false); $k->boot(); $c=$k->getContainer()->get("doctrine")->getConnection(); $p=$c->getParams(); if(!in_array($p["host"]??"",["127.0.0.1","localhost"],true))exit(1); echo $c->getDatabase();')
[[ $db_name == gestion_universitaria ]] || { echo 'Destino PostgreSQL no autorizado.' >&2; exit 1; }
runuser -u postgres -- pg_dump -Fc "$db_name" -f "$backup/database.dump"
runuser -u postgres -- pg_restore --list "$backup/database.dump" > "$backup/database.list"
runuser -u postgres -- pg_restore -f /dev/null "$backup/database.dump"
sha256sum "$backup/database.dump" > "$backup/database.sha256"
sha256sum -c "$backup/database.sha256"
cd "$candidate"
install -m 640 -o akademos -g www-data .env.example .env
runuser -u akademos -- composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-plugins
runuser -u akademos -- composer check-platform-reqs --no-dev
runuser -u www-data -- php bin/console lint:twig templates --no-debug
runuser -u www-data -- php bin/console lint:yaml config --no-debug
if [[ -n $migrations ]]; then
    # El DBA debe provisionar credenciales de migración fuera del repositorio.
    migration_env=/etc/akademos/migrations.env
    [[ -f $migration_env && $(stat -c %u "$migration_env") == 0 && $(stat -c %a "$migration_env") == 600 ]] || { echo 'Falta migrations.env protegido, propietario root y modo 0600.' >&2; exit 1; }
    (
        set -a; source "$migration_env"; set +a
        : "${MIGRATIONS_DATABASE_URL:?Falta conexión de migración autorizada}"
        export DATABASE_URL=$MIGRATIONS_DATABASE_URL
        runuser -u www-data -- php -r 'require "vendor/autoload.php"; $k=new App\Kernel("prod",false); $k->boot(); $c=$k->getContainer()->get("doctrine")->getConnection(); $p=$c->getParams(); if($c->getDatabase()!=="gestion_universitaria" || !in_array($p["host"]??"",["localhost","127.0.0.1"],true))exit(1);'
        IFS=, read -ra versions <<< "$migrations"
        for version in "${versions[@]}"; do
            [[ -f migrations/$version.php ]] || exit 1
            runuser -u www-data -- php bin/console doctrine:migrations:execute "DoctrineMigrations\\$version" --up --no-interaction --no-debug
        done
    )
fi
runuser -u www-data -- php bin/console cache:warmup --no-debug
runuser -u www-data -- php "$smoke" "$candidate"
php-fpm8.3 -t
nginx -t
activated=0
rollback() {
    status=$?
    trap - ERR
    if [[ $activated == 1 ]]; then
        ln -s "$previous" "$root/current.rollback-$name"
        mv -Tf "$root/current.rollback-$name" "$root/current"
        systemctl reload php8.3-fpm
        echo 'Release anterior restaurada. No se revierte la base automáticamente.' >&2
    fi
    echo "Despliegue fallido. Respaldo: $backup" >&2
    exit "$status"
}
trap rollback ERR
ln -s "$candidate" "$root/current.next-$name"
mv -Tf "$root/current.next-$name" "$root/current"
activated=1
systemctl reload php8.3-fpm
systemctl is-active --quiet php8.3-fpm nginx
for path in /healthz /login; do
    code=$(curl --fail --silent --show-error --max-time 30 --noproxy '*' --resolve sgu.mes.gob.cu:443:10.46.4.22 -o /dev/null -w '%{http_code}' "https://sgu.mes.gob.cu$path")
    [[ $code == 200 ]]
done
if [[ ${OIDC_ENABLED:-0} == 1 ]]; then
    # No seguir la redirección ni registrar sus parámetros state/nonce/PKCE.
    code=$(curl --silent --show-error --max-time 30 --noproxy '*' --resolve sgu.mes.gob.cu:443:10.46.4.22 -o /dev/null -w '%{http_code}' https://sgu.mes.gob.cu/oidc/login)
    [[ $code == 302 ]]
fi
trap - ERR
printf 'COMMIT=%s\nRELEASE=%s\nBACKUP=%s\n' "$commit" "$candidate" "$backup" | tee "$backup/result.txt"

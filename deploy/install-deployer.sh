#!/usr/bin/env bash
# Instalación inicial por TI. No configura runner, credenciales ni sudoers.
set -euo pipefail
[[ $EUID == 0 ]] || { echo 'Ejecutar como root desde una copia revisada.' >&2; exit 1; }
source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
install -d -o root -g root -m 755 /usr/local/lib/sgu-deploy
install -o root -g root -m 755 "$source_dir/deploy-release.sh" /usr/local/sbin/sgu-deploy
install -o root -g root -m 644 "$source_dir/verify-release.py" /usr/local/lib/sgu-deploy/verify-release.py
install -o root -g root -m 644 "$source_dir/validate-release.php" /usr/local/lib/sgu-deploy/validate-release.php
echo 'Procedimiento instalado. Runner y autorizaciones pendientes de configuración por TI.'

#!/usr/bin/env bash
# Script de despliegue controlado en AWS EC2 (Ubuntu 24.04 + Nginx + PHP 8.3-FPM)
# Uso: sudo bash scripts/deploy-aws.sh [--skip-pull]

set -euo pipefail

WP_ROOT="${WP_ROOT:-/var/www/oirs-plc}"
WP_CONTENT="${WP_ROOT}/wp-content"
PLUGIN_DIR="${WP_CONTENT}/plugins/oirs-digital"
WEB_USER="${WEB_USER:-www-data}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"

if [[ ! -d "${PLUGIN_DIR}" ]]; then
    echo "[ERROR] No se encontro el directorio del plugin: ${PLUGIN_DIR}" >&2
    exit 1
fi

cd "${PLUGIN_DIR}"

if [[ "${1:-}" != "--skip-pull" && -d "${PLUGIN_DIR}/.git" ]]; then
    echo "[1/5] Actualizando repositorio desde origin/main..."
    git pull --ff-only origin main
else
    echo "[1/5] Omitiendo git pull."
fi

echo "[2/5] Sincronizando drop-in de contingencia BD (db-error.php)..."
ORIGEN_DROPIN="${PLUGIN_DIR}/wp-assets/dropins/db-error.php"
DESTINO_DROPIN="${WP_CONTENT}/db-error.php"
cp -f "${ORIGEN_DROPIN}" "${DESTINO_DROPIN}"
HASH_SRC="$(sha256sum "${ORIGEN_DROPIN}" | awk '{print $1}')"
HASH_DST="$(sha256sum "${DESTINO_DROPIN}" | awk '{print $1}')"
if [[ "${HASH_SRC}" != "${HASH_DST}" ]]; then
    echo "[ERROR] Falla de integridad SHA256 en db-error.php." >&2
    exit 1
fi
echo "      SHA256 OK: ${HASH_DST}"

echo "[3/5] Sincronizando tema institucional salud-plc-theme..."
ORIGEN_TEMA="${PLUGIN_DIR}/wp-assets/themes/salud-plc-theme"
DESTINO_TEMA="${WP_CONTENT}/themes/salud-plc-theme"
rm -rf "${DESTINO_TEMA}"
cp -a "${ORIGEN_TEMA}" "${DESTINO_TEMA}"

echo "[4/5] Ajustando permisos y dependencias..."
mkdir -p "${PLUGIN_DIR}/storage/logs"
if command -v composer >/dev/null 2>&1 && [[ -f "${PLUGIN_DIR}/composer.json" ]]; then
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --quiet
fi

chown -R "${WEB_USER}:${WEB_USER}" "${PLUGIN_DIR}" "${DESTINO_TEMA}" "${DESTINO_DROPIN}"
find "${PLUGIN_DIR}" -type d -exec chmod 755 {} \;
find "${PLUGIN_DIR}" -type f -exec chmod 644 {} \;
chmod 750 "${PLUGIN_DIR}/storage/logs"
find "${PLUGIN_DIR}/storage/logs" -maxdepth 1 -name "*.json" -exec chmod 640 {} \;
chmod 750 "${PLUGIN_DIR}/scripts/"*.sh

echo "[5/5] Validando Nginx y recargando servicios..."
nginx -t
systemctl reload "${PHP_FPM_SERVICE}"
systemctl reload nginx

echo "[OK] Despliegue completado exitosamente en ${WP_ROOT}."
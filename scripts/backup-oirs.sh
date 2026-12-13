#!/usr/bin/env bash
# Respaldo preventivo diario rotativo (retencion 7 dias) - Plan de Mantencion OIRS
# Extrae credenciales en tiempo de ejecucion desde wp-config.php (sin secretos hardcodeados).
# Ejemplo crontab (03:00 AM): 0 3 * * * /var/www/oirs-plc/wp-content/plugins/oirs-digital/scripts/backup-oirs.sh

set -euo pipefail

WP_ROOT="${WP_ROOT:-/var/www/oirs-plc}"
PLUGIN_DIR="${WP_ROOT}/wp-content/plugins/oirs-digital"
LOGS_DIR="${PLUGIN_DIR}/storage/logs"
BACKUP_BASE="${BACKUP_BASE:-/var/backups/oirs-digital}"
RETENTION_DAYS="${RETENTION_DAYS:-7}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
DEST_DIR="${BACKUP_BASE}/${TIMESTAMP}"

if [[ ! -f "${WP_ROOT}/wp-config.php" ]]; then
    echo "[ERROR] No se encontro wp-config.php en ${WP_ROOT}" >&2
    exit 1
fi

mkdir -p "${DEST_DIR}"
chmod 700 "${BACKUP_BASE}" "${DEST_DIR}"

readarray -t DB_CFG < <(php -r '
$cfg = file_get_contents($argv[1]);
foreach (["DB_NAME", "DB_USER", "DB_PASSWORD", "DB_HOST"] as $k) {
    if (preg_match("/define\(\s*[\x27\"]" . $k . "[\x27\"]\s*,\s*[\x27\"]([^\x27\"]*)[\x27\"]\s*\)/", $cfg, $m)) {
        echo $m[1] . "\n";
    } else {
        echo "\n";
    }
}
' "${WP_ROOT}/wp-config.php")

DB_NAME="${DB_CFG[0]}"
DB_USER="${DB_CFG[1]}"
DB_PASS="${DB_CFG[2]}"
DB_HOST="${DB_CFG[3]:-localhost}"

if [[ -z "${DB_NAME}" || -z "${DB_USER}" ]]; then
    echo "[ERROR] No fue posible leer DB_NAME/DB_USER desde wp-config.php." >&2
    exit 1
fi

echo "[1/4] Exportando base de datos ${DB_NAME}..."
MYSQL_PWD="${DB_PASS}" mysqldump \
    --host="${DB_HOST}" \
    --user="${DB_USER}" \
    --single-transaction \
    --routines \
    --triggers \
    --quick \
    "${DB_NAME}" | gzip -9 > "${DEST_DIR}/db_${DB_NAME}_${TIMESTAMP}.sql.gz"

echo "[2/4] Empaquetando registros de auditoria JSON..."
if [[ -d "${LOGS_DIR}" ]]; then
    tar -czf "${DEST_DIR}/audit_logs_${TIMESTAMP}.tar.gz" -C "${PLUGIN_DIR}/storage" logs
fi

echo "[3/4] Generando verificacion SHA256..."
(cd "${DEST_DIR}" && sha256sum * > SHA256SUMS)

echo "[4/4] Aplicando rotacion de respaldos (> ${RETENTION_DAYS} dias)..."
find "${BACKUP_BASE}" -mindepth 1 -maxdepth 1 -type d -mtime +"${RETENTION_DAYS}" -exec rm -rf {} \;

echo "[OK] Respaldo almacenado en: ${DEST_DIR}"
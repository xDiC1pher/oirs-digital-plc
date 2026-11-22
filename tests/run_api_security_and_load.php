<?php
/**
 * Script automatizado de pruebas reales de integración HTTP, seguridad (CSRF, XSS,
 * Anti-IDOR, RBAC) y rendimiento concurrente contra http://localhost/oirs-plc.
 *
 * Uso: php tests/run_api_security_and_load.php
 */

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "Este script debe ejecutarse exclusivamente por CLI.\n" );
    exit( 1 );
}

$wp_load = dirname( __DIR__, 4 ) . DIRECTORY_SEPARATOR . 'wp-load.php';
if ( ! is_file( $wp_load ) ) {
    fwrite( STDERR, "No se encontró wp-load.php en la ruta relativa esperada.\n" );
    exit( 1 );
}

require_once $wp_load;

if ( ! defined( 'OIRS_DEMO_SEED_PASS' ) || '' === trim( (string) OIRS_DEMO_SEED_PASS ) ) {
    fwrite( STDERR, "Error: defina la constante OIRS_DEMO_SEED_PASS en wp-config.php antes de ejecutar esta suite.\n" );
    exit( 1 );
}

global $wpdb;

$base_url     = 'http://localhost/oirs-plc';
$api_base     = $base_url . '/wp-json/oirs/v1';
$demo_pass    = (string) OIRS_DEMO_SEED_PASS;
$tabla_folios = $wpdb->prefix . 'oirs_folios';
$tabla_cesfam = $wpdb->prefix . 'oirs_cesfam';

$folios_temporales = array();
$cookie_jars       = array();
$fallos            = 0;

/**
 * Ejecuta una petición HTTP vía cURL devolviendo código HTTP, cuerpo y JSON decodificado.
 *
 * @param string      $method     Método HTTP.
 * @param string      $url        URL destino.
 * @param array       $headers    Cabeceras HTTP.
 * @param mixed       $body       Arreglo JSON o cadena codificada.
 * @param string|null $cookie_jar Ruta al archivo de cookies cURL.
 * @param bool        $is_form    Indica envío application/x-www-form-urlencoded.
 * @return array{status: int, body: string, json: array|null}
 */
function oirs_http_request(
    string $method,
    string $url,
    array $headers = array(),
    $body = null,
    ?string $cookie_jar = null,
    bool $is_form = false
): array {
    $ch = curl_init( $url );
    curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
    curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $method );
    curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, true );
    curl_setopt( $ch, CURLOPT_TIMEOUT, 20 );

    if ( null !== $cookie_jar ) {
        curl_setopt( $ch, CURLOPT_COOKIEJAR, $cookie_jar );
        curl_setopt( $ch, CURLOPT_COOKIEFILE, $cookie_jar );
    }

    if ( null !== $body ) {
        if ( $is_form ) {
            curl_setopt( $ch, CURLOPT_POSTFIELDS, is_array( $body ) ? http_build_query( $body ) : (string) $body );
        } else {
            $headers[] = 'Content-Type: application/json';
            curl_setopt( $ch, CURLOPT_POSTFIELDS, json_encode( $body ) );
        }
    }

    if ( ! empty( $headers ) ) {
        curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
    }

    $resp   = (string) curl_exec( $ch );
    $status = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    curl_close( $ch );

    $json = json_decode( $resp, true );

    return array(
        'status' => $status,
        'body'   => $resp,
        'json'   => is_array( $json ) ? $json : null,
    );
}

/**
 * Extrae una clave del objeto JS OIRS_CONFIG renderizado en una página OIRS.
 *
 * @param string $html  HTML descargado.
 * @param string $clave Clave dentro de OIRS_CONFIG (publicNonce|wpRestNonce).
 * @return string
 */
function oirs_extraer_config_nonce( string $html, string $clave ): string {
    $patron = '/"' . preg_quote( $clave, '/' ) . '"\s*:\s*"([^"]+)"/';
    if ( 1 === preg_match( $patron, $html, $matches ) ) {
        return (string) $matches[1];
    }
    return '';
}

/**
 * Inicia sesión real en wp-login.php y extrae el wpRestNonce asociado a la cookie de sesión.
 *
 * @param string $base_url    URL raíz de WordPress.
 * @param string $usuario     user_login de WordPress.
 * @param string $password    Contraseña demo desde OIRS_DEMO_SEED_PASS.
 * @param string $pagina_slug Slug de página OIRS para leer OIRS_CONFIG.
 * @param array  $cookie_jars Referencia para limpieza posterior.
 * @return array{cookie_jar: string, wp_nonce: string}
 */
function oirs_autenticar_sesion(
    string $base_url,
    string $usuario,
    string $password,
    string $pagina_slug,
    array &$cookie_jars
): array {
    $jar           = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oirs_cookie_' . $usuario . '_' . bin2hex( random_bytes( 4 ) ) . '.txt';
    $cookie_jars[] = $jar;

    /* Obtiene cookie de prueba inicial de WordPress. */
    oirs_http_request( 'GET', $base_url . '/wp-login.php', array(), null, $jar );

    /* Ejecuta login real contra wp-login.php. */
    oirs_http_request(
        'POST',
        $base_url . '/wp-login.php',
        array(),
        array(
            'log'         => $usuario,
            'pwd'         => $password,
            'wp-submit'   => 'Log In',
            'redirect_to' => $base_url . '/' . $pagina_slug . '/',
            'testcookie'  => '1',
        ),
        $jar,
        true
    );

    $pagina   = oirs_http_request( 'GET', $base_url . '/' . $pagina_slug . '/', array(), null, $jar );
    $wp_nonce = oirs_extraer_config_nonce( $pagina['body'], 'wpRestNonce' );

    return array(
        'cookie_jar' => $jar,
        'wp_nonce'   => $wp_nonce,
    );
}

/**
 * Registra el resultado de un caso de prueba y actualiza el contador de fallos.
 *
 * @param string $codigo   Identificador CP-*.
 * @param bool   $ok       Resultado booleano.
 * @param string $detalle  Resumen técnico.
 * @param int    $fallos   Contador de fallos acumulado.
 * @return void
 */
function oirs_reportar_caso( string $codigo, bool $ok, string $detalle, int &$fallos ): void {
    $marca = $ok ? '[PASS]' : '[FAIL]';
    echo "{$marca} {$codigo}: {$detalle}\n";
    if ( ! $ok ) {
        $fallos++;
    }
}

echo "=== SUITE REAL HTTP: INTEGRACION, SEGURIDAD Y ESTRES OIRS DIGITAL ===\n\n";

try {
    /* Obtiene el ID real del primer y segundo CESFAM para las aserciones. */
    $cesfam_ids = $wpdb->get_col( "SELECT id_cesfam FROM `{$tabla_cesfam}` ORDER BY id_cesfam ASC" );
    $id_cesfam1 = isset( $cesfam_ids[0] ) ? (int) $cesfam_ids[0] : 1;
    $id_cesfam2 = isset( $cesfam_ids[1] ) ? (int) $cesfam_ids[1] : 2;

    /* Obtiene publicNonce real desde la página pública /oirs-solicitud/. */
    $pag_publica  = oirs_http_request( 'GET', $base_url . '/oirs-solicitud/' );
    $public_nonce = oirs_extraer_config_nonce( $pag_publica['body'], 'publicNonce' );

    /* CP-API-01: GET /wp-json/oirs/v1/cesfam -> HTTP 200 (4 establecimientos). */
    $r1     = oirs_http_request( 'GET', $api_base . '/cesfam' );
    $total1 = isset( $r1['json']['cesfam'] ) && is_array( $r1['json']['cesfam'] ) ? count( $r1['json']['cesfam'] ) : 0;
    oirs_reportar_caso( 'CP-API-01', 200 === $r1['status'] && 4 === $total1, "HTTP {$r1['status']} | establecimientos={$total1}", $fallos );

    /* CP-SEC-01: GET /wp-json/oirs/v1/folios sin sesión -> HTTP 401. */
    $r2 = oirs_http_request( 'GET', $api_base . '/folios' );
    oirs_reportar_caso( 'CP-SEC-01', 401 === $r2['status'], "HTTP {$r2['status']} sin sesión", $fallos );

    /* CP-SEC-02: POST /wp-json/oirs/v1/folios sin X-OIRS-Nonce -> HTTP 403. */
    $r3 = oirs_http_request(
        'POST',
        $api_base . '/folios',
        array(),
        array(
            'id_cesfam'        => $id_cesfam1,
            'nombre_ciudadano' => 'Prueba CSRF',
            'tipo_solicitud'   => 'Reclamo',
            'motivo'           => 'Petición sin token de seguridad.',
        )
    );
    oirs_reportar_caso( 'CP-SEC-02', 403 === $r3['status'], "HTTP {$r3['status']} sin X-OIRS-Nonce (CSRF mitigado)", $fallos );

    /* CP-VAL-01: POST /folios con Nonce válido y RUT inválido (12345678-9) -> HTTP 400. */
    $r4 = oirs_http_request(
        'POST',
        $api_base . '/folios',
        array( 'X-OIRS-Nonce: ' . $public_nonce ),
        array(
            'id_cesfam'        => $id_cesfam1,
            'rut_ciudadano'    => '12345678-9',
            'nombre_ciudadano' => 'Prueba RUT Inválido',
            'tipo_solicitud'   => 'Reclamo',
            'motivo'           => 'Debe ser rechazado por validación Módulo 11.',
        )
    );
    oirs_reportar_caso( 'CP-VAL-01', 400 === $r4['status'], "HTTP {$r4['status']} con RUT inválido 12345678-9", $fallos );

    /* CP-SEC-03: POST /folios con payload XSS en motivo -> HTTP 201 y salida sin <script>. */
    $r5         = oirs_http_request(
        'POST',
        $api_base . '/folios',
        array( 'X-OIRS-Nonce: ' . $public_nonce ),
        array(
            'id_cesfam'        => $id_cesfam1,
            'nombre_ciudadano' => 'Prueba XSS',
            'tipo_solicitud'   => 'Consulta',
            'motivo'           => "Consulta de prueba <script>alert('xss')</script> sanitizada.",
        )
    );
    $folio_xss  = isset( $r5['json']['id_folio'] ) ? (string) $r5['json']['id_folio'] : '';
    if ( '' !== $folio_xss ) {
        $folios_temporales[] = $folio_xss;
    }
    $motivo_out = isset( $r5['json']['folio']['motivo'] ) ? (string) $r5['json']['folio']['motivo'] : '';
    $sin_script = ( false === stripos( $motivo_out, '<script>' ) );
    oirs_reportar_caso(
        'CP-SEC-03',
        201 === $r5['status'] && '' !== $folio_xss && $sin_script,
        "HTTP {$r5['status']} | folio={$folio_xss} | motivo_salida='{$motivo_out}'",
        $fallos
    );

    /* CP-FUNC-01: POST /folios anónimo (sin RUT ni teléfono) -> HTTP 201 y seguimiento_disponible=false. */
    $r6         = oirs_http_request(
        'POST',
        $api_base . '/folios',
        array( 'X-OIRS-Nonce: ' . $public_nonce ),
        array(
            'id_cesfam'        => $id_cesfam1,
            'nombre_ciudadano' => 'Ciudadano Prueba Anónima',
            'tipo_solicitud'   => 'Sugerencia',
            'motivo'           => 'Solicitud anónima de prueba sin RUT ni teléfono.',
        )
    );
    $folio_anon = isset( $r6['json']['id_folio'] ) ? (string) $r6['json']['id_folio'] : '';
    if ( '' !== $folio_anon ) {
        $folios_temporales[] = $folio_anon;
    }
    $seg_disp = isset( $r6['json']['seguimiento_disponible'] ) ? $r6['json']['seguimiento_disponible'] : null;
    oirs_reportar_caso(
        'CP-FUNC-01',
        201 === $r6['status'] && false === $seg_disp,
        "HTTP {$r6['status']} | folio={$folio_anon} | seguimiento_disponible=" . var_export( $seg_disp, true ),
        $fallos
    );

    /* Autenticación real de oirs_cesfam1 para pruebas Anti-IDOR y RBAC. */
    $sesion_c1 = oirs_autenticar_sesion( $base_url, 'oirs_cesfam1', $demo_pass, 'oirs-bandeja', $cookie_jars );

    /* CP-SEC-04: Anti-IDOR lista cruzada (?id_cesfam=2 con oirs_cesfam1) -> HTTP 403. */
    $r7 = oirs_http_request(
        'GET',
        $api_base . '/folios?id_cesfam=' . $id_cesfam2,
        array( 'X-WP-Nonce: ' . $sesion_c1['wp_nonce'] ),
        null,
        $sesion_c1['cookie_jar']
    );
    oirs_reportar_caso( 'CP-SEC-04', 403 === $r7['status'], "HTTP {$r7['status']} (oirs_cesfam1 -> id_cesfam={$id_cesfam2} bloqueado)", $fallos );

    /* CP-SEC-05: Anti-IDOR detalle cruzado (OIRS-2026-0003 de CESFAM 2) -> HTTP 403. */
    $r8 = oirs_http_request(
        'GET',
        $api_base . '/folios/OIRS-2026-0003',
        array( 'X-WP-Nonce: ' . $sesion_c1['wp_nonce'] ),
        null,
        $sesion_c1['cookie_jar']
    );
    oirs_reportar_caso( 'CP-SEC-05', 403 === $r8['status'], "HTTP {$r8['status']} (oirs_cesfam1 -> OIRS-2026-0003 bloqueado)", $fallos );

    /* CP-SEC-06: RBAC métricas bloqueadas para oirs_cesfam1 -> HTTP 403. */
    $r9 = oirs_http_request(
        'GET',
        $api_base . '/metricas',
        array( 'X-WP-Nonce: ' . $sesion_c1['wp_nonce'] ),
        null,
        $sesion_c1['cookie_jar']
    );
    oirs_reportar_caso( 'CP-SEC-06', 403 === $r9['status'], "HTTP {$r9['status']} (oirs_cesfam1 -> /metricas denegado)", $fallos );

    /* Autenticación real de oirs_depto para verificar modo solo lectura y acceso a métricas. */
    $sesion_depto = oirs_autenticar_sesion( $base_url, 'oirs_depto', $demo_pass, 'oirs-dashboard', $cookie_jars );

    /* CP-SEC-07: oirs_depto -> PUT /estado (HTTP 403) y GET /metricas (HTTP 200). */
    $r10a = oirs_http_request(
        'PUT',
        $api_base . '/folios/OIRS-2026-0001/estado',
        array( 'X-WP-Nonce: ' . $sesion_depto['wp_nonce'] ),
        array(
            'estado'                => 'Respondido',
            'respuesta_certificada' => 'Intento no autorizado desde rol departamental.',
        ),
        $sesion_depto['cookie_jar']
    );
    $r10b = oirs_http_request(
        'GET',
        $api_base . '/metricas',
        array( 'X-WP-Nonce: ' . $sesion_depto['wp_nonce'] ),
        null,
        $sesion_depto['cookie_jar']
    );
    oirs_reportar_caso(
        'CP-SEC-07',
        403 === $r10a['status'] && 200 === $r10b['status'],
        "PUT /estado -> HTTP {$r10a['status']} | GET /metricas -> HTTP {$r10b['status']}",
        $fallos
    );

    /* CP-PERF-01: 50 peticiones concurrentes con curl_multi contra GET /wp-json/oirs/v1/cesfam. */
    $total_req = 50;
    $mh        = curl_multi_init();
    $handles   = array();

    for ( $i = 0; $i < $total_req; $i++ ) {
        $ch = curl_init( $api_base . '/cesfam' );
        curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
        curl_setopt( $ch, CURLOPT_TIMEOUT, 30 );
        curl_multi_add_handle( $mh, $ch );
        $handles[] = $ch;
    }

    $t_inicio_global = microtime( true );
    do {
        $mrc = curl_multi_exec( $mh, $activo );
        if ( $activo ) {
            curl_multi_select( $mh, 0.5 );
        }
    } while ( $activo && CURLM_OK === $mrc );
    $duracion_global_ms = round( ( microtime( true ) - $t_inicio_global ) * 1000, 2 );

    $exitosas   = 0;
    $errores500 = 0;
    $latencias  = array();

    foreach ( $handles as $ch ) {
        $codigo = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        $ms     = round( (float) curl_getinfo( $ch, CURLINFO_TOTAL_TIME ) * 1000, 2 );
        $latencias[] = $ms;

        if ( 200 === $codigo ) {
            $exitosas++;
        } elseif ( $codigo >= 500 ) {
            $errores500++;
        }

        curl_multi_remove_handle( $mh, $ch );
        curl_close( $ch );
    }
    curl_multi_close( $mh );

    $prom_ms = round( array_sum( $latencias ) / count( $latencias ), 2 );
    $min_ms  = round( min( $latencias ), 2 );
    $max_ms  = round( max( $latencias ), 2 );

    oirs_reportar_caso(
        'CP-PERF-01',
        $total_req === $exitosas && 0 === $errores500,
        "exitosas={$exitosas}/{$total_req} | HTTP_500={$errores500} | promedio={$prom_ms}ms | min={$min_ms}ms | max={$max_ms}ms | lote_total={$duracion_global_ms}ms",
        $fallos
    );
} finally {
    /* Limpia folios temporales y sus archivos de auditoría JSON para conservar BD limpia. */
    $logger = new OIRS_Audit_Logger();
    foreach ( $folios_temporales as $folio_limpiar ) {
        $wpdb->delete( $tabla_folios, array( 'id_folio' => $folio_limpiar ), array( '%s' ) );
        $ruta_json = $logger->obtener_ruta_archivo( $folio_limpiar );
        if ( is_file( $ruta_json ) ) {
            unlink( $ruta_json );
        }
    }

    foreach ( $cookie_jars as $jar ) {
        if ( is_file( $jar ) ) {
            unlink( $jar );
        }
    }

    $restantes = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tabla_folios}`" );
    echo "\n[LIMPIEZA] Folios temporales eliminados: " . count( $folios_temporales ) . " | Folios actuales en BD: {$restantes}\n";
}

echo "\n=== RESUMEN SUITE HTTP: " . ( 0 === $fallos ? 'TODOS LOS CASOS APROBADOS (0 fallos)' : "{$fallos} FALLO(S) DETECTADOS" ) . " ===\n";
exit( 0 === $fallos ? 0 : 1 );

<?php
/**
 * Script CLI de verificación de integridad relacional InnoDB en MySQL/MariaDB.
 *
 * Uso: php tests/verify_db_integrity.php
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

global $wpdb;

$prefijo         = $wpdb->prefix;
$tabla_cesfam    = $prefijo . 'oirs_cesfam';
$tabla_folios    = $prefijo . 'oirs_folios';
$tabla_encuestas = $prefijo . 'oirs_encuestas';
$tablas          = array( $tabla_cesfam, $tabla_folios, $tabla_encuestas );
$fallos          = 0;

/* Obtiene el código numérico de error del último comando MySQL. */
function oirs_obtener_mysql_errno( $wpdb_instancia ): int {
    if ( isset( $wpdb_instancia->dbh ) && $wpdb_instancia->dbh instanceof mysqli ) {
        return (int) mysqli_errno( $wpdb_instancia->dbh );
    }
    return 0;
}

echo "=== VERIFICACION DE INTEGRIDAD DE BASE DE DATOS OIRS DIGITAL ===\n\n";

/* 1. Verificar existencia y motor InnoDB de las 3 tablas. */
echo "[1] Tablas y Motor InnoDB:\n";
foreach ( $tablas as $tabla ) {
    $estado = $wpdb->get_row(
        $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $tabla )
    );
    if ( null === $estado || 'InnoDB' !== $estado->Engine ) {
        $motor = ( null !== $estado ) ? (string) $estado->Engine : 'NO_EXISTE';
        echo "  [FAIL] {$tabla} -> Engine={$motor}\n";
        $fallos++;
    } else {
        echo "  [OK]   {$tabla} -> Engine={$estado->Engine}, Collation={$estado->Collation}\n";
    }
}

/* 2. Verificar claves foráneas activas en INFORMATION_SCHEMA. */
echo "\n[2] Claves Foráneas Activas (INFORMATION_SCHEMA.KEY_COLUMN_USAGE):\n";
$fks_esperadas = array(
    'fk_oirs_folios_cesfam'    => $tabla_folios,
    'fk_oirs_encuestas_cesfam' => $tabla_encuestas,
);

$fks_encontradas = $wpdb->get_results(
    $wpdb->prepare(
        'SELECT kcu.CONSTRAINT_NAME, kcu.TABLE_NAME, kcu.COLUMN_NAME,
                kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME,
                rc.DELETE_RULE, rc.UPDATE_RULE
         FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
         INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
             ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
            AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
            AND rc.TABLE_NAME = kcu.TABLE_NAME
         WHERE kcu.TABLE_SCHEMA = DATABASE()
           AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
           AND kcu.TABLE_NAME IN (%s, %s)',
        $tabla_folios,
        $tabla_encuestas
    )
);

$mapa_fks = array();
if ( is_array( $fks_encontradas ) ) {
    foreach ( $fks_encontradas as $fk ) {
        $mapa_fks[ $fk->CONSTRAINT_NAME ] = $fk;
    }
}

foreach ( $fks_esperadas as $nombre_fk => $tabla_fk ) {
    if ( isset( $mapa_fks[ $nombre_fk ] ) ) {
        $fk = $mapa_fks[ $nombre_fk ];
        echo "  [OK]   {$fk->CONSTRAINT_NAME}: {$fk->TABLE_NAME}.{$fk->COLUMN_NAME} -> {$fk->REFERENCED_TABLE_NAME}.{$fk->REFERENCED_COLUMN_NAME} (ON DELETE {$fk->DELETE_RULE}, ON UPDATE {$fk->UPDATE_RULE})\n";
    } else {
        echo "  [FAIL] No se encontró {$nombre_fk} en {$tabla_fk}\n";
        $fallos++;
    }
}

/* 3. Listado de índices (SHOW INDEX). */
echo "\n[3] Índices Definidos (SHOW INDEX):\n";
foreach ( $tablas as $tabla ) {
    $indices = $wpdb->get_results( "SHOW INDEX FROM `{$tabla}`" );
    $resumen = array();
    if ( is_array( $indices ) ) {
        foreach ( $indices as $idx ) {
            $resumen[ $idx->Key_name ][] = $idx->Column_name;
        }
    }
    foreach ( $resumen as $clave => $columnas ) {
        echo "  [OK]   {$tabla}.{$clave} (" . implode( ', ', $columnas ) . ")\n";
    }
}

/* Obtiene el ID real del primer CESFAM sembrado para las pruebas relacionales. */
$id_cesfam_1 = (int) $wpdb->get_var( "SELECT id_cesfam FROM `{$tabla_cesfam}` ORDER BY id_cesfam ASC LIMIT 1" );
if ( $id_cesfam_1 <= 0 ) {
    echo "\n[FAIL] No existen registros en {$tabla_cesfam}. Active el plugin primero.\n";
    exit( 1 );
}

$wpdb->suppress_errors( true );

/* 4. Prueba negativa NOT NULL (motivo = NULL). */
echo "\n[4] Prueba de Rechazo NOT NULL (motivo = NULL):\n";
$wpdb->last_error = '';
$res_null         = $wpdb->query(
    $wpdb->prepare(
        "INSERT INTO `{$tabla_folios}` (id_folio, id_cesfam, nombre_ciudadano, tipo_solicitud, motivo)
         VALUES (%s, %d, %s, %s, NULL)",
        'OIRS-TEST-NULL',
        $id_cesfam_1,
        'Prueba Restricción Null',
        'Reclamo'
    )
);
$errno_null = oirs_obtener_mysql_errno( $wpdb );
if ( false === $res_null ) {
    echo "  [OK]   Rechazo confirmado (MySQL errno {$errno_null}): {$wpdb->last_error}\n";
} else {
    $wpdb->delete( $tabla_folios, array( 'id_folio' => 'OIRS-TEST-NULL' ), array( '%s' ) );
    echo "  [FAIL] Se permitió insertar motivo = NULL.\n";
    $fallos++;
}

/* 5. Prueba negativa FOREIGN KEY (id_cesfam = 99999 inexistente -> MySQL 1452). */
echo "\n[5] Prueba de Rechazo FOREIGN KEY (id_cesfam = 99999):\n";
$wpdb->last_error = '';
$res_fk           = $wpdb->query(
    $wpdb->prepare(
        "INSERT INTO `{$tabla_folios}` (id_folio, id_cesfam, nombre_ciudadano, tipo_solicitud, motivo)
         VALUES (%s, %d, %s, %s, %s)",
        'OIRS-TEST-FK99',
        99999,
        'Prueba FK Inválida',
        'Consulta',
        'Debe fallar por integridad referencial.'
    )
);
$errno_fk = oirs_obtener_mysql_errno( $wpdb );
if ( false === $res_fk && 1452 === $errno_fk ) {
    echo "  [OK]   Rechazo FK confirmado (MySQL errno {$errno_fk}): {$wpdb->last_error}\n";
} else {
    $wpdb->delete( $tabla_folios, array( 'id_folio' => 'OIRS-TEST-FK99' ), array( '%s' ) );
    echo "  [FAIL] Esperado errno 1452, obtenido errno={$errno_fk}, error={$wpdb->last_error}\n";
    $fallos++;
}

/* 6. Prueba negativa ON DELETE RESTRICT (eliminar CESFAM 1 con folios asociados -> MySQL 1451). */
echo "\n[6] Prueba de Rechazo ON DELETE RESTRICT (eliminar CESFAM #{$id_cesfam_1}):\n";
$wpdb->last_error = '';
$res_del          = $wpdb->query(
    $wpdb->prepare(
        "DELETE FROM `{$tabla_cesfam}` WHERE id_cesfam = %d",
        $id_cesfam_1
    )
);
$errno_del = oirs_obtener_mysql_errno( $wpdb );
if ( false === $res_del && 1451 === $errno_del ) {
    echo "  [OK]   Bloqueo ON DELETE RESTRICT confirmado (MySQL errno {$errno_del}): {$wpdb->last_error}\n";
} else {
    echo "  [FAIL] Esperado errno 1451, obtenido errno={$errno_del}, error={$wpdb->last_error}\n";
    $fallos++;
}

/* 7. Prueba de escritura, lectura y borrado limpio de registro temporal OIRS-TEST-DB01. */
echo "\n[7] Prueba de Persistencia Relacional (INSERT / SELECT / DELETE OIRS-TEST-DB01):\n";
$folio_tmp = 'OIRS-TEST-DB01';
try {
    $wpdb->delete( $tabla_folios, array( 'id_folio' => $folio_tmp ), array( '%s' ) );

    $ins = $wpdb->insert(
        $tabla_folios,
        array(
            'id_folio'         => $folio_tmp,
            'id_cesfam'        => $id_cesfam_1,
            'nombre_ciudadano' => 'Registro Temporal Integridad',
            'tipo_solicitud'   => 'Consulta',
            'motivo'           => 'Validación de escritura y lectura real en InnoDB.',
            'estado'           => 'Ingresado',
        ),
        array( '%s', '%d', '%s', '%s', '%s', '%s' )
    );

    $leido = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id_folio, id_cesfam, estado FROM `{$tabla_folios}` WHERE id_folio = %s LIMIT 1",
            $folio_tmp
        )
    );

    if ( false !== $ins && null !== $leido && $folio_tmp === $leido->id_folio ) {
        echo "  [OK]   Insertado y leído correctamente: {$leido->id_folio} (id_cesfam={$leido->id_cesfam}, estado={$leido->estado})\n";
    } else {
        echo "  [FAIL] Error en ciclo INSERT/SELECT: {$wpdb->last_error}\n";
        $fallos++;
    }
} finally {
    $borrado = $wpdb->delete( $tabla_folios, array( 'id_folio' => $folio_tmp ), array( '%s' ) );
    echo "  [OK]   Limpieza ejecutada (filas eliminadas: " . (int) $borrado . ")\n";
}

$wpdb->suppress_errors( false );

echo "\n=== RESUMEN: " . ( 0 === $fallos ? 'TODAS LAS VERIFICACIONES APROBADAS (0 fallos)' : "{$fallos} FALLO(S) DETECTADOS" ) . " ===\n";
exit( 0 === $fallos ? 0 : 1 );

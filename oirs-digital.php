<?php
/**
 * Plugin Name: OIRS Digital - Salud Padre Las Casas
 * Description: Módulo OIRS Digital para el Departamento de Salud Municipal de Padre Las Casas.
 * Version: 1.0.0
 * Author: José González y Daniela Uribe
 * Requires at least: 6.0
 * Requires PHP: 8.2
 * Text Domain: oirs-digital
 */

/* Bloquea el acceso directo al archivo fuera del ciclo de ejecución de WordPress. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* Constantes principales de versión y rutas del plugin. */
define( 'OIRS_DIGITAL_VERSION', '1.0.0' );
define( 'OIRS_DIGITAL_FILE', __FILE__ );
define( 'OIRS_DIGITAL_PATH', plugin_dir_path( __FILE__ ) );
define( 'OIRS_DIGITAL_URL', plugin_dir_url( __FILE__ ) );
define( 'OIRS_DIGITAL_STORAGE_PATH', OIRS_DIGITAL_PATH . 'storage/logs/' );

/* Marca el estado de activación para mostrar un aviso limpio al administrador. */
function oirs_digital_activate() {
    set_transient( 'oirs_digital_activated_notice', true, 60 );
}
register_activation_hook( OIRS_DIGITAL_FILE, 'oirs_digital_activate' );

/* Punto de entrada base del plugin sin lógica de base de datos ni API aún. */
function oirs_digital_bootstrap() {
    add_action( 'admin_notices', 'oirs_digital_admin_notice' );
}
add_action( 'plugins_loaded', 'oirs_digital_bootstrap' );

/* Muestra un aviso informativo en el administrador tras activar el plugin. */
function oirs_digital_admin_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( ! get_transient( 'oirs_digital_activated_notice' ) ) {
        return;
    }

    delete_transient( 'oirs_digital_activated_notice' );

    printf(
        '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
        esc_html(
            sprintf(
                'OIRS Digital - Salud Padre Las Casas (v%s) activado correctamente. Estructura base inicializada.',
                OIRS_DIGITAL_VERSION
            )
        )
    );
}

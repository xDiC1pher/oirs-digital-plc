<?php
/**
 * Plugin Name: OIRS Digital - Salud Padre Las Casas
 * Description: Módulo OIRS Digital para el Departamento de Salud Municipal de Padre Las Casas.
 * Version: 2.0.0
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
define( 'OIRS_DIGITAL_VERSION', '2.0.0' );
define( 'OIRS_DIGITAL_FILE', __FILE__ );
define( 'OIRS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OIRS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OIRS_DIGITAL_PATH', OIRS_PLUGIN_DIR );
define( 'OIRS_DIGITAL_URL', OIRS_PLUGIN_URL );
define( 'OIRS_DIGITAL_STORAGE_PATH', OIRS_PLUGIN_DIR . 'storage/logs/' );

/* Oculta la barra superior de WordPress en todo el frontend. */
add_filter( 'show_admin_bar', '__return_false' );

/* Carga de componentes de persistencia, auditoría, lógica pura, REST API y vistas. */
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-audit-logger.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-database.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-services.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-rest-controller.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-shortcodes.php';

/* Inicializa esquema InnoDB, roles RBAC, datos semilla y páginas operativas al activar el plugin. */
function oirs_digital_activate() {
    $database = new OIRS_Database();
    $database->instalar();
    $database->registrar_roles();
    $database->sembrar_datos_demo();
    $database->migrar_meta_cesfam();

    OIRS_Shortcodes::crear_paginas_demo();

    update_option( 'oirs_digital_db_version', OIRS_DIGITAL_VERSION );
    set_transient( 'oirs_digital_activated_notice', true, 60 );
}
register_activation_hook( __FILE__, 'oirs_digital_activate' );

/* Garantiza de forma idempotente páginas v2.0 y migración de metadatos al actualizar versión. */
function oirs_digital_verificar_actualizacion() {
    $version_guardada = (string) get_option( 'oirs_digital_db_version', '' );
    if ( OIRS_DIGITAL_VERSION === $version_guardada ) {
        return;
    }

    $database = new OIRS_Database();
    $database->registrar_roles();
    $database->migrar_meta_cesfam();

    OIRS_Shortcodes::crear_paginas_demo();

    update_option( 'oirs_digital_db_version', OIRS_DIGITAL_VERSION );
}
add_action( 'init', 'oirs_digital_verificar_actualizacion', 20 );

/* Bloquea el acceso a wp-admin (excepto AJAX y REST) para roles operativos OIRS. */
function oirs_digital_bloquear_wp_admin() {
    if ( ! is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return;
    }

    if ( current_user_can( 'manage_options' ) ) {
        return;
    }

    $usuario = wp_get_current_user();
    if ( ! ( $usuario instanceof WP_User ) || empty( $usuario->roles ) ) {
        return;
    }

    $roles_restringidos = array( 'oirs_encargado_cesfam', 'oirs_encargado_depto' );
    if ( ! empty( array_intersect( $roles_restringidos, (array) $usuario->roles ) ) ) {
        $pagina_bandeja = get_page_by_path( 'oirs-bandeja', OBJECT, 'page' );
        $destino        = ( null !== $pagina_bandeja )
            ? (string) get_permalink( $pagina_bandeja )
            : home_url( '/oirs-bandeja/' );

        wp_safe_redirect( $destino );
        exit;
    }
}
add_action( 'admin_init', 'oirs_digital_bloquear_wp_admin' );

/* Registra los endpoints REST del módulo en /wp-json/oirs/v1/. */
function oirs_digital_register_rest_routes() {
    $rest_controller = new OIRS_REST_Controller();
    $rest_controller->registrar_rutas();
}
add_action( 'rest_api_init', 'oirs_digital_register_rest_routes' );

/* Punto de entrada principal del plugin: inicializa vistas/shortcodes y aviso administrativo. */
function oirs_digital_bootstrap() {
    $shortcodes = new OIRS_Shortcodes();
    $shortcodes->registrar();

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
                'OIRS Digital - Salud Padre Las Casas (v%s) activado correctamente. Tablas, roles, datos iniciales, API REST y páginas operativas listos.',
                OIRS_DIGITAL_VERSION
            )
        )
    );
}

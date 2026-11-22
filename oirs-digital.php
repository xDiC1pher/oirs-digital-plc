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
define( 'OIRS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OIRS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OIRS_DIGITAL_PATH', OIRS_PLUGIN_DIR );
define( 'OIRS_DIGITAL_URL', OIRS_PLUGIN_URL );
define( 'OIRS_DIGITAL_STORAGE_PATH', OIRS_PLUGIN_DIR . 'storage/logs/' );

/* Carga de componentes de persistencia, auditoría, lógica pura, REST API y vistas. */
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-audit-logger.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-database.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-services.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-rest-controller.php';
require_once OIRS_PLUGIN_DIR . 'includes/class-oirs-shortcodes.php';

/* Inicializa esquema InnoDB, roles RBAC, datos semilla y páginas demo al activar el plugin. */
function oirs_digital_activate() {
    $database = new OIRS_Database();
    $database->instalar();
    $database->registrar_roles();
    $database->sembrar_datos_demo();

    OIRS_Shortcodes::crear_paginas_demo();

    set_transient( 'oirs_digital_activated_notice', true, 60 );
}
register_activation_hook( __FILE__, 'oirs_digital_activate' );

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

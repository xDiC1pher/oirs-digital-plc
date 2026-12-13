<?php
/* Funciones principales del tema institucional Salud Padre Las Casas */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* Configuracion base del tema */
function salud_plc_setup(): void {
    add_theme_support( 'title-tag' );
    add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
}
add_action( 'after_setup_theme', 'salud_plc_setup' );

/* Oculta metadatos de version de WordPress en el documento HTML */
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'rsd_link' );

/* Encolado local de estilos y scripts con invalidacion automatica por filemtime */
function salud_plc_enqueue_assets(): void {
    $css_path = get_stylesheet_directory() . '/style.css';
    $js_path  = get_template_directory() . '/assets/js/theme.js';

    wp_enqueue_style(
        'salud-plc-theme-style',
        get_stylesheet_uri(),
        array(),
        file_exists( $css_path ) ? (string) filemtime( $css_path ) : '1.0.0'
    );

    wp_enqueue_script(
        'salud-plc-theme-js',
        get_template_directory_uri() . '/assets/js/theme.js',
        array(),
        file_exists( $js_path ) ? (string) filemtime( $js_path ) : '1.0.0',
        true
    );
}
add_action( 'wp_enqueue_scripts', 'salud_plc_enqueue_assets' );

/* Agrega clase base del tema al elemento body */
function salud_plc_body_classes( array $classes ): array {
    $classes[] = 'plc-body';
    return $classes;
}
add_filter( 'body_class', 'salud_plc_body_classes' );

/* Determina si la vista actual corresponde a una pagina operativa del plugin OIRS */
function salud_plc_es_pagina_oirs(): bool {
    if ( ! is_page() ) {
        return false;
    }

    $post = get_queried_object();
    if ( ! ( $post instanceof WP_Post ) ) {
        return false;
    }

    return str_starts_with( (string) $post->post_name, 'oirs-' );
}

/* Obtiene el catalogo vigente de los 4 establecimientos desde wp_oirs_cesfam */
function salud_plc_obtener_cesfam(): array {
    global $wpdb;

    $tabla = $wpdb->prefix . 'oirs_cesfam';
    $existe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) );

    if ( $existe === $tabla ) {
        $filas = $wpdb->get_results(
            "SELECT id_cesfam, nombre, direccion FROM `{$tabla}` ORDER BY id_cesfam ASC",
            ARRAY_A
        );

        if ( is_array( $filas ) && ! empty( $filas ) ) {
            return $filas;
        }
    }

    return array(
        array( 'id_cesfam' => 1, 'nombre' => 'CESFAM Padre Las Casas', 'direccion' => 'Av. Guido Beck de Ramberga 1050, Padre Las Casas' ),
        array( 'id_cesfam' => 2, 'nombre' => 'CESFAM Pulmahue', 'direccion' => 'Av. Pulmahue 1420, Padre Las Casas' ),
        array( 'id_cesfam' => 3, 'nombre' => 'CESFAM Conunhueno', 'direccion' => 'Calle Conunhueno 580, Padre Las Casas' ),
        array( 'id_cesfam' => 4, 'nombre' => 'CESFAM Barroso', 'direccion' => 'Av. Barroso 890, Padre Las Casas' ),
    );
}

/* Crea de forma idempotente las 5 paginas publicas y configura la portada institucional */
function salud_plc_crear_paginas_portal( bool $forzar = false ): void {
    $version_actual = '1.0.0';

    if ( ! $forzar && get_option( 'salud_plc_portal_pages_v' ) === $version_actual ) {
        return;
    }

    $paginas = array(
        'inicio'           => 'Inicio — Departamento de Salud Municipal',
        'quienes-somos'    => 'Quiénes Somos y Modelo de Salud',
        'establecimientos' => 'Red de Establecimientos',
        'prestaciones'     => 'Prestaciones y Programas',
        'centro-oirs'      => 'Centro OIRS Digital',
    );

    $id_inicio = 0;

    foreach ( $paginas as $slug => $titulo ) {
        $existente = get_page_by_path( $slug );

        if ( $existente instanceof WP_Post ) {
            $pagina_id = (int) $existente->ID;
            if ( 'publish' !== $existente->post_status ) {
                wp_update_post(
                    array(
                        'ID'          => $pagina_id,
                        'post_status' => 'publish',
                    )
                );
            }
        } else {
            $pagina_id = (int) wp_insert_post(
                array(
                    'post_title'   => $titulo,
                    'post_name'    => $slug,
                    'post_content' => '',
                    'post_status'  => 'publish',
                    'post_type'    => 'page',
                )
            );
        }

        if ( 'inicio' === $slug && $pagina_id > 0 ) {
            $id_inicio = $pagina_id;
        }
    }

    if ( $id_inicio > 0 ) {
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', $id_inicio );
    }

    update_option( 'salud_plc_portal_pages_v', $version_actual );
}

/* Ejecuta inicializacion al activar el tema */
function salud_plc_al_activar_tema(): void {
    salud_plc_crear_paginas_portal( true );
    flush_rewrite_rules();
}
add_action( 'after_switch_theme', 'salud_plc_al_activar_tema' );

/* Garantiza la existencia de las paginas del portal al inicializar */
function salud_plc_verificar_paginas(): void {
    salud_plc_crear_paginas_portal( false );
}
add_action( 'init', 'salud_plc_verificar_paginas' );
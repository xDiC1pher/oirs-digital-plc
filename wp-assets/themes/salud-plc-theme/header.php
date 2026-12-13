<?php
/* Cabecera institucional del Departamento de Salud Municipal de Padre Las Casas */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$slug_actual = '';
if ( is_page() ) {
    $obj_actual = get_queried_object();
    if ( $obj_actual instanceof WP_Post ) {
        $slug_actual = (string) $obj_actual->post_name;
    }
}

$esta_conectado = is_user_logged_in();
$url_acceso     = $esta_conectado ? home_url( '/oirs-bandeja/' ) : home_url( '/oirs-acceso/' );
$texto_acceso   = $esta_conectado ? 'Panel Interno OIRS' : 'Acceso Funcionarios';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<div class="plc-topbar">
    <div class="plc-container plc-topbar-inner">
        <div class="plc-topbar-info">
            <span>Ilustre Municipalidad de Padre Las Casas · Departamento de Salud</span>
            <span>Salud Responde: 600 360 7777</span>
        </div>
        <a class="plc-topbar-link" href="<?php echo esc_url( $url_acceso ); ?>">
            <?php echo esc_html( $texto_acceso ); ?>
        </a>
    </div>
</div>

<header class="plc-header">
    <div class="plc-container plc-header-inner">
        <a class="plc-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
            <span class="plc-brand-badge" aria-hidden="true">+</span>
            <span class="plc-brand-text">
                <span class="plc-brand-title">Salud Padre Las Casas</span>
                <span class="plc-brand-sub">Departamento de Salud Municipal</span>
            </span>
        </a>

        <button
            type="button"
            id="plc-menu-toggle"
            class="plc-menu-toggle"
            aria-controls="plc-nav-menu"
            aria-expanded="false"
        >
            Menú
        </button>

        <nav id="plc-nav-menu" class="plc-nav" aria-label="Navegación principal">
            <a class="plc-nav-link <?php echo is_front_page() ? 'is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/' ) ); ?>">Inicio</a>
            <a class="plc-nav-link <?php echo ( 'quienes-somos' === $slug_actual ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/quienes-somos/' ) ); ?>">Quiénes Somos</a>
            <a class="plc-nav-link <?php echo ( 'establecimientos' === $slug_actual ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/establecimientos/' ) ); ?>">Establecimientos</a>
            <a class="plc-nav-link <?php echo ( 'prestaciones' === $slug_actual ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/prestaciones/' ) ); ?>">Prestaciones</a>
            <a class="plc-nav-link <?php echo ( 'centro-oirs' === $slug_actual ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/centro-oirs/' ) ); ?>">Centro OIRS</a>
            <a class="plc-nav-cta" href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar Solicitud</a>
        </nav>
    </div>
</header>
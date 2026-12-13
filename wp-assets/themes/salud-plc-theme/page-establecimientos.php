<?php
/* Pagina de Red de Establecimientos alimentada dinamicamente desde wp_oirs_cesfam */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
$establecimientos = salud_plc_obtener_cesfam();

$detalles_locales = array(
    1 => array(
        'horario'   => 'Lunes a Viernes 08:00 a 17:00 h (Extensión horaria hasta 20:00 h)',
        'cobertura' => 'Sector Centro y eje Guido Beck de Ramberga',
        'servicios' => 'Medicina general, odontología, farmacia, vacunatorio y oficina OIRS presencial.',
    ),
    2 => array(
        'horario'   => 'Lunes a Viernes 08:00 a 17:00 h (Extensión horaria hasta 20:00 h)',
        'cobertura' => 'Macrosector Pulmahue y sectores aledaños',
        'servicios' => 'Equipos de cabecera familiar, programa cardiovascular, salud mental y OIRS.',
    ),
    3 => array(
        'horario'   => 'Lunes a Viernes 08:00 a 17:00 h',
        'cobertura' => 'Sector Conunhueno y área sur de la comuna',
        'servicios' => 'Control niño sano, salud de la mujer, curaciones, rehabilitación y OIRS.',
    ),
    4 => array(
        'horario'   => 'Lunes a Viernes 08:00 a 17:00 h',
        'cobertura' => 'Sector Barroso y comunidades vecinas',
        'servicios' => 'Atención médica, enfermería, nutrición, entrega PNAC/PACAM y OIRS.',
    ),
);
?>
<main class="plc-main">
    <section class="plc-page-banner">
        <div class="plc-container">
            <h1>Red de Establecimientos de Salud</h1>
            <p>Directorio oficial de los Centros de Salud Familiar (CESFAM) administrados por el Departamento de Salud Municipal de Padre Las Casas.</p>
        </div>
    </section>

    <section class="plc-section">
        <div class="plc-container">
            <div class="plc-grid-2">
                <?php foreach ( $establecimientos as $item ) : ?>
                    <?php
                    $id_cesfam = (int) $item['id_cesfam'];
                    $extra     = isset( $detalles_locales[ $id_cesfam ] ) ? $detalles_locales[ $id_cesfam ] : array(
                        'horario'   => 'Lunes a Viernes 08:00 a 17:00 h',
                        'cobertura' => 'Comuna de Padre Las Casas',
                        'servicios' => 'Atención Primaria de Salud integral y oficina OIRS.',
                    );
                    ?>
                    <article class="plc-card">
                        <span class="plc-tag">Establecimiento Activo · ID <?php echo esc_html( (string) $id_cesfam ); ?></span>
                        <h3><?php echo esc_html( (string) $item['nombre'] ); ?></h3>
                        <p><?php echo esc_html( $extra['servicios'] ); ?></p>
                        <ul class="plc-meta-list">
                            <li><strong>Dirección:</strong> <?php echo esc_html( (string) $item['direccion'] ); ?></li>
                            <li><strong>Sector:</strong> <?php echo esc_html( $extra['cobertura'] ); ?></li>
                            <li><strong>Horario:</strong> <?php echo esc_html( $extra['horario'] ); ?></li>
                        </ul>
                        <div class="plc-btn-row" style="margin-top: 10px;">
                            <a class="plc-btn plc-btn-outline" href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar OIRS para este recinto</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</main>
<?php
get_footer();
<?php
/* Pie de pagina institucional sin creditos ni referencias a WordPress */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$anio = gmdate( 'Y' );
?>
<footer class="plc-footer">
    <div class="plc-container">
        <div class="plc-footer-grid">
            <div>
                <h3>Departamento de Salud Municipal</h3>
                <p>Ilustre Municipalidad de Padre Las Casas, Región de La Araucanía. Red de Atención Primaria de Salud comprometida con el acceso oportuno, el trato digno y la participación ciudadana.</p>
                <p>Horario administrativo: Lunes a Jueves 08:00 a 17:00 h · Viernes 08:00 a 16:00 h.</p>
            </div>

            <div>
                <h3>Portal Institucional</h3>
                <ul class="plc-footer-links">
                    <li><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Inicio</a></li>
                    <li><a href="<?php echo esc_url( home_url( '/quienes-somos/' ) ); ?>">Quiénes Somos y Modelo MAIS</a></li>
                    <li><a href="<?php echo esc_url( home_url( '/establecimientos/' ) ); ?>">Red de Establecimientos</a></li>
                    <li><a href="<?php echo esc_url( home_url( '/prestaciones/' ) ); ?>">Prestaciones y Programas</a></li>
                    <li><a href="<?php echo esc_url( home_url( '/centro-oirs/' ) ); ?>">Centro OIRS (Ley N.º 20.584)</a></li>
                </ul>
            </div>

            <div>
                <h3>Plataforma OIRS Digital</h3>
                <ul class="plc-footer-links">
                    <li><a href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar Reclamo, Sugerencia o Consulta</a></li>
                    <li><a href="<?php echo esc_url( home_url( '/oirs-encuesta/' ) ); ?>">Encuesta Anónima de Satisfacción</a></li>
                    <li><a href="<?php echo esc_url( home_url( '/oirs-acceso/' ) ); ?>">Acceso Funcionarios OIRS</a></li>
                </ul>
            </div>
        </div>

        <div class="plc-footer-bottom">
            <span>&copy; <?php echo esc_html( $anio ); ?> Departamento de Salud Municipal de Padre Las Casas.</span>
            <span>Atención Primaria de Salud · Ley N.º 20.584 de Derechos y Deberes de los Pacientes</span>
        </div>
    </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
<?php
/* Portada institucional del Departamento de Salud Municipal de Padre Las Casas */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
$establecimientos = salud_plc_obtener_cesfam();
?>
<main class="plc-main">
    <section class="plc-hero">
        <div class="plc-container plc-hero-grid">
            <div>
                <span class="plc-eyebrow">Atención Primaria de Salud · Padre Las Casas</span>
                <h1>Salud pública cercana, transparente y al servicio de la comunidad</h1>
                <p>Acceda a la red comunal de establecimientos CESFAM, conozca las prestaciones vigentes y gestione sus reclamos, sugerencias, consultas o felicitaciones en línea mediante nuestra plataforma OIRS Digital.</p>
                <div class="plc-btn-row">
                    <a class="plc-btn plc-btn-light" href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar Solicitud OIRS</a>
                    <a class="plc-btn plc-btn-outline-light" href="<?php echo esc_url( home_url( '/oirs-encuesta/' ) ); ?>">Evaluar Atención</a>
                </div>
            </div>

            <aside class="plc-hero-card">
                <h2>Garantías OIRS · Ley N.º 20.584</h2>
                <ul class="plc-hero-list">
                    <li><span class="plc-check">&#10003;</span><span>Comprobante inmediato con número de folio trazable.</span></li>
                    <li><span class="plc-check">&#10003;</span><span>Plazo legal máximo de respuesta de 15 días hábiles.</span></li>
                    <li><span class="plc-check">&#10003;</span><span>Resguardo de confidencialidad y opción de encuesta anónima.</span></li>
                    <li><span class="plc-check">&#10003;</span><span>Derivación directa al CESFAM correspondiente en la comuna.</span></li>
                </ul>
            </aside>
        </div>
    </section>

    <section class="plc-section">
        <div class="plc-container">
            <div class="plc-section-head">
                <h2>Accesos Rápidos Ciudadanos</h2>
                <p>Gestione sus requerimientos y consulte información esencial de nuestra red comunal.</p>
            </div>

            <div class="plc-grid-3">
                <article class="plc-card">
                    <span class="plc-tag">Trámite en Línea</span>
                    <h3>Formulario OIRS Digital</h3>
                    <p>Registre reclamos, sugerencias, consultas o felicitaciones con asignación automática de folio y seguimiento normativo.</p>
                    <div class="plc-btn-row">
                        <a class="plc-btn plc-btn-primary" href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar Solicitud</a>
                    </div>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Participación</span>
                    <h3>Encuesta de Satisfacción</h3>
                    <p>Evalúe de forma anónima la calidad de atención recibida en nuestros centros de salud para apoyar la mejora continua.</p>
                    <div class="plc-btn-row">
                        <a class="plc-btn plc-btn-outline" href="<?php echo esc_url( home_url( '/oirs-encuesta/' ) ); ?>">Responder Encuesta</a>
                    </div>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Información Normativa</span>
                    <h3>Centro OIRS y Ley 20.584</h3>
                    <p>Conozca sus derechos y deberes como usuario de salud, los plazos de respuesta y los canales presenciales y digitales.</p>
                    <div class="plc-btn-row">
                        <a class="plc-btn plc-btn-outline" href="<?php echo esc_url( home_url( '/centro-oirs/' ) ); ?>">Ver Marco Legal</a>
                    </div>
                </article>
            </div>
        </div>
    </section>

    <section class="plc-section plc-section--white">
        <div class="plc-container">
            <div class="plc-section-head">
                <h2>Red Comunal de Establecimientos</h2>
                <p>Cuatro Centros de Salud Familiar (CESFAM) integrados en la plataforma comunal de gestión OIRS.</p>
            </div>

            <div class="plc-grid-4">
                <?php foreach ( $establecimientos as $item ) : ?>
                    <article class="plc-card">
                        <span class="plc-tag">CESFAM #<?php echo esc_html( (string) $item['id_cesfam'] ); ?></span>
                        <h3><?php echo esc_html( (string) $item['nombre'] ); ?></h3>
                        <p><?php echo esc_html( (string) $item['direccion'] ); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="plc-callout" style="margin-top: 28px;">
                <div>
                    <h3>¿Necesita conocer horarios, cartera de servicios o ubicación detallada?</h3>
                    <p>Revise la ficha operativa de cada establecimiento de Atención Primaria en Padre Las Casas.</p>
                </div>
                <a class="plc-btn plc-btn-primary" href="<?php echo esc_url( home_url( '/establecimientos/' ) ); ?>">Explorar Establecimientos</a>
            </div>
        </div>
    </section>
</main>
<?php
get_footer();
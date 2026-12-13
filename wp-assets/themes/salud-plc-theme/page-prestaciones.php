<?php
/* Pagina de Prestaciones y Programas de Atencion Primaria */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>
<main class="plc-main">
    <section class="plc-page-banner">
        <div class="plc-container">
            <h1>Prestaciones y Programas de Salud</h1>
            <p>Cartera de servicios de Atención Primaria disponibles de forma gratuita para usuarios inscritos en FONASA en Padre Las Casas.</p>
        </div>
    </section>

    <section class="plc-section">
        <div class="plc-container">
            <div class="plc-grid-3">
                <article class="plc-card">
                    <span class="plc-tag">Ciclo Vital</span>
                    <h3>Medicina General y Crónicos</h3>
                    <p>Consultas de morbilidad, control cardiovascular (hipertensión y diabetes), seguimiento respiratorio (ERA/IRA) y exámenes preventivos EMP/EMPAM.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Infancia y Familia</span>
                    <h3>Control Niño Sano y Chile Crece</h3>
                    <p>Evaluación del desarrollo psicomotor, control prenatal, apoyo a la lactancia materna y entrega de programas alimentarios PNAC y PACAM.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Salud Bucal</span>
                    <h3>Atención Odontológica</h3>
                    <p>Odontología preventiva y restauradora, urgencias dentales ambulatorias, programa Sembrando Sonrisas y garantías GES odontológicas.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Bienestar Integral</span>
                    <h3>Programa de Salud Mental</h3>
                    <p>Atención psicológica, intervención psicosocial comunitaria, acompañamiento familiar y talleres preventivos en coordinación con redes locales.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Prevención</span>
                    <h3>Vacunatorio y Procedimientos</h3>
                    <p>Inmunización del Programa Nacional de Inmunizaciones (PNI), campañas estacionales, curaciones avanzadas y toma de muestras.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Apoyo Clínico</span>
                    <h3>Farmacia y Rehabilitación</h3>
                    <p>Dispensación de medicamentos del arsenal farmacológico APS, kinesiología respiratoria y rehabilitación integral de base comunitaria.</p>
                </article>
            </div>

            <div class="plc-callout" style="margin-top: 28px;">
                <div>
                    <h3>¿Tiene consultas sobre una prestación o desea evaluar una atención?</h3>
                    <p>Utilice nuestros canales digitales OIRS para recibir orientación formal o compartir su experiencia.</p>
                </div>
                <div class="plc-btn-row">
                    <a class="plc-btn plc-btn-primary" href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar Consulta OIRS</a>
                    <a class="plc-btn plc-btn-outline" href="<?php echo esc_url( home_url( '/oirs-encuesta/' ) ); ?>">Encuesta de Satisfacción</a>
                </div>
            </div>
        </div>
    </section>
</main>
<?php
get_footer();
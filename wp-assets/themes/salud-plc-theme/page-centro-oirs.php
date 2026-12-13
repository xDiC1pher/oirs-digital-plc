<?php
/* Pagina Centro OIRS basada en la Ley N. 20.584 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>
<main class="plc-main">
    <section class="plc-page-banner">
        <div class="plc-container">
            <h1>Centro OIRS — Oficina de Información, Reclamos y Sugerencias</h1>
            <p>Canal oficial del Departamento de Salud de Padre Las Casas para ejercer los derechos establecidos en la Ley N.º 20.584 sobre Derechos y Deberes de las Personas en Salud.</p>
        </div>
    </section>

    <section class="plc-section">
        <div class="plc-container">
            <div class="plc-callout" style="margin-bottom: 28px;">
                <div>
                    <h3>Gestione su requerimiento en línea</h3>
                    <p>Reciba un número de folio inmediato y trazabilidad completa de su caso ante el establecimiento correspondiente.</p>
                </div>
                <div class="plc-btn-row">
                    <a class="plc-btn plc-btn-primary" href="<?php echo esc_url( home_url( '/oirs-solicitud/' ) ); ?>">Ingresar Solicitud RSC</a>
                    <a class="plc-btn plc-btn-outline" href="<?php echo esc_url( home_url( '/oirs-encuesta/' ) ); ?>">Responder Encuesta Anónima</a>
                </div>
            </div>

            <div class="plc-section-head">
                <h2>Tipos de Requerimientos Disponibles</h2>
                <p>Seleccione la categoría correspondiente al completar el formulario ciudadano.</p>
            </div>

            <div class="plc-grid-4">
                <article class="plc-card">
                    <span class="plc-tag">Plazo 15 días hábiles</span>
                    <h3>Reclamo</h3>
                    <p>Expresión formal de disconformidad ante una atención, procedimiento o vulneración de derechos en un establecimiento de la red.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Mejora Continua</span>
                    <h3>Sugerencia</h3>
                    <p>Propuesta constructiva orientada a optimizar los tiempos de espera, infraestructura, trato o procesos de atención primaria.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Orientación</span>
                    <h3>Consulta</h3>
                    <p>Solicitud de información específica sobre programas, inscripción, horarios, derivaciones o requisitos de atención.</p>
                </article>

                <article class="plc-card">
                    <span class="plc-tag">Reconocimiento</span>
                    <h3>Felicitación</h3>
                    <p>Manifestación de agradecimiento hacia funcionarios, equipos clínicos o establecimientos por una atención destacada.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="plc-section plc-section--white">
        <div class="plc-container">
            <div class="plc-grid-2">
                <article class="plc-card">
                    <h3>Plazos y Seguimiento Normativo (SLA)</h3>
                    <p>De acuerdo con la Ley N.º 20.584, todo requerimiento formal dispone de un plazo máximo de <strong>15 días hábiles</strong> para su respuesta escrita. Nuestro sistema monitorea alertas preventivas a partir del día hábil 12 para asegurar cumplimiento oportuno.</p>
                </article>

                <article class="plc-card">
                    <h3>Privacidad y Datos Opcionales</h3>
                    <p>Al ingresar una solicitud puede proporcionar o reservar su RUT y teléfono; no obstante, para realizar seguimiento formal y emitir respuesta certificada, se recomienda incluir un medio de contacto válido.</p>
                </article>
            </div>
        </div>
    </section>
</main>
<?php
get_footer();
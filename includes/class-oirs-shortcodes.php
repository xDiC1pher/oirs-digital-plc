<?php
/**
 * Registro de shortcodes operativos, encolado de assets con filemtime()
 * e instalación idempotente de páginas del módulo OIRS Digital v2.0.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OIRS_Shortcodes {

    /* Shortcodes del módulo para identificar vistas OIRS en body_class. */
    private const SHORTCODES_OIRS = array(
        'oirs_formulario_rsc',
        'oirs_encuesta_anonima',
        'oirs_bandeja_admin',
        'oirs_dashboard_depto',
        'oirs_login',
        'oirs_usuarios',
    );

    /* Definición de páginas operativas que se crean automáticamente al activar/actualizar el plugin. */
    private const PAGINAS_DEMO = array(
        'solicitud' => array(
            'slug'      => 'oirs-solicitud',
            'titulo'    => 'OIRS - Ingreso de Solicitud',
            'contenido' => '[oirs_formulario_rsc]',
        ),
        'encuesta'  => array(
            'slug'      => 'oirs-encuesta',
            'titulo'    => 'OIRS - Encuesta de Satisfacción',
            'contenido' => '[oirs_encuesta_anonima]',
        ),
        'bandeja'   => array(
            'slug'      => 'oirs-bandeja',
            'titulo'    => 'OIRS - Bandeja de Gestión',
            'contenido' => '[oirs_bandeja_admin]',
        ),
        'dashboard' => array(
            'slug'      => 'oirs-dashboard',
            'titulo'    => 'OIRS - Dashboard Departamental',
            'contenido' => '[oirs_dashboard_depto]',
        ),
        'acceso'    => array(
            'slug'      => 'oirs-acceso',
            'titulo'    => 'OIRS - Acceso Funcionarios',
            'contenido' => '[oirs_login]',
        ),
        'usuarios'  => array(
            'slug'      => 'oirs-usuarios',
            'titulo'    => 'OIRS - Gestión de Usuarios',
            'contenido' => '[oirs_usuarios]',
        ),
    );

    /**
     * Registra los seis shortcodes operativos y el encolado de estilos y scripts.
     *
     * @return void
     */
    public function registrar(): void {
        add_shortcode( 'oirs_formulario_rsc', array( $this, 'render_formulario_rsc' ) );
        add_shortcode( 'oirs_encuesta_anonima', array( $this, 'render_encuesta_anonima' ) );
        add_shortcode( 'oirs_bandeja_admin', array( $this, 'render_bandeja_admin' ) );
        add_shortcode( 'oirs_dashboard_depto', array( $this, 'render_dashboard_depto' ) );
        add_shortcode( 'oirs_login', array( $this, 'render_login' ) );
        add_shortcode( 'oirs_usuarios', array( $this, 'render_usuarios' ) );

        add_action( 'wp_enqueue_scripts', array( $this, 'encolar_assets' ) );
        add_filter( 'body_class', array( $this, 'agregar_body_class' ) );
    }

    /**
     * Añade la clase oirs-page-active al body únicamente en páginas que renderizan shortcodes OIRS.
     *
     * @param array<int, string> $classes Clases CSS actuales del elemento body.
     * @return array<int, string>
     */
    public function agregar_body_class( array $classes ): array {
        if ( ! is_singular() ) {
            return $classes;
        }

        $post = get_queried_object();
        if ( ! ( $post instanceof WP_Post ) ) {
            return $classes;
        }

        foreach ( self::SHORTCODES_OIRS as $shortcode ) {
            if ( has_shortcode( $post->post_content, $shortcode ) ) {
                if ( ! in_array( 'oirs-page-active', $classes, true ) ) {
                    $classes[] = 'oirs-page-active';
                }
                break;
            }
        }

        return $classes;
    }

    /**
     * Crea de forma idempotente las páginas publicadas de WordPress si no existen por slug.
     *
     * @return void
     */
    public static function crear_paginas_demo(): void {
        foreach ( self::PAGINAS_DEMO as $pagina ) {
            $existente = get_page_by_path( $pagina['slug'], OBJECT, 'page' );
            if ( null !== $existente ) {
                continue;
            }

            wp_insert_post(
                array(
                    'post_title'   => $pagina['titulo'],
                    'post_name'    => $pagina['slug'],
                    'post_content' => $pagina['contenido'],
                    'post_status'  => 'publish',
                    'post_type'    => 'page',
                )
            );
        }
    }

    /**
     * Encola los assets locales usando filemtime() e inyecta el objeto OIRS_CONFIG.
     *
     * @return void
     */
    public function encolar_assets(): void {
        $css_path = OIRS_PLUGIN_DIR . 'assets/css/oirs-styles.css';
        $js_path  = OIRS_PLUGIN_DIR . 'assets/js/oirs-app.js';
        $css_ver  = is_file( $css_path ) ? (string) filemtime( $css_path ) : OIRS_DIGITAL_VERSION;
        $js_ver   = is_file( $js_path ) ? (string) filemtime( $js_path ) : OIRS_DIGITAL_VERSION;

        wp_enqueue_style(
            'oirs-styles',
            OIRS_PLUGIN_URL . 'assets/css/oirs-styles.css',
            array(),
            $css_ver
        );

        wp_enqueue_script(
            'oirs-app',
            OIRS_PLUGIN_URL . 'assets/js/oirs-app.js',
            array(),
            $js_ver,
            true
        );

        $is_logged_in      = is_user_logged_in();
        $is_admin          = current_user_can( 'manage_options' );
        $can_manage_cesfam = current_user_can( 'oirs_gestionar_folios_cesfam' ) || $is_admin;
        $can_view_all      = current_user_can( 'oirs_ver_todos_folios' ) || $is_admin;
        $can_view_metrics  = current_user_can( 'oirs_ver_metricas_globales' ) || $is_admin;
        $user_cesfam_id    = $is_logged_in ? OIRS_Database::obtener_id_cesfam_usuario( get_current_user_id() ) : 0;

        wp_localize_script(
            'oirs-app',
            'OIRS_CONFIG',
            array(
                'restUrl'         => esc_url_raw( rest_url( 'oirs/v1/' ) ),
                'publicNonce'     => wp_create_nonce( 'oirs_public_form' ),
                'wpRestNonce'     => wp_create_nonce( 'wp_rest' ),
                'isLoggedIn'      => $is_logged_in,
                'isAdmin'         => $is_admin,
                'canManageCesfam' => $can_manage_cesfam,
                'canViewAll'      => $can_view_all,
                'canViewMetrics'  => $can_view_metrics,
                'userCesfamId'    => $user_cesfam_id,
                'currentUserId'   => $is_logged_in ? get_current_user_id() : 0,
                'urls'            => $this->obtener_urls_paginas(),
            )
        );
    }

    /**
     * Renderiza el shortcode [oirs_formulario_rsc].
     *
     * @return string HTML seguro del formulario ciudadano RSC.
     */
    public function render_formulario_rsc(): string {
        $cesfams = $this->obtener_cesfams_bd();

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="formulario-rsc">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( 'solicitud' ); ?>
            <?php echo $this->render_barra_sesion_interna(); ?>

            <section class="oirs-card">
                <div class="oirs-card-header">
                    <h2 class="oirs-title">Ingreso de Solicitud OIRS (RSC)</h2>
                    <p class="oirs-subtitle">Complete el formulario para registrar un reclamo, sugerencia, consulta o felicitación en los establecimientos de salud municipal.</p>
                </div>

                <form id="oirs-form-rsc" class="oirs-form" novalidate>
                    <div class="oirs-grid-2">
                        <div class="oirs-field">
                            <label for="oirs-rut">RUT <span class="oirs-optional">(Opcional)</span></label>
                            <input type="text" id="oirs-rut" name="rut_ciudadano" maxlength="12" placeholder="Ej. 12345678-9" autocomplete="off" />
                            <small class="oirs-help">Sin puntos y con guión</small>
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-nombre">Nombre Completo <span class="oirs-required">*</span></label>
                            <input type="text" id="oirs-nombre" name="nombre_ciudadano" maxlength="120" required placeholder="Ingrese su nombre completo o un seudónimo" />
                            <small class="oirs-help">Puede indicar su nombre o un seudónimo identificador.</small>
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-telefono">Teléfono <span class="oirs-optional">(Opcional)</span></label>
                            <input type="tel" id="oirs-telefono" name="telefono" maxlength="20" placeholder="Ej. +56 9 1234 5678" />
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-correo">Correo Electrónico <span class="oirs-optional">(Opcional)</span></label>
                            <input type="email" id="oirs-correo" name="correo" maxlength="120" placeholder="Ej. usuario@ejemplo.cl" />
                        </div>
                    </div>

                    <div class="oirs-info-box" role="note">
                        <strong>Aviso sobre opcionalidad y seguimiento:</strong>
                        El ingreso de RUT y teléfono es opcional. En caso de no proporcionar estos datos, su solicitud será registrada de forma anónima, pero no será posible realizar seguimiento al estado de su requerimiento ni emitir notificación de respuesta.
                    </div>

                    <div class="oirs-grid-2">
                        <div class="oirs-field">
                            <label for="oirs-cesfam">Establecimiento (CESFAM) <span class="oirs-required">*</span></label>
                            <select id="oirs-cesfam" name="id_cesfam" required data-oirs-cesfam-select="1">
                                <option value="">Seleccione un establecimiento...</option>
                                <?php foreach ( $cesfams as $cesfam ) : ?>
                                    <option value="<?php echo esc_attr( (string) $cesfam['id_cesfam'] ); ?>">
                                        <?php echo esc_html( $cesfam['nombre'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-tipo">Tipo de Solicitud <span class="oirs-required">*</span></label>
                            <select id="oirs-tipo" name="tipo_solicitud" required>
                                <option value="">Seleccione una categoría...</option>
                                <option value="Reclamo">Reclamo</option>
                                <option value="Sugerencia">Sugerencia</option>
                                <option value="Consulta">Consulta</option>
                                <option value="Felicitacion">Felicitación</option>
                            </select>
                        </div>
                    </div>

                    <div class="oirs-field">
                        <label for="oirs-motivo">Descripción de la situación <span class="oirs-required">*</span></label>
                        <textarea id="oirs-motivo" name="motivo" rows="5" required placeholder="Describa detalladamente los hechos, fecha aproximada y unidad de atención..."></textarea>
                    </div>

                    <div id="oirs-rsc-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                    <div class="oirs-actions">
                        <button type="button" id="oirs-rsc-limpiar" class="oirs-btn oirs-btn-secondary">Limpiar todo</button>
                        <button type="submit" id="oirs-rsc-enviar" class="oirs-btn oirs-btn-primary">Enviar Solicitud</button>
                    </div>
                </form>
            </section>

            <div id="oirs-modal-confirmacion" class="oirs-modal-backdrop oirs-hidden" role="dialog" aria-modal="true" aria-labelledby="oirs-modal-conf-titulo">
                <div class="oirs-modal oirs-modal-sm">
                    <div class="oirs-success-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="44" height="44" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </div>
                    <h3 id="oirs-modal-conf-titulo" class="oirs-modal-title">Su solicitud ha sido ingresada con éxito</h3>
                    <p class="oirs-modal-text">Conserve el siguiente número de folio como comprobante de registro:</p>
                    <div id="oirs-modal-folio" class="oirs-folio-highlight">OIRS-0000-0000</div>
                    <div id="oirs-modal-aviso-anonimo" class="oirs-warning-box oirs-hidden">
                        Esta solicitud fue registrada sin RUT ni teléfono de contacto, por lo que no será posible realizar seguimiento al estado ni emitir notificación de respuesta.
                    </div>
                    <div class="oirs-modal-actions">
                        <button type="button" id="oirs-modal-nueva" class="oirs-btn oirs-btn-primary">Volver al Inicio / Nueva Solicitud</button>
                    </div>
                </div>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza el shortcode [oirs_encuesta_anonima].
     *
     * @return string HTML seguro de la encuesta estrictamente anónima.
     */
    public function render_encuesta_anonima(): string {
        $cesfams = $this->obtener_cesfams_bd();

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="encuesta-anonima">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( 'encuesta' ); ?>
            <?php echo $this->render_barra_sesion_interna(); ?>

            <section class="oirs-card">
                <div class="oirs-card-header">
                    <h2 class="oirs-title">Encuesta Anónima de Satisfacción Usuaria</h2>
                    <p class="oirs-subtitle">Su opinión nos ayuda a mejorar la calidad de atención en la red de salud comunal. Esta encuesta no solicita ni almacena datos personales.</p>
                </div>

                <form id="oirs-form-encuesta" class="oirs-form" novalidate>
                    <div class="oirs-field">
                        <label for="oirs-enc-cesfam">Establecimiento visitado (CESFAM) <span class="oirs-required">*</span></label>
                        <select id="oirs-enc-cesfam" name="id_cesfam" required data-oirs-cesfam-select="1">
                            <option value="">Seleccione un establecimiento...</option>
                            <?php foreach ( $cesfams as $cesfam ) : ?>
                                <option value="<?php echo esc_attr( (string) $cesfam['id_cesfam'] ); ?>">
                                    <?php echo esc_html( $cesfam['nombre'] ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="oirs-field">
                        <label id="oirs-label-estrellas">¿Cómo califica la atención recibida? <span class="oirs-required">*</span></label>
                        <div class="oirs-stars-wrap" role="radiogroup" aria-labelledby="oirs-label-estrellas">
                            <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                                <button
                                    type="button"
                                    class="oirs-star-btn"
                                    data-star-value="<?php echo esc_attr( (string) $i ); ?>"
                                    aria-label="<?php echo esc_attr( sprintf( 'Calificar con %d de 5 estrellas', $i ) ); ?>"
                                    aria-checked="false"
                                    role="radio"
                                >&#9733;</button>
                            <?php endfor; ?>
                            <span id="oirs-stars-texto" class="oirs-stars-label">Seleccione de 1 a 5 estrellas</span>
                        </div>
                        <input type="hidden" id="oirs-enc-calificacion" name="calificacion" value="" />
                    </div>

                    <div class="oirs-field">
                        <span class="oirs-field-label">¿El tiempo de espera fue el adecuado? <span class="oirs-required">*</span></span>
                        <div class="oirs-radio-group">
                            <label class="oirs-radio-option">
                                <input type="radio" name="tiempo_espera_adecuado" value="1" />
                                <span>Sí, fue adecuado</span>
                            </label>
                            <label class="oirs-radio-option">
                                <input type="radio" name="tiempo_espera_adecuado" value="0" />
                                <span>No, fue prolongado</span>
                            </label>
                        </div>
                    </div>

                    <div class="oirs-field">
                        <label for="oirs-enc-comentario">Comentarios o sugerencias de mejora <span class="oirs-optional">(Opcional)</span></label>
                        <textarea id="oirs-enc-comentario" name="comentario" rows="4" placeholder="Comparta sus observaciones sobre la atención recibida..."></textarea>
                    </div>

                    <div class="oirs-info-box" role="note">
                        <strong>Privacidad garantizada:</strong> Para mantener el anonimato, evite incluir datos personales en sus comentarios.
                    </div>

                    <div id="oirs-enc-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                    <div class="oirs-actions">
                        <button type="button" id="oirs-enc-limpiar" class="oirs-btn oirs-btn-secondary">Limpiar todo</button>
                        <button type="submit" id="oirs-enc-enviar" class="oirs-btn oirs-btn-primary">Enviar Encuesta</button>
                    </div>
                </form>

                <div id="oirs-enc-exito" class="oirs-success-panel oirs-hidden" role="status" aria-live="polite">
                    <div class="oirs-success-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </div>
                    <h3>¡Gracias por responder la encuesta!</h3>
                    <p>Su evaluación anónima fue registrada exitosamente para el seguimiento de calidad del establecimiento.</p>
                    <button type="button" id="oirs-enc-otra" class="oirs-btn oirs-btn-primary">Responder nueva encuesta</button>
                </div>
            </section>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza el shortcode [oirs_bandeja_admin].
     *
     * @return string HTML seguro de la bandeja operativa y modal de detalle.
     */
    public function render_bandeja_admin(): string {
        $puede_ver_bandeja = is_user_logged_in() && (
            current_user_can( 'oirs_gestionar_folios_cesfam' ) ||
            current_user_can( 'oirs_ver_todos_folios' ) ||
            current_user_can( 'manage_options' )
        );

        if ( ! $puede_ver_bandeja ) {
            return $this->render_acceso_restringido(
                'bandeja',
                'Acceso Restringido — Bandeja OIRS',
                'Esta vista operativa está reservada para encargados OIRS de CESFAM y supervisión del Departamento de Salud.'
            );
        }

        $can_view_all      = current_user_can( 'oirs_ver_todos_folios' ) || current_user_can( 'manage_options' );
        $can_manage_cesfam = current_user_can( 'oirs_gestionar_folios_cesfam' ) || current_user_can( 'manage_options' );
        $etiqueta_alcance  = $this->obtener_etiqueta_alcance_usuario( $can_view_all );
        $cesfams           = $can_view_all ? $this->obtener_cesfams_bd() : array();

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="bandeja-admin">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( 'bandeja' ); ?>
            <?php echo $this->render_barra_sesion_interna(); ?>

            <section class="oirs-card">
                <div class="oirs-profile-bar">
                    <div class="oirs-profile-info">
                        <h2 class="oirs-title">Bandeja de Gestión OIRS</h2>
                        <p class="oirs-subtitle">
                            Ámbito operativo: <span class="oirs-scope-pill"><?php echo esc_html( $etiqueta_alcance ); ?></span>
                        </p>
                    </div>
                    <div class="oirs-profile-actions">
                        <div class="oirs-priority-pill" title="Solicitudes abiertas con 12 o más días hábiles según Ley 20.584">
                            <span>Atención Prioritaria (SLA &ge; 12d):</span>
                            <strong id="oirs-contador-prioritarios">0</strong>
                        </div>
                    </div>
                </div>

                <div class="oirs-filter-bar">
                    <div class="oirs-filter-group">
                        <label for="oirs-filtro-estado">Filtrar por Estado</label>
                        <select id="oirs-filtro-estado">
                            <option value="">Todos los estados</option>
                            <option value="Ingresado">Ingresado</option>
                            <option value="En proceso">En proceso</option>
                            <option value="Respondido">Respondido</option>
                            <option value="Cerrado">Cerrado</option>
                        </select>
                    </div>

                    <?php if ( $can_view_all ) : ?>
                        <div class="oirs-filter-group">
                            <label for="oirs-filtro-cesfam">Filtrar por CESFAM</label>
                            <select id="oirs-filtro-cesfam">
                                <option value="">Todos los establecimientos</option>
                                <?php foreach ( $cesfams as $cesfam ) : ?>
                                    <option value="<?php echo esc_attr( (string) $cesfam['id_cesfam'] ); ?>">
                                        <?php echo esc_html( $cesfam['nombre'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="oirs-filter-actions">
                        <button type="button" id="oirs-btn-refrescar" class="oirs-btn oirs-btn-secondary">Actualizar bandeja</button>
                    </div>
                </div>

                <div id="oirs-bandeja-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                <div class="oirs-table-wrap">
                    <table id="oirs-tabla-folios" class="oirs-table">
                        <thead>
                            <tr>
                                <th>Folio</th>
                                <th>Fecha Ingreso</th>
                                <th>CESFAM</th>
                                <th>Estado</th>
                                <th>SLA (Días hábiles)</th>
                                <th>Tipo</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="oirs-bandeja-tbody">
                            <tr>
                                <td colspan="7" class="oirs-table-empty">Cargando solicitudes...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div id="oirs-modal-detalle" class="oirs-modal-backdrop oirs-hidden" role="dialog" aria-modal="true" aria-labelledby="oirs-detalle-titulo">
                <div class="oirs-modal oirs-modal-lg">
                    <div class="oirs-modal-header">
                        <div>
                            <h3 id="oirs-detalle-titulo" class="oirs-modal-title">Detalle de Folio</h3>
                            <p id="oirs-detalle-subtitulo" class="oirs-subtitle"></p>
                        </div>
                        <button type="button" id="oirs-detalle-cerrar" class="oirs-modal-close" aria-label="Cerrar detalle">&times;</button>
                    </div>

                    <div id="oirs-detalle-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                    <div id="oirs-detalle-contenido" class="oirs-detail-body">
                        <div class="oirs-detail-section">
                            <h4 class="oirs-section-title">Antecedentes de la Solicitud</h4>
                            <div id="oirs-detalle-meta" class="oirs-meta-grid"></div>
                            <div class="oirs-motivo-box">
                                <span class="oirs-meta-label">Descripción / Motivo:</span>
                                <p id="oirs-detalle-motivo"></p>
                            </div>
                        </div>

                        <div class="oirs-detail-section">
                            <h4 class="oirs-section-title">Resolución del Caso</h4>
                            <?php if ( $can_manage_cesfam ) : ?>
                                <div id="oirs-detalle-cerrado-aviso" class="oirs-info-box oirs-hidden">
                                    Este folio se encuentra en estado <strong>Cerrado</strong> y no admite nuevas modificaciones.
                                </div>
                                <form id="oirs-form-estado" class="oirs-form" novalidate>
                                    <input type="hidden" id="oirs-estado-folio-id" value="" />
                                    <div class="oirs-field">
                                        <label for="oirs-estado-select">Estado del Folio</label>
                                        <select id="oirs-estado-select" name="estado">
                                            <option value="Ingresado">Ingresado</option>
                                            <option value="En proceso">En proceso</option>
                                            <option value="Respondido">Respondido</option>
                                            <option value="Cerrado">Cerrado</option>
                                        </select>
                                    </div>
                                    <div class="oirs-field">
                                        <label for="oirs-respuesta-texto">Registro de Respuesta (Carta Certificada)</label>
                                        <textarea id="oirs-respuesta-texto" name="respuesta_certificada" rows="4" placeholder="Ingrese la respuesta oficial o resolución certificada..."></textarea>
                                    </div>
                                    <div class="oirs-actions">
                                        <button type="button" id="oirs-btn-limpiar-estado" class="oirs-btn oirs-btn-secondary">Limpiar todo</button>
                                        <button type="submit" id="oirs-btn-guardar-estado" class="oirs-btn oirs-btn-primary">Actualizar Folio y Guardar Log</button>
                                    </div>
                                </form>
                            <?php else : ?>
                                <div class="oirs-readonly-banner">Modo solo lectura — Supervisión Departamental</div>
                                <div id="oirs-respuesta-readonly" class="oirs-motivo-box"></div>
                            <?php endif; ?>
                        </div>

                        <div class="oirs-detail-section">
                            <h4 class="oirs-section-title">Bitácora de Auditoría (JSON)</h4>
                            <div id="oirs-detalle-timeline" class="oirs-timeline"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza el shortcode [oirs_dashboard_depto].
     *
     * @return string HTML seguro del dashboard departamental.
     */
    public function render_dashboard_depto(): string {
        $puede_ver_metricas = is_user_logged_in() && (
            current_user_can( 'oirs_ver_metricas_globales' ) ||
            current_user_can( 'manage_options' )
        );

        if ( ! $puede_ver_metricas ) {
            return $this->render_acceso_restringido(
                'dashboard',
                'Acceso Restringido — Dashboard Departamental',
                'Las métricas consolidadas son exclusivas del Encargado OIRS del Departamento de Salud y administradores.'
            );
        }

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="dashboard-depto">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( 'dashboard' ); ?>
            <?php echo $this->render_barra_sesion_interna(); ?>

            <section class="oirs-card">
                <div class="oirs-profile-bar">
                    <div class="oirs-profile-info">
                        <h2 class="oirs-title">Dashboard Departamental de Salud</h2>
                        <p class="oirs-subtitle">Consolidado comunal de solicitudes OIRS, cumplimiento SLA Ley 20.584 y satisfacción usuaria.</p>
                    </div>
                    <div class="oirs-profile-actions">
                        <button type="button" id="oirs-dash-refrescar" class="oirs-btn oirs-btn-secondary">Actualizar métricas</button>
                    </div>
                </div>

                <div id="oirs-dash-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                <div class="oirs-kpi-grid">
                    <article class="oirs-kpi-card">
                        <span class="oirs-kpi-label">Total Solicitudes</span>
                        <strong id="oirs-kpi-total" class="oirs-kpi-value">0</strong>
                        <small class="oirs-kpi-foot">Registros históricos comunales</small>
                    </article>

                    <article class="oirs-kpi-card">
                        <span class="oirs-kpi-label">Pendientes</span>
                        <strong id="oirs-kpi-pendientes" class="oirs-kpi-value">0</strong>
                        <small class="oirs-kpi-foot">Ingresadas y en proceso</small>
                    </article>

                    <article class="oirs-kpi-card oirs-kpi-danger">
                        <span class="oirs-kpi-label">Alerta Crítica / Vencidas SLA</span>
                        <strong id="oirs-kpi-alerta" class="oirs-kpi-value">0</strong>
                        <small id="oirs-kpi-vencidas-foot" class="oirs-kpi-foot">0 vencidas (&gt; 15 días hábiles)</small>
                    </article>

                    <article class="oirs-kpi-card">
                        <span class="oirs-kpi-label">Promedio Satisfacción</span>
                        <strong id="oirs-kpi-satisfaccion" class="oirs-kpi-value">0.0</strong>
                        <small id="oirs-kpi-encuestas-foot" class="oirs-kpi-foot">0 encuestas anónimas</small>
                    </article>

                    <article class="oirs-kpi-card">
                        <span class="oirs-kpi-label">Tiempo de Espera Adecuado</span>
                        <strong id="oirs-kpi-espera" class="oirs-kpi-value">0%</strong>
                        <small class="oirs-kpi-foot">Evaluación usuaria favorable</small>
                    </article>
                </div>

                <div class="oirs-charts-grid">
                    <div class="oirs-chart-panel">
                        <h3 class="oirs-section-title">Solicitudes por Establecimiento (CESFAM)</h3>
                        <div id="oirs-chart-cesfam" class="oirs-bars-list"></div>
                    </div>

                    <div class="oirs-chart-panel">
                        <h3 class="oirs-section-title">Distribución por Estado</h3>
                        <div id="oirs-chart-estado" class="oirs-bars-list"></div>
                    </div>

                    <div class="oirs-chart-panel">
                        <h3 class="oirs-section-title">Distribución por Tipo de Solicitud</h3>
                        <div id="oirs-chart-tipo" class="oirs-bars-list"></div>
                    </div>
                </div>
            </section>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza el shortcode [oirs_login] para acceso exclusivo de funcionarios en frontend.
     *
     * @return string HTML seguro del formulario de inicio de sesión o panel de sesión activa.
     */
    public function render_login(): string {
        $urls = $this->obtener_urls_paginas();

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="acceso-funcionarios">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( 'acceso' ); ?>

            <?php if ( is_user_logged_in() ) : ?>
                <?php echo $this->render_barra_sesion_interna(); ?>
                <section class="oirs-card oirs-restricted-card">
                    <h2 class="oirs-title">Sesión de Funcionario Activa</h2>
                    <p class="oirs-subtitle">Ya ha iniciado sesión en el portal interno OIRS. Seleccione el módulo operativo al que desea acceder:</p>
                    <div class="oirs-actions oirs-actions-center">
                        <?php if ( current_user_can( 'oirs_gestionar_folios_cesfam' ) || current_user_can( 'oirs_ver_todos_folios' ) || current_user_can( 'manage_options' ) ) : ?>
                            <a href="<?php echo esc_url( $urls['bandeja'] ); ?>" class="oirs-btn oirs-btn-primary">Ir a Bandeja de Gestión</a>
                        <?php endif; ?>
                        <?php if ( current_user_can( 'oirs_ver_metricas_globales' ) || current_user_can( 'manage_options' ) ) : ?>
                            <a href="<?php echo esc_url( $urls['dashboard'] ); ?>" class="oirs-btn oirs-btn-secondary">Ir a Dashboard Departamental</a>
                        <?php endif; ?>
                        <?php if ( current_user_can( 'manage_options' ) ) : ?>
                            <a href="<?php echo esc_url( $urls['usuarios'] ); ?>" class="oirs-btn oirs-btn-secondary">Gestión de Usuarios</a>
                        <?php endif; ?>
                    </div>
                </section>
            <?php else : ?>
                <section class="oirs-card oirs-login-card">
                    <div class="oirs-card-header">
                        <h2 class="oirs-title">Acceso Funcionarios OIRS</h2>
                        <p class="oirs-subtitle">Ingrese con su cuenta institucional asignada por el Departamento de Salud Municipal.</p>
                    </div>

                    <form id="oirs-form-login" class="oirs-form" novalidate>
                        <div class="oirs-field">
                            <label for="oirs-login-usuario">Usuario o Correo Electrónico <span class="oirs-required">*</span></label>
                            <input type="text" id="oirs-login-usuario" name="usuario" required autocomplete="username" placeholder="Ej. oirs_cesfam1 o funcionario@saludplc.local" />
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-login-password">Contraseña <span class="oirs-required">*</span></label>
                            <input type="password" id="oirs-login-password" name="password" required autocomplete="current-password" placeholder="Ingrese su contraseña" />
                        </div>

                        <label class="oirs-checkbox-option">
                            <input type="checkbox" id="oirs-login-recordar" name="recordar" value="1" />
                            <span>Mantener sesión iniciada en este equipo</span>
                        </label>

                        <div id="oirs-login-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                        <div class="oirs-actions">
                            <button type="submit" id="oirs-login-enviar" class="oirs-btn oirs-btn-primary">Iniciar Sesión</button>
                        </div>
                    </form>
                </section>
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza el shortcode [oirs_usuarios] exclusivo para administradores.
     *
     * @return string HTML seguro del módulo de gestión de usuarios por CESFAM.
     */
    public function render_usuarios(): string {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            return $this->render_acceso_restringido(
                'usuarios',
                'Acceso Restringido — Gestión de Usuarios',
                'La administración de cuentas y asignación de establecimientos CESFAM es exclusiva del rol Administrador.'
            );
        }

        $cesfams = $this->obtener_cesfams_bd();

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="gestion-usuarios">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( 'usuarios' ); ?>
            <?php echo $this->render_barra_sesion_interna(); ?>

            <section class="oirs-card oirs-users-section">
                <div class="oirs-card-header">
                    <h2 id="oirs-usr-form-titulo" class="oirs-title">Gestión de Usuarios por CESFAM</h2>
                    <p class="oirs-subtitle">Cree, actualice o elimine cuentas de encargados OIRS asignándolas a los establecimientos activos de la red comunal.</p>
                </div>

                <form id="oirs-form-usuario" class="oirs-form" novalidate>
                    <input type="hidden" id="oirs-usr-id" value="" />

                    <div class="oirs-grid-2">
                        <div class="oirs-field">
                            <label for="oirs-usr-login">Nombre de Usuario <span class="oirs-required">*</span></label>
                            <input type="text" id="oirs-usr-login" name="user_login" maxlength="60" required placeholder="Ej. oirs_conunhueno" autocomplete="off" />
                            <small id="oirs-usr-login-help" class="oirs-help">Mínimo 3 caracteres sin espacios. No editable tras la creación.</small>
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-usr-nombre">Nombre Completo <span class="oirs-required">*</span></label>
                            <input type="text" id="oirs-usr-nombre" name="display_name" maxlength="120" required placeholder="Ej. Encargado OIRS CESFAM Conunhueno" />
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-usr-email">Correo Electrónico <span class="oirs-required">*</span></label>
                            <input type="email" id="oirs-usr-email" name="user_email" maxlength="120" required placeholder="Ej. oirs.conunhueno@saludplc.local" />
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-usr-password">Contraseña <span id="oirs-usr-pass-req" class="oirs-required">*</span></label>
                            <input type="password" id="oirs-usr-password" name="password" minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres" />
                            <small id="oirs-usr-pass-help" class="oirs-help">Se almacena mediante hashing seguro nativo de WordPress.</small>
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-usr-rol">Rol del Sistema <span class="oirs-required">*</span></label>
                            <select id="oirs-usr-rol" name="rol" required>
                                <option value="oirs_encargado_cesfam">Encargado OIRS CESFAM</option>
                                <option value="oirs_encargado_depto">Encargado OIRS Depto. Salud</option>
                                <option value="administrator">Administrador</option>
                            </select>
                        </div>

                        <div class="oirs-field">
                            <label for="oirs-usr-cesfam">Establecimiento Asignado (CESFAM) <span id="oirs-usr-cesfam-req" class="oirs-required">*</span></label>
                            <select id="oirs-usr-cesfam" name="oirs_id_cesfam">
                                <option value="">Seleccione un establecimiento...</option>
                                <?php foreach ( $cesfams as $cesfam ) : ?>
                                    <option value="<?php echo esc_attr( (string) $cesfam['id_cesfam'] ); ?>">
                                        <?php echo esc_html( $cesfam['nombre'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="oirs-help">Obligatorio para Encargados OIRS CESFAM.</small>
                        </div>
                    </div>

                    <div id="oirs-usr-alert" class="oirs-alert oirs-hidden" role="alert" aria-live="polite"></div>

                    <div class="oirs-actions">
                        <button type="button" id="oirs-usr-limpiar" class="oirs-btn oirs-btn-secondary">Limpiar todo</button>
                        <button type="submit" id="oirs-usr-guardar" class="oirs-btn oirs-btn-primary">Crear Usuario</button>
                    </div>
                </form>
            </section>

            <section class="oirs-card oirs-users-table-card">
                <div class="oirs-profile-bar">
                    <div class="oirs-profile-info">
                        <h3 class="oirs-section-title">Cuentas OIRS Registradas</h3>
                        <p class="oirs-subtitle">Listado de usuarios habilitados y su establecimiento asignado en la plataforma.</p>
                    </div>
                    <div class="oirs-profile-actions">
                        <button type="button" id="oirs-usr-refrescar" class="oirs-btn oirs-btn-secondary">Actualizar listado</button>
                    </div>
                </div>

                <div class="oirs-table-wrap">
                    <table id="oirs-tabla-usuarios" class="oirs-table">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Nombre</th>
                                <th>Correo</th>
                                <th>Rol</th>
                                <th>Establecimiento</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="oirs-usuarios-tbody">
                            <tr>
                                <td colspan="6" class="oirs-table-empty">Cargando usuarios...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza el encabezado institucional verde estándar en todas las vistas.
     *
     * @return string
     */
    private function render_encabezado_institucional(): string {
        ob_start();
        ?>
        <header class="oirs-header">
            <div class="oirs-header-brand">
                <span class="oirs-brand-title">+ Salud Pública</span>
                <span class="oirs-brand-sub">Departamento de Salud Municipal · Padre Las Casas</span>
            </div>
            <div class="oirs-header-right">
                Oficina de Información, Reclamos y Sugerencias
            </div>
        </header>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza la barra interna de sesión activa con rol, establecimiento y cierre vía AJAX.
     *
     * @return string
     */
    private function render_barra_sesion_interna(): string {
        if ( ! is_user_logged_in() ) {
            return '';
        }

        $usuario       = wp_get_current_user();
        $can_view_all  = current_user_can( 'oirs_ver_todos_folios' ) || current_user_can( 'manage_options' );
        $etiqueta_rol  = $this->obtener_etiqueta_rol_usuario( $usuario );
        $establecimiento = $this->obtener_etiqueta_alcance_usuario( $can_view_all );

        ob_start();
        ?>
        <div class="oirs-session-bar" role="region" aria-label="Sesión activa de funcionario">
            <div class="oirs-session-meta">
                <span><strong>Usuario:</strong> <?php echo esc_html( $usuario->display_name ); ?> (<?php echo esc_html( $usuario->user_login ); ?>)</span>
                <span class="oirs-session-sep" aria-hidden="true">·</span>
                <span><strong>Rol:</strong> <?php echo esc_html( $etiqueta_rol ); ?></span>
                <span class="oirs-session-sep" aria-hidden="true">·</span>
                <span class="oirs-scope-pill"><?php echo esc_html( $establecimiento ); ?></span>
            </div>
            <button type="button" class="oirs-btn oirs-btn-outline oirs-btn-sm" data-oirs-logout="1">Cerrar sesión</button>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza la barra de navegación superior compacta respetando los permisos del usuario.
     *
     * @param string $vista_activa Clave de la vista actual.
     * @return string
     */
    private function render_barra_navegacion( string $vista_activa ): string {
        $urls           = $this->obtener_urls_paginas();
        $esta_logueado  = is_user_logged_in();
        $puede_bandeja  = $esta_logueado && (
            current_user_can( 'oirs_gestionar_folios_cesfam' ) ||
            current_user_can( 'oirs_ver_todos_folios' ) ||
            current_user_can( 'manage_options' )
        );
        $puede_metricas = $esta_logueado && (
            current_user_can( 'oirs_ver_metricas_globales' ) ||
            current_user_can( 'manage_options' )
        );
        $es_admin       = $esta_logueado && current_user_can( 'manage_options' );

        $enlaces = array(
            'solicitud' => array(
                'label' => 'Ingreso de Solicitud',
                'url'   => $urls['solicitud'],
            ),
            'encuesta'  => array(
                'label' => 'Encuesta de Satisfacción',
                'url'   => $urls['encuesta'],
            ),
        );

        if ( $puede_bandeja ) {
            $enlaces['bandeja'] = array(
                'label' => 'Bandeja de Gestión',
                'url'   => $urls['bandeja'],
            );
        }

        if ( $puede_metricas ) {
            $enlaces['dashboard'] = array(
                'label' => 'Dashboard Departamental',
                'url'   => $urls['dashboard'],
            );
        }

        if ( $es_admin ) {
            $enlaces['usuarios'] = array(
                'label' => 'Gestión de Usuarios',
                'url'   => $urls['usuarios'],
            );
        }

        if ( ! $esta_logueado ) {
            $enlaces['acceso'] = array(
                'label' => 'Acceso Funcionarios',
                'url'   => $urls['acceso'],
            );
        }

        ob_start();
        ?>
        <nav class="oirs-nav" aria-label="Navegación del módulo OIRS">
            <?php foreach ( $enlaces as $clave => $item ) : ?>
                <a
                    href="<?php echo esc_url( $item['url'] ); ?>"
                    class="oirs-nav-link<?php echo ( $clave === $vista_activa ) ? ' is-active' : ''; ?><?php echo ( 'acceso' === $clave ) ? ' oirs-nav-right' : ''; ?>"
                >
                    <?php echo esc_html( $item['label'] ); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Renderiza la tarjeta de acceso restringido dirigiendo al login propio en frontend.
     *
     * @param string $vista_activa Clave de vista actual.
     * @param string $titulo       Título informativo.
     * @param string $mensaje      Descripción del motivo de restricción.
     * @return string
     */
    private function render_acceso_restringido( string $vista_activa, string $titulo, string $mensaje ): string {
        $urls = $this->obtener_urls_paginas();

        ob_start();
        ?>
        <div class="oirs-app" data-oirs-view="acceso-restringido">
            <?php echo $this->render_encabezado_institucional(); ?>
            <?php echo $this->render_barra_navegacion( $vista_activa ); ?>
            <?php echo $this->render_barra_sesion_interna(); ?>

            <section class="oirs-card oirs-restricted-card">
                <h2 class="oirs-title"><?php echo esc_html( $titulo ); ?></h2>
                <p class="oirs-subtitle"><?php echo esc_html( $mensaje ); ?></p>
                <div class="oirs-actions oirs-actions-center">
                    <?php if ( ! is_user_logged_in() ) : ?>
                        <a href="<?php echo esc_url( $urls['acceso'] ); ?>" class="oirs-btn oirs-btn-primary">Ir a Acceso Funcionarios</a>
                    <?php else : ?>
                        <button type="button" class="oirs-btn oirs-btn-secondary" data-oirs-logout="1">Cambiar de usuario (Cerrar sesión)</button>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Resuelve las URLs permanentes de las seis páginas operativas del plugin.
     *
     * @return array<string, string>
     */
    private function obtener_urls_paginas(): array {
        $urls = array();

        foreach ( self::PAGINAS_DEMO as $clave => $pagina ) {
            $post = get_page_by_path( $pagina['slug'], OBJECT, 'page' );
            if ( null !== $post ) {
                $urls[ $clave ] = esc_url_raw( (string) get_permalink( $post ) );
            } else {
                $urls[ $clave ] = esc_url_raw( home_url( '/' . $pagina['slug'] . '/' ) );
            }
        }

        return $urls;
    }

    /**
     * Obtiene el listado ordenado de establecimientos CESFAM desde la base de datos.
     *
     * @return array<int, array{id_cesfam: int, nombre: string}>
     */
    private function obtener_cesfams_bd(): array {
        global $wpdb;

        $tabla = $wpdb->prefix . 'oirs_cesfam';
        $filas = $wpdb->get_results( "SELECT id_cesfam, nombre FROM `{$tabla}` ORDER BY id_cesfam ASC" );

        $salida = array();
        if ( is_array( $filas ) ) {
            foreach ( $filas as $fila ) {
                $salida[] = array(
                    'id_cesfam' => (int) $fila->id_cesfam,
                    'nombre'    => (string) $fila->nombre,
                );
            }
        }

        return $salida;
    }

    /**
     * Devuelve el nombre legible en español del rol principal del usuario autenticado.
     *
     * @param WP_User $usuario Usuario actual.
     * @return string
     */
    private function obtener_etiqueta_rol_usuario( WP_User $usuario ): string {
        $roles = (array) $usuario->roles;
        $mapa  = array(
            'administrator'         => 'Administrador',
            'oirs_encargado_depto'  => 'Encargado OIRS Depto. Salud',
            'oirs_encargado_cesfam' => 'Encargado OIRS CESFAM',
        );

        foreach ( $roles as $rol ) {
            if ( isset( $mapa[ $rol ] ) ) {
                return $mapa[ $rol ];
            }
        }

        return 'Funcionario';
    }

    /**
     * Devuelve el nombre del CESFAM asignado al usuario o su etiqueta de supervisión global.
     *
     * @param bool $can_view_all Indica si posee visibilidad global.
     * @return string
     */
    private function obtener_etiqueta_alcance_usuario( bool $can_view_all ): string {
        if ( $can_view_all ) {
            return 'Supervisión Departamental';
        }

        global $wpdb;

        $id_cesfam = OIRS_Database::obtener_id_cesfam_usuario( get_current_user_id() );
        if ( $id_cesfam <= 0 ) {
            return 'Establecimiento no asignado';
        }

        $tabla  = $wpdb->prefix . 'oirs_cesfam';
        $nombre = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT nombre FROM `{$tabla}` WHERE id_cesfam = %d LIMIT 1",
                $id_cesfam
            )
        );

        return is_string( $nombre ) && '' !== $nombre ? $nombre : 'CESFAM #' . $id_cesfam;
    }
}

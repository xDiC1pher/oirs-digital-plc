<?php
/**
 * Controlador de endpoints WP REST API (/wp-json/oirs/v1/...) con seguridad
 * en servidor: RBAC, prevención Anti-IDOR, verificación de WP Nonces,
 * consultas preparadas, sanitización de entrada y escape de salida.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OIRS_REST_Controller {

    /* Namespace base de la API REST del módulo. */
    private const NAMESPACE = 'oirs/v1';

    /* Acción de Nonce para formularios públicos ciudadanos. */
    private const NONCE_PUBLICO_ACCION = 'oirs_public_form';

    /* Mensaje estándar de denegación Anti-IDOR. */
    private const MENSAJE_ANTI_IDOR = 'Folio no encontrado o sin permisos. Intento de acceso cruzado (IDOR) bloqueado.';

    /**
     * Registra todas las rutas REST del módulo en WordPress.
     *
     * @return void
     */
    public function registrar_rutas(): void {
        /* Listado público de establecimientos CESFAM. */
        register_rest_route(
            self::NAMESPACE,
            '/cesfam',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'obtener_cesfam' ),
                'permission_callback' => '__return_true',
            )
        );

        /* Ingreso público de folios (con Nonce) y consulta protegida de bandeja. */
        register_rest_route(
            self::NAMESPACE,
            '/folios',
            array(
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'crear_folio' ),
                    'permission_callback' => array( $this, 'verificar_nonce_publico' ),
                ),
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'listar_folios' ),
                    'permission_callback' => array( $this, 'permiso_leer_folios' ),
                ),
            )
        );

        /* Consulta de detalle de folio e historial JSON con protección Anti-IDOR. */
        register_rest_route(
            self::NAMESPACE,
            '/folios/(?P<folio_id>[A-Za-z0-9_-]+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'obtener_detalle_folio' ),
                'permission_callback' => array( $this, 'permiso_leer_folios' ),
            )
        );

        /* Actualización de estado y respuesta certificada exclusiva para encargados CESFAM y admin. */
        register_rest_route(
            self::NAMESPACE,
            '/folios/(?P<folio_id>[A-Za-z0-9_-]+)/estado',
            array(
                'methods'             => array( 'PUT', 'POST' ),
                'callback'            => array( $this, 'actualizar_estado_folio' ),
                'permission_callback' => array( $this, 'permiso_gestionar_estado' ),
            )
        );

        /* Recepción pública de encuestas estrictamente anónimas (con Nonce). */
        register_rest_route(
            self::NAMESPACE,
            '/encuestas',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'crear_encuesta' ),
                'permission_callback' => array( $this, 'verificar_nonce_publico' ),
            )
        );

        /* Métricas consolidadas exclusivas del Departamento de Salud y administradores. */
        register_rest_route(
            self::NAMESPACE,
            '/metricas',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'obtener_metricas' ),
                'permission_callback' => array( $this, 'permiso_ver_metricas' ),
            )
        );

        /* Autenticación en frontend sin exponer wp-login.php (v2.0). */
        register_rest_route(
            self::NAMESPACE,
            '/auth/login',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'iniciar_sesion_frontend' ),
                'permission_callback' => array( $this, 'verificar_nonce_publico' ),
            )
        );

        register_rest_route(
            self::NAMESPACE,
            '/auth/logout',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cerrar_sesion_frontend' ),
                'permission_callback' => array( $this, 'permiso_usuario_autenticado' ),
            )
        );

        /* Gestión de usuarios OIRS por CESFAM exclusiva para administradores (v2.0). */
        register_rest_route(
            self::NAMESPACE,
            '/usuarios',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'listar_usuarios' ),
                    'permission_callback' => array( $this, 'permiso_admin_usuarios' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'crear_usuario' ),
                    'permission_callback' => array( $this, 'permiso_admin_usuarios' ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE,
            '/usuarios/(?P<id>\d+)',
            array(
                array(
                    'methods'             => array( 'PUT', 'POST' ),
                    'callback'            => array( $this, 'actualizar_usuario' ),
                    'permission_callback' => array( $this, 'permiso_admin_usuarios' ),
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'eliminar_usuario' ),
                    'permission_callback' => array( $this, 'permiso_admin_usuarios' ),
                ),
            )
        );
    }

    /**
     * Verifica el token WP Nonce enviado por formularios públicos en header o parámetro.
     *
     * @param WP_REST_Request $request Petición REST entrante.
     * @return bool|WP_Error
     */
    public function verificar_nonce_publico( WP_REST_Request $request ) {
        $nonce = $request->get_header( 'X-OIRS-Nonce' );

        if ( ! is_string( $nonce ) || '' === trim( $nonce ) ) {
            $param_nonce = $request->get_param( '_oirs_nonce' );
            $nonce       = is_string( $param_nonce ) ? $param_nonce : '';
        }

        $nonce = sanitize_text_field( trim( $nonce ) );

        if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_PUBLICO_ACCION ) ) {
            return new WP_Error(
                'rest_forbidden',
                'Token de seguridad (Nonce) inválido o ausente.',
                array( 'status' => 403 )
            );
        }

        return true;
    }

    /**
     * Valida autenticación y capacidades para consultar listados o detalle de folios.
     *
     * @return bool|WP_Error
     */
    public function permiso_leer_folios() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'rest_not_logged_in',
                'Debe iniciar sesión para consultar folios.',
                array( 'status' => 401 )
            );
        }

        if (
            current_user_can( 'oirs_gestionar_folios_cesfam' ) ||
            current_user_can( 'oirs_ver_todos_folios' ) ||
            current_user_can( 'manage_options' )
        ) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            'No tiene permisos suficientes para acceder a los folios.',
            array( 'status' => 403 )
        );
    }

    /**
     * Valida autenticación y permisos para modificar el estado de un folio.
     * Deniega explícitamente con HTTP 403 al rol oirs_encargado_depto.
     *
     * @return bool|WP_Error
     */
    public function permiso_gestionar_estado() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'rest_not_logged_in',
                'Debe iniciar sesión para gestionar folios.',
                array( 'status' => 401 )
            );
        }

        if ( current_user_can( 'oirs_gestionar_folios_cesfam' ) || current_user_can( 'manage_options' ) ) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            'No tiene permisos para modificar el estado de folios.',
            array( 'status' => 403 )
        );
    }

    /**
     * Valida acceso exclusivo a métricas departamentales.
     * Deniega con HTTP 403 tanto a usuarios públicos como a encargados CESFAM.
     *
     * @return bool|WP_Error
     */
    public function permiso_ver_metricas() {
        if (
            ! is_user_logged_in() ||
            ( ! current_user_can( 'oirs_ver_metricas_globales' ) && ! current_user_can( 'manage_options' ) )
        ) {
            return new WP_Error(
                'rest_forbidden',
                'No tiene permisos para consultar las métricas departamentales.',
                array( 'status' => 403 )
            );
        }

        return true;
    }

    /**
     * Valida que exista una sesión autenticada para cierre de sesión en frontend.
     *
     * @return bool|WP_Error
     */
    public function permiso_usuario_autenticado() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'rest_not_logged_in',
                'No existe una sesión activa.',
                array( 'status' => 401 )
            );
        }

        return true;
    }

    /**
     * Valida permisos exclusivos de administrador para la gestión de usuarios OIRS.
     *
     * @return bool|WP_Error
     */
    public function permiso_admin_usuarios() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'rest_not_logged_in',
                'Debe iniciar sesión como administrador para gestionar usuarios.',
                array( 'status' => 401 )
            );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error(
                'rest_forbidden',
                'Acceso restringido exclusivamente a administradores del sistema.',
                array( 'status' => 403 )
            );
        }

        return true;
}
    /**
     * Obtiene el catálogo de establecimientos CESFAM.
     *
     * @return WP_REST_Response
     */
    public function obtener_cesfam(): WP_REST_Response {
        global $wpdb;

        $tabla_cesfam = $wpdb->prefix . 'oirs_cesfam';
        $filas        = $wpdb->get_results(
            "SELECT id_cesfam, nombre, direccion FROM `{$tabla_cesfam}` ORDER BY id_cesfam ASC"
        );

        $resultado = array();
        if ( is_array( $filas ) ) {
            foreach ( $filas as $fila ) {
                $resultado[] = array(
                    'id_cesfam' => (int) $fila->id_cesfam,
                    'nombre'    => esc_html( (string) $fila->nombre ),
                    'direccion' => esc_html( (string) $fila->direccion ),
                );
            }
        }

        return new WP_REST_Response(
            array(
                'cesfam' => $resultado,
                'total'  => count( $resultado ),
            ),
            200
        );
    }

    /**
     * Endpoint POST /oirs/v1/folios.
     *
     * @param WP_REST_Request $request Datos de la solicitud ciudadana.
     * @return WP_REST_Response|WP_Error
     */
    public function crear_folio( WP_REST_Request $request ) {
        global $wpdb;

        $id_cesfam        = absint( $request->get_param( 'id_cesfam' ) );
        $nombre_ciudadano = sanitize_text_field( (string) $request->get_param( 'nombre_ciudadano' ) );
        $tipo_raw         = sanitize_text_field( (string) $request->get_param( 'tipo_solicitud' ) );
        $motivo           = sanitize_textarea_field( (string) $request->get_param( 'motivo' ) );

        $rut_param      = $request->get_param( 'rut_ciudadano' );
        $telefono_param = $request->get_param( 'telefono' );
        $correo_param   = $request->get_param( 'correo' );

        $rut_limpio      = is_string( $rut_param ) ? trim( sanitize_text_field( $rut_param ) ) : '';
        $telefono_limpio = is_string( $telefono_param ) ? trim( sanitize_text_field( $telefono_param ) ) : '';
        $correo_limpio   = is_string( $correo_param ) ? trim( sanitize_text_field( $correo_param ) ) : '';

        if ( $id_cesfam <= 0 || ! $this->existe_cesfam( $id_cesfam ) ) {
            return new WP_Error(
                'oirs_invalid_cesfam',
                'El establecimiento CESFAM seleccionado no es válido.',
                array( 'status' => 400 )
            );
        }

        if ( '' === trim( $nombre_ciudadano ) ) {
            return new WP_Error(
                'oirs_invalid_nombre',
                'El nombre del ciudadano es obligatorio.',
                array( 'status' => 400 )
            );
        }

        $tipo_solicitud = OIRS_Services::normalizar_tipo_solicitud( $tipo_raw );
        if ( null === $tipo_solicitud ) {
            return new WP_Error(
                'oirs_invalid_tipo',
                'El tipo de solicitud no corresponde a una categoría válida.',
                array( 'status' => 400 )
            );
        }

        if ( '' === trim( $motivo ) ) {
            return new WP_Error(
                'oirs_invalid_motivo',
                'El motivo de la solicitud es obligatorio.',
                array( 'status' => 400 )
            );
        }

        if ( '' !== $rut_limpio && ! OIRS_Services::validar_rut( $rut_limpio, true ) ) {
            return new WP_Error(
                'oirs_invalid_rut',
                'El RUT ingresado no es válido.',
                array( 'status' => 400 )
            );
        }

        $rut_final = OIRS_Services::normalizar_rut( $rut_limpio );

        $correo_final = null;
        if ( '' !== $correo_limpio ) {
            if ( ! is_email( $correo_limpio ) ) {
                return new WP_Error(
                    'oirs_invalid_correo',
                    'El correo electrónico ingresado no tiene un formato válido.',
                    array( 'status' => 400 )
                );
            }
            $correo_final = $this->recortar_texto( sanitize_email( $correo_limpio ), 120 );
        }

        $telefono_final         = ( '' !== $telefono_limpio ) ? $this->recortar_texto( $telefono_limpio, 20 ) : null;
        $nombre_final           = $this->recortar_texto( trim( $nombre_ciudadano ), 120 );
        $seguimiento_disponible = ( null !== $rut_final || null !== $telefono_final );
        $fecha_ingreso          = current_time( 'mysql' );
        $tabla_folios           = $wpdb->prefix . 'oirs_folios';

        $id_folio  = '';
        $insertado = false;

        /* Reintenta la asignación de correlativo ante eventuales colisiones concurrentes. */
        for ( $intento = 0; $intento < 3; $intento++ ) {
            $id_folio = $this->generar_siguiente_folio( $intento );

            $datos = array(
                'id_folio'         => $id_folio,
                'id_cesfam'        => $id_cesfam,
                'nombre_ciudadano' => $nombre_final,
                'tipo_solicitud'   => $tipo_solicitud,
                'motivo'           => trim( $motivo ),
                'estado'           => 'Ingresado',
                'fecha_ingreso'    => $fecha_ingreso,
            );
            $formatos = array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' );

            if ( null !== $rut_final ) {
                $datos['rut_ciudadano'] = $rut_final;
                $formatos[]             = '%s';
            }
            if ( null !== $telefono_final ) {
                $datos['telefono'] = $telefono_final;
                $formatos[]        = '%s';
            }
            if ( null !== $correo_final ) {
                $datos['correo'] = $correo_final;
                $formatos[]      = '%s';
            }

            $resultado_insert = $wpdb->insert( $tabla_folios, $datos, $formatos );
            if ( false !== $resultado_insert ) {
                $insertado = true;
                break;
            }
        }

        if ( ! $insertado ) {
            return new WP_Error(
                'oirs_insert_failed',
                'No fue posible registrar la solicitud en este momento.',
                array( 'status' => 500 )
            );
        }

        /* Registra evento inicial inmutable en auditoría JSON. */
        $logger      = new OIRS_Audit_Logger();
        $responsable = ( null !== $rut_final ) ? 'ciudadano:' . $rut_final : 'ciudadano_anonimo';
        try {
            $logger->registrar_evento(
                $id_folio,
                'CREACION_FOLIO',
                $responsable,
                array(
                    'id_cesfam'              => $id_cesfam,
                    'tipo_solicitud'         => $tipo_solicitud,
                    'estado'                 => 'Ingresado',
                    'seguimiento_disponible' => $seguimiento_disponible,
                )
            );
        } catch ( Exception $ex ) {
            /* No expone rutas internas si el almacenamiento de auditoría falla. */
        }

        return new WP_REST_Response(
            array(
                'id_folio'               => esc_html( $id_folio ),
                'seguimiento_disponible' => $seguimiento_disponible,
                'mensaje'                => esc_html( 'Solicitud registrada correctamente.' ),
                'folio'                  => array(
                    'id_folio'         => esc_html( $id_folio ),
                    'id_cesfam'        => $id_cesfam,
                    'rut_ciudadano'    => ( null !== $rut_final ) ? esc_html( $rut_final ) : null,
                    'nombre_ciudadano' => esc_html( $nombre_final ),
                    'telefono'         => ( null !== $telefono_final ) ? esc_html( $telefono_final ) : null,
                    'correo'           => ( null !== $correo_final ) ? esc_html( $correo_final ) : null,
                    'tipo_solicitud'   => esc_html( $tipo_solicitud ),
                    'motivo'           => esc_html( trim( $motivo ) ),
                    'estado'           => esc_html( 'Ingresado' ),
                    'fecha_ingreso'    => esc_html( $fecha_ingreso ),
                ),
            ),
            201
        );
    }

    /**
     * Endpoint POST /oirs/v1/encuestas (estrictamente anónimo).
     *
     * @param WP_REST_Request $request Datos anónimos de evaluación ciudadana.
     * @return WP_REST_Response|WP_Error
     */
    public function crear_encuesta( WP_REST_Request $request ) {
        global $wpdb;

        $id_cesfam          = absint( $request->get_param( 'id_cesfam' ) );
        $calificacion_raw   = $request->get_param( 'calificacion' );
        $espera_raw         = $request->get_param( 'tiempo_espera_adecuado' );
        $comentario_raw     = $request->get_param( 'comentario' );

        if ( $id_cesfam <= 0 || ! $this->existe_cesfam( $id_cesfam ) ) {
            return new WP_Error(
                'oirs_invalid_cesfam',
                'El establecimiento CESFAM seleccionado no es válido.',
                array( 'status' => 400 )
            );
        }

        if ( null === $calificacion_raw || ! is_numeric( $calificacion_raw ) ) {
            return new WP_Error(
                'oirs_invalid_calificacion',
                'La calificación debe ser un número entero entre 1 y 5.',
                array( 'status' => 400 )
            );
        }

        $calificacion = (int) $calificacion_raw;
        if ( (string) $calificacion !== trim( (string) $calificacion_raw ) || $calificacion < 1 || $calificacion > 5 ) {
            return new WP_Error(
                'oirs_invalid_calificacion',
                'La calificación debe ser un número entero entre 1 y 5.',
                array( 'status' => 400 )
            );
        }

        $tiempo_espera = $this->normalizar_booleano_binario( $espera_raw );
        if ( null === $tiempo_espera ) {
            return new WP_Error(
                'oirs_invalid_espera',
                'El campo tiempo_espera_adecuado debe ser 0 o 1.',
                array( 'status' => 400 )
            );
        }

        $comentario_limpio = is_string( $comentario_raw ) ? trim( sanitize_textarea_field( $comentario_raw ) ) : '';
        $comentario_final  = ( '' !== $comentario_limpio ) ? $comentario_limpio : null;
        $fecha_ingreso     = current_time( 'mysql' );
        $tabla_encuestas   = $wpdb->prefix . 'oirs_encuestas';

        $datos = array(
            'id_cesfam'              => $id_cesfam,
            'calificacion'           => $calificacion,
            'tiempo_espera_adecuado' => $tiempo_espera,
            'fecha_ingreso'          => $fecha_ingreso,
        );
        $formatos = array( '%d', '%d', '%d', '%s' );

        if ( null !== $comentario_final ) {
            $datos['comentario'] = $comentario_final;
            $formatos[]          = '%s';
        }

        $insertado = $wpdb->insert( $tabla_encuestas, $datos, $formatos );
        if ( false === $insertado ) {
            return new WP_Error(
                'oirs_insert_failed',
                'No fue posible registrar la encuesta en este momento.',
                array( 'status' => 500 )
            );
        }

        return new WP_REST_Response(
            array(
                'id_encuesta'            => (int) $wpdb->insert_id,
                'id_cesfam'              => $id_cesfam,
                'calificacion'           => $calificacion,
                'tiempo_espera_adecuado' => $tiempo_espera,
                'comentario'             => ( null !== $comentario_final ) ? esc_html( $comentario_final ) : null,
                'fecha_ingreso'          => esc_html( $fecha_ingreso ),
                'mensaje'                => esc_html( 'Encuesta anónima registrada correctamente.' ),
            ),
            201
        );
    }

    /**
     * Endpoint GET /oirs/v1/folios con filtrado RBAC y bloqueo Anti-IDOR.
     *
     * @param WP_REST_Request $request Parámetros de consulta.
     * @return WP_REST_Response|WP_Error
     */
    public function listar_folios( WP_REST_Request $request ) {
        global $wpdb;

        $tabla_folios = $wpdb->prefix . 'oirs_folios';
        $tabla_cesfam = $wpdb->prefix . 'oirs_cesfam';
        $condiciones  = array();
        $parametros   = array();

        if ( ! $this->es_acceso_global() ) {
            $cesfam_usuario = $this->obtener_cesfam_usuario_actual();
            if ( $cesfam_usuario <= 0 ) {
                return new WP_Error(
                    'rest_forbidden',
                    self::MENSAJE_ANTI_IDOR,
                    array( 'status' => 403 )
                );
            }

            $cesfam_solicitado = $request->get_param( 'id_cesfam' );
            if ( null !== $cesfam_solicitado && '' !== trim( (string) $cesfam_solicitado ) ) {
                if ( absint( $cesfam_solicitado ) !== $cesfam_usuario ) {
                    return new WP_Error(
                        'rest_forbidden',
                        self::MENSAJE_ANTI_IDOR,
                        array( 'status' => 403 )
                    );
                }
            }

            $condiciones[] = 'f.id_cesfam = %d';
            $parametros[]  = $cesfam_usuario;
        } else {
            $cesfam_filtro = absint( $request->get_param( 'id_cesfam' ) );
            if ( $cesfam_filtro > 0 ) {
                $condiciones[] = 'f.id_cesfam = %d';
                $parametros[]  = $cesfam_filtro;
            }
        }

        $estado_param = $request->get_param( 'estado' );
        if ( is_string( $estado_param ) && '' !== trim( $estado_param ) ) {
            $estado_limpio = sanitize_text_field( trim( $estado_param ) );
            if ( ! in_array( $estado_limpio, OIRS_Services::estados_validos(), true ) ) {
                return new WP_Error(
                    'oirs_invalid_estado',
                    'El filtro de estado proporcionado no es válido.',
                    array( 'status' => 400 )
                );
            }
            $condiciones[] = 'f.estado = %s';
            $parametros[]  = $estado_limpio;
        }

        $sql = "SELECT f.*, c.nombre AS nombre_cesfam
                FROM `{$tabla_folios}` f
                INNER JOIN `{$tabla_cesfam}` c ON c.id_cesfam = f.id_cesfam";

        if ( ! empty( $condiciones ) ) {
            $sql .= ' WHERE ' . implode( ' AND ', $condiciones );
        }

        $sql .= ' ORDER BY f.fecha_ingreso DESC';

        if ( ! empty( $parametros ) ) {
            $sql = $wpdb->prepare( $sql, $parametros );
        }

        $filas            = $wpdb->get_results( $sql );
        $fecha_referencia = current_time( 'Y-m-d' );
        $folios           = array();

        if ( is_array( $filas ) ) {
            foreach ( $filas as $fila ) {
                $folios[] = $this->formatear_folio_salida( $fila, $fecha_referencia );
            }
        }

        return new WP_REST_Response(
            array(
                'folios' => $folios,
                'total'  => count( $folios ),
            ),
            200
        );
    }

    /**
     * Endpoint GET /oirs/v1/folios/{folio_id} con Anti-IDOR y línea de tiempo JSON.
     *
     * @param WP_REST_Request $request Petición con parámetro folio_id.
     * @return WP_REST_Response|WP_Error
     */
    public function obtener_detalle_folio( WP_REST_Request $request ) {
        global $wpdb;

        $folio_id     = sanitize_text_field( (string) $request->get_param( 'folio_id' ) );
        $tabla_folios = $wpdb->prefix . 'oirs_folios';
        $tabla_cesfam = $wpdb->prefix . 'oirs_cesfam';

        if ( ! $this->es_acceso_global() ) {
            $cesfam_usuario = $this->obtener_cesfam_usuario_actual();
            if ( $cesfam_usuario <= 0 ) {
                return new WP_Error(
                    'rest_forbidden',
                    self::MENSAJE_ANTI_IDOR,
                    array( 'status' => 403 )
                );
            }

            $fila = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT f.*, c.nombre AS nombre_cesfam
                     FROM `{$tabla_folios}` f
                     INNER JOIN `{$tabla_cesfam}` c ON c.id_cesfam = f.id_cesfam
                     WHERE f.id_folio = %s AND f.id_cesfam = %d
                     LIMIT 1",
                    $folio_id,
                    $cesfam_usuario
                )
            );

            if ( null === $fila ) {
                return new WP_Error(
                    'rest_forbidden',
                    self::MENSAJE_ANTI_IDOR,
                    array( 'status' => 403 )
                );
            }
        } else {
            $fila = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT f.*, c.nombre AS nombre_cesfam
                     FROM `{$tabla_folios}` f
                     INNER JOIN `{$tabla_cesfam}` c ON c.id_cesfam = f.id_cesfam
                     WHERE f.id_folio = %s
                     LIMIT 1",
                    $folio_id
                )
            );

            if ( null === $fila ) {
                return new WP_Error(
                    'oirs_not_found',
                    'Folio no encontrado.',
                    array( 'status' => 404 )
                );
            }
        }

        $fecha_referencia = current_time( 'Y-m-d' );
        $folio_formateado = $this->formatear_folio_salida( $fila, $fecha_referencia );

        $logger             = new OIRS_Audit_Logger();
        $historial_crudo    = $logger->obtener_historial( (string) $fila->id_folio );
        $historial_escapado = $this->escapar_historial_eventos( $historial_crudo['historial_eventos'] ?? array() );

        $folio_formateado['historial_eventos'] = $historial_escapado;

        return new WP_REST_Response( $folio_formateado, 200 );
    }

    /**
     * Endpoint PUT/POST /oirs/v1/folios/{folio_id}/estado.
     *
     * @param WP_REST_Request $request Petición con estado nuevo y respuesta certificada opcional.
     * @return WP_REST_Response|WP_Error
     */
    public function actualizar_estado_folio( WP_REST_Request $request ) {
        global $wpdb;

        $folio_id     = sanitize_text_field( (string) $request->get_param( 'folio_id' ) );
        $tabla_folios = $wpdb->prefix . 'oirs_folios';
        $tabla_cesfam = $wpdb->prefix . 'oirs_cesfam';
        $es_admin     = current_user_can( 'manage_options' );
        $cesfam_user  = 0;

        if ( ! $es_admin ) {
            $cesfam_user = $this->obtener_cesfam_usuario_actual();
            if ( $cesfam_user <= 0 ) {
                return new WP_Error(
                    'rest_forbidden',
                    self::MENSAJE_ANTI_IDOR,
                    array( 'status' => 403 )
                );
            }

            $fila = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT f.*, c.nombre AS nombre_cesfam
                     FROM `{$tabla_folios}` f
                     INNER JOIN `{$tabla_cesfam}` c ON c.id_cesfam = f.id_cesfam
                     WHERE f.id_folio = %s AND f.id_cesfam = %d
                     LIMIT 1",
                    $folio_id,
                    $cesfam_user
                )
            );

            if ( null === $fila ) {
                return new WP_Error(
                    'rest_forbidden',
                    self::MENSAJE_ANTI_IDOR,
                    array( 'status' => 403 )
                );
            }
        } else {
            $fila = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT f.*, c.nombre AS nombre_cesfam
                     FROM `{$tabla_folios}` f
                     INNER JOIN `{$tabla_cesfam}` c ON c.id_cesfam = f.id_cesfam
                     WHERE f.id_folio = %s
                     LIMIT 1",
                    $folio_id
                )
            );

            if ( null === $fila ) {
                return new WP_Error(
                    'oirs_not_found',
                    'Folio no encontrado.',
                    array( 'status' => 404 )
                );
            }
        }

        $estado_anterior = (string) $fila->estado;
        $estado_nuevo    = sanitize_text_field( trim( (string) $request->get_param( 'estado' ) ) );

        if ( ! OIRS_Services::validar_transicion_estado( $estado_anterior, $estado_nuevo ) ) {
            return new WP_Error(
                'oirs_invalid_transition',
                'La transición de estado solicitada no está permitida.',
                array( 'status' => 400 )
            );
        }

        $respuesta_param = $request->get_param( 'respuesta_certificada' );
        if ( null !== $respuesta_param ) {
            $respuesta_limpia = trim( sanitize_textarea_field( (string) $respuesta_param ) );
            $respuesta_final  = ( '' !== $respuesta_limpia ) ? $respuesta_limpia : null;
        } else {
            $respuesta_final = $fila->respuesta_certificada;
        }

        $fecha_actualizacion = current_time( 'mysql' );

        if ( null === $respuesta_final ) {
            if ( ! $es_admin ) {
                $sql_update = $wpdb->prepare(
                    "UPDATE `{$tabla_folios}`
                     SET estado = %s, respuesta_certificada = NULL, fecha_actualizacion = %s
                     WHERE id_folio = %s AND id_cesfam = %d",
                    $estado_nuevo,
                    $fecha_actualizacion,
                    $fila->id_folio,
                    $cesfam_user
                );
            } else {
                $sql_update = $wpdb->prepare(
                    "UPDATE `{$tabla_folios}`
                     SET estado = %s, respuesta_certificada = NULL, fecha_actualizacion = %s
                     WHERE id_folio = %s",
                    $estado_nuevo,
                    $fecha_actualizacion,
                    $fila->id_folio
                );
            }
        } else {
            if ( ! $es_admin ) {
                $sql_update = $wpdb->prepare(
                    "UPDATE `{$tabla_folios}`
                     SET estado = %s, respuesta_certificada = %s, fecha_actualizacion = %s
                     WHERE id_folio = %s AND id_cesfam = %d",
                    $estado_nuevo,
                    $respuesta_final,
                    $fecha_actualizacion,
                    $fila->id_folio,
                    $cesfam_user
                );
            } else {
                $sql_update = $wpdb->prepare(
                    "UPDATE `{$tabla_folios}`
                     SET estado = %s, respuesta_certificada = %s, fecha_actualizacion = %s
                     WHERE id_folio = %s",
                    $estado_nuevo,
                    $respuesta_final,
                    $fecha_actualizacion,
                    $fila->id_folio
                );
            }
        }

        $actualizado = $wpdb->query( $sql_update );
        if ( false === $actualizado ) {
            return new WP_Error(
                'oirs_update_failed',
                'No fue posible actualizar el estado del folio en este momento.',
                array( 'status' => 500 )
            );
        }

        /* Persiste evento de auditoría JSON con usuario responsable y snapshot de transición. */
        $usuario     = wp_get_current_user();
        $responsable = ( ! empty( $usuario->user_login ) )
            ? (string) $usuario->user_login
            : 'usuario_' . get_current_user_id();

        $logger = new OIRS_Audit_Logger();
        try {
            $logger->registrar_evento(
                (string) $fila->id_folio,
                'CAMBIO_ESTADO',
                $responsable,
                array(
                    'estado_anterior'      => $estado_anterior,
                    'estado_nuevo'         => $estado_nuevo,
                    'respuesta_registrada' => ( null !== $respuesta_final && '' !== $respuesta_final ),
                )
            );
        } catch ( Exception $ex ) {
            /* No expone errores internos de sistema de archivos. */
        }

        $fila->estado                = $estado_nuevo;
        $fila->respuesta_certificada = $respuesta_final;
        $fila->fecha_actualizacion   = $fecha_actualizacion;

        $folio_salida = $this->formatear_folio_salida( $fila, current_time( 'Y-m-d' ) );
        $historial    = $logger->obtener_historial( (string) $fila->id_folio );

        $folio_salida['historial_eventos'] = $this->escapar_historial_eventos(
            $historial['historial_eventos'] ?? array()
        );

        return new WP_REST_Response(
            array(
                'mensaje' => esc_html( 'Estado del folio actualizado correctamente.' ),
                'folio'   => $folio_salida,
            ),
            200
        );
    }

    /**
     * Endpoint GET /oirs/v1/metricas consolidando folios, SLA y encuestas desde MySQL.
     *
     * @return WP_REST_Response
     */
    public function obtener_metricas(): WP_REST_Response {
        global $wpdb;

        $tabla_cesfam    = $wpdb->prefix . 'oirs_cesfam';
        $tabla_folios    = $wpdb->prefix . 'oirs_folios';
        $tabla_encuestas = $wpdb->prefix . 'oirs_encuestas';

        $cesfams = $wpdb->get_results(
            "SELECT id_cesfam, nombre FROM `{$tabla_cesfam}` ORDER BY id_cesfam ASC"
        );
        $folios  = $wpdb->get_results(
            "SELECT id_cesfam, tipo_solicitud, estado, fecha_ingreso FROM `{$tabla_folios}`"
        );

        $por_cesfam = array();
        if ( is_array( $cesfams ) ) {
            foreach ( $cesfams as $c ) {
                $id                = (int) $c->id_cesfam;
                $por_cesfam[ $id ] = array(
                    'id_cesfam'         => $id,
                    'nombre'            => esc_html( (string) $c->nombre ),
                    'total_folios'      => 0,
                    'en_alerta_critica' => 0,
                    'vencidos'          => 0,
                );
            }
        }

        $por_estado = array();
        foreach ( OIRS_Services::estados_validos() as $estado_valido ) {
            $por_estado[ $estado_valido ] = 0;
        }

        $por_tipo = array();
        foreach ( OIRS_Services::tipos_solicitud_validos() as $tipo_valido ) {
            $por_tipo[ $tipo_valido ] = 0;
        }

        $total_folios      = 0;
        $en_alerta_critica = 0;
        $vencidos          = 0;
        $cumplidos         = 0;
        $en_plazo          = 0;
        $fecha_referencia  = current_time( 'Y-m-d' );

        if ( is_array( $folios ) ) {
            foreach ( $folios as $folio ) {
                $total_folios++;
                $id_cesfam = (int) $folio->id_cesfam;
                $estado    = (string) $folio->estado;
                $tipo      = (string) $folio->tipo_solicitud;

                $dias = OIRS_Services::calcular_dias_habiles( (string) $folio->fecha_ingreso, $fecha_referencia );
                $sla  = OIRS_Services::evaluar_sla( $dias, $estado );

                if ( isset( $por_cesfam[ $id_cesfam ] ) ) {
                    $por_cesfam[ $id_cesfam ]['total_folios']++;
                    if ( $sla['alerta_critica'] ) {
                        $por_cesfam[ $id_cesfam ]['en_alerta_critica']++;
                    }
                    if ( $sla['vencido'] ) {
                        $por_cesfam[ $id_cesfam ]['vencidos']++;
                    }
                }

                if ( isset( $por_estado[ $estado ] ) ) {
                    $por_estado[ $estado ]++;
                } else {
                    $por_estado[ esc_html( $estado ) ] = 1;
                }

                if ( isset( $por_tipo[ $tipo ] ) ) {
                    $por_tipo[ $tipo ]++;
                } else {
                    $por_tipo[ esc_html( $tipo ) ] = 1;
                }

                if ( 'cumplido' === $sla['nivel'] ) {
                    $cumplidos++;
                } elseif ( 'normal' === $sla['nivel'] ) {
                    $en_plazo++;
                }

                if ( $sla['alerta_critica'] ) {
                    $en_alerta_critica++;
                }
                if ( $sla['vencido'] ) {
                    $vencidos++;
                }
            }
        }

        $resumen_encuestas = $wpdb->get_row(
            "SELECT
                COUNT(*) AS total_encuestas,
                AVG(calificacion) AS promedio_calificacion,
                AVG(tiempo_espera_adecuado) * 100 AS porcentaje_espera_adecuada
             FROM `{$tabla_encuestas}`"
        );

        $total_encuestas            = ( null !== $resumen_encuestas ) ? (int) $resumen_encuestas->total_encuestas : 0;
        $promedio_calificacion      = ( $total_encuestas > 0 && null !== $resumen_encuestas->promedio_calificacion )
            ? round( (float) $resumen_encuestas->promedio_calificacion, 2 )
            : 0.0;
        $porcentaje_espera_adecuada = ( $total_encuestas > 0 && null !== $resumen_encuestas->porcentaje_espera_adecuada )
            ? round( (float) $resumen_encuestas->porcentaje_espera_adecuada, 1 )
            : 0.0;

        return new WP_REST_Response(
            array(
                'totales'    => array(
                    'total_folios'      => $total_folios,
                    'en_plazo'          => $en_plazo,
                    'cumplidos'         => $cumplidos,
                    'en_alerta_critica' => $en_alerta_critica,
                    'vencidos'          => $vencidos,
                ),
                'por_cesfam' => array_values( $por_cesfam ),
                'por_estado' => $por_estado,
                'por_tipo'   => $por_tipo,
                'encuestas'  => array(
                    'total_encuestas'            => $total_encuestas,
                    'promedio_calificacion'      => $promedio_calificacion,
                    'porcentaje_espera_adecuada' => $porcentaje_espera_adecuada,
                ),
            ),
            200
        );
    }

    /**
     * Endpoint POST /oirs/v1/auth/login (autenticación nativa wp_signon sin wp-login.php).
     *
     * @param WP_REST_Request $request Credenciales de acceso de funcionario.
     * @return WP_REST_Response|WP_Error
     */
    public function iniciar_sesion_frontend( WP_REST_Request $request ) {
        $identificador = sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'usuario' ) ) );
        $password_raw  = $request->get_param( 'password' );
        $password      = is_string( $password_raw ) ? $password_raw : '';
        $recordar      = ( 1 === $this->normalizar_booleano_binario( $request->get_param( 'recordar' ) ) );

        if ( '' === trim( $identificador ) || '' === $password ) {
            return new WP_Error(
                'oirs_auth_empty',
                'Debe ingresar su usuario o correo electrónico y contraseña.',
                array( 'status' => 400 )
            );
        }

        $user_login = trim( $identificador );
        if ( is_email( $user_login ) ) {
            $usuario_por_correo = get_user_by( 'email', $user_login );
            if ( $usuario_por_correo instanceof WP_User ) {
                $user_login = $usuario_por_correo->user_login;
            }
        }

        $resultado = wp_signon(
            array(
                'user_login'    => $user_login,
                'user_password' => $password,
                'remember'      => $recordar,
            ),
            is_ssl()
        );

        if ( is_wp_error( $resultado ) ) {
            return new WP_Error(
                'oirs_auth_invalid',
                'Credenciales inválidas. Verifique su usuario/correo y contraseña.',
                array( 'status' => 401 )
            );
        }

        wp_set_current_user( (int) $resultado->ID );

        $tiene_acceso_oirs = user_can( $resultado, 'manage_options' ) ||
            user_can( $resultado, 'oirs_gestionar_folios_cesfam' ) ||
            user_can( $resultado, 'oirs_ver_todos_folios' ) ||
            user_can( $resultado, 'oirs_ver_metricas_globales' );

        if ( ! $tiene_acceso_oirs ) {
            wp_logout();
            return new WP_Error(
                'oirs_auth_forbidden',
                'Su cuenta no cuenta con permisos habilitados para el portal interno OIRS.',
                array( 'status' => 403 )
            );
        }

        $slug_destino = (
            user_can( $resultado, 'oirs_ver_metricas_globales' ) &&
            ! user_can( $resultado, 'oirs_gestionar_folios_cesfam' ) &&
            ! user_can( $resultado, 'manage_options' )
        ) ? 'oirs-dashboard' : 'oirs-bandeja';

        $pagina_destino = get_page_by_path( $slug_destino, OBJECT, 'page' );
        $redirect_url   = ( null !== $pagina_destino )
            ? (string) get_permalink( $pagina_destino )
            : home_url( '/' . $slug_destino . '/' );

        return new WP_REST_Response(
            array(
                'mensaje'      => esc_html( 'Inicio de sesión exitoso. Redirigiendo...' ),
                'redirect_url' => esc_url_raw( $redirect_url ),
                'usuario'      => array(
                    'id'           => (int) $resultado->ID,
                    'display_name' => esc_html( (string) $resultado->display_name ),
                ),
            ),
            200
        );
    }

    /**
     * Endpoint POST /oirs/v1/auth/logout (cierre de sesión nativo wp_logout).
     *
     * @return WP_REST_Response
     */
    public function cerrar_sesion_frontend(): WP_REST_Response {
        wp_logout();

        $pagina_acceso = get_page_by_path( 'oirs-acceso', OBJECT, 'page' );
        $redirect_url  = ( null !== $pagina_acceso )
            ? (string) get_permalink( $pagina_acceso )
            : home_url( '/oirs-acceso/' );

        return new WP_REST_Response(
            array(
                'mensaje'      => esc_html( 'Sesión cerrada correctamente.' ),
                'redirect_url' => esc_url_raw( $redirect_url ),
            ),
            200
        );
    }

    /**
     * Endpoint GET /oirs/v1/usuarios (listado de cuentas OIRS y catálogo CESFAM).
     *
     * @return WP_REST_Response
     */
    public function listar_usuarios(): WP_REST_Response {
        $mapa_cesfam = $this->obtener_mapa_cesfam();
        $roles_oirs  = array( 'oirs_encargado_cesfam', 'oirs_encargado_depto', 'administrator' );
        $usuarios_wp = get_users(
            array(
                'role__in' => $roles_oirs,
                'orderby'  => 'ID',
                'order'    => 'ASC',
            )
        );

        $lista = array();
        if ( is_array( $usuarios_wp ) ) {
            foreach ( $usuarios_wp as $usuario ) {
                if ( $usuario instanceof WP_User ) {
                    $lista[] = $this->formatear_usuario_salida( $usuario, $mapa_cesfam );
                }
            }
        }

        $catalogo_cesfam = array();
        foreach ( $mapa_cesfam as $id_c => $nombre_c ) {
            $catalogo_cesfam[] = array(
                'id_cesfam' => (int) $id_c,
                'nombre'    => esc_html( $nombre_c ),
            );
        }

        return new WP_REST_Response(
            array(
                'usuarios' => $lista,
                'cesfam'   => $catalogo_cesfam,
                'total'    => count( $lista ),
            ),
            200
        );
    }

    /**
     * Endpoint POST /oirs/v1/usuarios (creación con hashing nativo WP y asignación CESFAM).
     *
     * @param WP_REST_Request $request Datos del nuevo usuario OIRS.
     * @return WP_REST_Response|WP_Error
     */
    public function crear_usuario( WP_REST_Request $request ) {
        $login_raw    = wp_strip_all_tags( (string) $request->get_param( 'user_login' ) );
        $user_login   = sanitize_user( trim( $login_raw ), true );
        $display_name = trim( sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'display_name' ) ) ) );
        $email_raw    = trim( sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'user_email' ) ) ) );
        $password_raw = $request->get_param( 'password' );
        $password     = is_string( $password_raw ) ? $password_raw : '';
        $rol          = sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'rol' ) ) );
        $id_cesfam    = absint( $request->get_param( 'oirs_id_cesfam' ) );

        $roles_permitidos = array( 'oirs_encargado_cesfam', 'oirs_encargado_depto', 'administrator' );

        if ( '' === $user_login || strlen( $user_login ) < 3 || ! validate_username( $user_login ) ) {
            return new WP_Error(
                'oirs_invalid_login',
                'El nombre de usuario es obligatorio (mínimo 3 caracteres alfanuméricos válidos).',
                array( 'status' => 400 )
            );
        }

        if ( username_exists( $user_login ) ) {
            return new WP_Error(
                'oirs_login_exists',
                'El nombre de usuario indicado ya se encuentra registrado.',
                array( 'status' => 400 )
            );
        }

        if ( '' === $display_name ) {
            return new WP_Error(
                'oirs_invalid_display_name',
                'El nombre completo del funcionario es obligatorio.',
                array( 'status' => 400 )
            );
        }

        if ( '' === $email_raw || ! is_email( $email_raw ) ) {
            return new WP_Error(
                'oirs_invalid_email',
                'Debe ingresar un correo electrónico válido.',
                array( 'status' => 400 )
            );
        }

        $user_email = sanitize_email( $email_raw );
        if ( email_exists( $user_email ) ) {
            return new WP_Error(
                'oirs_email_exists',
                'El correo electrónico indicado ya está asociado a otra cuenta.',
                array( 'status' => 400 )
            );
        }

        if ( strlen( $password ) < 8 ) {
            return new WP_Error(
                'oirs_weak_password',
                'La contraseña debe tener al menos 8 caracteres.',
                array( 'status' => 400 )
            );
        }

        if ( ! in_array( $rol, $roles_permitidos, true ) ) {
            return new WP_Error(
                'oirs_invalid_role',
                'El rol seleccionado no es válido para el módulo OIRS.',
                array( 'status' => 400 )
            );
        }

        if ( 'oirs_encargado_cesfam' === $rol ) {
            if ( $id_cesfam <= 0 || ! $this->existe_cesfam( $id_cesfam ) ) {
                return new WP_Error(
                    'oirs_cesfam_required',
                    'Debe asignar un establecimiento CESFAM válido para el rol Encargado OIRS CESFAM.',
                    array( 'status' => 400 )
                );
            }
        }

        $nuevo_id = wp_insert_user(
            array(
                'user_login'   => $user_login,
                'user_pass'    => $password,
                'user_email'   => $user_email,
                'display_name' => $this->recortar_texto( $display_name, 120 ),
                'role'         => $rol,
            )
        );

        if ( is_wp_error( $nuevo_id ) ) {
            return new WP_Error(
                'oirs_user_create_failed',
                'No fue posible crear la cuenta de usuario en este momento.',
                array( 'status' => 500 )
            );
        }

        if ( 'oirs_encargado_cesfam' === $rol ) {
            update_user_meta( (int) $nuevo_id, 'oirs_id_cesfam', $id_cesfam );
            update_user_meta( (int) $nuevo_id, 'id_cesfam', $id_cesfam );
        } else {
            delete_user_meta( (int) $nuevo_id, 'oirs_id_cesfam' );
            delete_user_meta( (int) $nuevo_id, 'id_cesfam' );
        }

        $usuario_creado = get_userdata( (int) $nuevo_id );
        $mapa_cesfam    = $this->obtener_mapa_cesfam();

        return new WP_REST_Response(
            array(
                'mensaje' => esc_html( 'Usuario creado correctamente.' ),
                'usuario' => ( $usuario_creado instanceof WP_User )
                    ? $this->formatear_usuario_salida( $usuario_creado, $mapa_cesfam )
                    : array( 'id' => (int) $nuevo_id ),
            ),
            201
        );
    }

    /**
     * Endpoint PUT/POST /oirs/v1/usuarios/{id} (edición de perfil, rol, CESFAM y clave opcional).
     *
     * @param WP_REST_Request $request Datos actualizados del usuario.
     * @return WP_REST_Response|WP_Error
     */
    public function actualizar_usuario( WP_REST_Request $request ) {
        $user_id = absint( $request->get_param( 'id' ) );
        $usuario = get_userdata( $user_id );

        if ( ! ( $usuario instanceof WP_User ) ) {
            return new WP_Error(
                'oirs_user_not_found',
                'Usuario no encontrado.',
                array( 'status' => 404 )
            );
        }

        $display_name = trim( sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'display_name' ) ) ) );
        $email_raw    = trim( sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'user_email' ) ) ) );
        $password_raw = $request->get_param( 'password' );
        $password     = is_string( $password_raw ) ? $password_raw : '';
        $rol          = sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'rol' ) ) );
        $id_cesfam    = absint( $request->get_param( 'oirs_id_cesfam' ) );

        $roles_permitidos = array( 'oirs_encargado_cesfam', 'oirs_encargado_depto', 'administrator' );

        if ( '' === $display_name ) {
            return new WP_Error(
                'oirs_invalid_display_name',
                'El nombre completo del funcionario es obligatorio.',
                array( 'status' => 400 )
            );
        }

        if ( '' === $email_raw || ! is_email( $email_raw ) ) {
            return new WP_Error(
                'oirs_invalid_email',
                'Debe ingresar un correo electrónico válido.',
                array( 'status' => 400 )
            );
        }

        $user_email     = sanitize_email( $email_raw );
        $correo_duenio  = email_exists( $user_email );
        if ( $correo_duenio && (int) $correo_duenio !== $user_id ) {
            return new WP_Error(
                'oirs_email_exists',
                'El correo electrónico indicado ya pertenece a otra cuenta.',
                array( 'status' => 400 )
            );
        }

        if ( ! in_array( $rol, $roles_permitidos, true ) ) {
            return new WP_Error(
                'oirs_invalid_role',
                'El rol seleccionado no es válido para el módulo OIRS.',
                array( 'status' => 400 )
            );
        }

        if ( $user_id === get_current_user_id() && 'administrator' !== $rol ) {
            return new WP_Error(
                'oirs_self_demote_blocked',
                'No puede remover su propio rol de administrador.',
                array( 'status' => 400 )
            );
        }

        if ( '' !== $password && strlen( $password ) < 8 ) {
            return new WP_Error(
                'oirs_weak_password',
                'La nueva contraseña debe tener al menos 8 caracteres.',
                array( 'status' => 400 )
            );
        }

        if ( 'oirs_encargado_cesfam' === $rol ) {
            if ( $id_cesfam <= 0 || ! $this->existe_cesfam( $id_cesfam ) ) {
                return new WP_Error(
                    'oirs_cesfam_required',
                    'Debe asignar un establecimiento CESFAM válido para el rol Encargado OIRS CESFAM.',
                    array( 'status' => 400 )
                );
            }
        }

        $actualizado = wp_update_user(
            array(
                'ID'           => $user_id,
                'display_name' => $this->recortar_texto( $display_name, 120 ),
                'user_email'   => $user_email,
                'role'         => $rol,
            )
        );

        if ( is_wp_error( $actualizado ) ) {
            return new WP_Error(
                'oirs_user_update_failed',
                'No fue posible actualizar los datos del usuario.',
                array( 'status' => 500 )
            );
        }

        if ( '' !== $password ) {
            wp_set_password( $password, $user_id );
            if ( $user_id === get_current_user_id() ) {
                wp_set_auth_cookie( $user_id, true, is_ssl() );
            }
        }

        if ( 'oirs_encargado_cesfam' === $rol ) {
            update_user_meta( $user_id, 'oirs_id_cesfam', $id_cesfam );
            update_user_meta( $user_id, 'id_cesfam', $id_cesfam );
        } else {
            delete_user_meta( $user_id, 'oirs_id_cesfam' );
            delete_user_meta( $user_id, 'id_cesfam' );
        }

        $usuario_refrescado = get_userdata( $user_id );
        $mapa_cesfam        = $this->obtener_mapa_cesfam();

        return new WP_REST_Response(
            array(
                'mensaje' => esc_html( 'Usuario actualizado correctamente.' ),
                'usuario' => ( $usuario_refrescado instanceof WP_User )
                    ? $this->formatear_usuario_salida( $usuario_refrescado, $mapa_cesfam )
                    : array( 'id' => $user_id ),
            ),
            200
        );
    }

    /**
     * Endpoint DELETE /oirs/v1/usuarios/{id} con bloqueo obligatorio de auto-eliminación.
     *
     * @param WP_REST_Request $request Parámetro id del usuario a eliminar.
     * @return WP_REST_Response|WP_Error
     */
    public function eliminar_usuario( WP_REST_Request $request ) {
        $user_id = absint( $request->get_param( 'id' ) );

        if ( $user_id === get_current_user_id() ) {
            return new WP_Error(
                'oirs_self_delete_blocked',
                'No está permitido eliminar su propia cuenta de administrador.',
                array( 'status' => 400 )
            );
        }

        $usuario = get_userdata( $user_id );
        if ( ! ( $usuario instanceof WP_User ) ) {
            return new WP_Error(
                'oirs_user_not_found',
                'Usuario no encontrado.',
                array( 'status' => 404 )
            );
        }

        if ( ! function_exists( 'wp_delete_user' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $eliminado = wp_delete_user( $user_id, get_current_user_id() );
        if ( ! $eliminado ) {
            return new WP_Error(
                'oirs_user_delete_failed',
                'No fue posible eliminar la cuenta seleccionada.',
                array( 'status' => 500 )
            );
        }

        return new WP_REST_Response(
            array(
                'mensaje' => esc_html( 'Usuario eliminado correctamente.' ),
                'id'      => $user_id,
            ),
            200
        );
    }

    /**
     * Determina si el usuario autenticado posee visibilidad global sobre todos los CESFAM.
     *
     * @return bool
     */
    private function es_acceso_global(): bool {
        return current_user_can( 'manage_options' ) || current_user_can( 'oirs_ver_todos_folios' );
    }

    /**
     * Obtiene el id_cesfam asignado al usuario actual en wp_usermeta (clave v2.0 oirs_id_cesfam).
     *
     * @return int
     */
    private function obtener_cesfam_usuario_actual(): int {
        return OIRS_Database::obtener_id_cesfam_usuario( get_current_user_id() );
    }

    /**
     * Retorna un mapa asociativo id_cesfam => nombre desde la tabla oirs_cesfam.
     *
     * @return array<int, string>
     */
    private function obtener_mapa_cesfam(): array {
        global $wpdb;

        $tabla = $wpdb->prefix . 'oirs_cesfam';
        $filas = $wpdb->get_results( "SELECT id_cesfam, nombre FROM `{$tabla}` ORDER BY id_cesfam ASC" );
        $mapa  = array();

        if ( is_array( $filas ) ) {
            foreach ( $filas as $fila ) {
                $mapa[ (int) $fila->id_cesfam ] = (string) $fila->nombre;
            }
        }

        return $mapa;
    }

    /**
     * Formatea y escapa los metadatos públicos de una cuenta de funcionario OIRS.
     *
     * @param WP_User            $usuario     Instancia WP_User.
     * @param array<int, string> $mapa_cesfam Mapa de establecimientos.
     * @return array
     */
    private function formatear_usuario_salida( WP_User $usuario, array $mapa_cesfam ): array {
        $roles          = (array) $usuario->roles;
        $rol_principal  = isset( $roles[0] ) ? (string) $roles[0] : '';
        $etiquetas_rol  = array(
            'administrator'         => 'Administrador',
            'oirs_encargado_depto'  => 'Encargado OIRS Depto. Salud',
            'oirs_encargado_cesfam' => 'Encargado OIRS CESFAM',
        );
        $id_cesfam      = ( 'oirs_encargado_cesfam' === $rol_principal )
            ? OIRS_Database::obtener_id_cesfam_usuario( (int) $usuario->ID )
            : 0;
        $nombre_cesfam  = ( $id_cesfam > 0 && isset( $mapa_cesfam[ $id_cesfam ] ) )
            ? $mapa_cesfam[ $id_cesfam ]
            : ( ( 'oirs_encargado_cesfam' === $rol_principal ) ? 'Sin asignar' : 'Nivel Comunal' );

        return array(
            'id'                => (int) $usuario->ID,
            'user_login'        => esc_html( (string) $usuario->user_login ),
            'display_name'      => esc_html( (string) $usuario->display_name ),
            'user_email'        => esc_html( (string) $usuario->user_email ),
            'rol'               => esc_html( $rol_principal ),
            'rol_etiqueta'      => esc_html( $etiquetas_rol[ $rol_principal ] ?? $rol_principal ),
            'oirs_id_cesfam'    => $id_cesfam,
            'nombre_cesfam'     => esc_html( $nombre_cesfam ),
            'es_usuario_actual' => ( (int) $usuario->ID === get_current_user_id() ),
        );
    }

    /**
     * Verifica la existencia de un establecimiento en la tabla maestra oirs_cesfam.
     *
     * @param int $id_cesfam Identificador del establecimiento.
     * @return bool
     */
    private function existe_cesfam( int $id_cesfam ): bool {
        global $wpdb;

        $tabla_cesfam = $wpdb->prefix . 'oirs_cesfam';
        $encontrado   = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id_cesfam FROM `{$tabla_cesfam}` WHERE id_cesfam = %d LIMIT 1",
                $id_cesfam
            )
        );

        return ( null !== $encontrado );
    }

    /**
     * Calcula el siguiente identificador de folio anual en formato OIRS-YYYY-0001.
     *
     * @param int $desplazamiento Desplazamiento adicional para reintentos por concurrencia.
     * @return string
     */
    private function generar_siguiente_folio( int $desplazamiento = 0 ): string {
        global $wpdb;

        $tabla_folios = $wpdb->prefix . 'oirs_folios';
        $anio_actual  = (int) date( 'Y', (int) current_time( 'timestamp' ) );
        $prefijo      = sprintf( 'OIRS-%04d-', $anio_actual );
        $patron_like  = $wpdb->esc_like( $prefijo ) . '%';

        $max_correlativo = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(CAST(SUBSTRING_INDEX(id_folio, '-', -1) AS UNSIGNED))
                 FROM `{$tabla_folios}`
                 WHERE id_folio LIKE %s",
                $patron_like
            )
        );

        return OIRS_Services::generar_id_folio( $max_correlativo + 1 + $desplazamiento, $anio_actual );
    }

    /**
     * Formatea y escapa un registro de folio añadiendo métricas SLA calculadas.
     *
     * @param object $fila             Registro recuperado desde MySQL.
     * @param string $fecha_referencia Fecha de referencia (Y-m-d) para el cálculo SLA.
     * @return array
     */
    private function formatear_folio_salida( object $fila, string $fecha_referencia ): array {
        $dias_habiles = OIRS_Services::calcular_dias_habiles( (string) $fila->fecha_ingreso, $fecha_referencia );
        $sla          = OIRS_Services::evaluar_sla( $dias_habiles, (string) $fila->estado );

        return array(
            'id_folio'               => esc_html( (string) $fila->id_folio ),
            'id_cesfam'              => (int) $fila->id_cesfam,
            'nombre_cesfam'          => isset( $fila->nombre_cesfam ) ? esc_html( (string) $fila->nombre_cesfam ) : '',
            'rut_ciudadano'          => ( null !== $fila->rut_ciudadano ) ? esc_html( (string) $fila->rut_ciudadano ) : null,
            'nombre_ciudadano'       => esc_html( (string) $fila->nombre_ciudadano ),
            'telefono'               => ( null !== $fila->telefono ) ? esc_html( (string) $fila->telefono ) : null,
            'correo'                 => ( null !== $fila->correo ) ? esc_html( (string) $fila->correo ) : null,
            'tipo_solicitud'         => esc_html( (string) $fila->tipo_solicitud ),
            'motivo'                 => esc_html( (string) $fila->motivo ),
            'estado'                 => esc_html( (string) $fila->estado ),
            'respuesta_certificada'  => ( null !== $fila->respuesta_certificada ) ? esc_html( (string) $fila->respuesta_certificada ) : null,
            'fecha_ingreso'          => esc_html( (string) $fila->fecha_ingreso ),
            'fecha_actualizacion'    => ( null !== $fila->fecha_actualizacion ) ? esc_html( (string) $fila->fecha_actualizacion ) : null,
            'seguimiento_disponible' => ( null !== $fila->rut_ciudadano || null !== $fila->telefono ),
            'dias_habiles'           => $sla['dias_habiles'],
            'alerta_critica'         => $sla['alerta_critica'],
            'vencido'                => $sla['vencido'],
            'nivel_sla'              => $sla['nivel'],
        );
    }

    /**
     * Escapa los valores textuales de la línea de tiempo de auditoría JSON antes de responder.
     *
     * @param array $eventos Eventos leídos desde OIRS_Audit_Logger.
     * @return array
     */
    private function escapar_historial_eventos( array $eventos ): array {
        $salida = array();

        foreach ( $eventos as $evento ) {
            if ( ! is_array( $evento ) ) {
                continue;
            }

            $snapshot_seguro = array();
            if ( isset( $evento['detalles_snapshot'] ) && is_array( $evento['detalles_snapshot'] ) ) {
                foreach ( $evento['detalles_snapshot'] as $clave => $valor ) {
                    $clave_segura = esc_html( (string) $clave );
                    if ( is_string( $valor ) ) {
                        $snapshot_seguro[ $clave_segura ] = esc_html( $valor );
                    } elseif ( is_bool( $valor ) || is_int( $valor ) || is_float( $valor ) || null === $valor ) {
                        $snapshot_seguro[ $clave_segura ] = $valor;
                    } else {
                        $snapshot_seguro[ $clave_segura ] = esc_html( (string) wp_json_encode( $valor ) );
                    }
                }
            }

            $salida[] = array(
                'evento_id'           => isset( $evento['evento_id'] ) ? esc_html( (string) $evento['evento_id'] ) : '',
                'timestamp'           => isset( $evento['timestamp'] ) ? esc_html( (string) $evento['timestamp'] ) : '',
                'accion'              => isset( $evento['accion'] ) ? esc_html( (string) $evento['accion'] ) : '',
                'usuario_responsable' => isset( $evento['usuario_responsable'] ) ? esc_html( (string) $evento['usuario_responsable'] ) : '',
                'detalles_snapshot'   => $snapshot_seguro,
            );
        }

        return $salida;
    }

    /**
     * Convierte un parámetro booleano/binario recibido en 0 o 1 estricto.
     *
     * @param mixed $valor Valor enviado en la solicitud.
     * @return int|null 0, 1 o null si es inválido.
     */
    private function normalizar_booleano_binario( $valor ): ?int {
        if ( is_bool( $valor ) ) {
            return $valor ? 1 : 0;
        }

        if ( is_int( $valor ) && ( 0 === $valor || 1 === $valor ) ) {
            return $valor;
        }

        if ( is_string( $valor ) ) {
            $limpio = strtolower( trim( $valor ) );
            if ( in_array( $limpio, array( '1', 'true' ), true ) ) {
                return 1;
            }
            if ( in_array( $limpio, array( '0', 'false' ), true ) ) {
                return 0;
            }
        }

        return null;
    }

    /**
     * Recorta una cadena respetando codificación UTF-8 cuando está disponible.
     *
     * @param string $texto Texto de entrada.
     * @param int    $largo Longitud máxima permitida.
     * @return string
     */
    private function recortar_texto( string $texto, int $largo ): string {
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $texto, 0, $largo, 'UTF-8' );
        }

        return substr( $texto, 0, $largo );
    }
}

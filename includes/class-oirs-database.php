<?php
/**
 * Gestor de esquema relacional InnoDB, roles RBAC y datos semilla idempotentes.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OIRS_Database {

    /* Lista de capacidades personalizadas del módulo OIRS. */
    private const CAPACIDADES_OIRS = array(
        'oirs_gestionar_folios_cesfam',
        'oirs_ver_metricas_globales',
        'oirs_ver_todos_folios',
    );

    /**
     * Crea las tablas relacionales en MySQL con motor InnoDB y restricciones FK reales.
     *
     * @return void
     */
    public function instalar(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $tabla_cesfam    = $wpdb->prefix . 'oirs_cesfam';
        $tabla_folios    = $wpdb->prefix . 'oirs_folios';
        $tabla_encuestas = $wpdb->prefix . 'oirs_encuestas';

        /* Tabla maestra de establecimientos CESFAM de la comuna. */
        $sql_cesfam = "CREATE TABLE IF NOT EXISTS `{$tabla_cesfam}` (
            `id_cesfam` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `nombre` VARCHAR(100) NOT NULL,
            `direccion` VARCHAR(200) NOT NULL,
            PRIMARY KEY (`id_cesfam`),
            UNIQUE KEY `uq_cesfam_nombre` (`nombre`)
        ) ENGINE=InnoDB {$charset_collate};";

        /* Tabla transaccional de folios OIRS con integridad referencial estricta. */
        $sql_folios = "CREATE TABLE IF NOT EXISTS `{$tabla_folios}` (
            `id_folio` VARCHAR(20) NOT NULL,
            `id_cesfam` INT UNSIGNED NOT NULL,
            `rut_ciudadano` VARCHAR(12) NULL DEFAULT NULL,
            `nombre_ciudadano` VARCHAR(120) NOT NULL,
            `telefono` VARCHAR(20) NULL DEFAULT NULL,
            `correo` VARCHAR(120) NULL DEFAULT NULL,
            `tipo_solicitud` VARCHAR(20) NOT NULL,
            `motivo` TEXT NOT NULL,
            `estado` VARCHAR(20) NOT NULL DEFAULT 'Ingresado',
            `respuesta_certificada` TEXT NULL DEFAULT NULL,
            `fecha_ingreso` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `fecha_actualizacion` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id_folio`),
            INDEX `idx_folios_cesfam_estado` (`id_cesfam`, `estado`),
            INDEX `idx_folios_fecha_ingreso` (`fecha_ingreso`),
            INDEX `idx_folios_tipo` (`tipo_solicitud`),
            CONSTRAINT `fk_oirs_folios_cesfam`
                FOREIGN KEY (`id_cesfam`)
                REFERENCES `{$tabla_cesfam}` (`id_cesfam`)
                ON DELETE RESTRICT
                ON UPDATE CASCADE
        ) ENGINE=InnoDB {$charset_collate};";

        /* Tabla de encuestas ciudadanas anónimas vinculadas a cada establecimiento. */
        $sql_encuestas = "CREATE TABLE IF NOT EXISTS `{$tabla_encuestas}` (
            `id_encuesta` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_cesfam` INT UNSIGNED NOT NULL,
            `calificacion` TINYINT UNSIGNED NOT NULL,
            `tiempo_espera_adecuado` TINYINT(1) NOT NULL DEFAULT 1,
            `comentario` TEXT NULL DEFAULT NULL,
            `fecha_ingreso` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id_encuesta`),
            INDEX `idx_encuestas_cesfam_fecha` (`id_cesfam`, `fecha_ingreso`),
            CONSTRAINT `fk_oirs_encuestas_cesfam`
                FOREIGN KEY (`id_cesfam`)
                REFERENCES `{$tabla_cesfam}` (`id_cesfam`)
                ON DELETE RESTRICT
                ON UPDATE CASCADE
        ) ENGINE=InnoDB {$charset_collate};";

        $wpdb->query( $sql_cesfam );
        $wpdb->query( $sql_folios );
        $wpdb->query( $sql_encuestas );
    }

    /**
     * Registra de forma idempotente los roles y capacidades RBAC del módulo OIRS.
     *
     * @return void
     */
    public function registrar_roles(): void {
        /* Rol operativo acotado a un CESFAM específico. */
        $rol_cesfam = get_role( 'oirs_encargado_cesfam' );
        if ( null === $rol_cesfam ) {
            add_role(
                'oirs_encargado_cesfam',
                'Encargado OIRS CESFAM',
                array(
                    'read'                         => true,
                    'oirs_gestionar_folios_cesfam' => true,
                )
            );
        } else {
            $rol_cesfam->add_cap( 'read' );
            $rol_cesfam->add_cap( 'oirs_gestionar_folios_cesfam' );
        }

        /* Rol directivo con visibilidad consolidada del Departamento de Salud. */
        $rol_depto = get_role( 'oirs_encargado_depto' );
        if ( null === $rol_depto ) {
            add_role(
                'oirs_encargado_depto',
                'Encargado OIRS Depto. Salud',
                array(
                    'read'                       => true,
                    'oirs_ver_metricas_globales' => true,
                    'oirs_ver_todos_folios'      => true,
                )
            );
        } else {
            $rol_depto->add_cap( 'read' );
            $rol_depto->add_cap( 'oirs_ver_metricas_globales' );
            $rol_depto->add_cap( 'oirs_ver_todos_folios' );
        }

        /* Asigna todas las capacidades OIRS al rol administrator de WordPress. */
        $rol_admin = get_role( 'administrator' );
        if ( null !== $rol_admin ) {
            foreach ( self::CAPACIDADES_OIRS as $capacidad ) {
                $rol_admin->add_cap( $capacidad );
            }
        }
    }

    /**
     * Siembra establecimientos, usuarios, folios con auditoría JSON y encuestas de forma idempotente.
     *
     * @return void
     */
    public function sembrar_datos_demo(): void {
        $mapa_cesfam = $this->sembrar_cesfam();

        if ( empty( $mapa_cesfam ) ) {
            return;
        }

        $this->sembrar_usuarios_demo( $mapa_cesfam );
        $this->sembrar_folios_demo( $mapa_cesfam );
        $this->sembrar_encuestas_demo( $mapa_cesfam );
    }

    /**
     * Inserta los cuatro establecimientos CESFAM ficticios sin duplicarlos.
     *
     * @return array<string, int> Mapa nombre => id_cesfam.
     */
    private function sembrar_cesfam(): array {
        global $wpdb;

        $tabla_cesfam     = $wpdb->prefix . 'oirs_cesfam';
        $establecimientos = array(
            array(
                'nombre'    => 'CESFAM Padre Las Casas',
                'direccion' => 'Av. Guido Beck de Ramberga 1050, Padre Las Casas',
            ),
            array(
                'nombre'    => 'CESFAM Pulmahue',
                'direccion' => 'Av. Pulmahue 1420, Padre Las Casas',
            ),
            array(
                'nombre'    => 'CESFAM Conunhueno',
                'direccion' => 'Calle Conunhueno 580, Padre Las Casas',
            ),
            array(
                'nombre'    => 'CESFAM Barroso',
                'direccion' => 'Av. Barroso 890, Padre Las Casas',
            ),
        );

        $mapa_ids = array();

        foreach ( $establecimientos as $cesfam ) {
            $id_existente = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id_cesfam FROM `{$tabla_cesfam}` WHERE nombre = %s LIMIT 1",
                    $cesfam['nombre']
                )
            );

            if ( null !== $id_existente ) {
                $mapa_ids[ $cesfam['nombre'] ] = (int) $id_existente;
                continue;
            }

            $insertado = $wpdb->insert(
                $tabla_cesfam,
                array(
                    'nombre'    => $cesfam['nombre'],
                    'direccion' => $cesfam['direccion'],
                ),
                array( '%s', '%s' )
            );

            if ( false !== $insertado ) {
                $mapa_ids[ $cesfam['nombre'] ] = (int) $wpdb->insert_id;
            }
        }

        return $mapa_ids;
    }

    /**
     * Crea los usuarios demostrativos si no existen, sin credenciales hardcodeadas.
     *
     * @param array<string, int> $mapa_cesfam Mapa nombre => id_cesfam.
     * @return void
     */
    private function sembrar_usuarios_demo( array $mapa_cesfam ): void {
        $id_plc      = $mapa_cesfam['CESFAM Padre Las Casas'] ?? null;
        $id_pulmahue = $mapa_cesfam['CESFAM Pulmahue'] ?? null;

        $usuarios = array(
            array(
                'user_login'   => 'oirs_cesfam1',
                'user_email'   => 'oirs.cesfam1@saludplc.local',
                'display_name' => 'Encargado OIRS CESFAM Padre Las Casas',
                'role'         => 'oirs_encargado_cesfam',
                'id_cesfam'    => $id_plc,
            ),
            array(
                'user_login'   => 'oirs_cesfam2',
                'user_email'   => 'oirs.cesfam2@saludplc.local',
                'display_name' => 'Encargado OIRS CESFAM Pulmahue',
                'role'         => 'oirs_encargado_cesfam',
                'id_cesfam'    => $id_pulmahue,
            ),
            array(
                'user_login'   => 'oirs_depto',
                'user_email'   => 'oirs.depto@saludplc.local',
                'display_name' => 'Encargado OIRS Depto. Salud',
                'role'         => 'oirs_encargado_depto',
                'id_cesfam'    => null,
            ),
        );

        foreach ( $usuarios as $datos_usuario ) {
            $user_id = username_exists( $datos_usuario['user_login'] );

            if ( ! $user_id ) {
                $clave_semilla = defined( 'OIRS_DEMO_SEED_PASS' )
                    ? OIRS_DEMO_SEED_PASS
                    : wp_generate_password( 16, true );

                $user_id = wp_insert_user(
                    array(
                        'user_login'   => $datos_usuario['user_login'],
                        'user_pass'    => $clave_semilla,
                        'user_email'   => $datos_usuario['user_email'],
                        'display_name' => $datos_usuario['display_name'],
                        'role'         => $datos_usuario['role'],
                    )
                );

                if ( is_wp_error( $user_id ) ) {
                    continue;
                }
            }

            /* Vincula el establecimiento al encargado de CESFAM sin sobreescribir si ya existe. */
            if ( null !== $datos_usuario['id_cesfam'] ) {
                $id_cesfam_actual = self::obtener_id_cesfam_usuario( (int) $user_id );
                if ( $id_cesfam_actual <= 0 ) {
                    update_user_meta( (int) $user_id, 'oirs_id_cesfam', (int) $datos_usuario['id_cesfam'] );
                    update_user_meta( (int) $user_id, 'id_cesfam', (int) $datos_usuario['id_cesfam'] );
                } elseif ( '' === get_user_meta( (int) $user_id, 'oirs_id_cesfam', true ) ) {
                    update_user_meta( (int) $user_id, 'oirs_id_cesfam', $id_cesfam_actual );
                }
            }
        }
    }

    /**
     * Obtiene el identificador de CESFAM de un usuario priorizando la clave v2.0 oirs_id_cesfam.
     *
     * @param int $user_id Identificador del usuario de WordPress.
     * @return int
     */
    public static function obtener_id_cesfam_usuario( int $user_id ): int {
        if ( $user_id <= 0 ) {
            return 0;
        }

        $id_v2 = absint( get_user_meta( $user_id, 'oirs_id_cesfam', true ) );
        if ( $id_v2 > 0 ) {
            return $id_v2;
        }

        return absint( get_user_meta( $user_id, 'id_cesfam', true ) );
    }

    /**
     * Migra de forma idempotente la clave heredada id_cesfam hacia oirs_id_cesfam.
     *
     * @return void
     */
    public function migrar_meta_cesfam(): void {
        $usuarios = get_users(
            array(
                'role__in' => array( 'oirs_encargado_cesfam' ),
                'fields'   => 'ID',
            )
        );

        if ( ! is_array( $usuarios ) ) {
            return;
        }

        foreach ( $usuarios as $user_id ) {
            $uid     = (int) $user_id;
            $meta_v2 = absint( get_user_meta( $uid, 'oirs_id_cesfam', true ) );
            if ( $meta_v2 > 0 ) {
                continue;
            }

            $meta_v1 = absint( get_user_meta( $uid, 'id_cesfam', true ) );
            if ( $meta_v1 > 0 ) {
                update_user_meta( $uid, 'oirs_id_cesfam', $meta_v1 );
            }
        }
    }

    /**
     * Inserta cuatro folios ficticios y sus archivos iniciales de auditoría JSON.
     *
     * @param array<string, int> $mapa_cesfam Mapa nombre => id_cesfam.
     * @return void
     */
    private function sembrar_folios_demo( array $mapa_cesfam ): void {
        global $wpdb;

        if ( ! isset( $mapa_cesfam['CESFAM Padre Las Casas'], $mapa_cesfam['CESFAM Pulmahue'] ) ) {
            return;
        }

        $tabla_folios = $wpdb->prefix . 'oirs_folios';
        $ahora_ts     = (int) current_time( 'timestamp' );
        $logger       = new OIRS_Audit_Logger();

        $folios_demo = array(
            array(
                'id_folio'              => 'OIRS-2026-0001',
                'id_cesfam'             => $mapa_cesfam['CESFAM Padre Las Casas'],
                'rut_ciudadano'         => '12345678-5',
                'nombre_ciudadano'      => 'María Elena Soto Riffo',
                'telefono'              => '+56911110001',
                'correo'                => 'maria.soto@ejemplo.local',
                'tipo_solicitud'        => 'Reclamo',
                'motivo'                => 'Demora en la reposición de medicamentos crónicos en farmacia del establecimiento.',
                'estado'                => 'En proceso',
                'respuesta_certificada' => null,
                'fecha_ingreso'         => date( 'Y-m-d H:i:s', strtotime( '-20 days', $ahora_ts ) ),
                'fecha_actualizacion'   => date( 'Y-m-d H:i:s', strtotime( '-10 days', $ahora_ts ) ),
            ),
            array(
                'id_folio'              => 'OIRS-2026-0002',
                'id_cesfam'             => $mapa_cesfam['CESFAM Padre Las Casas'],
                'rut_ciudadano'         => null,
                'nombre_ciudadano'      => 'Ciudadano Anónimo',
                'telefono'              => null,
                'correo'                => null,
                'tipo_solicitud'        => 'Sugerencia',
                'motivo'                => 'Instalar señalética más visible en la sala de espera infantil y mejorar ventilación.',
                'estado'                => 'Ingresado',
                'respuesta_certificada' => null,
                'fecha_ingreso'         => date( 'Y-m-d H:i:s', strtotime( '-3 days', $ahora_ts ) ),
                'fecha_actualizacion'   => null,
            ),
            array(
                'id_folio'              => 'OIRS-2026-0003',
                'id_cesfam'             => $mapa_cesfam['CESFAM Pulmahue'],
                'rut_ciudadano'         => '16234567-2',
                'nombre_ciudadano'      => 'Carlos Andrés Mena Paredes',
                'telefono'              => '+56911110003',
                'correo'                => 'carlos.mena@ejemplo.local',
                'tipo_solicitud'        => 'Consulta',
                'motivo'                => 'Consulta sobre horarios vigentes de atención dental vespertina para personas mayores.',
                'estado'                => 'Respondido',
                'respuesta_certificada' => 'Se informa que la atención dental vespertina funciona de lunes a jueves entre 17:00 y 20:00 horas previa inscripción en SOME.',
                'fecha_ingreso'         => date( 'Y-m-d H:i:s', strtotime( '-8 days', $ahora_ts ) ),
                'fecha_actualizacion'   => date( 'Y-m-d H:i:s', strtotime( '-2 days', $ahora_ts ) ),
            ),
            array(
                'id_folio'              => 'OIRS-2026-0004',
                'id_cesfam'             => $mapa_cesfam['CESFAM Pulmahue'],
                'rut_ciudadano'         => '11111111-1',
                'nombre_ciudadano'      => 'Patricia Loreto Vera Campos',
                'telefono'              => '+56911110004',
                'correo'                => 'patricia.vera@ejemplo.local',
                'tipo_solicitud'        => 'Felicitacion',
                'motivo'                => 'Reconocimiento al equipo de enfermería de vacunatorio por su trato cordial y oportuno.',
                'estado'                => 'Ingresado',
                'respuesta_certificada' => null,
                'fecha_ingreso'         => date( 'Y-m-d H:i:s', strtotime( '-1 day', $ahora_ts ) ),
                'fecha_actualizacion'   => null,
            ),
        );

        foreach ( $folios_demo as $folio ) {
            $existe = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id_folio FROM `{$tabla_folios}` WHERE id_folio = %s LIMIT 1",
                    $folio['id_folio']
                )
            );

            if ( null === $existe ) {
                $datos_insert   = array();
                $formatos       = array();
                $mapa_formatos  = array(
                    'id_folio'              => '%s',
                    'id_cesfam'             => '%d',
                    'rut_ciudadano'         => '%s',
                    'nombre_ciudadano'      => '%s',
                    'telefono'              => '%s',
                    'correo'                => '%s',
                    'tipo_solicitud'        => '%s',
                    'motivo'                => '%s',
                    'estado'                => '%s',
                    'respuesta_certificada' => '%s',
                    'fecha_ingreso'         => '%s',
                    'fecha_actualizacion'   => '%s',
                );

                /* Omite columnas opcionales en null para preservar valores SQL NULL explícitos. */
                foreach ( $folio as $columna => $valor ) {
                    if ( null === $valor ) {
                        continue;
                    }
                    $datos_insert[ $columna ] = $valor;
                    $formatos[]               = $mapa_formatos[ $columna ];
                }

                $wpdb->insert( $tabla_folios, $datos_insert, $formatos );
            }

            /* Genera el archivo de auditoría JSON inicial solo si aún no registra eventos. */
            $historial = $logger->obtener_historial( $folio['id_folio'] );
            if ( empty( $historial['historial_eventos'] ) ) {
                $logger->registrar_evento(
                    $folio['id_folio'],
                    'INGRESO_INICIAL_SEMILLA',
                    'sistema_oirs',
                    array(
                        'id_cesfam'      => $folio['id_cesfam'],
                        'tipo_solicitud' => $folio['tipo_solicitud'],
                        'estado'         => $folio['estado'],
                        'anonimo'        => ( null === $folio['rut_ciudadano'] ),
                    )
                );
            }
        }
    }

    /**
     * Inserta tres encuestas anónimas ficticias únicamente si la tabla está vacía.
     *
     * @param array<string, int> $mapa_cesfam Mapa nombre => id_cesfam.
     * @return void
     */
    private function sembrar_encuestas_demo( array $mapa_cesfam ): void {
        global $wpdb;

        $tabla_encuestas = $wpdb->prefix . 'oirs_encuestas';
        $total_existente = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tabla_encuestas}`" );

        if ( $total_existente > 0 ) {
            return;
        }

        if ( ! isset( $mapa_cesfam['CESFAM Padre Las Casas'], $mapa_cesfam['CESFAM Pulmahue'], $mapa_cesfam['CESFAM Conunhueno'] ) ) {
            return;
        }

        $ahora_ts  = (int) current_time( 'timestamp' );
        $encuestas = array(
            array(
                'id_cesfam'              => $mapa_cesfam['CESFAM Padre Las Casas'],
                'calificacion'           => 4,
                'tiempo_espera_adecuado' => 1,
                'comentario'             => 'Buena atención en mesón de informaciones y orientación oportuna.',
                'fecha_ingreso'          => date( 'Y-m-d H:i:s', strtotime( '-5 days', $ahora_ts ) ),
            ),
            array(
                'id_cesfam'              => $mapa_cesfam['CESFAM Pulmahue'],
                'calificacion'           => 5,
                'tiempo_espera_adecuado' => 1,
                'comentario'             => 'Excelente disposición del equipo de salud y tiempos de atención adecuados.',
                'fecha_ingreso'          => date( 'Y-m-d H:i:s', strtotime( '-4 days', $ahora_ts ) ),
            ),
            array(
                'id_cesfam'              => $mapa_cesfam['CESFAM Conunhueno'],
                'calificacion'           => 2,
                'tiempo_espera_adecuado' => 0,
                'comentario'             => 'El tiempo de espera en sala durante la mañana fue prolongado.',
                'fecha_ingreso'          => date( 'Y-m-d H:i:s', strtotime( '-2 days', $ahora_ts ) ),
            ),
        );

        foreach ( $encuestas as $encuesta ) {
            $wpdb->insert(
                $tabla_encuestas,
                $encuesta,
                array( '%d', '%d', '%d', '%s', '%s' )
            );
        }
    }
}

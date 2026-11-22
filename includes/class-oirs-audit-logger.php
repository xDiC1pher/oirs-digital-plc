<?php
/**
 * Gestor de auditoría híbrida en formato JSON por folio OIRS.
 *
 * Desacoplado de funciones globales de WordPress para permitir ejecución
 * aislada en pruebas unitarias con PHPUnit.
 */

class OIRS_Audit_Logger {

    /* Directorio base donde se almacenan los archivos JSON de auditoría. */
    private string $ruta_base;

    /**
     * Inicializa el logger con la ruta base indicada o el directorio del plugin.
     *
     * @param string|null $ruta_base Ruta de almacenamiento para los archivos JSON.
     */
    public function __construct( ?string $ruta_base = null ) {
        if ( null === $ruta_base || '' === trim( $ruta_base ) ) {
            if ( defined( 'OIRS_PLUGIN_DIR' ) ) {
                $ruta_base = OIRS_PLUGIN_DIR . 'storage/logs/';
            } elseif ( defined( 'OIRS_DIGITAL_STORAGE_PATH' ) ) {
                $ruta_base = OIRS_DIGITAL_STORAGE_PATH;
            } else {
                $ruta_base = dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR;
            }
        }

        $this->ruta_base = rtrim( $ruta_base, "/\\" ) . DIRECTORY_SEPARATOR;
    }

    /**
     * Sanitiza estrictamente el identificador de folio para prevenir Path Traversal.
     *
     * @param string $folio_id Identificador del folio recibido.
     * @return string Identificador compuesto únicamente por [A-Za-z0-9_-].
     * @throws InvalidArgumentException Si el identificador queda vacío tras sanitizar.
     */
    public function sanitizar_folio_id( string $folio_id ): string {
        $sanitizado = preg_replace( '/[^A-Za-z0-9_-]/', '', trim( $folio_id ) );

        if ( ! is_string( $sanitizado ) || '' === $sanitizado ) {
            throw new InvalidArgumentException( 'El identificador de folio es inválido para registro de auditoría.' );
        }

        return $sanitizado;
    }

    /**
     * Construye la ruta completa segura del archivo de auditoría del folio.
     *
     * @param string $folio_id Identificador del folio.
     * @return string Ruta absoluta del archivo audit_{folio_id}.json.
     */
    public function obtener_ruta_archivo( string $folio_id ): string {
        $folio_seguro   = $this->sanitizar_folio_id( $folio_id );
        $nombre_archivo = basename( 'audit_' . $folio_seguro . '.json' );

        return $this->ruta_base . $nombre_archivo;
    }

    /**
     * Registra un evento de auditoría en el documento JSON del folio usando bloqueo exclusivo.
     *
     * @param string $folio_id            Identificador del folio.
     * @param string $accion              Acción ejecutada sobre el folio.
     * @param string $usuario_responsable Usuario o actor responsable del cambio.
     * @param array  $detalles_snapshot   Instantánea contextual del evento.
     * @return array Documento actualizado con folio_id e historial_eventos.
     * @throws RuntimeException Si no es posible crear el directorio o escribir el archivo.
     */
    public function registrar_evento(
        string $folio_id,
        string $accion,
        string $usuario_responsable,
        array $detalles_snapshot = array()
    ): array {
        $folio_seguro = $this->sanitizar_folio_id( $folio_id );
        $this->asegurar_directorio();
        $ruta_archivo = $this->obtener_ruta_archivo( $folio_seguro );

        $puntero = fopen( $ruta_archivo, 'c+' );
        if ( false === $puntero ) {
            throw new RuntimeException( 'No se pudo abrir el archivo de auditoría para escritura.' );
        }

        try {
            if ( ! flock( $puntero, LOCK_EX ) ) {
                throw new RuntimeException( 'No se pudo obtener bloqueo exclusivo sobre el archivo de auditoría.' );
            }

            rewind( $puntero );
            $contenido_actual = stream_get_contents( $puntero );
            $documento        = $this->normalizar_documento( $folio_seguro, $contenido_actual );

            $evento = array(
                'evento_id'           => $this->generar_evento_id(),
                'timestamp'           => $this->generar_timestamp_utc(),
                'accion'              => trim( $accion ),
                'usuario_responsable' => trim( $usuario_responsable ),
                'detalles_snapshot'   => $detalles_snapshot,
            );

            $documento['historial_eventos'][] = $evento;

            $documento_serializable = $this->preparar_para_json( $documento );
            $json_codificado        = json_encode(
                $documento_serializable,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            );

            if ( false === $json_codificado ) {
                throw new RuntimeException( 'Error al codificar el documento de auditoría en formato JSON.' );
            }

            ftruncate( $puntero, 0 );
            rewind( $puntero );

            $escritos = fwrite( $puntero, $json_codificado . PHP_EOL );
            if ( false === $escritos ) {
                throw new RuntimeException( 'Error al persistir el archivo JSON de auditoría.' );
            }

            fflush( $puntero );
        } finally {
            flock( $puntero, LOCK_UN );
            fclose( $puntero );
        }

        return $documento;
    }

    /**
     * Recupera el historial completo de auditoría de un folio o una estructura vacía si no existe.
     *
     * @param string $folio_id Identificador del folio.
     * @return array Documento decodificado con claves folio_id e historial_eventos.
     */
    public function obtener_historial( string $folio_id ): array {
        $folio_seguro = $this->sanitizar_folio_id( $folio_id );
        $ruta_archivo = $this->obtener_ruta_archivo( $folio_seguro );

        if ( ! is_file( $ruta_archivo ) || ! is_readable( $ruta_archivo ) ) {
            return $this->crear_estructura_vacia( $folio_seguro );
        }

        $puntero = fopen( $ruta_archivo, 'r' );
        if ( false === $puntero ) {
            return $this->crear_estructura_vacia( $folio_seguro );
        }

        try {
            flock( $puntero, LOCK_SH );
            $contenido = stream_get_contents( $puntero );
        } finally {
            flock( $puntero, LOCK_UN );
            fclose( $puntero );
        }

        return $this->normalizar_documento( $folio_seguro, $contenido );
    }

    /**
     * Garantiza la existencia del directorio de almacenamiento de logs.
     *
     * @return void
     * @throws RuntimeException Si falla la creación del directorio.
     */
    private function asegurar_directorio(): void {
        if ( is_dir( $this->ruta_base ) ) {
            return;
        }

        if ( ! mkdir( $this->ruta_base, 0755, true ) && ! is_dir( $this->ruta_base ) ) {
            throw new RuntimeException( 'No se pudo crear el directorio de almacenamiento de auditoría.' );
        }
    }

    /**
     * Devuelve una estructura base vacía para el folio indicado.
     *
     * @param string $folio_seguro Identificador ya sanitizado.
     * @return array
     */
    private function crear_estructura_vacia( string $folio_seguro ): array {
        return array(
            'folio_id'          => $folio_seguro,
            'historial_eventos' => array(),
        );
    }

    /**
     * Decodifica y valida el contenido JSON leído desde disco.
     *
     * @param string      $folio_seguro Identificador sanitizado.
     * @param string|bool $contenido    Contenido crudo leído del archivo.
     * @return array
     */
    private function normalizar_documento( string $folio_seguro, $contenido ): array {
        if ( ! is_string( $contenido ) || '' === trim( $contenido ) ) {
            return $this->crear_estructura_vacia( $folio_seguro );
        }

        $decodificado = json_decode( $contenido, true );
        if ( ! is_array( $decodificado ) || ! isset( $decodificado['historial_eventos'] ) || ! is_array( $decodificado['historial_eventos'] ) ) {
            return $this->crear_estructura_vacia( $folio_seguro );
        }

        return array(
            'folio_id'          => isset( $decodificado['folio_id'] ) && is_string( $decodificado['folio_id'] )
                ? $decodificado['folio_id']
                : $folio_seguro,
            'historial_eventos' => array_values( $decodificado['historial_eventos'] ),
        );
    }

    /**
     * Asegura que detalles_snapshot vacío se serialice como objeto JSON {}.
     *
     * @param array $documento Documento en memoria.
     * @return array Documento preparado para json_encode.
     */
    private function preparar_para_json( array $documento ): array {
        $copia = $documento;

        foreach ( $copia['historial_eventos'] as $indice => $evento ) {
            if ( isset( $evento['detalles_snapshot'] ) && is_array( $evento['detalles_snapshot'] ) && empty( $evento['detalles_snapshot'] ) ) {
                $copia['historial_eventos'][ $indice ]['detalles_snapshot'] = new stdClass();
            }
        }

        return $copia;
    }

    /**
     * Genera un identificador único de evento con prefijo EVT-.
     *
     * @return string
     */
    private function generar_evento_id(): string {
        return 'EVT-' . strtoupper( bin2hex( random_bytes( 6 ) ) );
    }

    /**
     * Obtiene la marca de tiempo actual en formato ISO-8601 UTC.
     *
     * @return string
     */
    private function generar_timestamp_utc(): string {
        $ahora = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );

        return $ahora->format( 'Y-m-d\TH:i:s\Z' );
    }
}

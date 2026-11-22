<?php
/**
 * Servicios de lógica de negocio pura del módulo OIRS Digital.
 *
 * Completamente desacoplado de funciones globales de WordPress para permitir
 * ejecución aislada en pruebas unitarias con PHPUnit.
 */

class OIRS_Services {

    /* Umbrales de días hábiles según Ley 20.584. */
    private const DIAS_ALERTA_CRITICA = 12;
    private const DIAS_MAXIMO_LEGAL   = 15;

    /**
     * Retorna el catálogo canónico de tipos de solicitud permitidos.
     *
     * @return array<int, string>
     */
    public static function tipos_solicitud_validos(): array {
        return array(
            'Reclamo',
            'Sugerencia',
            'Consulta',
            'Felicitacion',
        );
    }

    /**
     * Normaliza un tipo de solicitud aceptando variantes con tilde o distinta capitalización.
     *
     * @param string $tipo Tipo de solicitud recibido.
     * @return string|null Valor canónico válido o null si no corresponde.
     */
    public static function normalizar_tipo_solicitud( string $tipo ): ?string {
        $limpio = trim( $tipo );
        if ( '' === $limpio ) {
            return null;
        }

        $clave = function_exists( 'mb_strtolower' )
            ? mb_strtolower( $limpio, 'UTF-8' )
            : strtolower( $limpio );

        $mapa = array(
            'reclamo'      => 'Reclamo',
            'sugerencia'   => 'Sugerencia',
            'consulta'     => 'Consulta',
            'felicitacion' => 'Felicitacion',
            'felicitación' => 'Felicitacion',
        );

        return $mapa[ $clave ] ?? null;
    }

    /**
     * Retorna el catálogo de estados válidos del ciclo de vida de un folio.
     *
     * @return array<int, string>
     */
    public static function estados_validos(): array {
        return array(
            'Ingresado',
            'En proceso',
            'Respondido',
            'Cerrado',
        );
    }

    /**
     * Normaliza un RUT chileno limpiando puntos/espacios y formateando como XXXXXXXX-D.
     *
     * @param string|null $rut RUT en cualquier formato o vacío.
     * @return string|null RUT normalizado o null si está vacío.
     */
    public static function normalizar_rut( ?string $rut ): ?string {
        if ( null === $rut ) {
            return null;
        }

        $limpio = trim( $rut );
        if ( '' === $limpio ) {
            return null;
        }

        $sin_formato = preg_replace( '/[\.\s-]+/', '', strtoupper( $limpio ) );
        if ( ! is_string( $sin_formato ) || '' === $sin_formato ) {
            return null;
        }

        if ( strlen( $sin_formato ) < 2 ) {
            return $sin_formato;
        }

        $cuerpo = substr( $sin_formato, 0, -1 );
        $dv     = substr( $sin_formato, -1 );

        return $cuerpo . '-' . $dv;
    }

    /**
     * Valida un RUT chileno usando algoritmo Módulo 11 (incluyendo 0 y K).
     *
     * @param string|null $rut      RUT ingresado por el ciudadano.
     * @param bool        $opcional Si es true, permite vacío o null como válido.
     * @return bool
     */
    public static function validar_rut( ?string $rut, bool $opcional = true ): bool {
        $normalizado = self::normalizar_rut( $rut );

        if ( null === $normalizado ) {
            return $opcional;
        }

        if ( 1 !== preg_match( '/^[1-9][0-9]{5,7}-[0-9K]$/', $normalizado ) ) {
            return false;
        }

        list( $cuerpo, $dv_ingresado ) = explode( '-', $normalizado, 2 );

        $suma          = 0;
        $multiplicador = 2;

        for ( $i = strlen( $cuerpo ) - 1; $i >= 0; $i-- ) {
            $suma         += (int) $cuerpo[ $i ] * $multiplicador;
            $multiplicador = ( 7 === $multiplicador ) ? 2 : $multiplicador + 1;
        }

        $resto = 11 - ( $suma % 11 );

        if ( 11 === $resto ) {
            $dv_esperado = '0';
        } elseif ( 10 === $resto ) {
            $dv_esperado = 'K';
        } else {
            $dv_esperado = (string) $resto;
        }

        return $dv_ingresado === $dv_esperado;
    }

    /**
     * Calcula los días hábiles transcurridos omitiendo sábados, domingos y feriados.
     *
     * @param string      $fecha_ingreso    Fecha de ingreso del folio (compatible con DateTime).
     * @param string|null $fecha_referencia Fecha de corte; si es null usa la fecha actual.
     * @param array       $feriados         Listado de fechas feriadas en formato Y-m-d.
     * @return int Cantidad de días hábiles transcurridos (>= 0).
     * @throws InvalidArgumentException Si alguna fecha es inválida.
     */
    public static function calcular_dias_habiles(
        string $fecha_ingreso,
        ?string $fecha_referencia = null,
        array $feriados = array()
    ): int {
        try {
            $inicio_dt = new DateTimeImmutable( $fecha_ingreso );
            $fin_dt    = ( null === $fecha_referencia || '' === trim( $fecha_referencia ) )
                ? new DateTimeImmutable( 'now' )
                : new DateTimeImmutable( $fecha_referencia );
        } catch ( Exception $ex ) {
            throw new InvalidArgumentException( 'Formato de fecha inválido para cálculo de días hábiles.' );
        }

        /* Normaliza a inicio de jornada para evitar sesgos por horas o minutos. */
        $inicio = new DateTimeImmutable( $inicio_dt->format( 'Y-m-d' ) . ' 00:00:00' );
        $fin    = new DateTimeImmutable( $fin_dt->format( 'Y-m-d' ) . ' 00:00:00' );

        if ( $fin <= $inicio ) {
            return 0;
        }

        $mapa_feriados = array();
        foreach ( $feriados as $feriado ) {
            if ( is_string( $feriado ) && '' !== trim( $feriado ) ) {
                $mapa_feriados[ trim( $feriado ) ] = true;
            }
        }

        $dias_habiles = 0;
        $cursor       = $inicio->modify( '+1 day' );

        while ( $cursor <= $fin ) {
            $dia_semana = (int) $cursor->format( 'N' );
            $fecha_iso  = $cursor->format( 'Y-m-d' );

            if ( $dia_semana <= 5 && ! isset( $mapa_feriados[ $fecha_iso ] ) ) {
                $dias_habiles++;
            }

            $cursor = $cursor->modify( '+1 day' );
        }

        return $dias_habiles;
    }

    /**
     * Evalúa el estado SLA del folio según plazos de la Ley 20.584.
     *
     * @param int    $dias_habiles Días hábiles transcurridos.
     * @param string $estado_folio Estado actual del folio.
     * @return array{dias_habiles: int, nivel: string, alerta_critica: bool, vencido: bool}
     */
    public static function evaluar_sla( int $dias_habiles, string $estado_folio ): array {
        $dias   = max( 0, $dias_habiles );
        $estado = trim( $estado_folio );

        if ( in_array( $estado, array( 'Respondido', 'Cerrado' ), true ) ) {
            return array(
                'dias_habiles'   => $dias,
                'nivel'          => 'cumplido',
                'alerta_critica' => false,
                'vencido'        => false,
            );
        }

        $vencido        = ( $dias > self::DIAS_MAXIMO_LEGAL );
        $alerta_critica = ( $dias >= self::DIAS_ALERTA_CRITICA );

        if ( $vencido ) {
            $nivel = 'vencido';
        } elseif ( $alerta_critica ) {
            $nivel = 'alerta';
        } else {
            $nivel = 'normal';
        }

        return array(
            'dias_habiles'   => $dias,
            'nivel'          => $nivel,
            'alerta_critica' => $alerta_critica,
            'vencido'        => $vencido,
        );
    }

    /**
     * Genera un identificador de folio coherente con la nomenclatura OIRS-YYYY-0001.
     *
     * @param int      $correlativo Número secuencial positivo del año.
     * @param int|null $anio        Año de cuatro dígitos; por defecto el año actual.
     * @return string Folio formateado.
     * @throws InvalidArgumentException Si el correlativo es menor que 1.
     */
    public static function generar_id_folio( int $correlativo, ?int $anio = null ): string {
        if ( $correlativo < 1 ) {
            throw new InvalidArgumentException( 'El correlativo del folio debe ser un entero positivo.' );
        }

        $anio_final = ( null === $anio ) ? (int) gmdate( 'Y' ) : $anio;

        return sprintf( 'OIRS-%04d-%04d', $anio_final, $correlativo );
    }

    /**
     * Valida que el cambio de estado cumpla el catálogo permitido e impide editar folios cerrados.
     *
     * @param string $estado_actual Estado almacenado actualmente.
     * @param string $estado_nuevo  Estado objetivo solicitado.
     * @return bool
     */
    public static function validar_transicion_estado( string $estado_actual, string $estado_nuevo ): bool {
        $permitidos = self::estados_validos();

        if ( ! in_array( $estado_actual, $permitidos, true ) || ! in_array( $estado_nuevo, $permitidos, true ) ) {
            return false;
        }

        if ( 'Cerrado' === $estado_actual ) {
            return false;
        }

        return true;
    }
}

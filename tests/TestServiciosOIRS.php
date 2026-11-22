<?php
/**
 * Suite de pruebas unitarias PHPUnit para la lógica pura de OIRS_Services.
 *
 * Se ejecuta de forma completamente aislada sin cargar WordPress.
 */

use PHPUnit\Framework\TestCase;

final class TestServiciosOIRS extends TestCase {

    /**
     * Verifica la normalización de RUT con puntos, espacios, minúsculas y vacíos.
     */
    public function test_normalizar_rut_formatos_y_vacios(): void {
        $this->assertSame( '12345678-5', OIRS_Services::normalizar_rut( '12.345.678-5' ) );
        $this->assertSame( '11111112-K', OIRS_Services::normalizar_rut( ' 11.111.112-k ' ) );
        $this->assertSame( '11111117-0', OIRS_Services::normalizar_rut( '111111170' ) );
        $this->assertNull( OIRS_Services::normalizar_rut( null ) );
        $this->assertNull( OIRS_Services::normalizar_rut( '' ) );
        $this->assertNull( OIRS_Services::normalizar_rut( '    ' ) );
    }

    /**
     * Verifica RUT válidos con puntos/guión, dígito K/k y dígito verificador 0.
     */
    public function test_validar_rut_validos_modulo_11(): void {
        $this->assertTrue( OIRS_Services::validar_rut( '12.345.678-5', false ) );
        $this->assertTrue( OIRS_Services::validar_rut( '16.234.567-2', false ) );
        $this->assertTrue( OIRS_Services::validar_rut( '11.111.112-K', false ) );
        $this->assertTrue( OIRS_Services::validar_rut( '11.111.112-k', false ) );
        $this->assertTrue( OIRS_Services::validar_rut( '11.111.117-0', false ) );
    }

    /**
     * Verifica el rechazo de RUT inválidos y cadenas con caracteres basura.
     */
    public function test_validar_rut_invalidos_y_basura(): void {
        $this->assertFalse( OIRS_Services::validar_rut( '12.345.678-9', true ) );
        $this->assertFalse( OIRS_Services::validar_rut( '11.111.112-0', false ) );
        $this->assertFalse( OIRS_Services::validar_rut( '00.000.000-0', true ) );
        $this->assertFalse( OIRS_Services::validar_rut( 'abc-1', true ) );
        $this->assertFalse( OIRS_Services::validar_rut( '123', true ) );
        $this->assertFalse( OIRS_Services::validar_rut( '12.345.678-X', true ) );
    }

    /**
     * Verifica el comportamiento de RUT vacío/nulo en modo opcional y estricto.
     */
    public function test_validar_rut_opcional_vs_estricto(): void {
        $this->assertTrue( OIRS_Services::validar_rut( null, true ) );
        $this->assertTrue( OIRS_Services::validar_rut( '', true ) );
        $this->assertTrue( OIRS_Services::validar_rut( '   ', true ) );

        $this->assertFalse( OIRS_Services::validar_rut( null, false ) );
        $this->assertFalse( OIRS_Services::validar_rut( '', false ) );
        $this->assertFalse( OIRS_Services::validar_rut( '   ', false ) );
    }

    /**
     * Verifica el cálculo de días hábiles: mismo día, semana laboral, fines de semana, feriados e inversa.
     */
    public function test_calcular_dias_habiles_casos_normales_y_bordes(): void {
        /* Mismo día retorna 0. */
        $this->assertSame( 0, OIRS_Services::calcular_dias_habiles( '2026-11-02', '2026-11-02' ) );

        /* Fecha de ingreso posterior a la referencia retorna 0. */
        $this->assertSame( 0, OIRS_Services::calcular_dias_habiles( '2026-11-10', '2026-11-02' ) );

        /* Semana laboral lunes a viernes (4 días hábiles transcurridos). */
        $this->assertSame( 4, OIRS_Services::calcular_dias_habiles( '2026-11-02', '2026-11-06' ) );

        /* Exclusión de sábado 7 y domingo 8 entre viernes 6 y lunes 9. */
        $this->assertSame( 1, OIRS_Services::calcular_dias_habiles( '2026-11-06', '2026-11-09' ) );

        /* Exclusión de feriados en formato Y-m-d. */
        $this->assertSame(
            1,
            OIRS_Services::calcular_dias_habiles( '2026-11-06', '2026-11-10', array( '2026-11-09' ) )
        );
        $this->assertSame(
            2,
            OIRS_Services::calcular_dias_habiles(
                '2026-11-02',
                '2026-11-06',
                array( '2026-11-04', '2026-11-05' )
            )
        );
    }

    /**
     * Verifica los umbrales exactos de la Ley 20.584 (días 11, 12, 15, 16 y estados cerrados).
     */
    public function test_evaluar_sla_umbrales_ley_20584(): void {
        $dia11 = OIRS_Services::evaluar_sla( 11, 'En proceso' );
        $this->assertSame( 'normal', $dia11['nivel'] );
        $this->assertFalse( $dia11['alerta_critica'] );
        $this->assertFalse( $dia11['vencido'] );

        $dia12 = OIRS_Services::evaluar_sla( 12, 'En proceso' );
        $this->assertSame( 'alerta', $dia12['nivel'] );
        $this->assertTrue( $dia12['alerta_critica'] );
        $this->assertFalse( $dia12['vencido'] );

        $dia15 = OIRS_Services::evaluar_sla( 15, 'Ingresado' );
        $this->assertSame( 'alerta', $dia15['nivel'] );
        $this->assertTrue( $dia15['alerta_critica'] );
        $this->assertFalse( $dia15['vencido'] );

        $dia16 = OIRS_Services::evaluar_sla( 16, 'En proceso' );
        $this->assertSame( 'vencido', $dia16['nivel'] );
        $this->assertTrue( $dia16['alerta_critica'] );
        $this->assertTrue( $dia16['vencido'] );

        $respondido = OIRS_Services::evaluar_sla( 20, 'Respondido' );
        $this->assertSame( 'cumplido', $respondido['nivel'] );
        $this->assertFalse( $respondido['alerta_critica'] );
        $this->assertFalse( $respondido['vencido'] );

        $cerrado = OIRS_Services::evaluar_sla( 25, 'Cerrado' );
        $this->assertSame( 'cumplido', $cerrado['nivel'] );
        $this->assertFalse( $cerrado['alerta_critica'] );
        $this->assertFalse( $cerrado['vencido'] );
    }

    /**
     * Verifica la generación de folios con formato OIRS-YYYY-0001 y padding de correlativos.
     */
    public function test_generar_id_folio_formato_y_padding(): void {
        $this->assertSame( 'OIRS-2026-0001', OIRS_Services::generar_id_folio( 1, 2026 ) );
        $this->assertSame( 'OIRS-2026-0045', OIRS_Services::generar_id_folio( 45, 2026 ) );
        $this->assertSame( 'OIRS-2026-12345', OIRS_Services::generar_id_folio( 12345, 2026 ) );

        $this->expectException( InvalidArgumentException::class );
        OIRS_Services::generar_id_folio( 0, 2026 );
    }

    /**
     * Verifica transiciones de estado válidas, bloqueo en folios cerrados y normalización de tipos.
     */
    public function test_transiciones_estado_y_normalizacion_tipos(): void {
        $this->assertTrue( OIRS_Services::validar_transicion_estado( 'Ingresado', 'En proceso' ) );
        $this->assertTrue( OIRS_Services::validar_transicion_estado( 'En proceso', 'Respondido' ) );
        $this->assertTrue( OIRS_Services::validar_transicion_estado( 'Respondido', 'Cerrado' ) );

        $this->assertFalse( OIRS_Services::validar_transicion_estado( 'Cerrado', 'En proceso' ) );
        $this->assertFalse( OIRS_Services::validar_transicion_estado( 'Cerrado', 'Cerrado' ) );
        $this->assertFalse( OIRS_Services::validar_transicion_estado( 'Ingresado', 'Archivado' ) );

        $this->assertSame( 'Felicitacion', OIRS_Services::normalizar_tipo_solicitud( 'Felicitación' ) );
        $this->assertSame( 'Felicitacion', OIRS_Services::normalizar_tipo_solicitud( 'felicitacion' ) );
        $this->assertSame( 'Reclamo', OIRS_Services::normalizar_tipo_solicitud( 'Reclamo' ) );
        $this->assertNull( OIRS_Services::normalizar_tipo_solicitud( 'OtroTipo' ) );

        $this->assertCount( 4, OIRS_Services::tipos_solicitud_validos() );
        $this->assertCount( 4, OIRS_Services::estados_validos() );
    }
}

<?php
/**
 * Suite de pruebas unitarias aisladas para OIRS_Audit_Logger usando directorio temporal.
 */

use PHPUnit\Framework\TestCase;

final class TestAuditLogger extends TestCase {

    /* Directorio temporal aislado por ejecución de prueba. */
    private string $tempDir;

    /**
     * Crea un directorio temporal exclusivo antes de cada prueba.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oirs_phpunit_audit_' . bin2hex( random_bytes( 4 ) );
        mkdir( $this->tempDir, 0755, true );
    }

    /**
     * Limpia archivos y directorio temporal al finalizar cada prueba.
     */
    protected function tearDown(): void {
        if ( is_dir( $this->tempDir ) ) {
            $archivos = scandir( $this->tempDir );
            if ( is_array( $archivos ) ) {
                foreach ( $archivos as $archivo ) {
                    if ( '.' === $archivo || '..' === $archivo ) {
                        continue;
                    }
                    $ruta = $this->tempDir . DIRECTORY_SEPARATOR . $archivo;
                    if ( is_file( $ruta ) ) {
                        unlink( $ruta );
                    }
                }
            }
            rmdir( $this->tempDir );
        }
        parent::tearDown();
    }

    /**
     * Verifica que consultar un folio sin archivo retorne una estructura vacía sin crear archivos.
     */
    public function test_folio_inexistente_retorna_estructura_vacia(): void {
        $logger    = new OIRS_Audit_Logger( $this->tempDir );
        $historial = $logger->obtener_historial( 'OIRS-2026-9999' );

        $this->assertSame( 'OIRS-2026-9999', $historial['folio_id'] );
        $this->assertSame( array(), $historial['historial_eventos'] );
        $this->assertFileDoesNotExist( $logger->obtener_ruta_archivo( 'OIRS-2026-9999' ) );
    }

    /**
     * Verifica escritura secuencial de múltiples eventos preservando historial inmutable y UTF-8.
     */
    public function test_escritura_secuencial_preserva_historial_y_utf8(): void {
        $logger = new OIRS_Audit_Logger( $this->tempDir );

        $logger->registrar_evento(
            'OIRS-2026-0100',
            'CREACION_FOLIO',
            'ciudadano_anonimo',
            array(
                'estado' => 'Ingresado',
                'nota'   => 'Atención pediátrica Ñandú y orientación',
            )
        );

        $logger->registrar_evento(
            'OIRS-2026-0100',
            'CAMBIO_ESTADO',
            'oirs_cesfam1',
            array(
                'estado_anterior' => 'Ingresado',
                'estado_nuevo'    => 'Respondido',
            )
        );

        $ruta = $logger->obtener_ruta_archivo( 'OIRS-2026-0100' );
        $this->assertFileExists( $ruta );

        $jsonCrudo = (string) file_get_contents( $ruta );
        $this->assertStringContainsString( 'Atención pediátrica Ñandú y orientación', $jsonCrudo );

        $historial = $logger->obtener_historial( 'OIRS-2026-0100' );
        $this->assertSame( 'OIRS-2026-0100', $historial['folio_id'] );
        $this->assertCount( 2, $historial['historial_eventos'] );
        $this->assertSame( 'CREACION_FOLIO', $historial['historial_eventos'][0]['accion'] );
        $this->assertSame( 'CAMBIO_ESTADO', $historial['historial_eventos'][1]['accion'] );
        $this->assertStringStartsWith( 'EVT-', $historial['historial_eventos'][0]['evento_id'] );
        $this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $historial['historial_eventos'][0]['timestamp'] );
    }

    /**
     * Verifica que intentos de Path Traversal queden sanitizados dentro del directorio base.
     */
    public function test_path_traversal_sanitizado_dentro_de_directorio_base(): void {
        $logger = new OIRS_Audit_Logger( $this->tempDir );
        $logger->registrar_evento( '../../malicioso', 'PRUEBA_SEGURIDAD', 'tester', array() );

        $ruta = $logger->obtener_ruta_archivo( '../../malicioso' );
        $this->assertFileExists( $ruta );
        $this->assertSame( realpath( $this->tempDir ), realpath( dirname( $ruta ) ) );
        $this->assertSame( 'audit_malicioso.json', basename( $ruta ) );

        $this->expectException( InvalidArgumentException::class );
        $logger->sanitizar_folio_id( '../../../' );
    }
}

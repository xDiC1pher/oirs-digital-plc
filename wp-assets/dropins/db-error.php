<?php
/**
 * Drop-in institucional de contingencia para indisponibilidad de base de datos.
 *
 * Se despliega en wp-content/db-error.php mediante scripts/sync-local.ps1 o deploy-aws.sh.
 * Autocontenido (0 CDN, sin dependencias de WordPress) y sin exposición de detalles técnicos.
 */

http_response_code( 503 );
header( 'Content-Type: text/html; charset=UTF-8' );
header( 'Retry-After: 300' );
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Servicio Temporalmente No Disponible — Salud Padre Las Casas</title>
    <style>
        /* Estilos embebidos institucionales (0 CDN, Mobile-First) */
        *, *::before, *::after {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-color: #f4f6f8;
            color: #1f2933;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.55;
        }
        .oirs-db-card {
            width: 100%;
            max-width: 560px;
            background-color: #ffffff;
            border: 1px solid #d9e2ec;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
        }
        .oirs-db-header {
            background-color: #146c43;
            color: #ffffff;
            padding: 20px 24px;
        }
        .oirs-db-brand {
            font-size: 1.25rem;
            font-weight: 700;
            display: block;
        }
        .oirs-db-sub {
            font-size: 0.85rem;
            opacity: 0.92;
        }
        .oirs-db-body {
            padding: 28px 24px;
            text-align: center;
        }
        .oirs-db-icon {
            width: 64px;
            height: 64px;
            margin: 0 auto 14px auto;
            border-radius: 50%;
            background-color: #fff0ef;
            color: #FF3B30;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .oirs-db-title {
            margin: 0 0 10px 0;
            font-size: 1.3rem;
            font-weight: 700;
            color: #1f2933;
        }
        .oirs-db-text {
            margin: 0 0 16px 0;
            font-size: 0.96rem;
            color: #52606d;
        }
        .oirs-db-notice {
            background-color: #e8f5ee;
            border-left: 4px solid #146c43;
            color: #164e34;
            text-align: left;
            padding: 12px 14px;
            border-radius: 6px;
            font-size: 0.92rem;
            margin-bottom: 20px;
        }
        .oirs-db-btn {
            display: inline-block;
            background-color: #146c43;
            color: #ffffff;
            border: none;
            border-radius: 7px;
            padding: 10px 20px;
            font-size: 0.94rem;
            font-weight: 600;
            cursor: pointer;
        }
        .oirs-db-btn:hover {
            background-color: #0f5132;
        }
        .oirs-db-foot {
            margin-top: 14px;
            font-size: 0.82rem;
            color: #616e7c;
        }
    </style>
</head>
<body>
    <main class="oirs-db-card" role="main">
        <header class="oirs-db-header">
            <span class="oirs-db-brand">+ Salud Pública</span>
            <span class="oirs-db-sub">Departamento de Salud Municipal · Padre Las Casas · OIRS Digital</span>
        </header>
        <section class="oirs-db-body">
            <div class="oirs-db-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
            </div>
            <h1 class="oirs-db-title">Base de datos temporalmente no disponible</h1>
            <p class="oirs-db-text">
                En este momento la base de datos del portal OIRS no se encuentra disponible debido a tareas de mantención o a una interrupción temporal del servicio.
            </p>
            <div class="oirs-db-notice" role="status">
                <strong>Puede cerrar esta pestaña con tranquilidad.</strong> Sus registros anteriores permanecen resguardados; le invitamos a intentar ingresar nuevamente en unos minutos.
            </div>
            <button type="button" class="oirs-db-btn" onclick="window.location.reload();">Reintentar conexión</button>
            <p class="oirs-db-foot">Si el inconveniente persiste, puede cerrar esta pestaña de forma segura.</p>
        </section>
    </main>
</body>
</html>

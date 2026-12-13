<#
    Script de sincronizacion local (XAMPP) usando rutas relativas.
    Despliega db-error.php y el tema salud-plc-theme hacia wp-content/.
#>
$ErrorActionPreference = 'Stop'

$pluginRoot = Split-Path -Parent $PSScriptRoot
$wpContent  = Resolve-Path (Join-Path $pluginRoot '..\..')

<# 1. Sincronizar drop-in db-error.php #>
$origenDropin  = Join-Path $pluginRoot 'wp-assets\dropins\db-error.php'
$destinoDropin = Join-Path $wpContent 'db-error.php'

if (-not (Test-Path $origenDropin)) {
    throw "No se encontro el origen del drop-in: $origenDropin"
}

Copy-Item -Path $origenDropin -Destination $destinoDropin -Force
$hashOrigen  = (Get-FileHash -Path $origenDropin -Algorithm SHA256).Hash
$hashDestino = (Get-FileHash -Path $destinoDropin -Algorithm SHA256).Hash

if ($hashOrigen -ne $hashDestino) {
    throw 'Error de integridad SHA256 al copiar db-error.php.'
}
Write-Host "[OK] Drop-in sincronizado: wp-assets\dropins\db-error.php -> ..\..\db-error.php"
Write-Host "[OK] SHA256 verificado: $hashDestino"

<# 2. Sincronizar tema salud-plc-theme #>
$origenTema  = Join-Path $pluginRoot 'wp-assets\themes\salud-plc-theme'
$destinoTema = Join-Path $wpContent 'themes\salud-plc-theme'

if (Test-Path $origenTema) {
    if (Test-Path $destinoTema) {
        Remove-Item -Path $destinoTema -Recurse -Force
    }
    Copy-Item -Path $origenTema -Destination $destinoTema -Recurse -Force
    Write-Host "[OK] Tema sincronizado: wp-assets\themes\salud-plc-theme -> ..\..\themes\salud-plc-theme"
}
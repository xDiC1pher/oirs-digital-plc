<#
  Sincroniza los artefactos del repositorio OIRS Digital hacia wp-content/
  en entorno local XAMPP utilizando exclusivamente rutas relativas.
#>

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$pluginRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$wpContent  = (Resolve-Path (Join-Path $pluginRoot '..\..')).Path

$origenDropin  = Join-Path $pluginRoot 'wp-assets\dropins\db-error.php'
$destinoDropin = Join-Path $wpContent 'db-error.php'

if (-not (Test-Path -LiteralPath $origenDropin -PathType Leaf)) {
    Write-Error "No se encontró el archivo origen: $origenDropin"
    exit 1
}

Copy-Item -LiteralPath $origenDropin -Destination $destinoDropin -Force

$hashOrigen  = (Get-FileHash -LiteralPath $origenDropin -Algorithm SHA256).Hash
$hashDestino = (Get-FileHash -LiteralPath $destinoDropin -Algorithm SHA256).Hash

if ($hashOrigen -ne $hashDestino) {
    Write-Error 'La verificación SHA256 de db-error.php falló tras la copia.'
    exit 1
}

Write-Output "[OK] Drop-in sincronizado: wp-assets\dropins\db-error.php -> ..\..\db-error.php"
Write-Output "[OK] Verificación SHA256 coincidente: $hashDestino"
exit 0

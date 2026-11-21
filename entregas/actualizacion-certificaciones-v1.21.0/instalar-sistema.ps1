$ErrorActionPreference = 'Stop'
$destino = 'C:/Users/USER/Desktop/Daniel/Sistema_Balinsa_23_10'
$manifest = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'manifest.json') -Raw | ConvertFrom-Json
foreach ($item in $manifest) {
    $target = Join-Path $destino $item.path
    $exists = Test-Path -LiteralPath $target
    if ($exists) {
        $actual = (Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash.ToLowerInvariant()
        if ($actual -ne $item.before -and $actual -ne $item.after) { throw "Cambios posteriores en $target; no se sobrescriben." }
    } elseif ($null -ne $item.before) { throw "Falta archivo original: $target" }
    $prepared = Join-Path (Join-Path $PSScriptRoot 'sistema') $item.path
    if ((Get-FileHash -LiteralPath $prepared -Algorithm SHA256).Hash.ToLowerInvariant() -ne $item.after) { throw "Entrega alterada: $prepared" }
}
foreach ($item in $manifest) {
    $target = Join-Path $destino $item.path
    New-Item -ItemType Directory -Path (Split-Path -Parent $target) -Force | Out-Null
    Copy-Item -LiteralPath (Join-Path (Join-Path $PSScriptRoot 'sistema') $item.path) -Destination $target -Force
    if ((Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash.ToLowerInvariant() -ne $item.after) { throw "Error de copia: $target" }
    Write-Output "Aplicado: $($item.path)"
}

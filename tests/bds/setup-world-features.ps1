param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [string]$Config,
    [int]$PortBase = 32250
)
$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'setup-saturation.ps1') -InstalledRoot $InstalledRoot -Root $Root -Shards 1 -Lanes 1 -PortBase $PortBase | Out-Null
$scripts = Join-Path $Root 'shard-0/instances/oaktest/server/behavior_packs/OakVerify/scripts'
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'feature-rules.js') -Destination $scripts -Force
Copy-Item -LiteralPath $(if($Config){$Config}else{Join-Path $PSScriptRoot 'world-feature-config.js'}) -Destination (Join-Path $scripts 'world-feature-config.js') -Force
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'saturate-world-features.js') -Destination (Join-Path $scripts 'main.js') -Force
Write-Output $Root

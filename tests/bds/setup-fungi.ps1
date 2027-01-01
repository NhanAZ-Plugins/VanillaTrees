param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [ValidateSet('Collect','Rules','Clearance','Soils','Spread','Chorus')][string]$Mode = 'Collect',
    [int]$PortBase = 32190
)
$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'setup-saturation.ps1') -InstalledRoot $InstalledRoot -Root $Root -Shards 1 -Lanes 1 -PortBase $PortBase | Out-Null
$scripts = Join-Path $Root 'shard-0/instances/oaktest/server/behavior_packs/OakVerify/scripts'
$file = switch($Mode){
    'Collect' { 'collect-fungi.js' }
    'Rules' { 'probe-fungi-rules.js' }
    'Clearance' { 'probe-mushroom-clearance.js' }
    'Soils' { 'probe-mushroom-soils.js' }
    'Spread' { 'probe-mushroom-spread.js' }
    'Chorus' { 'collect-chorus.js' }
}
Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination (Join-Path $scripts 'main.js') -Force
Write-Output $Root

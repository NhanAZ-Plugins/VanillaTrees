param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [int]$PortBase = 32180,
    [switch]$Poplar,
    [string]$Baseline
)
$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'setup-saturation.ps1') -InstalledRoot $InstalledRoot -Root $Root -Shards 1 -Lanes 1 -PortBase $PortBase | Out-Null
$scripts = Join-Path $Root 'shard-0/instances/oaktest/server/behavior_packs/OakVerify/scripts'
foreach($file in @('feature-rules.js','feature-baseline.js')){
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination (Join-Path $scripts $file) -Force
}
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'saturate-features.js') -Destination (Join-Path $scripts 'main.js') -Force
$mode = $Poplar.IsPresent.ToString().ToLowerInvariant()
[IO.File]::WriteAllText((Join-Path $scripts 'feature-config.js'), "export const poplar = $mode;`n")
if($Baseline){ Copy-Item -LiteralPath $Baseline -Destination (Join-Path $scripts 'feature-baseline.js') -Force }
Write-Output $Root

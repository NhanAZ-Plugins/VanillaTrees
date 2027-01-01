param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [int]$PortBase = 32400
)
$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'setup-saturation.ps1') -InstalledRoot $InstalledRoot -Root $Root -Shards 2 -PortBase $PortBase | Out-Null
for($i=0;$i -lt 2;$i++){
    $main = Join-Path $Root "shard-$i/instances/oaktest/server/behavior_packs/OakVerify/scripts/main.js"
    $code = [IO.File]::ReadAllText((Join-Path $PSScriptRoot 'probe-growth-rules.js')).Replace('const matrixShard=null;', "const matrixShard=$i;")
    [IO.File]::WriteAllText($main, $code)
}
Write-Output $Root

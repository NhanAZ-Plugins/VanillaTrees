# Two isolated servers start from the same level.dat, with the same plot schedule.
param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [ValidateRange(1024,65532)][int]$PortBase = 50120
)
$ErrorActionPreference = 'Stop'
$Root = [IO.Path]::GetFullPath($Root)
& "$PSScriptRoot/setup-saturation.ps1" -InstalledRoot $InstalledRoot -Root $Root -SimulatedMeal -Shards 2 -Lanes 1 -PortBase $PortBase
foreach($i in 0,1){
    $server = Join-Path $Root "shard-$i/instances/oaktest/server"
    $scripts = Join-Path $server 'behavior_packs/OakVerify/scripts'
    Copy-Item -LiteralPath "$PSScriptRoot/repeat-growth.js" -Destination "$scripts/main.js" -Force
    $properties = Join-Path $server 'server.properties'
    $text = [IO.File]::ReadAllText($properties)
    $text = [regex]::Replace($text,'(?m)^enable-lan-visibility=.*$',"enable-lan-visibility=false")
    $text = [regex]::Replace($text,'(?m)^allow-list=.*$',"allow-list=true")
    $text = [regex]::Replace($text,'(?m)^online-mode=.*$',"online-mode=true")
    $text = [regex]::Replace($text,'(?m)^max-players=.*$',"max-players=24")
    [IO.File]::WriteAllText($properties,$text)
    [IO.File]::WriteAllText((Join-Path $server 'allowlist.json'),'[]')
}

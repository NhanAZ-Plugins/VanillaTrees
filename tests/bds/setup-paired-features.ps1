param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [Parameter(Mandatory)][string]$Seed,
    [int]$PortBase = 32540,
    [switch]$ReverseVariants,
    [switch]$ReversePlots
)
$ErrorActionPreference='Stop'
if($Seed -notmatch '^-?\d+$'){throw 'Seed must be a signed decimal integer'}
$null = [long]::Parse($Seed)
& "$PSScriptRoot/setup-saturation.ps1" -InstalledRoot $InstalledRoot -Root $Root -Shards 1 -Lanes 1 -PortBase $PortBase | Out-Null
$server=Join-Path $Root 'shard-0/instances/oaktest/server'
$props=Join-Path $server 'server.properties'
$text=[IO.File]::ReadAllText($props)
foreach($pair in @{'level-seed'=$Seed;'level-type'='FLAT';'level-name'='world'}.GetEnumerator()){
    $pattern='(?m)^'+[regex]::Escape($pair.Key)+'=.*$'
    if($text -notmatch $pattern){throw "Missing property $($pair.Key)"}
    $text=[regex]::Replace($text,$pattern,($pair.Key+'='+$pair.Value))
}
[IO.File]::WriteAllText($props,$text)
$scripts=Join-Path $server 'behavior_packs/OakVerify/scripts'
Copy-Item "$PSScriptRoot/paired-features.js" "$scripts/main.js" -Force
$rv=$ReverseVariants.IsPresent.ToString().ToLowerInvariant()
$rp=$ReversePlots.IsPresent.ToString().ToLowerInvariant()
[IO.File]::WriteAllText("$scripts/paired-config.js","export const reverseVariants=$rv; export const reversePlots=$rp;")
[IO.File]::WriteAllText((Join-Path $Root 'paired-run.json'),(@{world_seed=$Seed;scope='flat isolated feature placement';origin_y=100;reverse_variants=$ReverseVariants.IsPresent;reverse_plots=$ReversePlots.IsPresent} | ConvertTo-Json))
Write-Output $Root

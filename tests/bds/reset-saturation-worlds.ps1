param(
    [Parameter(Mandatory)][string]$Root,
    [int]$Shards = 4
)
$ErrorActionPreference = 'Stop'
$Root = (Resolve-Path -LiteralPath $Root).Path
$stamp = [DateTime]::UtcNow.ToString('yyyyMMddHHmmssfff')
foreach($i in 0..($Shards-1)){
    $instance = Join-Path $Root "shard-$i/instances/oaktest"
    $null = Get-Content -LiteralPath (Join-Path $instance 'instance.json') -Raw | ConvertFrom-Json
    $world = Join-Path $instance 'server/worlds/world'
    $resolved = (Resolve-Path -LiteralPath $world).Path
    if(!$resolved.StartsWith($Root + [IO.Path]::DirectorySeparatorChar,[StringComparison]::OrdinalIgnoreCase)){throw 'Unexpected world path'}
    $packConfig = [IO.File]::ReadAllText((Join-Path $world 'world_behavior_packs.json'))
    Move-Item -LiteralPath $resolved -Destination ($resolved + '-archive-' + $stamp)
    New-Item -ItemType Directory -Path $world | Out-Null
    [IO.File]::WriteAllText((Join-Path $world 'world_behavior_packs.json'),$packConfig)
}

param(
    [Parameter(Mandatory)][string]$InstalledRoot,
    [Parameter(Mandatory)][string]$Root,
    [string]$Baseline,
    [int]$Shards = 4,
    [int]$Lanes = 3,
    [int]$MaxSamples = 2048,
    [int]$PortBase = 49400,
    [switch]$WoodOnly,
    [switch]$CanopyStop,
    [switch]$WoodRulesStop,
    [switch]$FloweringAzalea,
    [switch]$SimulatedMeal,
    [string[]]$OnlyKeys,
    [switch]$StructureAudit
)
$ErrorActionPreference = 'Stop'
if($Shards -lt 1 -or $Shards -gt 8 -or $Lanes -lt 1 -or $Lanes -gt 8 -or $MaxSamples -lt 1){throw 'Invalid configuration'}
if($WoodRulesStop){$WoodOnly = $true}
if($WoodOnly -and $CanopyStop){throw 'Choose one collection mode'}
$InstalledRoot = (Resolve-Path -LiteralPath $InstalledRoot).Path
$Root = [IO.Path]::GetFullPath($Root)
if(Test-Path -LiteralPath $Root){throw 'Saturation root must be new'}
$source = Join-Path $InstalledRoot 'instances/oaktest'
$null = Get-Content (Join-Path $source 'instance.json') -Raw | ConvertFrom-Json
New-Item -ItemType Directory $Root | Out-Null
Copy-Item (Join-Path $InstalledRoot 'oakverify.exe') $Root
for($i=0;$i -lt $Shards;$i++){
    $shard = Join-Path $Root "shard-$i"
    $instance = Join-Path $shard 'instances/oaktest'
    $server = Join-Path $instance 'server'
    New-Item -ItemType Directory $server,(Join-Path $instance 'logs') -Force | Out-Null
    foreach($entry in Get-ChildItem -LiteralPath (Join-Path $source 'server') -Force){
        # BDS ships its vanilla definitions in behavior_packs.
        if($entry.Name -eq 'worlds'){continue}
        Copy-Item -LiteralPath $entry.FullName -Destination $server -Recurse
    }
    $port = $PortBase + 2*$i
    $metadata = Get-Content (Join-Path $source 'instance.json') -Raw | ConvertFrom-Json
    $metadata.ipv4_port = $port
    $metadata.ipv6_port = $port+1
    [IO.File]::WriteAllText((Join-Path $instance 'instance.json'),($metadata | ConvertTo-Json -Depth 12))
    $properties = Join-Path $server 'server.properties'
    $text = [IO.File]::ReadAllText($properties)
    $text = [regex]::Replace($text,'(?m)^server-port=.*$',"server-port=$port")
    $text = [regex]::Replace($text,'(?m)^server-portv6=.*$',"server-portv6=$($port+1)")
    if($StructureAudit){
        $text = [regex]::Replace($text,'(?m)^enable-lan-visibility=.*$',"enable-lan-visibility=false")
        $text = [regex]::Replace($text,'(?m)^allow-list=.*$',"allow-list=true")
        $text = [regex]::Replace($text,'(?m)^online-mode=.*$',"online-mode=true")
        [IO.File]::WriteAllText((Join-Path $server 'allowlist.json'),'[]')
    }
    [IO.File]::WriteAllText($properties,$text)
    $pack = Join-Path $server 'behavior_packs/OakVerify'
    $scripts = Join-Path $pack 'scripts'
    $world = Join-Path $server 'worlds/world'
    New-Item -ItemType Directory $scripts,$world -Force | Out-Null
    Copy-Item (Join-Path $PSScriptRoot 'manifest.json') $pack
    foreach($file in @('native-capture.js','saturation-shape.js','canopy-rules.js','wood-rules.js','saturation-config.js','saturation-baseline.js')){
        Copy-Item (Join-Path $PSScriptRoot $file) (Join-Path $scripts $file)
    }
    Copy-Item (Join-Path $PSScriptRoot 'saturate-native.js') (Join-Path $scripts 'main.js')
    if($SimulatedMeal){
        # The Beta APIs experiment is required by the GameTest module.
        $manifest = Get-Content (Join-Path $pack 'manifest.json') -Raw | ConvertFrom-Json
        $manifest.dependencies += @{module_name='@minecraft/server-gametest';version='1.0.0-beta'}
        [IO.File]::WriteAllText((Join-Path $pack 'manifest.json'),($manifest | ConvertTo-Json -Depth 10))
        Copy-Item (Join-Path $PSScriptRoot 'saturate-native.js') (Join-Path $scripts 'saturate-native.js')
        Copy-Item (Join-Path $PSScriptRoot 'saturate-simulated.js') (Join-Path $scripts 'main.js') -Force
        Copy-Item (Join-Path $PSScriptRoot 'gametest-level.dat') (Join-Path $world 'level.dat')
    }
    $wood = $WoodOnly.IsPresent.ToString().ToLowerInvariant()
    $canopy = $CanopyStop.IsPresent.ToString().ToLowerInvariant()
    $woodRules = $WoodRulesStop.IsPresent.ToString().ToLowerInvariant()
    $flowering = $FloweringAzalea.IsPresent.ToString().ToLowerInvariant()
    $captureVines = $StructureAudit.IsPresent.ToString().ToLowerInvariant()
    $keys = if($OnlyKeys){ConvertTo-Json -InputObject @($OnlyKeys) -Compress}else{'null'}
    [IO.File]::WriteAllText((Join-Path $scripts 'saturation-config.js'),
        "export const config = { maxSamples: $MaxSamples, unseenMass: 0.01, confidence: 0.95, lanes: $Lanes, shards: $Shards, shardIndex: $i, woodOnly: $wood, canopyStop: $canopy, woodRulesStop: $woodRules, floweringAzalea: $flowering, onlyKeys: $keys, verifyCapture: $canopy, captureVines: $captureVines };")
    if($Baseline){Copy-Item -LiteralPath $Baseline (Join-Path $scripts 'saturation-baseline.js') -Force}
    [IO.File]::WriteAllText((Join-Path $world 'world_behavior_packs.json'),
        '[{"pack_id":"c9f08790-0878-46f6-a44a-37e54d008c52","version":[1,0,0]}]')
}
Write-Output $Root

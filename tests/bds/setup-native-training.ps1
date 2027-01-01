param(
    [Parameter(Mandatory)][string]$SuiteRoot,
    [Parameter(Mandatory)][string]$Root,
    [string]$Go = 'go'
)
$ErrorActionPreference = 'Stop'
$SuiteRoot = (Resolve-Path -LiteralPath $SuiteRoot).Path
$Root = [IO.Path]::GetFullPath($Root)
if(Test-Path -LiteralPath $Root){ throw 'Training root must be new.' }
New-Item -ItemType Directory -Path (Join-Path $Root 'runner') -Force | Out-Null
Copy-Item (Join-Path $PSScriptRoot 'runner/*') (Join-Path $Root 'runner')
Copy-Item (Join-Path $PSScriptRoot 'catalog-observed.json') (Join-Path $Root 'catalog.json')
Push-Location (Join-Path $Root 'runner')
try {
    & $Go mod edit "-replace=github.com/NhanAZ/BedrockEngineeringSuite=$($SuiteRoot.Replace('\','/'))"
    if($LASTEXITCODE -ne 0){ throw 'go mod edit failed' }
    & $Go build -mod=mod -o (Join-Path $Root 'oakverify.exe') .
    if($LASTEXITCODE -ne 0){ throw 'Go build failed' }
} finally { Pop-Location }
& (Join-Path $Root 'oakverify.exe') install $Root
if($LASTEXITCODE -ne 0){ throw 'Suite installation failed' }
$archives = @(Get-ChildItem (Join-Path $Root 'builds') -Filter archive.zip -Recurse -File)
if($archives.Count -ne 1 -or (Get-FileHash -LiteralPath $archives[0].FullName -Algorithm SHA256).Hash -ne 'EB4E3845B3D4BB31B4BBB520FA0C102E4106E2F94DF3DD9B17DC57273D2D29ED'){
    throw 'BDS archive does not match the recorded training version.'
}
$server = Join-Path $Root 'instances/oaktest/server'
$props = Join-Path $server 'server.properties'
$text = [IO.File]::ReadAllText($props)
foreach($entry in @{'online-mode'='false';'allow-list'='false';'allow-cheats'='true';'level-type'='FLAT';'enable-lan-visibility'='false';'content-log-console-output-enabled'='true';'content-log-file-enabled'='true';'view-distance'='12';'tick-distance'='4'}.GetEnumerator()){
    $pattern = '(?m)^' + [regex]::Escape($entry.Key) + '=.*$'
    if($text -match $pattern){ $text = [regex]::Replace($text, $pattern, ($entry.Key+'='+$entry.Value)) }
    else { $text += "`n" + $entry.Key + '=' + $entry.Value + "`n" }
}
[IO.File]::WriteAllText($props, $text)
$pack = Join-Path $server 'behavior_packs/OakVerify'
New-Item -ItemType Directory (Join-Path $pack 'scripts') -Force | Out-Null
Copy-Item (Join-Path $PSScriptRoot 'manifest.json') $pack
Copy-Item (Join-Path $PSScriptRoot 'train-native.js') (Join-Path $pack 'scripts/main.js')
[IO.File]::WriteAllText((Join-Path $server 'worlds/world/world_behavior_packs.json'),'[{"pack_id":"c9f08790-0878-46f6-a44a-37e54d008c52","version":[1,0,0]}]')
Write-Output $Root

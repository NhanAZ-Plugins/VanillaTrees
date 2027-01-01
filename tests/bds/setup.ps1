param(
    [Parameter(Mandatory)][string]$SuiteRoot,
    [Parameter(Mandatory)][string]$Root,
    [ValidateSet('natural','dispenser','structure','all-trees')][string]$Mode = 'natural',
    [string]$Go = 'go'
)
$ErrorActionPreference = 'Stop'
$SuiteRoot = (Resolve-Path $SuiteRoot).Path
$Root = [IO.Path]::GetFullPath($Root)
if(Test-Path -LiteralPath $Root){ throw 'Root must be a new directory.' }
$catalog = Get-Content (Join-Path $PSScriptRoot 'catalog-observed.json') -Raw | ConvertFrom-Json
$build = $catalog.builds[0]
$http = [Net.Http.HttpClient]::new()
try { $links = $http.GetByteArrayAsync($build.source.url).GetAwaiter().GetResult() }
finally { $http.Dispose() }
$revision = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($links)).ToLowerInvariant()
if($revision -ne $build.source.revision){
    throw 'Official links metadata changed. Review the current build and update the catalog before repeating this exact test.'
}
$urls = ([Text.Encoding]::UTF8.GetString($links) | ConvertFrom-Json).result.links.downloadUrl
if($build.download_url -notin $urls){ throw 'The recorded build is absent from the official links.' }
New-Item -ItemType Directory (Join-Path $Root 'runner') -Force | Out-Null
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
if($LASTEXITCODE -ne 0){ throw 'Suite BDS installation failed' }
$server = Join-Path $Root 'instances/oaktest/server'
$props = Join-Path $server 'server.properties'
$text = [IO.File]::ReadAllText($props)
foreach($entry in @{'online-mode'='false';'allow-list'='false';'allow-cheats'='true';'level-type'='FLAT';'content-log-console-output-enabled'='true';'content-log-file-enabled'='true';'view-distance'='12';'tick-distance'='4'}.GetEnumerator()){
    $pattern = '(?m)^' + [regex]::Escape($entry.Key) + '=.*$'
    if($text -match $pattern){ $text = [regex]::Replace($text,$pattern,($entry.Key+'='+$entry.Value)) }
    else { $text += "`n" + $entry.Key + '=' + $entry.Value + "`n" }
}
[IO.File]::WriteAllText($props,$text)
$pack = Join-Path $server 'behavior_packs/OakVerify'
New-Item -ItemType Directory (Join-Path $pack 'scripts') -Force | Out-Null
Copy-Item (Join-Path $PSScriptRoot 'manifest.json') $pack
Copy-Item (Join-Path $PSScriptRoot "$Mode.js") (Join-Path $pack 'scripts/main.js')
[IO.File]::WriteAllText((Join-Path $server 'worlds/world/world_behavior_packs.json'),'[{"pack_id":"c9f08790-0878-46f6-a44a-37e54d008c52","version":[1,0,0]}]')
Write-Output "Run: & '$(Join-Path $Root 'oakverify.exe')' serve '$Root'"
Write-Output "Log: $(Join-Path $Root 'instances/oaktest/logs/server.log')"

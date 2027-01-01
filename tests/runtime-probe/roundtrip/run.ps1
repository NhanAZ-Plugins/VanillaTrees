param(
    [Parameter(Mandatory)][string]$Fixture,
    [switch]$Disposable,
    [switch]$Full
)
$ErrorActionPreference = 'Stop'
if (-not $Disposable) { throw 'Pass -Disposable to copy the stopped test fixture into a new temporary directory' }
$Fixture = (Resolve-Path -LiteralPath $Fixture).Path
$root = Join-Path ([IO.Path]::GetTempPath()) ('vt-roundtrip-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $root | Out-Null
New-Item -ItemType Directory -Path "$root/plugins","$root/worlds" | Out-Null
New-Item -ItemType File -Path "$root/.vt-roundtrip" | Out-Null
if ($Full) { New-Item -ItemType File -Path "$root/.full" | Out-Null }
Copy-Item -LiteralPath "$Fixture/PocketMine-MP.phar" -Destination $root
Copy-Item -LiteralPath "$Fixture/worlds/world" -Destination "$root/worlds/world" -Recurse
Copy-Item -LiteralPath "$PSScriptRoot/../../../build/VanillaTrees.phar" -Destination "$root/plugins"
$config = [IO.File]::ReadAllText("$Fixture/pocketmine.yml")
if ($config -notmatch '(?m)^transport:\s*\n(?: +#.*\r?\n)*  name: raknet\s*$') { throw 'Requires a RakNet-only test fixture' }
foreach ($section in @('auto-report','anonymous-statistics','auto-updater')) {
    $pattern = "(?m)(^$section\s*:\s*\n(?: +#.*\r?\n)*  enabled: )(true|false)"
    if ($config -notmatch $pattern) { throw "Missing $section switch" }
    $config = [regex]::Replace($config,$pattern,'${1}false')
}
[IO.File]::WriteAllText("$root/pocketmine.yml", $config)
$socket = [Net.Sockets.UdpClient]::new([Net.IPEndPoint]::new([Net.IPAddress]::Loopback,0))
try { $port = $socket.Client.LocalEndPoint.Port } finally { $socket.Dispose() }
[IO.File]::WriteAllText("$root/server.properties", @"
server-ip=127.0.0.1
server-port=$port
enable-ipv6=off
enable-query=off
level-name=world
white-list=on
xbox-auth=off
auto-save=off
view-distance=6
language=eng
"@)
php -d phar.readonly=0 "$PSScriptRoot/build.php" "$root/plugins/VTRoundTrip.phar"
if ($LASTEXITCODE -ne 0) { throw 'Probe build failed' }
$oldRoot = $env:VT_DISPOSABLE_ROOT
$env:VT_DISPOSABLE_ROOT = $root
Write-Output "Isolated root $root"
Push-Location -LiteralPath $root
try {
    $proc = Start-Process -FilePath (Get-Command php).Source -ArgumentList 'PocketMine-MP.phar','--no-wizard','--disable-ansi' -WindowStyle Hidden -WorkingDirectory $root -RedirectStandardOutput "$root/console.log" -RedirectStandardError "$root/console-error.log" -PassThru
    if (-not $proc.WaitForExit(240000)) { $proc.Kill(); throw "Timed out in $root" }
    if ($proc.ExitCode -ne 0 -or !(Test-Path -LiteralPath "$root/report.json")) { throw "Inspect $root/console.log" }
    $report = Get-Content -LiteralPath "$root/report.json" -Raw | ConvertFrom-Json
    Write-Output "$($report.passed)/$($report.planned) cases, $($report.compared_blocks) blocks. See $root/report.json"
    $expected = if ($Full) { 1792 } else { 56 }
    if ($report.planned -ne $expected -or $report.passed -ne $expected -or
        $report.export_sha256 -ne (Get-FileHash -LiteralPath "$root/generated.jsonl").Hash) {
        throw 'Incomplete or failed round trip'
    }
    if ($Full) { Write-Output "Validated export $root/generated.jsonl" }
} finally {
    Pop-Location
    $env:VT_DISPOSABLE_ROOT = $oldRoot
}

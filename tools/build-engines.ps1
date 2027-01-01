param([string] $Go = "go")
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$output = Join-Path $root "resources/engine"
New-Item -ItemType Directory -Force $output | Out-Null
$oldGoos = $env:GOOS
$oldGoarch = $env:GOARCH
$oldCgo = $env:CGO_ENABLED
$manifest = @{}
Push-Location (Join-Path $PSScriptRoot "helix-engine")
try {
    $env:CGO_ENABLED = "0"
    foreach($os in @("linux", "windows", "darwin")) {
        foreach($arch in @("amd64", "arm64")) {
            $env:GOOS = $os
            $env:GOARCH = $arch
            $binary = Join-Path ([IO.Path]::GetTempPath()) ("vanillatrees-" + [guid]::NewGuid() + ".bin")
            try {
                & $Go build -trimpath -ldflags "-s -w" -o $binary .
                if($LASTEXITCODE -ne 0) { throw "Go build failed for $os-$arch" }
                $manifest["$os-$arch"] = (Get-FileHash -Algorithm SHA256 $binary).Hash.ToLowerInvariant()
                & php -r '$i=fopen($argv[1],"rb");$o=gzopen($argv[2],"wb9");while(!feof($i)){gzwrite($o,fread($i,1048576));}fclose($i);gzclose($o);' $binary (Join-Path $output "$os-$arch.gz")
                if($LASTEXITCODE -ne 0) { throw "Compression failed" }
            } finally {
                if(Test-Path -LiteralPath $binary) { Remove-Item -LiteralPath $binary }
            }
        }
    }
    $manifest | ConvertTo-Json | Set-Content -Encoding utf8NoBOM (Join-Path $output "sha256.json")
} finally {
    Pop-Location
    $env:GOOS = $oldGoos
    $env:GOARCH = $oldGoarch
    $env:CGO_ENABLED = $oldCgo
}

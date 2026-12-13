$ErrorActionPreference = 'Stop'
$taskLocalPhp = Join-Path $PSScriptRoot '..\.tools\php\php.exe'
$taskLocalComposer = Join-Path $PSScriptRoot '..\.tools\composer.phar'
Push-Location $PSScriptRoot
try {
    if ((Test-Path -LiteralPath $taskLocalPhp) -and (Test-Path -LiteralPath $taskLocalComposer)) {
        & $taskLocalPhp $taskLocalComposer @args
    } elseif (Get-Command composer -ErrorAction SilentlyContinue) {
        & composer @args
    } else {
        throw 'Install PHP 8.2+ with pdo_sqlite and Composer, or prepare the portable .tools/ runtime described in README.md.'
    }
    $taskExitCode = $LASTEXITCODE
} finally {
    Pop-Location
}
exit $taskExitCode

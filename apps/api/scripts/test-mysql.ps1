# Runs the PHP test suite against MySQL using apps/api/.env.mysql-test.
# Never prints the password. Refuses databases whose name does not end in _test,
# because RefreshDatabase drops every table.
$ErrorActionPreference = 'Stop'
$api = Split-Path -Parent $PSScriptRoot
$file = Join-Path $api '.env.mysql-test'
if (-not (Test-Path $file)) { throw "Missing $file. Copy .env.mysql-test.example and fill it in." }

$vars = @{}
foreach ($line in Get-Content $file) {
    if ($line -match '^\s*([A-Z_]+)\s*=\s*(.*)$') { $vars[$Matches[1]] = $Matches[2].Trim().Trim('"') }
}
foreach ($key in 'DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD') {
    if (-not $vars.ContainsKey($key)) { throw "$key missing from .env.mysql-test" }
}
if ($vars['DB_DATABASE'] -notmatch '_test$') { throw "Refusing: DB_DATABASE must end in _test (the suite drops every table)." }

$env:DB_CONNECTION = 'mysql'
foreach ($key in $vars.Keys) { Set-Item "env:$key" $vars[$key] }

Write-Host "Testing against mysql://$($vars['DB_USERNAME'])@$($vars['DB_HOST']):$($vars['DB_PORT'])/$($vars['DB_DATABASE'])"
$ErrorActionPreference = 'Continue'  # PHP warnings on stderr must not abort the run
Push-Location $api
try { php artisan config:clear 2>$null | Out-Null; php artisan test @args; exit $LASTEXITCODE } finally { Pop-Location }

$ErrorActionPreference = 'Stop'

$workspace = Resolve-Path (Join-Path $PSScriptRoot '../..')
$envFile = Join-Path $workspace '.env.compose'

if (Test-Path -LiteralPath $envFile) {
    Write-Output '.env.compose already exists. Its keys and passwords were preserved.'
    return
}

$generator = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$buffer = New-Object byte[] 32
$settings = foreach ($key in 'APP_KEY', 'DB_PASSWORD', 'MYSQL_ROOT_PASSWORD', 'AI_SERVICE_TOKEN') {
    $generator.GetBytes($buffer)
    if ($key -eq 'APP_KEY') {
        'APP_KEY=base64:' + [System.Convert]::ToBase64String($buffer)
    } else {
        $key + '=' + [System.BitConverter]::ToString($buffer).Replace('-', '').ToLowerInvariant()
    }
}
$generator.Dispose()

$file = [System.IO.File]::Open($envFile, [System.IO.FileMode]::CreateNew)
try {
    $writer = [System.IO.StreamWriter]::new($file, [System.Text.UTF8Encoding]::new($false))
    try {
        foreach ($line in $settings) {
            $writer.WriteLine($line)
        }
    } finally {
        $writer.Dispose()
    }
} finally {
    $file.Dispose()
}
Write-Output 'Created .env.compose with local credentials.'

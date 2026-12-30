# Starts the Ganitha Mithura LMS for local development:
#   API (Laravel)  -> http://127.0.0.1:8030   (its own port, so other Laravel projects on 8000 can't answer LMS requests)
#   Web (Vite)     -> http://127.0.0.1:5173   (or the next free port; Vite prints the address)
# Each server opens in its own PowerShell window. Close a window (or press Ctrl+C in it) to stop that server.

$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$apiPort = 8030

$busy = Get-NetTCPConnection -LocalPort $apiPort -State Listen -ErrorAction SilentlyContinue
if ($busy) {
    Write-Host "Port $apiPort is already in use (process $($busy[0].OwningProcess)). The LMS API may already be running." -ForegroundColor Yellow
} else {
    Start-Process powershell -ArgumentList '-NoExit', '-Command', "Set-Location '$root\apps\api'; php artisan serve --host=127.0.0.1 --port=$apiPort"
}

Start-Process powershell -ArgumentList '-NoExit', '-Command', "Set-Location '$root\apps\web'; `$env:API_PROXY_TARGET='http://127.0.0.1:$apiPort'; npm run dev -- --host 127.0.0.1"

Write-Host "LMS API: http://127.0.0.1:$apiPort  ·  open the web address shown in the Vite window." -ForegroundColor Green

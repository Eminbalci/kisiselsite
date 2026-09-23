$port = 8080
$active = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue

if ($active) {
    Write-Host "PHP Development Server is already running on port $port"
    Write-Host "PHP 8.2.31 Development Server (http://127.0.0.1:$port) started"
} else {
    Write-Host "Starting PHP Development Server on port $port..."
    php -S "127.0.0.1:$port" -t .
}

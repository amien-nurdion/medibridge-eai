# Skrip Peluncur Cepat MediBridge EAI (Windows / XAMPP)
# Membuka 2 jendela PowerShell: Sistem Farmasi (Flask :5000) dan PHP CLI Queue Worker

$root = "C:\xampp 8.2 new\htdocs\medibridge-eai"
$phpExe = "C:\xampp 8.2 new\php\php.exe"

Write-Host "Menjalankan Sistem Farmasi (Python Flask :5000)..." -ForegroundColor Green
Start-Process powershell -ArgumentList @(
    "-NoExit",
    "-Command",
    "Set-Location '$root\pharmacy-system'; .\venv\Scripts\python.exe run.py"
)

Write-Host "Menjalankan PHP CLI Queue Worker (Integration Middleware)..." -ForegroundColor Magenta
Start-Process powershell -ArgumentList @(
    "-NoExit",
    "-Command",
    "& '$phpExe' '$root\integration-middleware\workers\queue_worker.php'"
)

Write-Host ""
Write-Host "Semua layanan MediBridge telah diluncurkan!" -ForegroundColor Cyan
Write-Host "  - Sistem Klinik      : http://localhost/medibridge-eai/clinic-system/"
Write-Host "  - Middleware Hub     : http://localhost/medibridge-eai/integration-middleware/"
Write-Host "  - Sistem Farmasi     : http://127.0.0.1:5000/"

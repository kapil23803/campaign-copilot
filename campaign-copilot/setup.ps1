# One-time setup (Windows PowerShell). Needs PHP 8.2+ and Composer on PATH.
# This folder holds only the app code; Laravel's own skeleton is downloaded around it.
$ErrorActionPreference = 'Stop'
if (-not (Test-Path artisan)) {
    composer create-project laravel/laravel _skel --prefer-dist --no-interaction
    robocopy _skel . /E /XC /XN /XO /NFL /NDL /NJH /NJS /NP | Out-Null   # copy only files we don't already have
    Remove-Item -Recurse -Force _skel
    Remove-Item -Force tests/Feature/ExampleTest.php -ErrorAction SilentlyContinue  # it expects "/" to be public
}
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Select-String -Path .env -Pattern '^LLM_MODEL' -Quiet)) { Get-Content .env.llm.example | Add-Content .env }
php artisan key:generate --force
if (-not (Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File | Out-Null }
php artisan migrate:fresh --seed --force
Write-Host "`nDone. Put your key in .env (LLM_API_KEY=...), then run in two terminals:`n  php artisan serve`n  php artisan queue:work"

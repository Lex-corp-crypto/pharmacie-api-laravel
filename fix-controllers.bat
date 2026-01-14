@echo off
echo Correction des controleurs...
echo.

REM Vérifier que le Controller de base existe
if not exist "app\Http\Controllers\Controller.php" (
    echo Creation de app\Http\Controllers\Controller.php...
    echo ^<?php > "app\Http\Controllers\Controller.php"
    echo. >> "app\Http\Controllers\Controller.php"
    echo namespace App\Http\Controllers; >> "app\Http\Controllers\Controller.php"
    echo. >> "app\Http\Controllers\Controller.php"
    echo use Illuminate\Foundation\Auth\Access\AuthorizesRequests; >> "app\Http\Controllers\Controller.php"
    echo use Illuminate\Foundation\Validation\ValidatesRequests; >> "app\Http\Controllers\Controller.php"
    echo use Illuminate\Routing\Controller as BaseController; >> "app\Http\Controllers\Controller.php"
    echo. >> "app\Http\Controllers\Controller.php"
    echo class Controller extends BaseController >> "app\Http\Controllers\Controller.php"
    echo { >> "app\Http\Controllers\Controller.php"
    echo     use AuthorizesRequests, ValidatesRequests; >> "app\Http\Controllers\Controller.php"
    echo } >> "app\Http\Controllers\Controller.php"
)

echo Correction terminee!
echo.
echo 1. Executez: composer dump-autoload
echo 2. Redemarrez le serveur: php artisan serve
echo.
pause

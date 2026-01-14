@echo off
echo Installation de l'API Pharmacie Laravel...
echo.

REM Vérifier si Composer est installé
composer --version >nul 2>&1
if errorlevel 1 (
    echo Composer n'est pas installé. Veuillez installer Composer d'abord.
    pause
    exit /b 1
)

REM Installer les dépendances
echo Installation des dépendances...
composer install

REM Créer la base de données SQLite
echo Creation de la base de donnees...
if exist database\database.sqlite del database\database.sqlite
type nul > database\database.sqlite

REM Configurer l'environnement
echo Configuration de l'environnement...
copy .env.example .env

REM Générer la clé d'application
echo Generation de la clé d'application...
php artisan key:generate

REM Configurer JWT
echo Configuration JWT...
php artisan jwt:secret

REM Exécuter les migrations
echo Execution des migrations...
php artisan migrate

REM Peupler la base de données
echo Peuplement de la base de donnees...
php artisan db:seed

echo.
echo ============================================
echo Installation terminée avec succes!
echo ============================================
echo.
echo Pour démarrer le serveur :
echo 1. Ouvrez un nouveau terminal
echo 2. Exécutez : php artisan serve
echo.
echo API URL : http://127.0.0.1:8000
echo Documentation Postman incluse
echo.
pause

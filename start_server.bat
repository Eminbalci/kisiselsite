@echo off
title PHP Development Server
echo ========================================================
echo   PHP Gelistirme Sunucusu Baslatiliyor (Port: 8080)
echo   Adres: http://127.0.0.1:8080
echo ========================================================
start http://127.0.0.1:8080
php -S 127.0.0.1:8080 -t "%~dp0"
pause

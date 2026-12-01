@echo off
rem Menu para abrir cualquiera de los cinco proyectos del taller en Windows.
setlocal EnableExtensions
chcp 65001 >nul
title Taller de autenticacion en APIs - Laravel 13
:menu
cls
echo.
echo  ==============================================================
echo   Taller: cinco mecanismos de autenticacion en APIs - Laravel 13
echo  ==============================================================
echo.
echo   1. Proyecto 1 - Sanctum (token personal)
echo   2. Proyecto 2 - JWT
echo   3. Proyecto 3 - Passport (OAuth 2.0)  - requiere PHP 8.4.1+
echo   4. Proyecto 4 - API Key
echo   5. Proyecto 5 - HTTP Basic
echo   0. Salir
echo.
echo  Abra un proyecto a la vez: todos usan https://127.0.0.1:8443/api
echo.
set "OPCION="
set /p "OPCION=  Elija una opcion: "
if "%OPCION%"=="1" call "%~dp0Proyecto-01-Sanctum\iniciar.bat"
if "%OPCION%"=="2" call "%~dp0Proyecto-02-JWT\iniciar.bat"
if "%OPCION%"=="3" call "%~dp0Proyecto-03-Passport\iniciar.bat"
if "%OPCION%"=="4" call "%~dp0Proyecto-04-API-Key\iniciar.bat"
if "%OPCION%"=="5" call "%~dp0Proyecto-05-Basic-Auth\iniciar.bat"
if "%OPCION%"=="0" exit /b 0
goto :menu

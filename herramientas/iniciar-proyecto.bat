@echo off
rem ==========================================================================
rem  Instala y ejecuta UN proyecto del taller en Windows.
rem  No se abre directamente: lo llama el iniciar.bat de cada proyecto.
rem    %1 = tipo (sanctum, jwt, passport, apikey, basic)
rem    %2 = puerto HTTP interno de Laravel
rem    %3 = nombre para mostrar
rem    %4 = carpeta del proyecto
rem ==========================================================================
setlocal EnableExtensions
chcp 65001 >nul
set "TIPO=%~1"
set "PUERTO=%~2"
set "NOMBRE=%~3"
set "PROYECTO=%~4"
set "PUERTO_HTTPS=8443"
set "HERR=%~dp0"
title %NOMBRE%
cd /d "%PROYECTO%" || goto :error

echo.
echo  ==============================================================
echo   %NOMBRE%
echo   Instalacion y ejecucion automatica
echo  ==============================================================

rem --- 1. Herramientas necesarias -----------------------------------------
where php >nul 2>nul || goto :sin_php
php "%HERR%instalar.php" %TIPO% %PUERTO% %PUERTO_HTTPS% requisitos || goto :error

if exist "vendor\autoload.php" goto :dependencias_listas
where composer >nul 2>nul || goto :sin_composer
echo.
echo ==^> Instalando dependencias con Composer - solo la primera vez, puede tardar unos minutos
call composer install --no-interaction --no-progress || goto :error
:dependencias_listas

rem --- 2. .env, base de datos, credenciales y certificado -----------------
php "%HERR%instalar.php" %TIPO% %PUERTO% %PUERTO_HTTPS% || goto :error

rem --- 3. Pruebas automatizadas -------------------------------------------
echo.
echo ==^> Ejecutando las pruebas automatizadas: php artisan test
call php artisan test
if errorlevel 1 echo [AVISO] Alguna prueba fallo. Revise la salida anterior.

rem --- 4. Servidores --------------------------------------------------------
echo.
echo ==^> Iniciando la API
netstat -ano | findstr /R /C:":%PUERTO_HTTPS% .*LISTENING" >nul && goto :puerto_ocupado
start "%NOMBRE% - Laravel HTTP %PUERTO% - NO CERRAR" /min cmd /k php artisan serve --host=127.0.0.1 --port=%PUERTO%

where node >nul 2>nul || goto :sin_node
start "%NOMBRE% - HTTPS %PUERTO_HTTPS% - NO CERRAR" cmd /k node "%HERR%https-proxy.js" %PUERTO_HTTPS% %PUERTO%
goto :listo

:sin_node
echo.
echo [AVISO] Node.js no esta instalado, por lo que no se pudo iniciar el proxy HTTPS.
echo         Instale Node.js 18 o superior desde https://nodejs.org y vuelva a abrir este archivo.
if /I "%TIPO%"=="basic" echo         HTTP Basic SOLO funciona por HTTPS: sin el proxy todas las rutas responden 403.
echo         Mientras tanto la API responde por HTTP en http://127.0.0.1:%PUERTO%/api
goto :resumen

:listo
echo.
echo  La API esta funcionando en  https://127.0.0.1:%PUERTO_HTTPS%/api
echo  Se abrieron dos ventanas: Laravel y el proxy HTTPS. Para detener la API, cierrelas.

:resumen
echo.
echo  --------------------------------------------------------------
type CREDENCIALES-LOCALES.txt
echo  --------------------------------------------------------------
echo  Siguiente paso: importar en Postman la coleccion y el entorno de la carpeta Postman
echo  del repositorio, y agregar el certificado indicado arriba como CA de confianza.
echo  Estos datos quedan guardados en %PROYECTO%CREDENCIALES-LOCALES.txt
echo.
pause
exit /b 0

:puerto_ocupado
echo.
echo [ERROR] El puerto %PUERTO_HTTPS% ya esta en uso, probablemente por otro proyecto del taller.
echo         Cierre las ventanas "NO CERRAR" del otro proyecto y vuelva a abrir este archivo.
goto :fin_error

:sin_php
echo.
echo [ERROR] No se encontro PHP. Instale PHP 8.3 o superior - 8.4.1 para Passport - y agreguelo al PATH.
echo         Opciones: https://windows.php.net/download , XAMPP o Laravel Herd.
goto :fin_error

:sin_composer
echo.
echo [ERROR] No se encontro Composer. Instalelo desde https://getcomposer.org/download/
goto :fin_error

:error
echo.
echo [ERROR] La instalacion se detuvo. Revise el mensaje anterior.

:fin_error
echo.
pause
exit /b 1

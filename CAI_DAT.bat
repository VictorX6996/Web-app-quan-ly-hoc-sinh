@echo off
chcp 65001 >nul
rem Cai dat / nap lai du lieu Song Ka Edu tu database\du_lieu.sql (can bat MySQL trong XAMPP truoc).
cd /d "%~dp0"
set "PHP="
if exist "%~dp0..\..\php\php.exe" set "PHP=%~dp0..\..\php\php.exe"
if not defined PHP for %%d in (C D E F G) do if not defined PHP if exist "%%d:\xampp\php\php.exe" set "PHP=%%d:\xampp\php\php.exe"
if not defined PHP where php >nul 2>nul && set "PHP=php"
if not defined PHP (
  echo Khong tim thay PHP. Hay cai XAMPP vao C:\xampp hoac dat thu muc du an trong xampp\htdocs.
  pause
  exit /b 1
)
"%PHP%" database\cai_dat.php %*
pause

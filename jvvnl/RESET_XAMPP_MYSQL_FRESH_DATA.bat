@echo off
setlocal EnableExtensions
title Reset XAMPP MariaDB — fresh data (fixes corrupt InnoDB)
color 0C
echo.
echo  ========================================================================
echo   XAMPP MySQL / MariaDB — RESET TO FACTORY DATA
echo  ========================================================================
echo.
echo   This will:
echo     1. Stop mysqld.exe
echo     2. Rename C:\xampp\mysql\data to data_CORRUPT_^<timestamp^>
echo     3. Copy a clean tree from C:\xampp\mysql\backup into data\
echo.
echo   Your jvvnl_cash database and ALL other databases will be GONE until
echo   you run setup.php again (or restore a .sql dump).
echo   The old folder is kept on disk — not deleted.
echo.
echo  ========================================================================
pause

set "XAMPP_MYSQL=C:\xampp\mysql"
set "DATA=%XAMPP_MYSQL%\data"
set "TEMPLATE=%XAMPP_MYSQL%\backup"

if not exist "%TEMPLATE%\ibdata1" (
  echo [ERROR] Missing %TEMPLATE%\ibdata1 — XAMPP install may be broken.
  pause
  exit /b 1
)

echo.
echo [1/4] Stopping MySQL...
taskkill /F /IM mysqld.exe >NUL 2>&1
timeout /t 3 /nobreak >NUL

for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmmss"') do set "TS=%%i"
set "ARCH=%XAMPP_MYSQL%\data_CORRUPT_%TS%"

if not exist "%DATA%" (
  echo [INFO] No existing data folder — creating fresh from backup only.
  mkdir "%DATA%"
  goto :COPY
)

echo [2/4] Archiving corrupt data to:
echo       %ARCH%
ren "%DATA%" "data_CORRUPT_%TS%" || (
  echo [ERROR] Could not rename data folder. Close XAMPP Control Panel,
  echo         stop MySQL, and ensure no program has files open under data\.
  pause
  exit /b 1
)

mkdir "%DATA%"

:COPY
echo [3/4] Copying clean files from backup...
robocopy "%TEMPLATE%" "%DATA%" /E /COPY:DAT /R:2 /W:2 /NFL /NDL /NJH /NJS
if errorlevel 8 (
  echo [ERROR] robocopy failed.
  pause
  exit /b 1
)

echo [4/4] Done.
echo.
echo  NEXT:
echo    1. Open XAMPP Control Panel and Start MySQL — it should stay green.
echo    2. Ensure C:\xampp\mysql\bin\my.ini  port=  matches jvvnl\config\db.php DB_PORT.
echo    3. Copy this project to C:\xampp\htdocs\jvvnl  (or run SETUP_WINDOWS.bat^)
echo    4. Browser: http://localhost/jvvnl/setup.php  — run once, then delete setup.php.
echo.
echo  Old data (if any^): %ARCH%
echo.
pause

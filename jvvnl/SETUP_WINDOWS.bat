@echo off
title JVVNL Cash Memo Portal — Setup
color 1F
cls
echo.
echo  ============================================================
echo    JVVNL Cash Memo Portal — AO Office Jhalawar
echo    Jaipur Vidyut Vitran Nigam Limited
echo  ============================================================
echo.

REM ── Check Apache is running ──────────────────────────────────────────────────
tasklist /FI "IMAGENAME eq httpd.exe" 2>NUL | find /I "httpd.exe" >NUL
if errorlevel 1 (
    echo  [!] Apache is NOT running.
    echo      Please open XAMPP Control Panel and start Apache + MySQL first.
    echo.
    echo      Opening XAMPP Control Panel...
    start "" "C:\xampp\xampp-control.exe" 2>NUL
    echo.
    echo      After starting Apache and MySQL, run this file again.
    pause
    exit /b
)
echo  [OK] Apache is running.

REM ── Check MySQL is running ───────────────────────────────────────────────────
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I "mysqld.exe" >NUL
if errorlevel 1 (
    echo  [!] MySQL is NOT running.
    echo      Please open XAMPP Control Panel and start MySQL.
    pause
    exit /b
)
echo  [OK] MySQL is running.

REM ── Copy files ───────────────────────────────────────────────────────────────
echo.
echo  [1/2] Copying files to C:\xampp\htdocs\jvvnl\ ...
if not exist "C:\xampp\htdocs\jvvnl" mkdir "C:\xampp\htdocs\jvvnl"
if not exist "C:\xampp\htdocs\jvvnl\admin" mkdir "C:\xampp\htdocs\jvvnl\admin"
if not exist "C:\xampp\htdocs\jvvnl\config" mkdir "C:\xampp\htdocs\jvvnl\config"
if not exist "C:\xampp\htdocs\jvvnl\includes" mkdir "C:\xampp\htdocs\jvvnl\includes"
if not exist "C:\xampp\htdocs\jvvnl\assets" mkdir "C:\xampp\htdocs\jvvnl\assets"
xcopy /E /Y /Q "%~dp0*" "C:\xampp\htdocs\jvvnl\" >NUL
echo  [OK] Files copied.

REM ── Open setup ───────────────────────────────────────────────────────────────
echo.
echo  [2/2] Opening setup page in browser...
timeout /t 2 /nobreak >NUL
start "" "http://localhost/jvvnl/setup.php"

echo.
echo  ============================================================
echo.
echo   NEXT STEPS:
echo   1. Complete the setup in the browser that just opened
echo   2. Delete setup.php from C:\xampp\htdocs\jvvnl\
echo   3. Access portal at: http://localhost/jvvnl
echo.
echo   FROM OTHER OFFICE PCs:
echo   Find this PC's IP:  open Command Prompt and type  ipconfig
echo   Then access via:    http://[IP-ADDRESS]/jvvnl
echo   Example:            http://192.168.1.50/jvvnl
echo.
echo   TO USE A NAME INSTEAD OF IP:
echo   On each office PC, edit as Admin:
echo   C:\Windows\System32\drivers\etc\hosts
echo   Add this line:  192.168.1.50    cashportal
echo   Then use:       http://cashportal/jvvnl
echo.
echo  ============================================================
echo.
pause

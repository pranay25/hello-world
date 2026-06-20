@echo off
title JVVNL Portal — Enable HTTPS (SSL)
color 1F
cls
echo.
echo  ============================================================
echo    JVVNL Cash Memo Portal — HTTPS / SSL Setup
echo    AO Office, Jhalawar
echo  ============================================================
echo.
echo  This will enable HTTPS on your XAMPP Apache server.
echo  A self-signed SSL certificate will be generated.
echo.

REM ── Check if running as Administrator ────────────────────────────────────────
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo  [ERROR] Please right-click this file and select "Run as Administrator"
    pause
    exit /b 1
)
echo  [OK] Running as Administrator

REM ── Check XAMPP exists ────────────────────────────────────────────────────────
if not exist "C:\xampp\apache\bin\openssl.exe" (
    echo  [ERROR] XAMPP not found at C:\xampp
    echo          Please install XAMPP 8.2.12 first.
    pause
    exit /b 1
)
echo  [OK] XAMPP found at C:\xampp

REM ── Create SSL directory ─────────────────────────────────────────────────────
if not exist "C:\xampp\apache\conf\ssl" mkdir "C:\xampp\apache\conf\ssl"
echo  [OK] SSL directory ready

REM ── Generate OpenSSL config ───────────────────────────────────────────────────
echo  [1/4] Creating OpenSSL configuration...
(
echo [req]
echo default_bits = 2048
echo prompt = no
echo default_md = sha256
echo distinguished_name = dn
echo x509_extensions = v3_req
echo.
echo [dn]
echo C = IN
echo ST = Rajasthan
echo L = Jhalawar
echo O = JVVNL
echo OU = AO Office Jhalawar
echo CN = cashportal
echo.
echo [v3_req]
echo subjectAltName = @alt_names
echo basicConstraints = CA:FALSE
echo keyUsage = digitalSignature, keyEncipherment
echo extendedKeyUsage = serverAuth
echo.
echo [alt_names]
echo DNS.1 = cashportal
echo DNS.2 = localhost
echo IP.1  = 127.0.0.1
) > "C:\xampp\apache\conf\ssl\openssl-jvvnl.cnf"
echo  [OK] OpenSSL config created

REM ── Generate certificate and key ─────────────────────────────────────────────
echo  [2/4] Generating SSL certificate (2048-bit RSA)...
"C:\xampp\apache\bin\openssl.exe" req -x509 -nodes -days 3650 ^
    -newkey rsa:2048 ^
    -keyout "C:\xampp\apache\conf\ssl\jvvnl-server.key" ^
    -out "C:\xampp\apache\conf\ssl\jvvnl-server.crt" ^
    -config "C:\xampp\apache\conf\ssl\openssl-jvvnl.cnf" ^
    2>nul
if %errorLevel% neq 0 (
    echo  [ERROR] Certificate generation failed
    pause
    exit /b 1
)
echo  [OK] Certificate valid for 10 years generated

REM ── Enable mod_ssl in httpd.conf ─────────────────────────────────────────────
echo  [3/4] Enabling SSL module in Apache...
set HTTPD_CONF=C:\xampp\apache\conf\httpd.conf

REM Uncomment LoadModule ssl_module
powershell -Command "(Get-Content '%HTTPD_CONF%') -replace '#LoadModule ssl_module', 'LoadModule ssl_module' | Set-Content '%HTTPD_CONF%'"

REM Uncomment Include httpd-ssl.conf
powershell -Command "(Get-Content '%HTTPD_CONF%') -replace '#Include conf/extra/httpd-ssl.conf', 'Include conf/extra/httpd-ssl.conf' | Set-Content '%HTTPD_CONF%'"

REM Uncomment Include httpd-vhosts.conf  
powershell -Command "(Get-Content '%HTTPD_CONF%') -replace '#Include conf/extra/httpd-vhosts.conf', 'Include conf/extra/httpd-vhosts.conf' | Set-Content '%HTTPD_CONF%'"
echo  [OK] SSL module enabled

REM ── Update SSL certificate paths in httpd-ssl.conf ───────────────────────────
set SSL_CONF=C:\xampp\apache\conf\extra\httpd-ssl.conf
powershell -Command "(Get-Content '%SSL_CONF%') -replace 'conf/ssl.crt/server.crt', 'conf/ssl/jvvnl-server.crt' | Set-Content '%SSL_CONF%'"
powershell -Command "(Get-Content '%SSL_CONF%') -replace 'conf/ssl.key/server.key', 'conf/ssl/jvvnl-server.key' | Set-Content '%SSL_CONF%'"
echo  [OK] Certificate paths updated

REM ── Create .htaccess for HTTP to HTTPS redirect ───────────────────────────────
echo  [4/4] Creating HTTPS redirect...
(
echo RewriteEngine On
echo RewriteCond %%{HTTPS} off
echo RewriteRule ^(.*)$ https://%%{HTTP_HOST}%%{REQUEST_URI} [L,R=301]
) > "C:\xampp\htdocs\jvvnl\.htaccess"
echo  [OK] HTTP to HTTPS redirect created

REM ── Restart Apache ────────────────────────────────────────────────────────────
echo.
echo  Restarting Apache...
"C:\xampp\apache\bin\httpd.exe" -k stop >nul 2>&1
timeout /t 2 /nobreak >nul
"C:\xampp\apache\bin\httpd.exe" -k start >nul 2>&1
timeout /t 2 /nobreak >nul
echo  [OK] Apache restarted

echo.
echo  ============================================================
echo    HTTPS Setup Complete!
echo.
echo    Portal URL : https://cashportal/jvvnl
echo    Localhost  : https://localhost/jvvnl
echo.
echo    IMPORTANT: Your browser will show a security warning.
echo    This is normal for a self-signed certificate.
echo    Click "Advanced" then "Proceed to cashportal (unsafe)"
echo    to access the portal.
echo.
echo    To remove the warning permanently, import the certificate:
echo    C:\xampp\apache\conf\ssl\jvvnl-server.crt
echo    into Windows Trusted Root Certification Authorities.
echo    See README_HTTPS.txt for step-by-step instructions.
echo  ============================================================
echo.
start "" "https://localhost/jvvnl"
pause

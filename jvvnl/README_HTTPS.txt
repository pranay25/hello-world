================================================================================
  JVVNL CASH MEMO PORTAL — HTTPS / SSL SETUP GUIDE
  AO Office, Jhalawar — Jaipur Vidyut Vitran Nigam Limited
================================================================================

WHAT IS HTTPS?
──────────────
HTTPS encrypts all data between the office PCs and the server.
Without HTTPS (plain HTTP), usernames and passwords travel as plain
text over the office LAN — anyone on the network with basic tools
can see them. HTTPS prevents this.

WHAT IS A SELF-SIGNED CERTIFICATE?
────────────────────────────────────
An SSL certificate proves the server is who it says it is.
Certificates from companies like DigiCert cost money and require
internet verification. For an internal office LAN, we generate our
own "self-signed" certificate — it provides the same encryption
but browsers don't automatically trust it.

This is why your browser shows a security warning — the certificate
is real and the encryption is real, but the browser cannot verify
it online. For an internal office application this is perfectly
acceptable and safe.

================================================================================
STEP 1 — RUN THE SETUP SCRIPT
================================================================================

1. Right-click ENABLE_HTTPS.bat
2. Select "Run as Administrator"
3. Wait for all steps to complete
4. Browser opens automatically at https://localhost/jvvnl

================================================================================
STEP 2 — DEAL WITH THE BROWSER WARNING
================================================================================

In Chrome or Edge:
  - Click "Advanced"
  - Click "Proceed to cashportal (unsafe)"
  - You will see the portal normally

In Firefox:
  - Click "Advanced..."
  - Click "Accept the Risk and Continue"

This warning only appears because the certificate is self-signed.
The encryption is working correctly.

================================================================================
STEP 3 — REMOVE THE WARNING PERMANENTLY (OPTIONAL BUT RECOMMENDED)
================================================================================

Import the certificate into Windows so all browsers trust it:

1. Open: C:\xampp\apache\conf\ssl\jvvnl-server.crt
   (double-click the file)

2. Click "Install Certificate"

3. Select "Current User" and click Next

4. Select "Place all certificates in the following store"

5. Click Browse, select "Trusted Root Certification Authorities"

6. Click OK, Next, Finish

7. Click Yes on the security warning

8. Close and reopen your browser

9. Visit https://cashportal/jvvnl — NO MORE WARNING

Repeat this on each office PC that accesses the portal.

================================================================================
STEP 4 — UPDATE ALL OFFICE PCs
================================================================================

For other PCs to use https:// instead of http://:

Option A — Automatic redirect (already set up by ENABLE_HTTPS.bat)
  Anyone who types http://cashportal/jvvnl will automatically
  be redirected to https://cashportal/jvvnl

Option B — Update hosts file and bookmarks
  Tell all staff to update their browser bookmarks to https://

================================================================================
AFTER HTTPS IS ENABLED — WHAT CHANGES?
================================================================================

config/db.php has a BASE_URL constant:
  define('BASE_URL', 'https://cashportal/jvvnl');

All internal redirects use BASE_URL. If you ever need to go back
to HTTP (not recommended), just change https to http there.

================================================================================
TROUBLESHOOTING
================================================================================

Problem: Apache won't start after running ENABLE_HTTPS.bat
Solution: Open XAMPP Control Panel, click "Logs" next to Apache
          to see the error. Common fix: run ENABLE_HTTPS.bat again
          as Administrator.

Problem: https://cashportal/jvvnl shows "This site can't be reached"
Solution: Check hosts file has:  [server_IP]    cashportal
          Check port 443 is not blocked by Windows Firewall.
          Open Windows Defender Firewall → Allow Apache through.

Problem: Certificate expired warning (after 10 years)
Solution: Run ENABLE_HTTPS.bat again to generate a new certificate.

Problem: Other PCs can access http but not https
Solution: Windows Firewall on server PC may be blocking port 443.
          Add inbound rule: TCP port 443 → Allow.
          Control Panel → Windows Defender Firewall → Advanced Settings
          → Inbound Rules → New Rule → Port → TCP → 443 → Allow.

================================================================================
CERTIFICATE DETAILS
================================================================================

Certificate file : C:\xampp\apache\conf\ssl\jvvnl-server.crt
Private key file : C:\xampp\apache\conf\ssl\jvvnl-server.key
Validity         : 10 years from generation date
Key size         : 2048-bit RSA
Algorithm        : SHA-256

DO NOT share or send the .key file to anyone.
The .crt file can be shared for import on client PCs.

================================================================================
  JVVNL Cash Memo Portal | AO Office Jhalawar | XAMPP 8.2.12
================================================================================

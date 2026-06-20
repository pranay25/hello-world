<?php
define('DB_HOST','localhost');
/** TCP port — must match XAMPP `mysql\bin\my.ini` → `port=...` (3306 is default MySQL). */
define('DB_PORT','3306');
define('DB_NAME','jvvnl_cash');
define('DB_USER','root');
define('DB_PASS','');
define('OFFICE_NAME','AO Office, Jhalawar');
define('COMPANY_NAME','Jaipur Vidyut Vitran Nigam Limited (JVVNL)');
define('COMPANY_SHORT','JVVNL Jhalawar');
define('COMPANY_DEPT','Jaipur Vidyut Vitran Nigam Limited — Jhalawar Circle, Rajasthan');
define('FIN_YEAR_START_MONTH',4); // April

function db_candidates(){
    $hosts = [trim((string)DB_HOST), 'localhost', '127.0.0.1'];
    $ports = [trim((string)DB_PORT), '3306', '3307'];
    $seen = [];
    $out = [];
    foreach($hosts as $h){
        if($h==='') continue;
        foreach($ports as $p){
            if($p==='') continue;
            $key = strtolower($h).':'.$p;
            if(isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[] = [$h,$p];
        }
    }
    return $out;
}

function db_connect_with_fallback($withDatabase=true, &$attempts=[]){
    $attempts = [];
    foreach(db_candidates() as $c){
        $host = $c[0];
        $port = $c[1];
        $dsn = "mysql:host=".$host.";port=".$port.";charset=utf8mb4";
        if($withDatabase){
            $dsn .= ";dbname=".DB_NAME;
        }
        try{
            $pdo = new PDO($dsn,DB_USER,DB_PASS,[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
            ]);
            return [$pdo,$host,$port];
        }catch(PDOException $e){
            $attempts[] = $host.':'.$port.' => '.$e->getMessage();
        }
    }
    throw new PDOException('Unable to connect to MySQL using all fallback hosts/ports.');
}

function maybe_auto_setup(&$attempts){
    static $alreadyTried = false;
    if($alreadyTried){
        return false;
    }
    $alreadyTried = true;
    $text = strtolower(implode("\n", $attempts));
    // Auto-bootstrap only when DB/schema is missing, not for wrong host/password.
    if(strpos($text, 'unknown database')===false && strpos($text, '1049')===false){
        return false;
    }
    $setup = dirname(__DIR__).'/setup.php';
    if(!is_file($setup)){
        return false;
    }
    ob_start();
    include $setup;
    ob_end_clean();
    return true;
}

// ─── Context-aware DB name ─────────────────────────────────────────────────
// Reads session app_context ('om' or 'non_om') to pick the right database.
function get_active_db_name(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $ctx = $_SESSION['app_context'] ?? 'om';
    return ($ctx === 'non_om') ? DB_NAME . '_nonom' : DB_NAME;
}

function get_db(): PDO {
    // Pool keyed by dbname so switching context gets a fresh connection.
    static $pool = [];
    $dbname = get_active_db_name();
    if (isset($pool[$dbname])) return $pool[$dbname];

    $attempts = [];
    foreach (db_candidates() as [$host, $port]) {
        $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pool[$dbname] = $pdo;
            return $pdo;
        } catch (PDOException $e) {
            $attempts[] = "$host:$port => " . $e->getMessage();
        }
    }

    // Auto-setup only for the primary O&M database.
    if ($dbname === DB_NAME && maybe_auto_setup($attempts)) {
        $retry = [];
        try {
            $result = db_connect_with_fallback(true, $retry);
            $pool[$dbname] = $result[0];
            return $pool[$dbname];
        } catch (PDOException $e2) {
            $attempts = array_merge($attempts, $retry);
        }
    }

    $is_nonom = ($dbname !== DB_NAME);
    $detail   = htmlspecialchars(implode('<br>', $attempts));
    die("<div style='font-family:Arial;padding:30px;background:#fef2f2;color:#dc2626;border:1px solid #fecaca;margin:20px;border-radius:8px'>
        <h2>&#9888; " . ($is_nonom ? 'Non-O&amp;M Database Not Found' : 'Database Connection Failed') . "</h2>
        " . ($is_nonom
            ? "<p style='margin-top:10px'>The Non-O&amp;M database <strong>$dbname</strong> does not exist yet.</p>
               <p style='margin-top:8px'><a href='/jvvnl/migrate_nonom_db.php' style='font-weight:700;color:#7e22ce'>&#8594; Run Non-O&amp;M Database Setup</a></p>
               <p style='margin-top:8px'>Or <a href='/jvvnl/switch_context.php?ctx=om'>switch back to O&amp;M view</a>.</p>"
            : "<p style='margin-top:10px'>Checked all host/port combinations. Start MySQL in XAMPP and retry.</p>") . "
        <div style='margin-top:10px;font-size:12px;background:#fff;padding:10px;border-radius:6px;border:1px solid #fecaca'><strong>Attempts:</strong><br>$detail</div>
    </div>");
}

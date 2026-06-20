<?php
/**
 * JVVNL Cash Memo Portal — v2 Migration
 * Run once: http://[server]/jvvnl/migrate.php
 * Safe to run on existing installation — adds new tables/columns only.
 * DELETE THIS FILE after running.
 */
require_once __DIR__.'/config/db.php';
$steps=[]; $errors=[];

function run($pdo,$sql,$label,&$steps,&$errors){
    try{ $pdo->exec($sql); $steps[]="✅ $label"; }
    catch(PDOException $e){ $errors[]="⚠️ $label — ".$e->getMessage(); }
}

try {
    $conn = db_connect_with_fallback(true, $attempts);
    $pdo = $conn[0];

    // 1. Add CASHIER role to users
    run($pdo,"ALTER TABLE users MODIFY role ENUM('AO','CLERK','JRA','IA','ADMIN','CASHIER','SE','AAO-I','AAO-II') DEFAULT 'CLERK'",
        "Added CASHIER role to users table",$steps,$errors);

    // 2. Add memo_status and disbursement fields to cash_memos
    run($pdo,"ALTER TABLE cash_memos
        ADD COLUMN IF NOT EXISTS memo_status ENUM('pending','provisional','disbursed') DEFAULT 'pending',
        ADD COLUMN IF NOT EXISTS provisional_at TIMESTAMP NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS provisional_by INT NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS disbursed_at TIMESTAMP NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS disbursed_by INT NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS disbursement_ref VARCHAR(150) NULL DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS payment_ref VARCHAR(150) NULL DEFAULT NULL",
        "Added status + disbursement fields to cash_memos",$steps,$errors);

    // 3. Budget allotments per subdivision
    run($pdo,"CREATE TABLE IF NOT EXISTS budget_allotments (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        subdiv_code     VARCHAR(10) NOT NULL,
        budget_head_code VARCHAR(60) NOT NULL,
        financial_year  VARCHAR(10) NOT NULL,
        allotted        DECIMAL(15,2) DEFAULT 0.00,
        allotted_by     INT NULL,
        allotted_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_allot (subdiv_code, budget_head_code, financial_year),
        FOREIGN KEY (subdiv_code) REFERENCES subdivisions(code),
        FOREIGN KEY (budget_head_code) REFERENCES budget_heads(code)
    ) ENGINE=InnoDB","Created budget_allotments table",$steps,$errors);

    // 4. Add default cashier user
    run($pdo,"INSERT IGNORE INTO users (username,password,name,designation,role)
        VALUES ('cashier01','".password_hash('cashier@1234',PASSWORD_DEFAULT)."','Sh. Ramesh Kumar Patel','Head Cashier','CASHIER')",
        "Added default cashier user",$steps,$errors);

    // 5. Update any existing memos to pending status
    run($pdo,"UPDATE cash_memos SET memo_status='pending' WHERE memo_status IS NULL",
        "Set existing memos to pending status",$steps,$errors);

    $steps[]="✅ Migration complete — ".count($steps)." steps done";

} catch(PDOException $e){ $errors[]="❌ DB connection failed: ".$e->getMessage(); }
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>JVVNL Migration v2</title>
<style>body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
.box{background:#fff;border-radius:12px;padding:36px 40px;max-width:580px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.12)}
h1{color:#0f2344;font-size:20px;margin-bottom:6px}p.sub{color:#5a6482;font-size:13px;margin-bottom:20px}
.item{padding:9px 13px;border-radius:7px;margin-bottom:8px;font-size:13px}
.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.err{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
a.go{display:block;margin-top:20px;padding:12px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:8px;text-align:center;font-weight:600;text-decoration:none}
</style></head><body><div class="box">
<h1>⚡ JVVNL Portal — v2 Migration</h1>
<p class="sub">Upgrading existing database with new features</p>
<?php foreach($steps as $s) echo "<div class='item ok'>$s</div>"; ?>
<?php foreach($errors as $e) echo "<div class='item err'>$e</div>"; ?>
<?php if(empty($errors)): ?>
<div class="item ok" style="margin-top:12px;font-weight:600">🎉 All done! Please delete migrate.php now.</div>
<a href="/jvvnl/login.php" class="go">→ Go to Portal</a>
<?php else: ?>
<p style="color:#dc2626;font-size:13px;margin-top:12px">Some steps had warnings (may already exist — usually OK). Check above.</p>
<a href="/jvvnl/login.php" class="go">→ Go to Portal Anyway</a>
<?php endif; ?>
</div></body></html>

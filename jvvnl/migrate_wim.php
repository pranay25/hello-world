<?php
/**
 * JVVNL Cash Memo Portal — WIM Module Migration
 * Creates wim_memos table. Run ONCE then DELETE.
 */
require_once __DIR__.'/config/db.php';

$steps=[]; $errors=[];

function run($pdo,$sql,$label,&$steps,&$errors){
    try{ $pdo->exec($sql); $steps[]="✅ $label"; }
    catch(PDOException $e){ $errors[]="⚠️ $label — ".$e->getMessage(); }
}

try{
    $pdo=new PDO("mysql:host=".DB_HOST.";port=".DB_PORT.";dbname=".DB_NAME.";charset=utf8mb4",DB_USER,DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);

    run($pdo,"CREATE TABLE IF NOT EXISTS wim_memos (
        id               INT AUTO_INCREMENT PRIMARY KEY,
        wim_number       VARCHAR(80) UNIQUE NOT NULL,
        financial_year   VARCHAR(10),
        subdiv_code      VARCHAR(10),
        wim_date         DATE NOT NULL,
        office_name      VARCHAR(200),
        office_type      VARCHAR(60),
        work_name        VARCHAR(500) NOT NULL,
        sanction_number  VARCHAR(200),
        work_description TEXT,
        material_details TEXT,
        budget_head_code VARCHAR(60),
        budget_head_name VARCHAR(250),
        budget_allotted  DECIMAL(15,2),
        budget_available DECIMAL(15,2),
        secondary_budget_head_code VARCHAR(60) NULL,
        secondary_budget_head_name VARCHAR(250) NULL,
        secondary_budget_allotted DECIMAL(15,2) NULL,
        secondary_budget_available DECIMAL(15,2) NULL,
        primary_head_amount DECIMAL(15,2) NULL,
        secondary_head_amount DECIMAL(15,2) NULL,
        amount           DECIMAL(15,2),
        amount_words     TEXT,
        prepared_by      VARCHAR(100),
        remarks          TEXT,
        wim_status       ENUM('pending','approved','issued','rejected') DEFAULT 'pending',
        approved_at      TIMESTAMP NULL DEFAULT NULL,
        approved_by      INT NULL DEFAULT NULL,
        issued_at        TIMESTAMP NULL DEFAULT NULL,
        issued_by        INT NULL DEFAULT NULL,
        store_ref        VARCHAR(150) NULL DEFAULT NULL,
        rejected_at      TIMESTAMP NULL DEFAULT NULL,
        rejected_by      INT NULL DEFAULT NULL,
        rejection_reason TEXT NULL DEFAULT NULL,
        edited_at        TIMESTAMP NULL DEFAULT NULL,
        edited_by        INT NULL DEFAULT NULL,
        is_archived      TINYINT DEFAULT 0,
        created_by       INT,
        created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_subdiv (subdiv_code),
        INDEX idx_status (wim_status),
        INDEX idx_fy (financial_year),
        INDEX idx_bh (budget_head_code),
        INDEX idx_bh2 (secondary_budget_head_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci","Table: wim_memos",$steps,$errors);

    $steps[]="✅ WIM migration complete";

}catch(PDOException $e){ $errors[]="❌ ".$e->getMessage(); }
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>WIM Migration</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh}
.box{background:#fff;border-radius:14px;padding:36px 40px;max-width:560px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.12)}
.bolt{width:50px;height:50px;background:linear-gradient(135deg,#c9921a,#f0b429);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:24px;margin:0 auto 12px}
h1{color:#0f2344;font-size:19px;font-weight:700;text-align:center}
.sub{color:#5a6482;font-size:13px;text-align:center;margin:4px 0 20px}
.item{padding:9px 13px;border-radius:7px;margin-bottom:7px;font-size:13px}
.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.er{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.warn{background:#fef2f2;border:1px solid #fecaca;color:#dc2626;padding:11px 14px;border-radius:8px;margin-top:14px;font-size:13px;font-weight:500}
a.go{display:block;margin-top:18px;padding:12px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:9px;text-align:center;font-weight:600;text-decoration:none}
</style></head><body><div class="box">
<div class="bolt">📐</div>
<h1>WIM Module Migration</h1>
<p class="sub">Work Identification Memo — JVVNL Jhalawar</p>
<?php foreach($steps as $s):?><div class="item ok"><?=htmlspecialchars($s)?></div><?php endforeach;?>
<?php foreach($errors as $e):?><div class="item er"><?=htmlspecialchars($e)?></div><?php endforeach;?>
<?php if(empty($errors)):?>
<div class="warn">⚠️ <strong>Delete migrate_wim.php</strong> from server now.</div>
<a href="/jvvnl/wim_list.php" class="go">→ Go to WIM Register</a>
<?php else:?><p style="margin-top:14px;color:#dc2626;font-size:13px;text-align:center">Fix errors above. Check XAMPP MySQL is running.</p><?php endif;?>
</div></body></html>

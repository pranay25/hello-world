<?php
/**
 * JVVNL Cash Memo Portal — v3 Migration
 * Adds all Enhancement columns/tables safely.
 * Run ONCE then DELETE this file.
 * URL: http://[server]/jvvnl/migrate_v3.php
 */
require_once __DIR__.'/config/db.php';
$steps=[]; $errors=[];

function run($pdo,$sql,$label,&$steps,&$errors){
    try{ $pdo->exec($sql); $steps[]="✅ $label"; }
    catch(PDOException $e){ $errors[]="⚠️ $label — ".$e->getMessage(); }
}

try{
    $conn = db_connect_with_fallback(true, $attempts);
    $pdo = $conn[0];

    // cash_memos — Enhancement 1 (Edit)
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS edited_at TIMESTAMP NULL DEFAULT NULL","cash_memos: edited_at",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS edited_by INT NULL DEFAULT NULL","cash_memos: edited_by",$steps,$errors);

    // cash_memos — Enhancement 2 (Cheque/RTGS)
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS cheque_number VARCHAR(50) NULL DEFAULT NULL","cash_memos: cheque_number",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS cheque_date DATE NULL DEFAULT NULL","cash_memos: cheque_date",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS bank_name VARCHAR(150) NULL DEFAULT NULL","cash_memos: bank_name",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS branch_name VARCHAR(150) NULL DEFAULT NULL","cash_memos: branch_name",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS utr_number VARCHAR(100) NULL DEFAULT NULL","cash_memos: utr_number",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS account_number VARCHAR(50) NULL DEFAULT NULL","cash_memos: account_number",$steps,$errors);
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS ifsc_code VARCHAR(20) NULL DEFAULT NULL","cash_memos: ifsc_code",$steps,$errors);

    // cash_memos — Enhancement 4 (FY Rollover)
    run($pdo,"ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS is_archived TINYINT DEFAULT 0","cash_memos: is_archived",$steps,$errors);

    // users — Enhancement 7 (SE role)
    run($pdo,"ALTER TABLE users MODIFY role ENUM('AO','ADMIN','CLERK','JRA','IA','CASHIER','SE','AAO-I','AAO-II') DEFAULT 'CLERK'","users: SE role added",$steps,$errors);

    // Enhancement 6 — Audit Log table
    run($pdo,"CREATE TABLE IF NOT EXISTS audit_log (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        user_id     INT NOT NULL DEFAULT 0,
        user_name   VARCHAR(100),
        user_role   VARCHAR(20),
        action      VARCHAR(50) NOT NULL,
        entity_type VARCHAR(50),
        entity_id   VARCHAR(50),
        old_values  TEXT,
        new_values  TEXT,
        ip_address  VARCHAR(45),
        created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_action (action),
        INDEX idx_user (user_id),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB","Table: audit_log",$steps,$errors);

    // Enhancement 11 — Attendance Records table
    run($pdo,"CREATE TABLE IF NOT EXISTS attendance_records (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        employee_code VARCHAR(20),
        employee_name VARCHAR(100),
        att_date      DATE,
        in_time       TIME NULL,
        out_time      TIME NULL,
        status        ENUM('present','absent','leave','holiday') DEFAULT 'present',
        leave_type    VARCHAR(50) NULL,
        imported_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        imported_by   INT NULL,
        UNIQUE KEY uq_attend (employee_code, att_date),
        INDEX idx_name (employee_name),
        INDEX idx_date (att_date)
    ) ENGINE=InnoDB","Table: attendance_records",$steps,$errors);

    // Enhancement — Multi budget heads per memo
    run($pdo,"CREATE TABLE IF NOT EXISTS memo_budget_lines (
        id               INT AUTO_INCREMENT PRIMARY KEY,
        memo_id          INT NOT NULL,
        line_no          INT NOT NULL DEFAULT 1,
        budget_head_code VARCHAR(60) NOT NULL,
        budget_head_name VARCHAR(250) NOT NULL,
        amount           DECIMAL(15,2) NOT NULL DEFAULT 0,
        budget_allotted  DECIMAL(15,2) NOT NULL DEFAULT 0,
        budget_available DECIMAL(15,2) NOT NULL DEFAULT 0,
        created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_memo (memo_id),
        INDEX idx_head (budget_head_code),
        CONSTRAINT fk_mbl_memo FOREIGN KEY (memo_id) REFERENCES cash_memos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB","Table: memo_budget_lines",$steps,$errors);

    // Contractor / vendor payment memos
    run($pdo,"CREATE TABLE IF NOT EXISTS contractor_payment_memos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        system_ao_number VARCHAR(50) NOT NULL,
        pass_order_ao VARCHAR(120) NULL,
        contractor_name VARCHAR(200) NOT NULL,
        contractor_gst VARCHAR(30) NULL,
        invoice_no VARCHAR(100) NULL,
        receipt_register_no VARCHAR(100) NULL,
        work_name VARCHAR(400) NULL,
        work_order_no VARCHAR(120) NULL,
        sanctioned_amount DECIMAL(15,2) NULL DEFAULT NULL,
        work_type ENUM('departmental','deposit') NOT NULL DEFAULT 'departmental',
        subdiv_code VARCHAR(10) NOT NULL,
        subdiv_name VARCHAR(200) NOT NULL,
        memo_date DATE NOT NULL,
        claimed_billed_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        income_tax_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        security_deposit_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        esic_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        edli_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        pf_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        gst_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        gst_tds_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        other_tds_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        others_pct DECIMAL(9,4) NOT NULL DEFAULT 0,
        income_tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        security_deposit_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        esic_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        edli_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        pf_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        gst_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        others_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        gst_tds_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        other_tds_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        gross_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        net_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        budget_head_code VARCHAR(60) NULL DEFAULT NULL,
        budget_head_name VARCHAR(250) NULL DEFAULT NULL,
        liability_type ENUM('current','OSL') NOT NULL DEFAULT 'current',
        gross_calc_mode ENUM('standard','simplified') NOT NULL DEFAULT 'standard',
        payment_mode ENUM('Cash','Cheque','RTGS/NEFT') NOT NULL DEFAULT 'RTGS/NEFT',
        financial_year VARCHAR(10) NULL,
        memo_status ENUM('pending','provisional','disbursed') NOT NULL DEFAULT 'pending',
        is_archived TINYINT NOT NULL DEFAULT 0,
        provisional_at TIMESTAMP NULL,
        provisional_by INT NULL,
        disbursed_at TIMESTAMP NULL,
        disbursed_by INT NULL,
        disbursement_ref VARCHAR(150) NULL,
        payment_ref VARCHAR(150) NULL,
        cheque_number VARCHAR(50) NULL,
        cheque_date DATE NULL,
        bank_name VARCHAR(150) NULL,
        branch_name VARCHAR(150) NULL,
        utr_number VARCHAR(100) NULL,
        account_number VARCHAR(50) NULL,
        ifsc_code VARCHAR(20) NULL,
        accountant_name VARCHAR(150) NULL,
        prepared_by VARCHAR(100) NULL,
        remarks TEXT NULL,
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_cpm_sys_ao (system_ao_number),
        KEY idx_cpm_status (memo_status),
        KEY idx_cpm_osl (liability_type, memo_status),
        KEY idx_cpm_sub (subdiv_code),
        KEY idx_cpm_fy (financial_year)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci","Table: contractor_payment_memos",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS budget_head_code VARCHAR(60) NULL DEFAULT NULL","contractor_payment_memos: budget_head_code",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS budget_head_name VARCHAR(250) NULL DEFAULT NULL","contractor_payment_memos: budget_head_name",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS work_name VARCHAR(400) NULL DEFAULT NULL","contractor_payment_memos: work_name",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS work_order_no VARCHAR(120) NULL DEFAULT NULL","contractor_payment_memos: work_order_no",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS accountant_name VARCHAR(150) NULL DEFAULT NULL","contractor_payment_memos: accountant_name",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS sanctioned_amount DECIMAL(15,2) NULL DEFAULT NULL","contractor_payment_memos: sanctioned_amount",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS gross_calc_mode ENUM('standard','simplified') NOT NULL DEFAULT 'standard'","contractor_payment_memos: gross_calc_mode",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS bill_type ENUM('1st Running','2nd Running','3rd Running','4th Running','Final Bill','Other') NULL DEFAULT NULL","contractor_payment_memos: bill_type",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD COLUMN IF NOT EXISTS dedup_hash VARCHAR(64) NULL DEFAULT NULL","contractor_payment_memos: dedup_hash",$steps,$errors);
    run($pdo,"ALTER TABLE contractor_payment_memos ADD INDEX IF NOT EXISTS idx_cpm_dedup (dedup_hash)","contractor_payment_memos: dedup_hash index",$steps,$errors);

    // Enhancement 9 — App Settings table
    run($pdo,"CREATE TABLE IF NOT EXISTS app_settings (
        setting_key   VARCHAR(60) PRIMARY KEY,
        setting_value TEXT,
        updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        updated_by    INT NULL
    ) ENGINE=InnoDB","Table: app_settings",$steps,$errors);

    // Seed default settings
    run($pdo,"INSERT IGNORE INTO app_settings (setting_key,setting_value) VALUES
        ('mail_enabled','0'),
        ('mail_ao_email','ao.jhalawar@jvvnl.in'),
        ('mail_from','jvvnl-portal@jhalawar.gov.in'),
        ('mail_smtp_host','localhost'),
        ('mail_smtp_port','25')","Default app settings seeded",$steps,$errors);

    // Seed SE user
    run($pdo,"INSERT IGNORE INTO users (username,password,name,designation,role)
        VALUES ('se_jhalawar','".password_hash('se@1234',PASSWORD_DEFAULT)."',
        'Sh. SE Jhalawar Circle','Superintending Engineer','SE')","SE user seeded",$steps,$errors);

    // Standalone system administrator (AO role is separate — no admin panel for AO)
    run($pdo,"INSERT IGNORE INTO users (username,password,name,designation,role)
        VALUES ('portal_admin','".password_hash('admin@jvvnl',PASSWORD_DEFAULT)."',
        'Portal Administrator','System Administrator','ADMIN')","Portal ADMIN user seeded",$steps,$errors);

    // Create directories
    foreach(['backups','logs'] as $dir){
        $path=__DIR__.'/'.$dir;
        if(!is_dir($path)){ mkdir($path,0755,true); }
        if(!file_exists($path.'/.gitkeep')){ file_put_contents($path.'/.gitkeep',''); }
        $steps[]="✅ Directory: $dir/";
    }

    $steps[]="✅ Migration v3 complete — ".count($steps)." steps";

}catch(PDOException $e){ $errors[]="❌ DB connection failed: ".$e->getMessage(); }
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>JVVNL Migrate v3</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh}
.box{background:#fff;border-radius:14px;padding:36px 40px;max-width:600px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.12)}
.bolt{width:48px;height:48px;background:linear-gradient(135deg,#c9921a,#f0b429);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;margin:0 auto 12px;box-shadow:0 4px 14px rgba(201,146,26,.4)}
h1{color:#0f2344;font-size:20px;font-weight:700;text-align:center;margin-bottom:4px}
.sub{color:#5a6482;font-size:13px;text-align:center;margin-bottom:20px}
.item{padding:9px 13px;border-radius:7px;margin-bottom:7px;font-size:13px}
.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.er{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.warn{background:#fef2f2;border:1px solid #fecaca;color:#dc2626;padding:12px 14px;border-radius:8px;margin-top:14px;font-size:13px;font-weight:500}
a.go{display:block;margin-top:18px;padding:12px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:9px;text-align:center;font-weight:600;text-decoration:none}
</style></head><body><div class="box">
<div class="bolt">⚡</div>
<h1>JVVNL Portal — Migration v3</h1>
<p class="sub">Adding all Enhancement columns and tables</p>
<?php foreach($steps as $s): ?><div class="item ok"><?=htmlspecialchars($s)?></div><?php endforeach; ?>
<?php foreach($errors as $e): ?><div class="item er"><?=htmlspecialchars($e)?></div><?php endforeach; ?>
<?php if(empty($errors)): ?>
<div class="warn">⚠️ <strong>Delete migrate_v3.php</strong> from the server now.</div>
<a href="/jvvnl/login.php" class="go">→ Go to Portal</a>
<?php else: ?>
<p style="margin-top:14px;color:#dc2626;font-size:13px;text-align:center">Fix errors above. Check XAMPP MySQL is running.</p>
<?php endif; ?>
</div></body></html>

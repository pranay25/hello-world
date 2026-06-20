<?php
/**
 * JVVNL Cash Memo Portal v3 — Complete Setup
 * Run ONCE on fresh install. DELETE after running.
 */
require_once __DIR__.'/config/db.php';
$steps=[]; $errors=[];
function run($pdo,$sql,$label,&$steps,&$errors){ try{$pdo->exec($sql);$steps[]="✅ $label";}catch(PDOException $e){$errors[]="⚠️ $label — ".$e->getMessage();} }
try{
    $conn = db_connect_with_fallback(false, $attempts);
    $pdo = $conn[0];
    run($pdo,"CREATE DATABASE IF NOT EXISTS jvvnl_cash CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci","Database jvvnl_cash",$steps,$errors);
    $pdo->exec("USE jvvnl_cash");
    run($pdo,"CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY,username VARCHAR(50) UNIQUE NOT NULL,password VARCHAR(255) NOT NULL,name VARCHAR(100) NOT NULL,designation VARCHAR(100),role ENUM('AO','ADMIN','CLERK','JRA','IA','CASHIER','SE','AAO-I','AAO-II') DEFAULT 'CLERK',active TINYINT DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB","Table: users",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS subdivisions (id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(10) UNIQUE NOT NULL,name VARCHAR(150) NOT NULL,type VARCHAR(50)) ENGINE=InnoDB","Table: subdivisions",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS budget_heads (id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(60) UNIQUE NOT NULL,name VARCHAR(250) NOT NULL,allotted DECIMAL(15,2) DEFAULT 0.00,financial_year VARCHAR(10) DEFAULT '24-25') ENGINE=InnoDB","Table: budget_heads",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS cash_memos (id INT AUTO_INCREMENT PRIMARY KEY,ao_number VARCHAR(40) UNIQUE NOT NULL,financial_year VARCHAR(10),subdiv_code VARCHAR(10),memo_date DATE NOT NULL,office_name VARCHAR(200),office_type VARCHAR(60),purpose TEXT,amount DECIMAL(15,2),amount_words TEXT,payment_mode ENUM('Cash','Cheque','RTGS/NEFT') DEFAULT 'Cash',budget_head_code VARCHAR(60),budget_head_name VARCHAR(250),budget_allotted DECIMAL(15,2),budget_available DECIMAL(15,2),prepared_by VARCHAR(100),remarks TEXT,memo_status ENUM('pending','provisional','disbursed') DEFAULT 'pending',provisional_at TIMESTAMP NULL,provisional_by INT NULL,disbursed_at TIMESTAMP NULL,disbursed_by INT NULL,disbursement_ref VARCHAR(150) NULL,payment_ref VARCHAR(150) NULL,edited_at TIMESTAMP NULL,edited_by INT NULL,cheque_number VARCHAR(50) NULL,cheque_date DATE NULL,bank_name VARCHAR(150) NULL,branch_name VARCHAR(150) NULL,utr_number VARCHAR(100) NULL,account_number VARCHAR(50) NULL,ifsc_code VARCHAR(20) NULL,is_archived TINYINT DEFAULT 0,created_by INT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY (created_by) REFERENCES users(id)) ENGINE=InnoDB","Table: cash_memos (complete)",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS budget_allotments (id INT AUTO_INCREMENT PRIMARY KEY,subdiv_code VARCHAR(10) NOT NULL,budget_head_code VARCHAR(60) NOT NULL,financial_year VARCHAR(10) NOT NULL,allotted DECIMAL(15,2) DEFAULT 0.00,allotted_by INT NULL,allotted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_allot (subdiv_code,budget_head_code,financial_year)) ENGINE=InnoDB","Table: budget_allotments",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS audit_log (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL DEFAULT 0,user_name VARCHAR(100),user_role VARCHAR(20),action VARCHAR(50) NOT NULL,entity_type VARCHAR(50),entity_id VARCHAR(50),old_values TEXT,new_values TEXT,ip_address VARCHAR(45),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB","Table: audit_log",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS attendance_records (id INT AUTO_INCREMENT PRIMARY KEY,employee_code VARCHAR(20),employee_name VARCHAR(100),att_date DATE,in_time TIME NULL,out_time TIME NULL,status ENUM('present','absent','leave','holiday') DEFAULT 'present',leave_type VARCHAR(50) NULL,imported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,imported_by INT NULL,UNIQUE KEY uq_attend (employee_code,att_date)) ENGINE=InnoDB","Table: attendance_records",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(60) PRIMARY KEY,setting_value TEXT,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,updated_by INT NULL) ENGINE=InnoDB","Table: app_settings",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS memo_budget_lines (id INT AUTO_INCREMENT PRIMARY KEY,memo_id INT NOT NULL,line_no INT NOT NULL DEFAULT 1,budget_head_code VARCHAR(60) NOT NULL,budget_head_name VARCHAR(250) NOT NULL,amount DECIMAL(15,2) NOT NULL DEFAULT 0,budget_allotted DECIMAL(15,2) NOT NULL DEFAULT 0,budget_available DECIMAL(15,2) NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_memo (memo_id),INDEX idx_head (budget_head_code),CONSTRAINT fk_mbl_memo FOREIGN KEY (memo_id) REFERENCES cash_memos(id) ON DELETE CASCADE) ENGINE=InnoDB","Table: memo_budget_lines",$steps,$errors);
    run($pdo,"CREATE TABLE IF NOT EXISTS contractor_payment_memos (id INT AUTO_INCREMENT PRIMARY KEY,system_ao_number VARCHAR(50) NOT NULL,pass_order_ao VARCHAR(120) NULL,contractor_name VARCHAR(200) NOT NULL,contractor_gst VARCHAR(30) NULL,invoice_no VARCHAR(100) NULL,receipt_register_no VARCHAR(100) NULL,work_name VARCHAR(400) NULL,work_order_no VARCHAR(120) NULL,sanctioned_amount DECIMAL(15,2) NULL,work_type ENUM('departmental','deposit') NOT NULL DEFAULT 'departmental',subdiv_code VARCHAR(10) NOT NULL,subdiv_name VARCHAR(200) NOT NULL,memo_date DATE NOT NULL,claimed_billed_amount DECIMAL(15,2) NOT NULL DEFAULT 0,income_tax_pct DECIMAL(9,4) NOT NULL DEFAULT 0,security_deposit_pct DECIMAL(9,4) NOT NULL DEFAULT 0,esic_pct DECIMAL(9,4) NOT NULL DEFAULT 0,edli_pct DECIMAL(9,4) NOT NULL DEFAULT 0,pf_pct DECIMAL(9,4) NOT NULL DEFAULT 0,gst_pct DECIMAL(9,4) NOT NULL DEFAULT 0,gst_tds_pct DECIMAL(9,4) NOT NULL DEFAULT 0,other_tds_pct DECIMAL(9,4) NOT NULL DEFAULT 0,others_pct DECIMAL(9,4) NOT NULL DEFAULT 0,income_tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0,security_deposit_amount DECIMAL(15,2) NOT NULL DEFAULT 0,esic_amount DECIMAL(15,2) NOT NULL DEFAULT 0,edli_amount DECIMAL(15,2) NOT NULL DEFAULT 0,pf_amount DECIMAL(15,2) NOT NULL DEFAULT 0,gst_amount DECIMAL(15,2) NOT NULL DEFAULT 0,others_amount DECIMAL(15,2) NOT NULL DEFAULT 0,gst_tds_amount DECIMAL(15,2) NOT NULL DEFAULT 0,other_tds_amount DECIMAL(15,2) NOT NULL DEFAULT 0,gross_amount DECIMAL(15,2) NOT NULL DEFAULT 0,net_amount DECIMAL(15,2) NOT NULL DEFAULT 0,budget_head_code VARCHAR(60) NULL,budget_head_name VARCHAR(250) NULL,liability_type ENUM('current','OSL') NOT NULL DEFAULT 'current',gross_calc_mode ENUM('standard','simplified') NOT NULL DEFAULT 'standard',payment_mode ENUM('Cash','Cheque','RTGS/NEFT') NOT NULL DEFAULT 'RTGS/NEFT',financial_year VARCHAR(10) NULL,memo_status ENUM('pending','provisional','disbursed') NOT NULL DEFAULT 'pending',is_archived TINYINT NOT NULL DEFAULT 0,provisional_at TIMESTAMP NULL,provisional_by INT NULL,disbursed_at TIMESTAMP NULL,disbursed_by INT NULL,disbursement_ref VARCHAR(150) NULL,payment_ref VARCHAR(150) NULL,cheque_number VARCHAR(50) NULL,cheque_date DATE NULL,bank_name VARCHAR(150) NULL,branch_name VARCHAR(150) NULL,utr_number VARCHAR(100) NULL,account_number VARCHAR(50) NULL,ifsc_code VARCHAR(20) NULL,accountant_name VARCHAR(150) NULL,prepared_by VARCHAR(100) NULL,remarks TEXT NULL,created_by INT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_cpm_sys_ao (system_ao_number),KEY idx_cpm_status (memo_status),KEY idx_cpm_osl (liability_type,memo_status),KEY idx_cpm_sub (subdiv_code),KEY idx_cpm_fy (financial_year)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci","Table: contractor_payment_memos",$steps,$errors);

    // Users
    $users=[['portal_admin',password_hash('admin@jvvnl',PASSWORD_DEFAULT),'Portal Administrator','System Administrator','ADMIN'],['ao_jhalawar',password_hash('ao@1234',PASSWORD_DEFAULT),'Sh. Rajendra Kumar Sharma','Accounts Officer','AO'],['clerk01',password_hash('clerk@1234',PASSWORD_DEFAULT),'Sh. Mohan Lal Meena','Senior Clerk','CLERK'],['joa01',password_hash('joa@1234',PASSWORD_DEFAULT),'Km. Priya Verma','Junior Office Assistant','JRA'],['je01',password_hash('je@1234',PASSWORD_DEFAULT),'Sh. Vikram Singh','Junior Engineer','IA'],['cashier01',password_hash('cashier@1234',PASSWORD_DEFAULT),'Sh. Ramesh Kumar Patel','Head Cashier','CASHIER'],['se_jhalawar',password_hash('se@1234',PASSWORD_DEFAULT),'Sh. SE Jhalawar Circle','Superintending Engineer','SE']];
    $stmt=$pdo->prepare("INSERT IGNORE INTO users (username,password,name,designation,role) VALUES (?,?,?,?,?)");
    foreach($users as $u)$stmt->execute($u);
    $steps[]="✅ 7 default users created (includes portal ADMIN)";

    // Subdivisions
    $subs=[['JC','AEN Jhalawar City','Sub Division'],['JR','AEN Jhalawar Rural','Sub Division'],['JP','AEN Jhalarapatan','Sub Division'],['KP','AEN Khanpur','Sub Division'],['MN','AEN Manoharthana','Sub Division'],['PR','AEN Pirawa','Sub Division'],['BK','AEN Bakani','Sub Division'],['DIV','Division Office Jhalawar','Division'],['AO','AO Office Jhalawar','AO Office'],['SE','SE Circle Kota','Circle Office'],['OTH','Other Office','Other']];
    $stmt=$pdo->prepare("INSERT IGNORE INTO subdivisions (code,name,type) VALUES (?,?,?)");
    foreach($subs as $s)$stmt->execute($s);
    $steps[]="✅ 11 subdivisions seeded";

    // Budget heads
    $bh=[['2220-04-105-09-05','O&M Works - Distribution',2500000],['2220-04-001-09-01','Establishment - Salary',8500000],['2220-04-001-09-02','Office Contingency',350000],['2220-04-105-09-06','T&D Losses Reduction Works',1800000],['4801-04-789-99-01','T&P Purchase - Capital',1200000],['4801-04-789-99-02','Civil Works - Capital',950000],['2220-04-105-09-07','Consumer Services',450000],['2220-04-001-09-03','Travelling Allowance',280000]];
    $stmt=$pdo->prepare("INSERT IGNORE INTO budget_heads (code,name,allotted) VALUES (?,?,?)");
    foreach($bh as $b)$stmt->execute($b);
    $steps[]="✅ 8 budget heads seeded";

    // Default settings
    $pdo->exec("INSERT IGNORE INTO app_settings (setting_key,setting_value) VALUES ('mail_enabled','0'),('mail_ao_email','ao.jhalawar@jvvnl.in'),('mail_from','jvvnl-portal@jhalawar.gov.in'),('mail_smtp_host','localhost'),('mail_smtp_port','25')");
    $steps[]="✅ Default settings seeded";

    // Create directories
    foreach(['backups','logs'] as $dir){ $p=__DIR__.'/'.$dir; if(!is_dir($p))mkdir($p,0755,true); $steps[]="✅ Directory: $dir/"; }
    $steps[]="✅ Setup complete — all tables and data ready";
}catch(PDOException $e){$errors[]="❌ DB error: ".$e->getMessage();}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>JVVNL Setup v3</title>
<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh}.box{background:#fff;border-radius:14px;padding:36px 40px;max-width:600px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.12)}.bolt{width:52px;height:52px;background:linear-gradient(135deg,#c9921a,#f0b429);border-radius:13px;display:flex;align-items:center;justify-content:center;font-size:24px;margin:0 auto 12px;box-shadow:0 4px 14px rgba(201,146,26,.4)}h1{color:#0f2344;font-size:20px;font-weight:700;text-align:center}.sub{color:#5a6482;font-size:13px;text-align:center;margin:4px 0 20px}.item{padding:8px 13px;border-radius:7px;margin-bottom:7px;font-size:13px}.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}.er{background:#fffbeb;color:#92400e;border:1px solid #fde68a}.creds{background:#f8faff;border-radius:9px;padding:14px;margin-top:16px;font-size:12px;color:#5a6482}.creds table{width:100%;border-collapse:collapse;margin-top:8px}.creds td{padding:4px 8px}code{font-family:'Courier New',monospace;background:#e8edf8;padding:1px 6px;border-radius:3px}.warn{background:#fef2f2;border:1px solid #fecaca;color:#dc2626;padding:11px 14px;border-radius:8px;margin-top:14px;font-size:13px;font-weight:500}a.go{display:block;margin-top:18px;padding:12px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:9px;text-align:center;font-weight:600;text-decoration:none}</style>
</head><body><div class="box">
<div class="bolt">⚡</div>
<h1>JVVNL Cash Memo Portal v3</h1>
<p class="sub">AO Office, Jhalawar — Setup</p>
<?php foreach($steps as $s):?><div class="item ok"><?=htmlspecialchars($s)?></div><?php endforeach;?>
<?php foreach($errors as $e):?><div class="item er"><?=htmlspecialchars($e)?></div><?php endforeach;?>
<?php if(empty($errors)):?>
<div class="creds"><strong style="color:#0f2344">Default Logins:</strong>
<table><tr><td><code>portal_admin</code></td><td><code>admin@jvvnl</code></td><td>System Administrator (full admin panel)</td></tr>
<tr><td><code>ao_jhalawar</code></td><td><code>ao@1234</code></td><td>Accounts Officer (operational — not system admin)</td></tr>
<tr><td><code>cashier01</code></td><td><code>cashier@1234</code></td><td>Head Cashier</td></tr>
<tr><td><code>se_jhalawar</code></td><td><code>se@1234</code></td><td>Superintending Engineer</td></tr>
<tr><td><code>clerk01</code></td><td><code>clerk@1234</code></td><td>Senior Clerk</td></tr></table></div>
<div class="warn">⚠️ <strong>Delete setup.php</strong> immediately after setup.</div>
<a href="/jvvnl/login.php" class="go">🚀 Go to Login →</a>
<?php else:?><p style="margin-top:14px;color:#dc2626;font-size:13px;text-align:center">Fix errors above. Check XAMPP MySQL is running.</p><?php endif;?>
</div></body></html>

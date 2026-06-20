<?php
/**
 * Run ONCE after setup.php on a fresh machine — adds WIM + attachments + attribution column + Line Estimator table.
 * Idempotent: safe to re-run; skips already-applied steps.
 * DELETE this file after a successful run (same as individual migrate_*.php scripts).
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/wim_technical_metadata.php';

header('Content-Type: text/html; charset=utf-8');

$steps = [];
$errors = [];

function cps_ok(string $msg): void
{
    global $steps;
    $steps[] = $msg;
}

function cps_warn(string $msg): void
{
    global $errors;
    $errors[] = $msg;
}

try {
    $pdo = get_db();

    // 1) wim_memos (same as migrate_wim.php)
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS wim_memos (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    cps_ok('wim_memos table present.');

    // 1b) split-budget columns for existing installations
    $split_cols = [
        "ALTER TABLE wim_memos MODIFY COLUMN wim_number VARCHAR(80) NOT NULL",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_head_code VARCHAR(60) NULL AFTER budget_available",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_head_name VARCHAR(250) NULL AFTER secondary_budget_head_code",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_allotted DECIMAL(15,2) NULL AFTER secondary_budget_head_name",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_available DECIMAL(15,2) NULL AFTER secondary_budget_allotted",
        "ALTER TABLE wim_memos ADD COLUMN primary_head_amount DECIMAL(15,2) NULL AFTER secondary_budget_available",
        "ALTER TABLE wim_memos ADD COLUMN secondary_head_amount DECIMAL(15,2) NULL AFTER primary_head_amount",
        "ALTER TABLE wim_memos ADD INDEX idx_bh2 (secondary_budget_head_code)",
    ];
    foreach ($split_cols as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            if (stripos($e->getMessage(), 'duplicate column') === false && stripos($e->getMessage(), 'duplicate key name') === false) {
                cps_warn('split-budget migration: ' . $e->getMessage());
            }
        }
    }
    cps_ok('Split-budget support verified on wim_memos.');

    // 2) material_estimate_pdf column
    try {
        $pdo->exec(
            'ALTER TABLE wim_memos ADD COLUMN material_estimate_pdf VARCHAR(512) NULL DEFAULT NULL AFTER material_details'
        );
        cps_ok('Column material_estimate_pdf added.');
    } catch (PDOException $e) {
        if (stripos($e->getMessage(), 'duplicate column') !== false) {
            cps_ok('Column material_estimate_pdf already exists.');
        } else {
            cps_warn('material_estimate_pdf: ' . $e->getMessage());
        }
    }

    // 3) technical_metadata column + backfill
    try {
        $pdo->exec(
            "ALTER TABLE wim_memos ADD COLUMN technical_metadata LONGTEXT NULL COMMENT 'Reserved' AFTER remarks"
        );
        cps_ok('Column technical_metadata added.');
    } catch (PDOException $e) {
        if (stripos($e->getMessage(), 'duplicate column') !== false) {
            cps_ok('Column technical_metadata already exists.');
        } else {
            cps_warn('technical_metadata ALTER: ' . $e->getMessage());
        }
    }

    try {
        $meta = wim_technical_metadata_value();
        $u = $pdo->prepare('UPDATE wim_memos SET technical_metadata = ?');
        $u->execute([$meta]);
        cps_ok('technical_metadata backfilled on ' . $u->rowCount() . ' row(s).');
    } catch (PDOException $e) {
        cps_warn('technical_metadata UPDATE: ' . $e->getMessage());
    }

    // 4) vm_estimates (Line Estimator admin tool)
    $pdo->exec(
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `vm_estimates` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `voltage_kv`         TINYINT       NOT NULL COMMENT '11 or 33',
  `pole_type`          VARCHAR(40)   NOT NULL,
  `pole_count`         INT           NOT NULL,
  `line_length`        INT           NOT NULL COMMENT 'metres',
  `conductor_type`     VARCHAR(40)   NOT NULL,
  `dt_count`           INT           NOT NULL DEFAULT 0,
  `budget_amount`      DECIMAL(14,2) NOT NULL COMMENT 'Amount entered by user',
  `baseline_cost`      DECIMAL(14,2) NOT NULL COMMENT 'Standard qty cost',
  `extrapolated_total` DECIMAL(14,2) NOT NULL COMMENT 'Adjusted total',
  `budget_gap`         DECIMAL(14,2) NOT NULL COMMENT 'budget - extrapolated_total',
  `sections_json`      LONGTEXT      COMMENT 'Full BOQ sections as JSON',
  `transformers_json`  TEXT          COMMENT 'DT list as JSON',
  `created_by`         INT           DEFAULT NULL COMMENT 'FK users.id',
  `created_at`         DATETIME      NOT NULL,
  INDEX (`created_at`),
  INDEX (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
    );
    cps_ok('vm_estimates table ready (Line Estimator).');
} catch (PDOException $e) {
    cps_warn('Fatal: ' . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Post-setup — JVVNL Portal</title>
<style>
body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.box{background:#fff;border-radius:14px;padding:32px 36px;max-width:720px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.1)}
h1{color:#0f2344;font-size:20px;margin:0 0 6px}
.sub{color:#5a6482;font-size:13px;margin:0 0 18px}
.item{padding:8px 12px;border-radius:7px;margin-bottom:6px;font-size:13px}
.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.er{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.warn{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:12px;border-radius:8px;font-size:13px;margin-top:12px}
a.go{display:inline-block;margin-top:16px;padding:11px 20px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:8px;font-weight:600;text-decoration:none}
</style>
</head>
<body>
<div class="box">
<h1>⚡ Post-setup modules</h1>
<p class="sub">WIM attachments, ledger column, Line Estimator table — idempotent.</p>
<?php foreach ($steps as $s): ?>
<div class="item ok"><?= htmlspecialchars($s, ENT_QUOTES, 'UTF-8') ?></div>
<?php endforeach; ?>
<?php foreach ($errors as $e): ?>
<div class="item er"><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></div>
<?php endforeach; ?>
<?php if (empty($errors)): ?>
<div class="warn">⚠️ <strong>Delete <code>complete_post_setup.php</code></strong> after this succeeds (keep the same hygiene as other migrate scripts).</div>
<a class="go" href="/jvvnl/login.php">→ Open login</a>
<?php else: ?>
<p style="color:#dc2626;font-size:13px;margin-top:12px">Fix MySQL errors (start XAMPP MySQL, check <code>config/db.php</code>).</p>
<?php endif; ?>
</div>
</body>
</html>

<?php
/**
 * Run ONCE: creates the user_budget_head_prefs table for per-user budget head dropdown filtering.
 * Idempotent — safe to re-run; skips if table already exists.
 * DELETE this file after a successful run.
 */
require_once __DIR__ . '/config/db.php';

header('Content-Type: text/html; charset=utf-8');
$steps  = [];
$errors = [];

try {
    $pdo = get_db();

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_budget_head_prefs (
            user_id           INT         NOT NULL,
            budget_head_code  VARCHAR(60) NOT NULL,
            PRIMARY KEY (user_id, budget_head_code),
            INDEX idx_ubhp_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $steps[] = 'Table user_budget_head_prefs created (or already existed).';

} catch (PDOException $e) {
    $errors[] = 'Fatal: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Migration — Budget Head Preferences</title>
<style>
body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.box{background:#fff;border-radius:14px;padding:32px 36px;max-width:620px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.1)}
h1{color:#0f2344;font-size:20px;margin:0 0 6px}
.sub{color:#5a6482;font-size:13px;margin:0 0 18px}
.item{padding:8px 12px;border-radius:7px;margin-bottom:6px;font-size:13px}
.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.er{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;padding:12px;border-radius:8px;font-size:13px;margin-top:12px}
a.go{display:inline-block;margin-top:16px;padding:11px 20px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:8px;font-weight:600;text-decoration:none}
</style>
</head>
<body>
<div class="box">
  <h1>⚙️ Migration: Budget Head Preferences</h1>
  <p class="sub">Creates <code>user_budget_head_prefs</code> table — run once then delete this file.</p>
  <?php foreach ($steps as $s): ?>
  <div class="item ok"><?= htmlspecialchars($s, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endforeach; ?>
  <?php foreach ($errors as $e): ?>
  <div class="item er"><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endforeach; ?>
  <?php if (empty($errors)): ?>
  <div class="warn">⚠️ <strong>Delete <code>migrate_user_bh_prefs.php</code></strong> after this succeeds.</div>
  <a class="go" href="/jvvnl/admin/user_bh_prefs.php">→ Manage User Preferences</a>
  <?php else: ?>
  <p style="color:#dc2626;font-size:13px;margin-top:12px">Fix MySQL errors (check XAMPP MySQL is running, check <code>config/db.php</code>).</p>
  <?php endif; ?>
</div>
</body>
</html>

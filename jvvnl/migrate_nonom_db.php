<?php
/**
 * migrate_nonom_db.php
 * Creates jvvnl_cash_nonom as a full schema clone of jvvnl_cash.
 * Copies users table so same logins work in both contexts.
 * Copies app settings so behaviour is identical.
 * Run ONCE. Safe to re-run — schema steps use IF NOT EXISTS / IF EXISTS.
 * DELETE this file after running.
 */
require_once __DIR__ . '/config/db.php';

$steps  = [];
$errors = [];

function step(string $label, callable $fn, array &$steps, array &$errors): void {
    try { $fn(); $steps[] = "&#10003; $label"; }
    catch (PDOException $e) {
        // Ignore "already exists" or "duplicate column" — safe reruns
        $msg = $e->getMessage();
        if (stripos($msg, 'already exists') !== false || stripos($msg, '1050') !== false
            || stripos($msg, '1060') !== false || stripos($msg, '1061') !== false) {
            $steps[] = "&#10003; $label (already done)";
        } else {
            $errors[] = "&#9888; $label — $msg";
        }
    }
}

try {
    [$pdo] = db_connect_with_fallback(false); // Connect without selecting a DB
    $src   = DB_NAME;
    $dst   = DB_NAME . '_nonom';

    // 1. Create destination database
    step("Create database $dst", function() use ($pdo, $dst) {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dst` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }, $steps, $errors);

    $pdo->exec("USE `$dst`");
    $src_pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=$src;charset=utf8mb4",
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

    // 2. Get all tables from source DB
    $tables = $src_pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    // 3. Clone each table schema
    foreach ($tables as $table) {
        step("Clone schema: $table", function() use ($pdo, $src_pdo, $table, $dst) {
            $row    = $src_pdo->query("SHOW CREATE TABLE `$table`")->fetch();
            $create = $row['Create Table'] ?? $row[1];
            // Ensure IF NOT EXISTS
            $create = preg_replace('/^CREATE TABLE `/i', 'CREATE TABLE IF NOT EXISTS `', $create);
            $pdo->exec($create);
        }, $steps, $errors);
    }

    // 4. Copy users table (same logins work in both contexts)
    step("Copy users data", function() use ($pdo, $src_pdo, $dst, $src) {
        $pdo->exec("DELETE FROM `$dst`.`users`");
        $users = $src_pdo->query("SELECT * FROM `users`")->fetchAll();
        if (empty($users)) return;
        $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($users[0])));
        $ph   = implode(',', array_fill(0, count($users[0]), '?'));
        $ins  = $pdo->prepare("INSERT INTO `users` ($cols) VALUES ($ph)");
        foreach ($users as $u) $ins->execute(array_values($u));
    }, $steps, $errors);

    // 5. Copy app_settings (if exists)
    step("Copy app_settings", function() use ($pdo, $src_pdo) {
        $src_pdo->query("SELECT 1 FROM `app_settings` LIMIT 1"); // throws if missing
        $pdo->exec("DELETE FROM `app_settings`");
        $rows = $src_pdo->query("SELECT * FROM `app_settings`")->fetchAll();
        if (empty($rows)) return;
        $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($rows[0])));
        $ph   = implode(',', array_fill(0, count($rows[0]), '?'));
        $ins  = $pdo->prepare("INSERT INTO `app_settings` ($cols) VALUES ($ph)");
        foreach ($rows as $r) $ins->execute(array_values($r));
    }, $steps, $errors);

    // 6. Copy user_subdiv_prefs and user_budget_head_prefs (if exist)
    foreach (['user_subdiv_prefs', 'user_budget_head_prefs'] as $preftable) {
        step("Copy $preftable", function() use ($pdo, $src_pdo, $preftable) {
            $src_pdo->query("SELECT 1 FROM `$preftable` LIMIT 1");
            $pdo->exec("DELETE FROM `$preftable`");
            $rows = $src_pdo->query("SELECT * FROM `$preftable`")->fetchAll();
            if (empty($rows)) return;
            $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($rows[0])));
            $ph   = implode(',', array_fill(0, count($rows[0]), '?'));
            $ins  = $pdo->prepare("INSERT INTO `$preftable` ($cols) VALUES ($ph)");
            foreach ($rows as $r) $ins->execute(array_values($r));
        }, $steps, $errors);
    }

    $steps[] = "<strong>&#127881; Non-O&amp;M database <code>$dst</code> is ready.</strong>";
    $steps[] = "Budget heads, subdivisions, memos start empty — add them via Admin in Non-O&amp;M view.";
    $steps[] = "<strong>Delete this file now.</strong>";

} catch (PDOException $e) {
    $errors[] = "&#10060; Fatal: " . $e->getMessage();
}
?>
<!DOCTYPE html><html><head><meta charset="UTF-8">
<title>Non-O&M Database Setup</title>
<style>
  body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
  .box{background:#fff;border-radius:12px;padding:36px 40px;max-width:600px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.12)}
  h1{color:#0f2344;font-size:20px;margin-bottom:4px}
  p.sub{color:#5a6482;font-size:13px;margin-bottom:20px}
  .item{padding:9px 13px;border-radius:7px;margin-bottom:8px;font-size:13px;line-height:1.5}
  .ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
  .err{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
  .btn{display:inline-block;margin-top:16px;margin-right:10px;padding:11px 22px;background:linear-gradient(135deg,#7e22ce,#a855f7);color:#fff;border-radius:8px;font-weight:600;text-decoration:none;font-size:14px}
  .btn2{background:linear-gradient(135deg,#0f2344,#1a3560)}
  code{background:#f1f5f9;padding:1px 5px;border-radius:4px;font-size:12px}
</style></head><body>
<div class="box">
  <h1>⚡ Non-O&amp;M Database Setup</h1>
  <p class="sub">Creates <code><?= htmlspecialchars(DB_NAME . '_nonom') ?></code> as a full clone of <code><?= htmlspecialchars(DB_NAME) ?></code></p>
  <?php foreach ($steps as $s): ?><div class="item ok"><?= $s ?></div><?php endforeach; ?>
  <?php foreach ($errors as $e): ?><div class="item err"><?= $e ?></div><?php endforeach; ?>
  <?php if (empty($errors)): ?>
    <a href="/jvvnl/switch_context.php?ctx=non_om" class="btn">&#8594; Switch to Non-O&amp;M View</a>
    <a href="/jvvnl/dashboard.php" class="btn btn2">Stay in O&amp;M View</a>
  <?php else: ?>
    <a href="/jvvnl/migrate_nonom_db.php" class="btn">&#8635; Retry</a>
  <?php endif; ?>
</div></body></html>

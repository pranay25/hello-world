<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$pdo = get_db();

$backup_dir = __DIR__ . '/../backups/';
$log_file   = $backup_dir . 'backup_log.txt';
if (!is_dir($backup_dir)) mkdir($backup_dir, 0755, true);

// ── Handle backup download ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'backup') {
    verify_csrf_token();

    $filename = 'jvvnl_backup_' . date('Ymd_His') . '.sql';
    $sql  = "-- JVVNL Cash Memo Portal Database Backup\n";
    $sql .= "-- Generated  : " . date('d M Y, h:i:s A') . "\n";
    $sql .= "-- Database   : jvvnl_cash\n";
    $sql .= "-- Portal     : AO Office, Jhalawar\n";
    $sql .= "-- PHP Version: " . phpversion() . "\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS=0;\n";
    $sql .= "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n";

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        // DROP + CREATE
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
        $sql .= "-- Table: $table\n";
        $sql .= "DROP TABLE IF EXISTS `$table`;\n";
        $sql .= $create[1] . ";\n\n";

        // Data
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
            foreach ($rows as $row) {
                $vals = array_map(function($v) use ($pdo) {
                    if ($v === null) return 'NULL';
                    return "'" . $pdo->quote(str_replace("'", "''", $v), PDO::PARAM_STR) . "'";
                }, $row);
                // Clean up double quoting from PDO::quote
                $vals = array_map(function($v) use ($pdo) {
                    if ($v === 'NULL') return 'NULL';
                    return "'" . addslashes(trim($v, "'")) . "'";
                }, array_values($row));
                $vals = array_map(fn($v) => $v === null ? 'NULL' : "'" . addslashes($v) . "'", array_values($row));
                $sql .= "INSERT INTO `$table` ($cols) VALUES (" . implode(', ', $vals) . ");\n";
            }
            $sql .= "\n";
        }
    }
    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

    // Save locally
    file_put_contents($backup_dir . $filename, $sql);
    $size_kb = round(strlen($sql) / 1024, 1);

    // Log entry
    file_put_contents($log_file,
        date('d M Y H:i:s') . " | $filename | {$size_kb}KB | " . e($_SESSION['user_name']) . "\n",
        FILE_APPEND
    );

    audit($pdo, 'db_backup', 'database', 'jvvnl_cash', null, ['filename'=>$filename,'size_kb'=>$size_kb]);

    // Download
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($sql));
    echo $sql;
    exit;
}

// ── Page stats ────────────────────────────────────────────────────────────────
$total_memos = $pdo->query("SELECT COUNT(*) FROM cash_memos")->fetchColumn();
$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$db_size     = 0;
$db_rows = $pdo->query("SELECT ROUND(SUM(data_length+index_length)/1024,1) as sz FROM information_schema.TABLES WHERE table_schema='jvvnl_cash'")->fetchColumn();
$db_size = $db_rows ?: 0;

// Read log
$log_entries = [];
if (file_exists($log_file)) {
    $lines = array_filter(explode("\n", trim(file_get_contents($log_file))));
    $log_entries = array_slice(array_reverse($lines), 0, 10);
}
$last_backup = $log_entries[0] ?? null;

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>💾 Database Backup</h1><p>Download complete database as SQL file</p></div>
</div>

<!-- Stats -->
<div class="stats-grid stats-grid-3" style="margin-bottom:20px">
  <div class="stat-card" data-icon="💾">
    <div class="stat-label">Last Backup</div>
    <div class="stat-value" style="font-size:14px;color:var(--navy)"><?=$last_backup?explode(' | ',$last_backup)[0]:'Never'?></div>
    <div class="stat-sub"><?=$last_backup?explode(' | ',$last_backup)[1]??''  :'No backup taken yet'?></div>
  </div>
  <div class="stat-card" data-icon="📋">
    <div class="stat-label">Total Records</div>
    <div class="stat-value"><?=$total_memos?></div>
    <div class="stat-sub">Cash memos + <?=$total_users?> users</div>
  </div>
  <div class="stat-card" data-icon="🗄️">
    <div class="stat-label">Database Size</div>
    <div class="stat-value"><?=$db_size?> KB</div>
    <div class="stat-sub">jvvnl_cash on MySQL</div>
  </div>
</div>

<!-- Download button -->
<div class="card" style="margin-bottom:20px">
  <div class="card-header"><span class="card-title">Download Backup</span></div>
  <div class="card-body">
    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:14px 16px;margin-bottom:16px;font-size:13px;color:#166534">
      ✅ This generates a complete <strong>.sql</strong> backup of all tables and data. Download and save to a pen drive or another PC.
    </div>
    <form method="POST" action="">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="backup">
      <button type="submit" class="btn btn-primary" style="font-size:15px;padding:13px 28px">
        💾 Download Backup Now
      </button>
    </form>
    <p style="margin-top:12px;font-size:12px;color:var(--text2)">
      ⚠️ Keep backup on a <strong>separate pen drive or PC</strong>. If the server PC hard disk fails, a backup on the same PC is also lost.
    </p>
  </div>
</div>

<!-- Backup history -->
<div class="card">
  <div class="card-header"><span class="card-title">Backup History (Last 10)</span></div>
  <?php if(empty($log_entries)): ?>
  <div class="empty" style="padding:30px"><div class="e-icon">📭</div><p>No backups taken yet</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>Date &amp; Time</th><th>Filename</th><th>Size</th><th>By</th></tr></thead>
      <tbody>
      <?php foreach($log_entries as $i=>$line):
        $parts = explode(' | ', $line);
      ?>
      <tr>
        <td class="text-sm"><?=$i+1?></td>
        <td style="font-size:12px"><?=e($parts[0]??'')?></td>
        <td><span class="mono" style="font-size:11px"><?=e($parts[1]??'')?></span></td>
        <td class="text-sm"><?=e($parts[2]??'')?></td>
        <td class="text-sm"><?=e($parts[3]??'')?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

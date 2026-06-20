<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();
$pdo = get_db();

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="jvvnl_audit_log_' . date('Ymd') . '.csv"');
    fputs($out = fopen('php://output', 'w'), "\xEF\xBB\xBF");
    fputcsv($out, ['#','Date/Time','User','Role','Action','Entity Type','Entity ID','Old Values','New Values','IP Address']);
    $rows = $pdo->query("SELECT * FROM audit_log ORDER BY created_at DESC")->fetchAll();
    foreach ($rows as $i => $r) fputcsv($out, [$i+1,$r['created_at'],$r['user_name'],$r['user_role'],$r['action'],$r['entity_type'],$r['entity_id'],$r['old_values'],$r['new_values'],$r['ip_address']]);
    fclose($out); exit;
}

// Filters
$action_filter = $_GET['action'] ?? '';
$user_filter   = $_GET['user']   ?? '';
$date_from     = $_GET['from']   ?? '';
$date_to       = $_GET['to']     ?? '';
$page          = max(1, intval($_GET['pg'] ?? 1));
$per_page      = 50;

$where = ['1=1']; $params = [];
if ($action_filter) { $where[] = "action=?"; $params[] = $action_filter; }
if ($user_filter)   { $where[] = "user_name LIKE ?"; $params[] = "%$user_filter%"; }
if ($date_from)     { $where[] = "DATE(created_at)>=?"; $params[] = $date_from; }
if ($date_to)       { $where[] = "DATE(created_at)<=?"; $params[] = $date_to; }
$w = implode(' AND ', $where);

$total = $pdo->prepare("SELECT COUNT(*) FROM audit_log WHERE $w"); $total->execute($params); $total = intval($total->fetchColumn());
$pages = max(1, ceil($total / $per_page));
$offset = ($page - 1) * $per_page;

$stmt = $pdo->prepare("SELECT * FROM audit_log WHERE $w ORDER BY created_at DESC LIMIT $per_page OFFSET $offset");
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Distinct actions and users for filter dropdowns
$actions = $pdo->query("SELECT DISTINCT action FROM audit_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
$users   = $pdo->query("SELECT DISTINCT user_name FROM audit_log ORDER BY user_name")->fetchAll(PDO::FETCH_COLUMN);

// Action color map
$action_colors = [
    'memo_created'=>'#f0fdf4:#166534','memo_edited'=>'#eff6ff:#1d4ed8','memo_deleted'=>'#fef2f2:#dc2626',
    'memo_provisional'=>'#eff6ff:#1d4ed8','memo_disbursed'=>'#f0fdf4:#166534',
    'user_created'=>'#f0fdf4:#166534','user_activated'=>'#f0fdf4:#166534',
    'user_deactivated'=>'#fef2f2:#dc2626','user_deleted'=>'#fef2f2:#dc2626','user_pwd_changed'=>'#fffbeb:#92400e',
    'login_success'=>'#f0fdf4:#166534','login_failed'=>'#fef2f2:#dc2626','logout'=>'#f1f5f9:#475569',
    'budget_allotted'=>'#fdf4ff:#7c3aed','budget_head_added'=>'#fdf4ff:#7c3aed',
    'subdiv_added'=>'#fffbeb:#92400e','fy_rollover'=>'#fef2f2:#dc2626','db_backup'=>'#eff6ff:#1d4ed8',
];

require_once __DIR__ . '/includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>📋 Audit Log</h1><p><?=$total?> total entries — Page <?=$page?> of <?=$pages?></p></div>
  <div class="topbar-right">
    <a href="?export=csv" class="btn btn-secondary">⬇ Export CSV</a>
  </div>
</div>

<!-- Filters -->
<div class="card" style="margin-bottom:16px">
  <div class="card-body" style="padding:14px">
    <form method="GET" action="">
      <div class="filter-bar" style="margin-bottom:0">
        <select name="action" style="min-width:180px">
          <option value="">All Actions</option>
          <?php foreach($actions as $a): ?>
          <option <?=$action_filter===$a?'selected':''?>><?=e($a)?></option>
          <?php endforeach; ?>
        </select>
        <select name="user">
          <option value="">All Users</option>
          <?php foreach($users as $u): ?>
          <option <?=$user_filter===$u?'selected':''?>><?=e($u)?></option>
          <?php endforeach; ?>
        </select>
        <input type="date" name="from" value="<?=e($date_from)?>" placeholder="From date">
        <input type="date" name="to"   value="<?=e($date_to)?>"   placeholder="To date">
        <button type="submit" class="btn btn-primary" style="padding:8px 18px">Filter</button>
        <a href="/jvvnl/audit_log.php" class="btn btn-secondary" style="padding:8px 14px">Clear</a>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">System Activity Log</span>
    <span class="tag"><?=$total?> records</span>
  </div>
  <?php if(empty($logs)): ?>
  <div class="empty"><div class="e-icon">📋</div><p>No log entries found</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>Date / Time</th><th>User</th><th>Role</th><th>Action</th><th>Entity</th><th>Entity ID</th><th>IP</th><th>Details</th></tr></thead>
      <tbody>
      <?php foreach($logs as $i=>$r):
        $color_pair = $action_colors[$r['action']] ?? '#f1f5f9:#475569';
        [$bg,$col] = explode(':', $color_pair);
      ?>
      <tr>
        <td class="text-sm"><?=($page-1)*$per_page+$i+1?></td>
        <td style="white-space:nowrap;font-size:12px"><?=fmt_datetime($r['created_at'])?></td>
        <td style="font-size:12px;font-weight:500"><?=e($r['user_name'])?></td>
        <td><span style="background:#f0f4ff;color:#1a3560;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600"><?=e($r['user_role'])?></span></td>
        <td><span style="background:<?=$bg?>;color:<?=$col?>;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600;white-space:nowrap"><?=e($r['action'])?></span></td>
        <td class="text-sm"><?=e($r['entity_type'])?></td>
        <td><span class="mono" style="font-size:11px"><?=e($r['entity_id'])?></span></td>
        <td class="text-sm"><?=e($r['ip_address'])?></td>
        <td>
          <?php if($r['old_values']||$r['new_values']): ?>
          <button class="btn-sm btn-sm-view" onclick="
            var el=document.getElementById('detail-<?=$r['id']?>');
            el.style.display=el.style.display==='none'?'block':'none'">Details</button>
          <div id="detail-<?=$r['id']?>" style="display:none;margin-top:6px;max-width:300px">
            <?php if($r['old_values']): ?>
            <div style="font-size:10px;color:var(--err);margin-bottom:4px"><strong>Before:</strong><br>
            <pre style="font-size:10px;margin:0;white-space:pre-wrap;word-break:break-all"><?=e(json_encode(json_decode($r['old_values']),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></div>
            <?php endif; ?>
            <?php if($r['new_values']): ?>
            <div style="font-size:10px;color:var(--ok)"><strong>After:</strong><br>
            <pre style="font-size:10px;margin:0;white-space:pre-wrap;word-break:break-all"><?=e(json_encode(json_decode($r['new_values']),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></div>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <!-- Pagination -->
  <div style="padding:14px 16px;border-top:1px solid var(--border);display:flex;gap:8px;align-items:center">
    <?php
    $base = '?action='.urlencode($action_filter).'&user='.urlencode($user_filter).'&from='.urlencode($date_from).'&to='.urlencode($date_to);
    for($p=1;$p<=$pages;$p++):
      $active=$p===$page;
    ?>
    <a href="<?=$base?>&pg=<?=$p?>" style="padding:5px 10px;border-radius:6px;font-size:12px;font-weight:600;text-decoration:none;
      background:<?=$active?'var(--navy)':'#f0f2f8'?>;color:<?=$active?'#fff':'var(--text2)'?>"><?=$p?></a>
    <?php endfor; ?>
    <span class="text-sm" style="margin-left:auto">Showing <?=count($logs)?> of <?=$total?></span>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

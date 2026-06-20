<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_not_cashier();

$pdo = get_db();
$list_tab = $_GET['tab'] ?? 'current';
if (!in_array($list_tab, ['current', 'osl', 'all'], true)) {
    $list_tab = 'current';
}
$q = trim($_GET['q'] ?? '');

$tab_sql = [
    'current' => "liability_type='current' AND is_archived=0",
    'osl' => "liability_type='OSL' AND memo_status!='disbursed' AND is_archived=0",
    'all' => "is_archived=0",
][$list_tab];

$rows = [];
$table_ok = true;
try {
    $sql = 'SELECT * FROM contractor_payment_memos WHERE ' . $tab_sql;
    $params = [];
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $sql .= " AND (system_ao_number LIKE ? OR pass_order_ao LIKE ? OR contractor_name LIKE ? OR COALESCE(work_name,'') LIKE ? OR COALESCE(work_order_no,'') LIKE ? OR COALESCE(invoice_no,'') LIKE ? OR COALESCE(receipt_register_no,'') LIKE ?)";
        $params = array_fill(0, 7, $like);
    }
    $sql .= ' ORDER BY created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $table_ok = false;
}

require_once __DIR__ . '/includes/header.php';
show_flash();
// Warn admin about old memos missing work_order_no
if (is_admin()) {
    try {
        $missing_wo = $pdo->query("SELECT COUNT(*) FROM contractor_payment_memos WHERE (work_order_no IS NULL OR TRIM(work_order_no)='') AND memo_status IN ('pending','provisional','disbursed')")->fetchColumn();
        if ($missing_wo > 0) {
            echo '<div style="background:#fffbeb;border:1px solid #f6c000;border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;color:#92400e">'
               . '&#9888; <strong>' . intval($missing_wo) . ' contractor memo(s)</strong> are missing a Work Order Number. '
               . 'These were created before Work Order was mandatory and cannot be validated for double-spending. '
               . 'Please review and update them via Edit Memo.'
               . '</div>';
        }
    } catch(Throwable $e) {}
}
?>
<div class="topbar">
  <div>
    <h1>📋 Contractor / vendor payment memos</h1>
    <p>OSL tab shows outstanding liability until disbursed</p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/contractor_memo_new.php" class="btn btn-primary">+ New</a>
  </div>
</div>

<?php if (!$table_ok): ?>
<div class="alert alert-err">Run <a href="/jvvnl/migrate_v3.php">migrate_v3.php</a> to create contractor tables (re-run after updates for new columns).</div>
<?php require_once __DIR__ . '/includes/footer.php'; exit; endif; ?>

<div class="card" style="margin-bottom:16px">
  <div class="card-body" style="padding-bottom:12px">
    <form method="get" action="" class="filter-bar" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
      <input type="hidden" name="tab" value="<?= e($list_tab) ?>">
      <div class="form-group" style="flex:1;min-width:220px;margin:0">
        <label style="font-size:12px">Search vendor memos</label>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="System AO, pass order AO, contractor, work name, work order, invoice…" style="width:100%">
      </div>
      <button type="submit" class="btn btn-primary" style="padding:8px 18px">Search</button>
      <?php if ($q !== ''): ?>
      <a href="?tab=<?= e($list_tab) ?>" class="btn btn-secondary" style="padding:8px 14px">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<div style="display:flex;gap:0;margin-bottom:0;border-bottom:2px solid var(--border)">
  <?php foreach (['current' => 'Current year', 'osl' => 'OSL outstanding', 'all' => 'All (active)'] as $t => $lab): ?>
  <a href="?tab=<?= e($t) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" style="padding:10px 18px;font-size:13px;font-weight:600;text-decoration:none;
    border-bottom:3px solid <?= $list_tab === $t ? 'var(--navy)' : 'transparent' ?>;
    color:<?= $list_tab === $t ? 'var(--navy)' : 'var(--text2)' ?>;margin-bottom:-2px"><?= e($lab) ?></a>
  <?php endforeach; ?>
</div>

<div class="card" style="border-radius:0 8px 8px 8px">
  <?php if (empty($rows)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No records</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>System AO</th>
          <th>Pass order AO</th>
          <th>Contractor</th>
          <th>Work name</th>
          <th>Bill Type</th>
          <th>Subdiv</th>
          <th>Type</th>
          <th>OSL</th>
          <th>Net (₹)</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono" style="font-size:11px"><?= e($r['system_ao_number']) ?></td>
          <td style="font-size:12px"><?= e($r['pass_order_ao']) ?></td>
          <td style="font-size:12px;max-width:140px;overflow:hidden;text-overflow:ellipsis"><?= e($r['contractor_name']) ?></td>
          <td style="font-size:11px;max-width:160px;overflow:hidden;text-overflow:ellipsis" title="<?= e($r['work_name'] ?? '') ?>"><?= e($r['work_name'] ?? '') ?: '—' ?></td>
          <td><span style="font-size:11px;padding:2px 8px;border-radius:10px;background:#eff6ff;color:#1d4ed8;font-weight:600;white-space:nowrap"><?= e($r['bill_type'] ?? '—') ?></span></td>
          <td class="text-sm"><?= e($r['subdiv_code']) ?></td>
          <td class="text-sm"><?= e($r['work_type']) ?></td>
          <td><?= ($r['liability_type'] ?? '') === 'OSL' ? '<span style="background:#fef2f2;color:#991b1b;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600">OSL</span>' : '—' ?></td>
          <td class="fw-bold"><?= fmt($r['net_amount']) ?></td>
          <td><?= status_badge($r['memo_status']) ?></td>
          <td><a href="/jvvnl/contractor_memo_print.php?id=<?= (int)$r['id'] ?>" class="btn-sm btn-sm-view" target="_blank">🖨️</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

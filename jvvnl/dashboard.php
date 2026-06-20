<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$fy  = get_financial_year();

// Stats
$total_memos  = $pdo->query("SELECT COUNT(*) FROM cash_memos")->fetchColumn();
$total_amount = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos")->fetchColumn();
$month_memos  = $pdo->query("SELECT COUNT(*) FROM cash_memos WHERE MONTH(memo_date)=MONTH(CURDATE()) AND YEAR(memo_date)=YEAR(CURDATE())")->fetchColumn();
$month_amount = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE MONTH(memo_date)=MONTH(CURDATE()) AND YEAR(memo_date)=YEAR(CURDATE())")->fetchColumn();
$total_allot  = $pdo->query("SELECT COALESCE(SUM(allotted),0) FROM budget_heads")->fetchColumn();
$pct_used     = $total_allot > 0 ? round(($total_amount / $total_allot) * 100) : 0;

$total_wims = $pending_wims = $approved_wims = 0;
$issued_wims = 0;
$wim_mod = false;
try {
    $pdo->query('SELECT 1 FROM wim_memos LIMIT 1');
    $wim_mod = true;
    $total_wims    = (int) $pdo->query("SELECT COUNT(*) FROM wim_memos WHERE is_archived=0")->fetchColumn();
    $pending_wims  = (int) $pdo->query("SELECT COUNT(*) FROM wim_memos WHERE wim_status='pending' AND is_archived=0")->fetchColumn();
    $approved_wims = (int) $pdo->query("SELECT COUNT(*) FROM wim_memos WHERE wim_status='approved' AND is_archived=0")->fetchColumn();
    $issued_wims   = floatval($pdo->query("SELECT COALESCE(SUM(amount),0) FROM wim_memos WHERE wim_status='issued' AND is_archived=0")->fetchColumn());
} catch (PDOException $e) {
}

// Recent memos
$recent = $pdo->query("SELECT cm.*, s.name as sub_name FROM cash_memos cm LEFT JOIN subdivisions s ON cm.subdiv_code=s.code ORDER BY cm.created_at DESC LIMIT 7")->fetchAll();

// Payment mode breakdown
$by_mode = $pdo->query("SELECT payment_mode, COUNT(*) as cnt, COALESCE(SUM(amount),0) as total FROM cash_memos GROUP BY payment_mode")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="topbar">
  <div>
    <h1>Dashboard</h1>
    <p>Welcome, <?= e($_SESSION['user_name']) ?> — <?= date('l, d F Y') ?></p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/new_memo.php" class="btn btn-primary">+ New Memo for Payment</a>
  </div>
</div>

<!-- Stats -->
<div class="stats-grid">
  <div class="stat-card" data-icon="📋">
    <div class="stat-label">Total Memos</div>
    <div class="stat-value"><?= $total_memos ?></div>
    <div class="stat-sub"><?= $month_memos ?> this month</div>
  </div>
  <div class="stat-card" data-icon="💸">
    <div class="stat-label">Total Disbursed</div>
    <div class="stat-value">₹<?= fmt_lakh($total_amount) ?></div>
    <div class="stat-sub"><?= fmt($total_amount) ?></div>
  </div>
  <div class="stat-card" data-icon="📊">
    <div class="stat-label">Budget Utilised</div>
    <div class="stat-value"><?= $pct_used ?>%</div>
    <div class="stat-sub">of ₹<?= fmt_lakh($total_allot) ?> allotted</div>
  </div>
  <div class="stat-card" data-icon="📅">
    <div class="stat-label">This Month</div>
    <div class="stat-value"><?= $month_memos ?></div>
    <div class="stat-sub">₹<?= number_format($month_amount, 0, '.', ',') ?></div>
  </div>
</div>

<?php if ($wim_mod): ?>
<div style="display:flex;align-items:center;gap:10px;margin:20px 0 10px;font-size:12px;font-weight:700;color:var(--gold);text-transform:uppercase;letter-spacing:.6px">
  <div style="flex:1;height:1px;background:var(--border)"></div>
  📐 WIM — Work Identification Memo
  <div style="flex:1;height:1px;background:var(--border)"></div>
</div>
<div class="stats-grid stats-grid-3">
  <div class="stat-card" data-icon="📐" style="border-top:3px solid var(--gold)">
    <div class="stat-label">Total WIMs</div>
    <div class="stat-value"><?= (int)$total_wims ?></div>
    <div class="stat-sub">Active FY register</div>
  </div>
  <div class="stat-card" data-icon="⏳" style="border-top:3px solid var(--gold)">
    <div class="stat-label">Pending Approval</div>
    <div class="stat-value" style="color:var(--warn)"><?= (int)$pending_wims ?></div>
    <div class="stat-sub"><?= (int)$approved_wims ?> approved</div>
  </div>
  <div class="stat-card" data-icon="🏪" style="border-top:3px solid var(--gold)">
    <div class="stat-label">WIM Issued to Store</div>
    <div class="stat-value" style="color:var(--ok)">₹<?= fmt_lakh($issued_wims) ?></div>
    <div class="stat-sub">Material value issued</div>
  </div>
</div>
<?php endif; ?>

<div class="grid-2">
  <!-- Recent Memos -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Recent Memos for Payment</span>
      <a href="/jvvnl/memo_list.php" class="btn-sm btn-sm-view">View All →</a>
    </div>
    <?php if (empty($recent)): ?>
      <div class="empty"><div class="e-icon">📭</div><p>No memos yet. <a href="/jvvnl/new_memo.php">Create one →</a></p></div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>AO Number</th><th>Office</th><th>Amount</th><th>Mode</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($recent as $m): ?>
          <tr>
            <td><span class="mono"><?= e($m['ao_number']) ?></span></td>
            <td style="font-size:12px;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($m['office_name']) ?></td>
            <td class="fw-bold text-navy"><?= fmt($m['amount']) ?></td>
            <td><?= payment_badge($m['payment_mode']) ?></td>
            <td><a href="/jvvnl/print_memo.php?id=<?= $m['id'] ?>" class="btn-sm btn-sm-print" target="_blank">🖨️</a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- Payment Mode Breakdown -->
  <div class="card">
    <div class="card-header"><span class="card-title">Payment Mode Breakdown</span></div>
    <div class="card-body">
      <?php
      $modes  = ['Cash','Cheque','RTGS/NEFT'];
      $colors = ['Cash'=>'#16a34a','Cheque'=>'#3b82f6','RTGS/NEFT'=>'#8b5cf6'];
      foreach ($modes as $mode):
        $row = array_filter($by_mode, fn($r)=>$r['payment_mode']===$mode);
        $row = array_values($row)[0] ?? ['cnt'=>0,'total'=>0];
        $pct = $total_amount > 0 ? round(($row['total']/$total_amount)*100) : 0;
      ?>
      <div style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;margin-bottom:5px">
          <span style="font-size:13px;font-weight:600"><?= $mode ?></span>
          <span class="text-sm"><?= $row['cnt'] ?> memos — ₹<?= number_format($row['total'],0,'.', ',') ?></span>
        </div>
        <div class="bar-wrap">
          <div class="bar" style="width:<?= $pct ?>%;background:<?= $colors[$mode] ?>"></div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if ($total_amount == 0): ?><div class="empty" style="padding:20px"><p>No memo data yet</p></div><?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

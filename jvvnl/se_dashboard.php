<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo = get_db();
// SE can also access this. AO/Admin can preview.
if (!in_array($_SESSION['user_role']??'', ['AO','ADMIN','SE'])) {
    set_flash('error','Access denied.'); header('Location: /jvvnl/dashboard.php'); exit;
}
$fy = get_financial_year();

// Circle-wide stats
$total_memos   = $pdo->query("SELECT COUNT(*) FROM cash_memos WHERE is_archived=0")->fetchColumn();
$total_dis     = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status='disbursed' AND is_archived=0")->fetchColumn();
$total_pending = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status='pending' AND is_archived=0")->fetchColumn();
$total_allot   = $pdo->query("SELECT COALESCE(SUM(allotted),0) FROM budget_heads")->fetchColumn();
$total_used    = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status IN('provisional','disbursed') AND is_archived=0")->fetchColumn();
$util_pct      = $total_allot > 0 ? round(($total_used / $total_allot) * 100) : 0;
$active_subdivs = $pdo->query("SELECT COUNT(DISTINCT subdiv_code) FROM cash_memos WHERE is_archived=0")->fetchColumn();

// Subdivision-wise summary
$by_sub = $pdo->query("SELECT
    cm.subdiv_code, cm.office_name, s.type,
    COUNT(*) as cnt,
    COALESCE(SUM(CASE WHEN cm.memo_status='pending' THEN cm.amount ELSE 0 END),0) as pending_amt,
    COALESCE(SUM(CASE WHEN cm.memo_status='provisional' THEN cm.amount ELSE 0 END),0) as prov_amt,
    COALESCE(SUM(CASE WHEN cm.memo_status='disbursed' THEN cm.amount ELSE 0 END),0) as dis_amt,
    COALESCE(SUM(cm.amount),0) as total,
    MAX(cm.created_at) as last_activity
    FROM cash_memos cm
    LEFT JOIN subdivisions s ON cm.subdiv_code=s.code
    WHERE cm.is_archived=0
    GROUP BY cm.subdiv_code, cm.office_name, s.type
    ORDER BY total DESC")->fetchAll();

// Budget heads
$bhs = $pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();

// Recent 10 memos
$recent = $pdo->query("SELECT * FROM cash_memos WHERE is_archived=0 ORDER BY created_at DESC LIMIT 10")->fetchAll();

// Month-wise last 6 months
$months = $pdo->query("SELECT
    DATE_FORMAT(memo_date,'%b %Y') as ml,
    DATE_FORMAT(memo_date,'%Y-%m') as mk,
    COUNT(*) as cnt,
    COALESCE(SUM(amount),0) as total
    FROM cash_memos WHERE is_archived=0
    GROUP BY mk, ml ORDER BY mk DESC LIMIT 6")->fetchAll();
$max_month_amt = $months ? max(array_column($months,'total')) : 1;

require_once __DIR__ . '/includes/header.php';
?>
<div class="topbar">
  <div>
    <h1>📊 SE Circle Dashboard</h1>
    <p>Jhalawar Circle — FY 20<?=e($fy)?> — Read-only Overview</p>
  </div>
  <div class="topbar-right">
    <span style="background:#f0fdf4;color:#166534;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600">👁️ Read-Only View</span>
  </div>
</div>

<!-- 6 stat cards -->
<div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:20px">
  <div class="stat-card" data-icon="📋"><div class="stat-label">Total Memos This FY</div><div class="stat-value"><?=$total_memos?></div><div class="stat-sub">Current year</div></div>
  <div class="stat-card" data-icon="✅"><div class="stat-label">Total Disbursed</div><div class="stat-value">₹<?=fmt_lakh($total_dis)?></div><div class="stat-sub"><?=fmt($total_dis)?></div></div>
  <div class="stat-card" data-icon="⏳"><div class="stat-label">Pending Amount</div><div class="stat-value" style="color:var(--warn)">₹<?=fmt_lakh($total_pending)?></div><div class="stat-sub">Awaiting disbursement</div></div>
  <div class="stat-card" data-icon="📊"><div class="stat-label">Budget Utilisation</div><div class="stat-value" style="color:<?=$util_pct>85?'var(--err)':($util_pct>65?'var(--warn)':'var(--ok)')?>"><?=$util_pct?>%</div><div class="stat-sub">of ₹<?=fmt_lakh($total_allot)?> allotted</div></div>
  <div class="stat-card" data-icon="🏢"><div class="stat-label">Active Sub-Divisions</div><div class="stat-value"><?=$active_subdivs?></div><div class="stat-sub">with memos this FY</div></div>
  <div class="stat-card" data-icon="🏛️"><div class="stat-label">Total Budget Allotted</div><div class="stat-value">₹<?=fmt_lakh($total_allot)?></div><div class="stat-sub">All heads combined</div></div>
</div>

<!-- Subdivision-wise table -->
<div class="card" style="margin-bottom:20px">
  <div class="card-header"><span class="card-title">📍 Subdivision-wise Summary</span><span class="tag"><?=count($by_sub)?> offices</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>Office</th><th>Type</th><th>Memos</th><th>Pending</th><th>Provisional</th><th>Disbursed</th><th>Total</th><th>Budget %</th><th>Last Activity</th></tr></thead>
      <tbody>
      <?php foreach($by_sub as $i=>$r):
        // Get allotment for this subdivision (take first budget head as proxy for display)
        $sub_total_allot = floatval($pdo->prepare("SELECT COALESCE(SUM(allotted),0) FROM budget_allotments WHERE subdiv_code=? AND financial_year=?")->execute([$r['subdiv_code'],$fy]) ? $pdo->query("SELECT COALESCE(SUM(allotted),0) FROM budget_allotments WHERE subdiv_code='{$r['subdiv_code']}' AND financial_year='$fy'")->fetchColumn() : 0);
        $sub_pct = $sub_total_allot > 0 ? min(100,round(($r['dis_amt']/$sub_total_allot)*100)) : 0;
      ?>
      <tr onclick="toggleExpand('sub-<?=$i?>')" style="cursor:pointer">
        <td class="text-sm"><?=$i+1?></td>
        <td class="fw-bold" style="font-size:13px"><?=e($r['office_name'])?></td>
        <td class="text-sm"><?=e($r['type']??'')?></td>
        <td class="text-center fw-bold"><?=$r['cnt']?></td>
        <td style="color:var(--warn);font-weight:600">₹<?=fmt_lakh($r['pending_amt'])?></td>
        <td style="color:#1d4ed8;font-weight:600">₹<?=fmt_lakh($r['prov_amt'])?></td>
        <td style="color:var(--ok);font-weight:600">₹<?=fmt_lakh($r['dis_amt'])?></td>
        <td class="fw-bold text-navy">₹<?=fmt_lakh($r['total'])?></td>
        <td>
          <?php if($sub_total_allot>0): ?>
          <div style="display:flex;align-items:center;gap:6px">
            <div class="bar-wrap" style="flex:1;min-width:50px">
              <div class="bar <?=$sub_pct>85?'bar-err':($sub_pct>65?'bar-warn':'bar-ok')?>" style="width:<?=$sub_pct?>%"></div>
            </div>
            <span style="font-size:11px;white-space:nowrap"><?=$sub_pct?>%</span>
          </div>
          <?php else: ?><span class="text-sm">No allotment</span><?php endif; ?>
        </td>
        <td style="font-size:11px;color:var(--text2)"><?=fmt_date($r['last_activity']??'')?></td>
      </tr>
      <!-- Expandable last 5 memos -->
      <tr id="sub-<?=$i?>" style="display:none"><td colspan="10" style="background:#f8faff;padding:0">
        <?php
        $sub_memos=$pdo->prepare("SELECT * FROM cash_memos WHERE subdiv_code=? AND is_archived=0 ORDER BY created_at DESC LIMIT 5");
        $sub_memos->execute([$r['subdiv_code']]); $sm=$sub_memos->fetchAll();
        ?>
        <table style="width:100%;font-size:12px;margin:0">
          <tr style="background:#eff4ff"><td style="padding:6px 14px;font-weight:600">AO Number</td><td>Date</td><td>Purpose</td><td>Amount</td><td>Status</td></tr>
          <?php foreach($sm as $m): ?>
          <tr><td style="padding:5px 14px"><span class="mono"><?=e($m['ao_number'])?></span></td>
          <td><?=fmt_date($m['memo_date'])?></td>
          <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=e($m['purpose'])?></td>
          <td>₹<?=number_format($m['amount'],2)?></td>
          <td><?=status_badge($m['memo_status'])?></td></tr>
          <?php endforeach; ?>
        </table>
      </td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid-2">
  <!-- Budget heads -->
  <div class="card">
    <div class="card-header"><span class="card-title">💰 Budget Head Status</span></div>
    <div class="card-body">
      <?php foreach($bhs as $bh):
        $used=floatval($pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE budget_head_code='{$bh['code']}' AND memo_status IN('provisional','disbursed') AND is_archived=0")->fetchColumn());
        $avail=floatval($bh['allotted'])-$used;
        $pct=$bh['allotted']>0?min(100,round(($used/$bh['allotted'])*100)):0;
      ?>
      <div style="margin-bottom:14px">
        <div style="display:flex;justify-content:space-between;margin-bottom:5px">
          <span style="font-size:12px;font-weight:600"><?=e($bh['name'])?></span>
          <span class="text-sm"><?=$pct?>% | Avail: ₹<?=fmt_lakh($avail)?></span>
        </div>
        <div class="bar-wrap"><div class="bar <?=$pct>85?'bar-err':($pct>65?'bar-warn':'bar-ok')?>" style="width:<?=$pct?>%"></div></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Month-wise trend + Recent memos -->
  <div>
    <div class="card" style="margin-bottom:20px">
      <div class="card-header"><span class="card-title">📅 Month-wise Trend (Last 6 Months)</span></div>
      <div class="card-body">
        <?php foreach(array_reverse($months) as $m):
          $bar_pct=$max_month_amt>0?round(($m['total']/$max_month_amt)*100):0;
        ?>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
          <span style="font-size:12px;font-weight:500;min-width:70px"><?=e($m['ml'])?></span>
          <div style="flex:1;background:#e8edf8;border-radius:4px;height:20px;position:relative">
            <div style="height:20px;border-radius:4px;width:<?=$bar_pct?>%;background:linear-gradient(135deg,var(--navy),var(--navy2));transition:width .4s"></div>
          </div>
          <span style="font-size:11px;color:var(--text2);min-width:90px;text-align:right"><?=$m['cnt']?> memos | ₹<?=fmt_lakh($m['total'])?></span>
        </div>
        <?php endforeach; ?>
        <?php if(empty($months)): ?><div class="empty" style="padding:20px"><p>No data yet</p></div><?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span class="card-title">🕐 Recent Activity</span></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>AO No.</th><th>Office</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach($recent as $r): ?>
          <tr>
            <td><span class="mono" style="font-size:11px"><?=e($r['ao_number'])?></span></td>
            <td style="font-size:12px;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=e($r['office_name'])?></td>
            <td class="fw-bold">₹<?=number_format($r['amount'],2)?></td>
            <td><?=status_badge($r['memo_status'])?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
function toggleExpand(id){
  var el=document.getElementById(id);
  el.style.display=el.style.display==='none'?'table-row':'none';
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

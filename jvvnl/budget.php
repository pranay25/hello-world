<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();

$pdo = get_db();
$bhs = $pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();

$view_mode = $_GET['view'] ?? 'combined';

$wim_ready = true;
try {
    $pdo->query('SELECT 1 FROM wim_memos LIMIT 1');
} catch (PDOException $e) {
    $wim_ready = false;
}

$total_allot = array_sum(array_column($bhs, 'allotted'));

$total_cm_used = 0;
foreach ($bhs as $bh) {
    $total_cm_used += get_budget_used($pdo, $bh['code'], null, ['provisional', 'disbursed']);
}
$total_wim_used = 0;
if ($wim_ready) {
    foreach ($bhs as $bh) {
        $total_wim_used += get_wim_budget_used($pdo, $bh['code'], null);
    }
}

$gauge_used = $view_mode === 'wim' ? $total_wim_used : ($view_mode === 'cm' ? $total_cm_used : ($total_cm_used + $total_wim_used));
$total_avail = $total_allot - $total_cm_used - $total_wim_used;
$overall_pct = $total_allot > 0 ? round(($gauge_used / $total_allot) * 100) : 0;

require_once __DIR__ . '/includes/header.php';
?>

<div class="topbar">
  <div>
    <h1>Budget Control</h1>
    <p>Financial Year 20<?= get_financial_year() ?> — Head-wise Utilisation<?= $wim_ready ? '' : ' (run migrate_wim.php for WIM)' ?></p>
  </div>
</div>

<div style="display:flex;gap:0;margin-bottom:20px;border-bottom:2px solid var(--border);flex-wrap:wrap">
  <?php foreach (['combined' => '📊 Combined', 'cm' => '💰 Cash Memo Only', 'wim' => '📐 WIM Only'] as $v => $l): ?>
  <a href="?view=<?= e($v) ?>" style="padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $view_mode === $v ? 'var(--navy)' : 'transparent' ?>;color:<?= $view_mode === $v ? 'var(--navy)' : 'var(--text2)' ?>;background:<?= $view_mode === $v ? '#fff' : 'transparent' ?>;margin-bottom:-2px"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<div class="stats-grid stats-grid-3">
  <div class="stat-card" data-icon="🏛️">
    <div class="stat-label">Total Allotted</div>
    <div class="stat-value">₹<?= fmt_lakh($total_allot) ?></div>
    <div class="stat-sub">Across <?= count($bhs) ?> budget heads</div>
  </div>
  <div class="stat-card" data-icon="📤">
    <div class="stat-label"><?= $view_mode === 'combined' ? 'Total Utilised (CM+WIM)' : ($view_mode === 'wim' ? 'WIM Utilised' : 'Cash Memo Utilised') ?></div>
    <div class="stat-value">₹<?= fmt_lakh($gauge_used) ?></div>
    <div class="stat-sub"><?= $overall_pct ?>% of total allotment (this view)</div>
  </div>
  <div class="stat-card" data-icon="💚">
    <div class="stat-label">Balance Available</div>
    <div class="stat-value" style="color:<?= $total_avail < 0 ? 'var(--err)' : 'var(--ok)' ?>">₹<?= fmt_lakh($total_avail) ?></div>
    <div class="stat-sub">CM + WIM vs allotment</div>
  </div>
</div>

<div class="card mb-16">
  <div class="card-body">
    <div style="display:flex;justify-content:space-between;margin-bottom:8px">
      <span style="font-weight:600;color:var(--navy)">Overall Budget Utilisation</span>
      <span class="text-sm"><?= $overall_pct ?>% used (view)</span>
    </div>
    <div class="bar-wrap" style="height:14px">
      <div class="bar <?= $overall_pct > 85 ? 'bar-err' : ($overall_pct > 65 ? 'bar-warn' : 'bar-ok') ?>"
           style="width:<?= min(100, $overall_pct) ?>%;height:14px"></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Budget Head — Wise Analysis</span></div>
  <div class="card-body">
    <?php foreach ($bhs as $bh):
      $cm_used2 = ($view_mode !== 'wim') ? get_budget_used($pdo, $bh['code'], null, ['provisional', 'disbursed']) : 0;
      $wim_used = ($view_mode !== 'cm' && $wim_ready) ? get_wim_budget_used($pdo, $bh['code'], null) : 0;

      if ($view_mode === 'combined' && $wim_ready) {
          $used_display = $cm_used2 + $wim_used;
          $cm_pct = $bh['allotted'] > 0 ? min(100, round(($cm_used2 / $bh['allotted']) * 100)) : 0;
          $wim_pct = $bh['allotted'] > 0 ? min(100, round(($wim_used / $bh['allotted']) * 100)) : 0;
          $pct = $bh['allotted'] > 0 ? min(100, round(($used_display / $bh['allotted']) * 100)) : 0;
      } elseif ($view_mode === 'wim') {
          $used_display = $wim_used;
          $cm_pct = 0;
          $wim_pct = $bh['allotted'] > 0 ? min(100, round(($wim_used / $bh['allotted']) * 100)) : 0;
          $pct = $wim_pct;
      } else {
          $used_display = $cm_used2;
          $cm_pct = $bh['allotted'] > 0 ? min(100, round(($cm_used2 / $bh['allotted']) * 100)) : 0;
          $wim_pct = 0;
          $pct = $cm_pct;
      }

      $avail = floatval($bh['allotted']) - floatval($cm_used2) - ($wim_ready ? get_wim_budget_used($pdo, $bh['code'], null) : 0);
      $color_class = $pct > 85 ? 'bar-err' : ($pct > 65 ? 'bar-warn' : 'bar-ok');
      $color_text  = $pct > 85 ? 'var(--err)' : ($pct > 65 ? 'var(--warn)' : 'var(--ok)');

      $stmt = $pdo->prepare("SELECT COUNT(*) FROM cash_memos WHERE budget_head_code=?");
      $stmt->execute([$bh['code']]);
      $cnt = $stmt->fetchColumn();
    ?>
    <div class="budget-card">
      <div style="display:flex;justify-content:space-between;align-items:flex-start">
        <div>
          <div class="budget-head-name"><?= e($bh['name']) ?></div>
          <div class="budget-head-code"><?= e($bh['code']) ?></div>
        </div>
        <div style="text-align:right">
          <div style="font-size:13px;font-weight:700;color:<?= $color_text ?>"><?= (int)$pct ?>% used</div>
          <div class="text-sm"><?= (int)$cnt ?> memo<?= $cnt != 1 ? 's' : '' ?></div>
        </div>
      </div>

      <?php if ($view_mode === 'combined' && $wim_ready): ?>
      <div class="bar-stack" style="margin-top:10px">
        <div class="bar-stack-cm" style="width:<?= (int)$cm_pct ?>%" title="Cash Memo: <?= e(fmt($cm_used2)) ?>"></div>
        <div class="bar-stack-wim" style="width:<?= (int)$wim_pct ?>%" title="WIM: <?= e(fmt($wim_used)) ?>"></div>
      </div>
      <div class="bnum" style="font-size:10px;margin-top:4px">
        <span style="color:var(--navy2)">💰 CM: <?= fmt_lakh($cm_used2) ?></span>
        <span style="color:var(--gold)"> 📐 WIM: <?= fmt_lakh($wim_used) ?></span>
      </div>
      <?php else: ?>
      <div class="bar-wrap">
        <div class="bar <?= $color_class ?>" style="width:<?= (int)$pct ?>%"></div>
      </div>
      <?php endif; ?>

      <div class="bnum">
        <span><?= (int)$pct ?>% used</span>
        <span><?= 100 - (int)$pct ?>% free</span>
      </div>
      <div class="budget-nums">
        <div class="bnum-box">
          <div class="bnum-label">Allotted</div>
          <div class="bnum-val"><?= fmt($bh['allotted']) ?></div>
        </div>
        <div class="bnum-box">
          <div class="bnum-label">Used (this view)</div>
          <div class="bnum-val" style="color:<?= $color_text ?>"><?= fmt($used_display) ?></div>
        </div>
        <div class="bnum-box">
          <div class="bnum-label">Available</div>
          <div class="bnum-val" style="color:<?= $avail < 0 ? 'var(--err)' : 'var(--ok)' ?>"><?= fmt($avail) ?></div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

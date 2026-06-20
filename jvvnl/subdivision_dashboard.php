<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo = get_db();
$fy  = get_financial_year();

$filter_type   = $_GET['type'] ?? 'all';
$filter_fy     = $_GET['fy'] ?? $fy;
$filter_office = trim($_GET['office'] ?? '');

$wim_ready = true;
try {
    $pdo->query('SELECT 1 FROM wim_memos LIMIT 1');
} catch (PDOException $e) {
    $wim_ready = false;
}

$subdivisions = $pdo->query('SELECT * FROM subdivisions ORDER BY type, name')->fetchAll();

$office_codes_valid = [];
foreach ($subdivisions as $_s) {
    $c = $_s['code'] ?? '';
    if ($c !== '') {
        $office_codes_valid[$c] = true;
    }
}
if ($filter_office !== '' && !isset($office_codes_valid[$filter_office])) {
    $filter_office = '';
}

$dash_subtitle = 'All Offices';
if ($filter_office !== '') {
    foreach ($subdivisions as $s) {
        if (($s['code'] ?? '') === $filter_office) {
            $dash_subtitle = ($s['name'] ?? $filter_office) . ' — ' . ($s['type'] ?? '') . ' (' . $filter_office . ')';
            break;
        }
    }
} elseif ($filter_type === 'subdiv') {
    $dash_subtitle = 'Sub divisions only';
} elseif ($filter_type === 'division') {
    $dash_subtitle = 'Divisions only';
}

$bhs = $pdo->query("SELECT * FROM budget_heads WHERE financial_year=".$pdo->quote($filter_fy)." ORDER BY name")->fetchAll();
if (!$bhs) {
    $bhs = $pdo->query('SELECT * FROM budget_heads ORDER BY name')->fetchAll();
}

// Build selected offices based on filters.
$selected_offices = [];
foreach ($subdivisions as $sub) {
    if ($filter_office !== '') {
        if (($sub['code'] ?? '') !== $filter_office) continue;
    } else {
        $tlow = strtolower($sub['type'] ?? '');
        if ($filter_type === 'subdiv' && strpos($tlow, 'sub') === false) continue;
        if ($filter_type === 'division' && strpos($tlow, 'division') === false) continue;
    }
    $selected_offices[] = $sub;
}

$selected_codes = array_map(static fn($s) => $s['code'], $selected_offices);

// Office-wise memo/WIM summary.
$office_rows = [];
$cm_stmt = $pdo->prepare("SELECT
    COUNT(*) as cnt,
    COALESCE(SUM(CASE WHEN memo_status='pending' THEN amount ELSE 0 END),0) as pend,
    COALESCE(SUM(CASE WHEN memo_status='provisional' THEN amount ELSE 0 END),0) as prov,
    COALESCE(SUM(CASE WHEN memo_status='disbursed' THEN amount ELSE 0 END),0) as dis
    FROM cash_memos WHERE subdiv_code=? AND is_archived=0");

$wim_stmt = $pdo->prepare("SELECT
    COUNT(*) as cnt,
    COALESCE(SUM(CASE WHEN wim_status='pending' THEN amount ELSE 0 END),0) as pend,
    COALESCE(SUM(CASE WHEN wim_status='approved' THEN amount ELSE 0 END),0) as appro,
    COALESCE(SUM(CASE WHEN wim_status='issued' THEN amount ELSE 0 END),0) as issued
    FROM wim_memos WHERE subdiv_code=? AND is_archived=0 AND financial_year=?");

$default_allot_total = 0.0;
foreach ($bhs as $bh) {
    $default_allot_total += floatval($bh['allotted'] ?? 0);
}

$office_allot_override = [];
if (!empty($selected_codes)) {
    $ph = implode(',', array_fill(0, count($selected_codes), '?'));
    $params = $selected_codes;
    $params[] = $filter_fy;
    $qa = $pdo->prepare("SELECT subdiv_code, COALESCE(SUM(allotted),0) as amt
        FROM budget_allotments
        WHERE subdiv_code IN ($ph) AND financial_year=?
        GROUP BY subdiv_code");
    $qa->execute($params);
    foreach ($qa->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $office_allot_override[$r['subdiv_code']] = floatval($r['amt']);
    }
}

$circle_stats = [
    'total_cm' => 0,
    'total_wim' => 0,
    'cm_committed' => 0.0,
    'cm_disbursed' => 0.0,
    'wim_committed' => 0.0,
    'wim_issued' => 0.0,
    'scope_allot' => 0.0,
];

foreach ($selected_offices as $sub) {
    $cm_stmt->execute([$sub['code']]);
    $cm = $cm_stmt->fetch(PDO::FETCH_ASSOC) ?: ['cnt'=>0,'pend'=>0,'prov'=>0,'dis'=>0];
    $wim = ['cnt'=>0,'pend'=>0,'appro'=>0,'issued'=>0];
    if ($wim_ready) {
        $wim_stmt->execute([$sub['code'], $filter_fy]);
        $wim = $wim_stmt->fetch(PDO::FETCH_ASSOC) ?: $wim;
    }

    $cm_committed = floatval($cm['prov']) + floatval($cm['dis']);
    $wim_committed = floatval($wim['appro']) + floatval($wim['issued']);
    $office_used = $cm_committed + $wim_committed;
    $office_allot = (isset($office_allot_override[$sub['code']]) && $office_allot_override[$sub['code']] > 0)
        ? $office_allot_override[$sub['code']]
        : $default_allot_total;
    $office_util = $office_allot > 0 ? min(100, round(($office_used / $office_allot) * 100, 1)) : 0;

    $office_rows[] = [
        'code' => $sub['code'],
        'name' => $sub['name'],
        'type' => $sub['type'],
        'cm_cnt' => intval($cm['cnt']),
        'wim_cnt' => intval($wim['cnt']),
        'cm_pend' => floatval($cm['pend']),
        'cm_prov' => floatval($cm['prov']),
        'cm_dis' => floatval($cm['dis']),
        'wim_pend' => floatval($wim['pend']),
        'wim_appro' => floatval($wim['appro']),
        'wim_issued' => floatval($wim['issued']),
        'cm_committed' => $cm_committed,
        'wim_committed' => $wim_committed,
        'used' => $office_used,
        'allot' => $office_allot,
        'util' => $office_util,
    ];

    $circle_stats['total_cm'] += intval($cm['cnt']);
    $circle_stats['total_wim'] += intval($wim['cnt']);
    $circle_stats['cm_committed'] += $cm_committed;
    $circle_stats['cm_disbursed'] += floatval($cm['dis']);
    $circle_stats['wim_committed'] += $wim_committed;
    $circle_stats['wim_issued'] += floatval($wim['issued']);
}

// Keep scope allotment semantics close to old behavior.
if ($filter_office !== '' && !empty($office_rows)) {
    $circle_stats['scope_allot'] = floatval($office_rows[0]['allot']);
} else {
    $circle_stats['scope_allot'] = $default_allot_total;
}

// Build budget-head aggregates across selected offices.
$cm_by_head = [];
$wim_by_head = [];
$allot_by_sub_head = [];

if (!empty($selected_codes)) {
    $ph = implode(',', array_fill(0, count($selected_codes), '?'));

    $qcm = $pdo->prepare("SELECT subdiv_code, budget_head_code, COALESCE(SUM(amount),0) as amt
        FROM cash_memos
        WHERE is_archived=0 AND memo_status IN('provisional','disbursed')
        AND subdiv_code IN ($ph)
        GROUP BY subdiv_code, budget_head_code");
    $qcm->execute($selected_codes);
    foreach ($qcm->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cm_by_head[$r['subdiv_code']][$r['budget_head_code']] = floatval($r['amt']);
    }

    if ($wim_ready) {
        $qw = $pdo->prepare("SELECT subdiv_code, budget_head_code, COALESCE(SUM(amount),0) as amt
            FROM wim_memos
            WHERE is_archived=0 AND wim_status IN('approved','issued') AND financial_year=?
            AND subdiv_code IN ($ph)
            GROUP BY subdiv_code, budget_head_code");
        $params = array_merge([$filter_fy], $selected_codes);
        $qw->execute($params);
        foreach ($qw->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $wim_by_head[$r['subdiv_code']][$r['budget_head_code']] = floatval($r['amt']);
        }
    }

    $qa = $pdo->prepare("SELECT subdiv_code, budget_head_code, allotted
        FROM budget_allotments
        WHERE financial_year=? AND subdiv_code IN ($ph)");
    $params = array_merge([$filter_fy], $selected_codes);
    $qa->execute($params);
    foreach ($qa->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $allot_by_sub_head[$r['subdiv_code']][$r['budget_head_code']] = floatval($r['allotted']);
    }
}

$head_rows = [];
foreach ($bhs as $bh) {
    $bh_code = $bh['code'];
    $bh_allot_default = floatval($bh['allotted']);
    $allotted = 0.0;
    $cm_used = 0.0;
    $wim_used = 0.0;

    foreach ($selected_codes as $scode) {
        $sub_allot = $allot_by_sub_head[$scode][$bh_code] ?? null;
        $allotted += ($sub_allot !== null && $sub_allot > 0) ? $sub_allot : $bh_allot_default;
        $cm_used += floatval($cm_by_head[$scode][$bh_code] ?? 0);
        $wim_used += floatval($wim_by_head[$scode][$bh_code] ?? 0);
    }

    if ($allotted <= 0) {
        continue;
    }
    $used = $cm_used + $wim_used;
    if ($used <= 0 && $filter_office === '') {
        continue;
    }

    $pct = $allotted > 0 ? min(100, round(($used / $allotted) * 100, 1)) : 0;
    $head_rows[] = [
        'name' => $bh['name'],
        'code' => $bh['code'],
        'allotted' => $allotted,
        'cm_used' => $cm_used,
        'wim_used' => $wim_used,
        'used' => $used,
        'available' => $allotted - $used,
        'pct' => $pct,
    ];
}

// Per-office budget-head chart data (for detailed drilldown).
$office_head_chart = [];
foreach ($selected_codes as $scode) {
    $rows = [];
    $max_allotted = 0.0;
    foreach ($bhs as $bh) {
        $bh_code = $bh['code'];
        $bh_allot_default = floatval($bh['allotted']);
        $sub_allot = $allot_by_sub_head[$scode][$bh_code] ?? null;
        $allotted = ($sub_allot !== null && $sub_allot > 0) ? $sub_allot : $bh_allot_default;
        if ($allotted <= 0) {
            continue;
        }
        $cm_used = floatval($cm_by_head[$scode][$bh_code] ?? 0);
        $wim_used = floatval($wim_by_head[$scode][$bh_code] ?? 0);
        $used = $cm_used + $wim_used;
        $available = $allotted - $used;
        $rows[] = [
            'name' => $bh['name'],
            'code' => $bh['code'],
            'allotted' => $allotted,
            'used' => $used,
            'available' => $available,
            'pct' => $allotted > 0 ? round(($used / $allotted) * 100, 1) : 0,
        ];
        if ($allotted > $max_allotted) {
            $max_allotted = $allotted;
        }
    }
    $office_head_chart[$scode] = [
        'rows' => $rows,
        'max_allotted' => $max_allotted > 0 ? $max_allotted : 1,
    ];
}

usort($head_rows, static function ($a, $b) {
    return $b['used'] <=> $a['used'];
});

usort($office_rows, static function ($a, $b) {
    return $b['used'] <=> $a['used'];
});

$scope_used = $circle_stats['cm_committed'] + $circle_stats['wim_committed'];
$scope_avail = $circle_stats['scope_allot'] - $scope_used;
$scope_util = $circle_stats['scope_allot'] > 0 ? min(100, round(($scope_used / $circle_stats['scope_allot']) * 100, 1)) : 0;
$mix_total = $scope_used > 0 ? $scope_used : 1;
$cm_mix_pct = round(($circle_stats['cm_committed'] / $mix_total) * 100, 1);
$wim_mix_pct = 100 - $cm_mix_pct;

require_once __DIR__ . '/includes/header.php';
show_flash();
?>

<div class="topbar">
  <div>
    <h1>🏢 Subdivision Budget Dashboard</h1>
    <p>Visual budget intelligence — FY <?= e($filter_fy) ?> — <?= e($dash_subtitle) ?></p>
  </div>
  <div class="topbar-right">
    <span style="background:#eff6ff;color:#1d4ed8;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600">📊 Chart View</span>
  </div>
</div>

<?php if (!$wim_ready): ?>
<div class="alert alert-warn" style="margin-bottom:16px">📐 WIM data unavailable — run <strong>migrate_wim.php</strong> once.</div>
<?php endif; ?>

<div class="card" style="margin-bottom:16px">
  <div class="card-body" style="padding:12px 16px">
    <form method="GET" action="">
      <input type="hidden" name="fy" value="<?= e($filter_fy) ?>">
      <div class="filter-bar" style="margin-bottom:0;flex-wrap:wrap;gap:8px;align-items:center">
        <select name="office" title="Filter by office" style="min-width:220px">
          <option value="">— All offices —</option>
          <?php foreach ($subdivisions as $opt): ?>
          <option value="<?= e($opt['code']) ?>" <?= $filter_office === ($opt['code'] ?? '') ? 'selected' : '' ?>><?= e(($opt['type'] ?? '') . ': ' . ($opt['name'] ?? '') . ' (' . ($opt['code'] ?? '') . ')') ?></option>
          <?php endforeach; ?>
        </select>
        <select name="type">
          <option value="all" <?= $filter_type === 'all' ? 'selected' : '' ?>>All Offices</option>
          <option value="subdiv" <?= $filter_type === 'subdiv' ? 'selected' : '' ?>>Sub Divisions Only</option>
          <option value="division" <?= $filter_type === 'division' ? 'selected' : '' ?>>Divisions Only</option>
        </select>
        <button type="submit" class="btn btn-primary" style="padding:8px 18px">Filter</button>
        <a href="/jvvnl/subdivision_dashboard.php" class="btn btn-secondary" style="padding:8px 14px">Reset</a>
      </div>
    </form>
  </div>
</div>

<style>
.viz-grid{display:grid;grid-template-columns:1.2fr .8fr;gap:16px;margin-bottom:16px}
.viz-card{background:#fff;border:1px solid #dfe6f2;border-radius:12px;padding:14px 16px}
.viz-title{font-size:12px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.4px;margin-bottom:10px}
.donut-wrap{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
.donut{width:150px;height:150px;border-radius:50%;background:conic-gradient(var(--navy2) 0 var(--cm-end), var(--gold) var(--cm-end) 100%);position:relative}
.donut::after{content:'';position:absolute;inset:22px;background:#fff;border-radius:50%}
.donut-center{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;flex-direction:column;font-weight:700;z-index:2;color:var(--navy);font-size:12px}
.donut-center strong{font-size:17px}
.legend-row{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--text2);margin-bottom:6px}
.legend-chip{width:11px;height:11px;border-radius:3px;display:inline-block}
.rank-row{margin-bottom:10px}
.rank-head{display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px;gap:10px;flex-wrap:wrap}
.rank-bar{height:10px;background:#edf2fb;border-radius:999px;overflow:hidden}
.rank-fill{height:100%;background:linear-gradient(90deg,#1a3560,#2f5ca8)}
.rank-fill-warn{height:100%;background:linear-gradient(90deg,#92400e,#f59e0b)}
details.detail-box{margin-bottom:12px;border:1px solid #dde3ef;border-radius:10px;background:#fff}
details.detail-box > summary{list-style:none;padding:12px 14px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:10px}
details.detail-box > summary::-webkit-details-marker{display:none}
.office-metrics{display:grid;grid-template-columns:repeat(4,minmax(140px,1fr));gap:10px;padding:0 14px 14px}
.metric{background:#f8faff;border:1px solid #e4eaf5;border-radius:8px;padding:8px 10px}
.metric .k{font-size:10px;color:var(--text3);text-transform:uppercase;letter-spacing:.3px}
.metric .v{font-size:13px;font-weight:700;color:var(--navy)}
.office-head-chart{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px;padding:0 14px 14px}
.pie-tile{display:flex;flex-direction:column;align-items:center;gap:6px;min-width:0;background:#f8fbff;border:1px solid #e3ebf8;border-radius:10px;padding:8px}
.pie-ring{width:66px;height:66px;border-radius:50%;position:relative;flex-shrink:0}
.pie-ring::after{content:'';position:absolute;inset:11px;background:#fff;border-radius:50%}
.pie-center{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#0f172a;z-index:2}
.pie-code{font-size:10px;font-weight:700;color:#334155;text-align:center;line-height:1.2;word-break:break-word}
.pie-meta{font-size:10px;color:#64748b;text-align:center;line-height:1.2}
.pie-meta strong{color:#0f172a}
@media(max-width:980px){.viz-grid{grid-template-columns:1fr}.office-metrics{grid-template-columns:repeat(2,minmax(120px,1fr))}.office-head-chart{grid-template-columns:repeat(auto-fit,minmax(100px,1fr))}}
</style>

<div class="stats-grid stats-grid-3" style="margin-bottom:16px">
  <div class="stat-card" data-icon="🏢">
    <div class="stat-label">Offices In Scope</div>
    <div class="stat-value"><?= count($office_rows) ?></div>
    <div class="stat-sub"><?= (int)$circle_stats['total_cm'] ?> CM · <?= (int)$circle_stats['total_wim'] ?> WIM</div>
  </div>
  <div class="stat-card" data-icon="💸">
    <div class="stat-label">Committed Spend</div>
    <div class="stat-value">₹<?= fmt_lakh($scope_used) ?></div>
    <div class="stat-sub">CM ₹<?= fmt_lakh($circle_stats['cm_committed']) ?> · WIM ₹<?= fmt_lakh($circle_stats['wim_committed']) ?></div>
  </div>
  <div class="stat-card" data-icon="📈">
    <div class="stat-label">Budget Utilization</div>
    <div class="stat-value"><?= $scope_util ?>%</div>
    <div class="stat-sub">Allotted ₹<?= fmt_lakh($circle_stats['scope_allot']) ?> · Available <span style="color:<?= $scope_avail < 0 ? 'var(--err)' : 'var(--ok)' ?>">₹<?= fmt_lakh($scope_avail) ?></span></div>
  </div>
</div>

<?php if (empty($office_rows)): ?>
<div class="card" style="margin-bottom:16px">
  <div class="card-body" style="padding:24px;text-align:center;color:var(--text2)">
    No office matches the current filters. Choose <strong>All offices</strong> or another option, then click <strong>Filter</strong>.
  </div>
</div>
<?php else: ?>

<div class="viz-grid">
  <div class="viz-card" style="--cm-end: <?= $cm_mix_pct ?>%">
    <div class="viz-title">Spend Mix (Committed)</div>
    <div class="donut-wrap">
      <div class="donut">
        <div class="donut-center"><strong><?= $scope_util ?>%</strong><span>utilized</span></div>
      </div>
      <div>
        <div class="legend-row"><span class="legend-chip" style="background:var(--navy2)"></span>Cash Memo: <strong>₹<?= fmt_lakh($circle_stats['cm_committed']) ?></strong> (<?= $cm_mix_pct ?>%)</div>
        <div class="legend-row"><span class="legend-chip" style="background:var(--gold)"></span>WIM: <strong>₹<?= fmt_lakh($circle_stats['wim_committed']) ?></strong> (<?= $wim_mix_pct ?>%)</div>
        <div class="legend-row"><span class="legend-chip" style="background:#10b981"></span>Available: <strong style="color:<?= $scope_avail < 0 ? 'var(--err)' : 'var(--ok)' ?>">₹<?= fmt_lakh($scope_avail) ?></strong></div>
      </div>
    </div>
  </div>

  <div class="viz-card">
    <div class="viz-title">Top Offices by Utilization</div>
    <?php foreach (array_slice($office_rows, 0, 7) as $r): ?>
      <div class="rank-row">
        <div class="rank-head">
          <span><?= e($r['name']) ?> <span style="color:var(--text3);font-size:11px">(<?= e($r['code']) ?>)</span></span>
          <strong style="color:<?= $r['util'] > 90 ? 'var(--err)' : 'var(--navy)' ?>"><?= $r['util'] ?>%</strong>
        </div>
        <div class="rank-bar"><div class="<?= $r['util'] > 90 ? 'rank-fill-warn' : 'rank-fill' ?>" style="width:<?= $r['util'] ?>%"></div></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="viz-card" style="margin-bottom:16px">
  <div class="viz-title">Top Budget Heads (Across Current Scope)</div>
  <?php foreach (array_slice($head_rows, 0, 10) as $h):
    $cm_pct = $h['allotted'] > 0 ? min(100, round(($h['cm_used'] / $h['allotted']) * 100, 1)) : 0;
    $wim_pct = $h['allotted'] > 0 ? min(100, round(($h['wim_used'] / $h['allotted']) * 100, 1)) : 0;
  ?>
  <div style="margin-bottom:12px">
    <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:12px;margin-bottom:4px">
      <span><strong><?= e($h['name']) ?></strong> <span style="color:var(--text3)">[<?= e($h['code']) ?>]</span></span>
      <span>Used <strong><?= $h['pct'] ?>%</strong> · Avail <strong style="color:<?= $h['available'] < 0 ? 'var(--err)' : 'var(--ok)' ?>">₹<?= fmt_lakh($h['available']) ?></strong></span>
    </div>
    <div class="bar-stack">
      <div class="bar-stack-cm" style="width:<?= $cm_pct ?>%" title="CM: <?= e(fmt($h['cm_used'])) ?>"></div>
      <div class="bar-stack-wim" style="width:<?= $wim_pct ?>%" title="WIM: <?= e(fmt($h['wim_used'])) ?>"></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<details class="detail-box" style="margin-bottom:16px">
  <summary>
    <span><strong>Detailed Office Breakdown</strong> <span style="color:var(--text3);font-size:12px">(for deep troubleshooting)</span></span>
    <span style="font-size:11px;color:var(--text3)">Click to expand</span>
  </summary>
  <div style="padding:0 14px 14px">
    <?php foreach ($office_rows as $r): ?>
      <details class="detail-box">
        <summary>
          <span>
            <strong><?= e($r['name']) ?></strong>
            <span class="tag"><?= e($r['type']) ?> — <?= e($r['code']) ?></span>
          </span>
          <span style="font-size:12px;color:var(--text2)">Utilization <strong><?= $r['util'] ?>%</strong></span>
        </summary>
        <div class="office-metrics">
          <div class="metric"><div class="k">Cash Memo Count</div><div class="v"><?= $r['cm_cnt'] ?></div></div>
          <div class="metric"><div class="k">WIM Count</div><div class="v"><?= $r['wim_cnt'] ?></div></div>
          <div class="metric"><div class="k">CM Pending</div><div class="v"><?= fmt_lakh($r['cm_pend']) ?></div></div>
          <div class="metric"><div class="k">CM Provisional</div><div class="v"><?= fmt_lakh($r['cm_prov']) ?></div></div>
          <div class="metric"><div class="k">CM Disbursed</div><div class="v"><?= fmt_lakh($r['cm_dis']) ?></div></div>
          <div class="metric"><div class="k">WIM Pending</div><div class="v"><?= fmt_lakh($r['wim_pend']) ?></div></div>
          <div class="metric"><div class="k">WIM Approved</div><div class="v"><?= fmt_lakh($r['wim_appro']) ?></div></div>
          <div class="metric"><div class="k">WIM Issued</div><div class="v"><?= fmt_lakh($r['wim_issued']) ?></div></div>
        </div>
        <?php $chart = $office_head_chart[$r['code']] ?? ['rows' => [], 'max_allotted' => 1]; ?>
        <div style="padding:0 14px 8px">
          <div style="font-size:11px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.4px;margin-bottom:8px">
            Budget Head Pie Charts (Spent vs Remaining)
          </div>
          <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;font-size:10px;color:var(--text3);margin-bottom:8px">
            <span style="display:flex;align-items:center;gap:5px"><span style="width:10px;height:10px;background:#1e3a8a;border-radius:50%;display:inline-block"></span>Spent</span>
            <span style="display:flex;align-items:center;gap:5px"><span style="width:10px;height:10px;background:#cfe0ff;border-radius:50%;display:inline-block"></span>Remaining</span>
            <span>Auto-wraps to multiple rows if heads are many</span>
          </div>
        </div>
        <div class="office-head-chart">
          <?php foreach ($chart['rows'] as $hr):
            $used_ratio = $hr['allotted'] > 0 ? min(1, $hr['used'] / $hr['allotted']) : 0;
            $used_percent = round($used_ratio * 100, 1);
          ?>
          <div class="pie-tile" title="<?= e($hr['name']) ?> | Allotted: <?= e(fmt($hr['allotted'])) ?> | Used: <?= e(fmt($hr['used'])) ?> | Available: <?= e(fmt($hr['available'])) ?>">
            <div class="pie-ring" style="background:conic-gradient(#1e3a8a 0 <?= $used_percent ?>%, #cfe0ff <?= $used_percent ?>% 100%)">
              <div class="pie-center"><?= $used_percent ?>%</div>
            </div>
            <div class="pie-code"><?= e($hr['code']) ?></div>
            <div class="pie-meta">
              <strong>₹<?= fmt_lakh($hr['used']) ?></strong> / ₹<?= fmt_lakh($hr['allotted']) ?><br>
              Avl: <span style="color:<?= $hr['available'] < 0 ? 'var(--err)' : 'var(--ok)' ?>">₹<?= fmt_lakh($hr['available']) ?></span>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php if (empty($chart['rows'])): ?>
        <div style="padding:0 14px 14px;color:var(--text3);font-size:12px">
          No budget-head allotment data available for this office.
        </div>
        <?php endif; ?>
      </details>
    <?php endforeach; ?>
  </div>
</details>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

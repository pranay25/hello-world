<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pdo = get_db();

function ba_periods(int $fromFyStart, int $toFyStart): array {
    $out = [];
    $curY = $fromFyStart;
    $curM = 4; // April
    $endY = $toFyStart + 1;
    $endM = 3; // March
    while ($curY < $endY || ($curY === $endY && $curM <= $endM)) {
        $out[] = sprintf('%04d-%02d', $curY, $curM);
        $curM++;
        if ($curM > 12) {
            $curM = 1;
            $curY++;
        }
    }
    return $out;
}

function ba_fy_label(int $fyStart): string {
    return sprintf('%04d-%02d', $fyStart, ($fyStart + 1) % 100);
}

function ba_fy_labels(int $fromFyStart, int $toFyStart): array {
    $out = [];
    for ($fy = $fromFyStart; $fy <= $toFyStart; $fy++) {
        $out[] = ba_fy_label($fy);
    }
    return $out;
}

function ba_fy_label_from_period(string $periodKey): string {
    $year = intval(substr($periodKey, 0, 4));
    $month = intval(substr($periodKey, 5, 2));
    $fyStart = ($month >= 4) ? $year : ($year - 1);
    return ba_fy_label($fyStart);
}

function ba_period_label(string $periodKey): string {
    $dt = DateTime::createFromFormat('Y-m', $periodKey);
    if (!$dt) return $periodKey;
    return $dt->format('M Y');
}

function ba_median(array $vals): float {
    if (empty($vals)) return 0.0;
    sort($vals, SORT_NUMERIC);
    $n = count($vals);
    $mid = intdiv($n, 2);
    if ($n % 2 === 0) {
        return (float)(($vals[$mid - 1] + $vals[$mid]) / 2.0);
    }
    return (float)$vals[$mid];
}

function ba_percentile(array $vals, float $p): float {
    if (empty($vals)) return 0.0;
    sort($vals, SORT_NUMERIC);
    $n = count($vals);
    if ($n === 1) return (float)$vals[0];
    $rank = ($p / 100.0) * ($n - 1);
    $lo = (int)floor($rank);
    $hi = (int)ceil($rank);
    if ($lo === $hi) return (float)$vals[$lo];
    $w = $rank - $lo;
    return (float)($vals[$lo] * (1.0 - $w) + $vals[$hi] * $w);
}

function ba_stats(array $values): array {
    $n = count($values);
    if ($n === 0) {
        return ['sum' => 0, 'mean' => 0, 'median' => 0, 'stddev' => 0, 'variance' => 0, 'min' => 0, 'max' => 0, 'p25' => 0, 'p75' => 0, 'cv' => 0];
    }
    $sum = array_sum($values);
    $mean = $sum / $n;
    $variance = 0.0;
    foreach ($values as $v) {
        $variance += ($v - $mean) * ($v - $mean);
    }
    $variance = $variance / $n; // population variance
    $stddev = sqrt($variance);
    $median = ba_median($values);
    $min = min($values);
    $max = max($values);
    $p25 = ba_percentile($values, 25);
    $p75 = ba_percentile($values, 75);
    $cv = ($mean > 0) ? (($stddev / $mean) * 100.0) : 0.0;
    return compact('sum', 'mean', 'median', 'stddev', 'variance', 'min', 'max', 'p25', 'p75', 'cv');
}

function ba_fetch_cash(PDO $pdo, string $scope, string $startDate, string $endDate): array {
    if ($scope === 'budget_head') {
        $sql = "SELECT DATE_FORMAT(memo_date,'%Y-%m') AS period_key,
                    COALESCE(NULLIF(budget_head_code,''),'UNSPEC') AS group_key,
                    COALESCE(NULLIF(budget_head_name,''), budget_head_code, 'Unspecified') AS group_label,
                    COALESCE(SUM(amount),0) AS total
                FROM cash_memos
                WHERE is_archived=0 AND memo_status IN ('provisional','disbursed')
                  AND memo_date BETWEEN ? AND ?
                GROUP BY period_key, group_key, group_label";
        $st = $pdo->prepare($sql);
        $st->execute([$startDate, $endDate]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($scope === 'subdivision') {
        $sql = "SELECT DATE_FORMAT(memo_date,'%Y-%m') AS period_key,
                    COALESCE(NULLIF(subdiv_code,''),'UNSPEC') AS group_key,
                    COALESCE(NULLIF(office_name,''), subdiv_code, 'Unspecified') AS group_label,
                    COALESCE(SUM(amount),0) AS total
                FROM cash_memos
                WHERE is_archived=0 AND memo_status IN ('provisional','disbursed')
                  AND memo_date BETWEEN ? AND ?
                GROUP BY period_key, group_key, group_label";
        $st = $pdo->prepare($sql);
        $st->execute([$startDate, $endDate]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    // circle scope
    $sql = "SELECT DATE_FORMAT(memo_date,'%Y-%m') AS period_key,
                CASE WHEN COALESCE(office_type,'') LIKE '%Circle%' OR COALESCE(office_name,'') LIKE '%Circle%' THEN COALESCE(NULLIF(office_name,''),'Circle Office')
                     ELSE 'Non-circle offices' END AS group_key,
                CASE WHEN COALESCE(office_type,'') LIKE '%Circle%' OR COALESCE(office_name,'') LIKE '%Circle%' THEN COALESCE(NULLIF(office_name,''),'Circle Office')
                     ELSE 'Non-circle offices' END AS group_label,
                COALESCE(SUM(amount),0) AS total
            FROM cash_memos
            WHERE is_archived=0 AND memo_status IN ('provisional','disbursed')
              AND memo_date BETWEEN ? AND ?
            GROUP BY period_key, group_key, group_label";
    $st = $pdo->prepare($sql);
    $st->execute([$startDate, $endDate]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function ba_fetch_wim(PDO $pdo, string $scope, string $startDate, string $endDate): array {
    if ($scope === 'budget_head') {
        $sql = "SELECT period_key, group_key, group_label, COALESCE(SUM(total),0) AS total FROM (
                    SELECT DATE_FORMAT(wim_date,'%Y-%m') AS period_key,
                        COALESCE(NULLIF(budget_head_code,''),'UNSPEC') AS group_key,
                        COALESCE(NULLIF(budget_head_name,''), budget_head_code, 'Unspecified') AS group_label,
                        COALESCE(primary_head_amount, amount, 0) AS total
                    FROM wim_memos
                    WHERE is_archived=0 AND wim_status IN ('pending','approved','issued')
                      AND wim_date BETWEEN ? AND ?
                    UNION ALL
                    SELECT DATE_FORMAT(wim_date,'%Y-%m') AS period_key,
                        secondary_budget_head_code AS group_key,
                        COALESCE(NULLIF(secondary_budget_head_name,''), secondary_budget_head_code, 'Unspecified') AS group_label,
                        COALESCE(secondary_head_amount,0) AS total
                    FROM wim_memos
                    WHERE is_archived=0 AND wim_status IN ('pending','approved','issued')
                      AND secondary_budget_head_code IS NOT NULL
                      AND COALESCE(secondary_head_amount,0) > 0
                      AND wim_date BETWEEN ? AND ?
                ) x
                GROUP BY period_key, group_key, group_label";
        $st = $pdo->prepare($sql);
        $st->execute([$startDate, $endDate, $startDate, $endDate]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($scope === 'subdivision') {
        $sql = "SELECT DATE_FORMAT(wim_date,'%Y-%m') AS period_key,
                    COALESCE(NULLIF(subdiv_code,''),'UNSPEC') AS group_key,
                    COALESCE(NULLIF(office_name,''), subdiv_code, 'Unspecified') AS group_label,
                    COALESCE(SUM(amount),0) AS total
                FROM wim_memos
                WHERE is_archived=0 AND wim_status IN ('pending','approved','issued')
                  AND wim_date BETWEEN ? AND ?
                GROUP BY period_key, group_key, group_label";
        $st = $pdo->prepare($sql);
        $st->execute([$startDate, $endDate]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    // circle scope
    $sql = "SELECT DATE_FORMAT(wim_date,'%Y-%m') AS period_key,
                CASE WHEN COALESCE(office_type,'') LIKE '%Circle%' OR COALESCE(office_name,'') LIKE '%Circle%' THEN COALESCE(NULLIF(office_name,''),'Circle Office')
                     ELSE 'Non-circle offices' END AS group_key,
                CASE WHEN COALESCE(office_type,'') LIKE '%Circle%' OR COALESCE(office_name,'') LIKE '%Circle%' THEN COALESCE(NULLIF(office_name,''),'Circle Office')
                     ELSE 'Non-circle offices' END AS group_label,
                COALESCE(SUM(amount),0) AS total
            FROM wim_memos
            WHERE is_archived=0 AND wim_status IN ('pending','approved','issued')
              AND wim_date BETWEEN ? AND ?
            GROUP BY period_key, group_key, group_label";
    $st = $pdo->prepare($sql);
    $st->execute([$startDate, $endDate]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

$currentYear = (int)date('Y');
$currentMonth = (int)date('n');
$currentFyStart = ($currentMonth >= 4) ? $currentYear : ($currentYear - 1);
$scope = $_GET['scope'] ?? 'budget_head'; // budget_head|subdivision|circle
$source = $_GET['source'] ?? 'combined';  // cash|wim|combined
$fromFy = intval($_GET['from_fy'] ?? ($currentFyStart - 1));
$toFy = intval($_GET['to_fy'] ?? $currentFyStart);
$export = $_GET['export'] ?? '';

if (!in_array($scope, ['budget_head', 'subdivision', 'circle'], true)) $scope = 'budget_head';
if (!in_array($source, ['cash', 'wim', 'combined'], true)) $source = 'combined';
if ($fromFy < 2000) $fromFy = 2000;
if ($toFy < 2000) $toFy = $currentFyStart;
if ($fromFy > $toFy) { $tmp = $fromFy; $fromFy = $toFy; $toFy = $tmp; }

$periods = ba_periods($fromFy, $toFy);
$fyLabels = ba_fy_labels($fromFy, $toFy);
$startDate = sprintf('%04d-04-01', $fromFy);
$endDate = sprintf('%04d-03-31', $toFy + 1);

$rows = [];
try {
    if ($source === 'cash' || $source === 'combined') {
        $rows = array_merge($rows, ba_fetch_cash($pdo, $scope, $startDate, $endDate));
    }
    if ($source === 'wim' || $source === 'combined') {
        $rows = array_merge($rows, ba_fetch_wim($pdo, $scope, $startDate, $endDate));
    }
} catch (PDOException $e) {
    $rows = [];
    set_flash('error', 'Unable to build analysis: ' . $e->getMessage());
}

$groupLabels = [];
$monthly = []; // monthly[group_key][period_key] = total
$fyWise = [];  // fyWise[group_key][fy_label] = total
$overallByPeriod = array_fill_keys($periods, 0.0);
$overallByFy = array_fill_keys($fyLabels, 0.0);
$grandTotal = 0.0;

foreach ($rows as $r) {
    $gk = (string)$r['group_key'];
    $gl = (string)$r['group_label'];
    $pk = (string)$r['period_key'];
    $v = floatval($r['total'] ?? 0);
    if ($gk === '') $gk = 'UNSPEC';
    if ($gl === '') $gl = 'Unspecified';
    $groupLabels[$gk] = $gl;
    $fy = ba_fy_label_from_period($pk);
    if (!isset($monthly[$gk])) $monthly[$gk] = [];
    if (!isset($fyWise[$gk])) $fyWise[$gk] = [];
    $monthly[$gk][$pk] = ($monthly[$gk][$pk] ?? 0) + $v;
    $fyWise[$gk][$fy] = ($fyWise[$gk][$fy] ?? 0) + $v;
    if (isset($overallByPeriod[$pk])) $overallByPeriod[$pk] += $v;
    if (isset($overallByFy[$fy])) $overallByFy[$fy] += $v;
    $grandTotal += $v;
}

$statsRows = [];
foreach ($groupLabels as $gk => $label) {
    $vals = [];
    foreach ($periods as $p) $vals[] = floatval($monthly[$gk][$p] ?? 0);
    $st = ba_stats($vals);
    $rowFy = [];
    foreach ($fyLabels as $fyLabel) $rowFy[$fyLabel] = floatval($fyWise[$gk][$fyLabel] ?? 0);
    $latestPeriod = end($periods);
    $statsRows[] = [
        'group_key' => $gk,
        'label' => $label,
        'stats' => $st,
        'fy' => $rowFy,
        'latest' => floatval($monthly[$gk][$latestPeriod] ?? 0),
    ];
}

usort($statsRows, function($a, $b) {
    return ($b['stats']['sum'] <=> $a['stats']['sum']);
});

$latestPeriods = array_slice($periods, -12);
$latestPeriodLabels = [];
foreach ($latestPeriods as $p) $latestPeriodLabels[] = ba_period_label($p);
$latestPeriodValues = [];
foreach ($latestPeriods as $p) $latestPeriodValues[] = floatval($overallByPeriod[$p] ?? 0);
$latestMax = !empty($latestPeriodValues) ? max($latestPeriodValues) : 0;
$fyTotals = [];
foreach ($fyLabels as $fyLabel) $fyTotals[] = floatval($overallByFy[$fyLabel] ?? 0);
$fyMax = !empty($fyTotals) ? max($fyTotals) : 0;
$fyYoY = [];
for ($i = 0; $i < count($fyLabels); $i++) {
    if ($i === 0) {
        $fyYoY[$fyLabels[$i]] = null;
        continue;
    }
    $prev = floatval($overallByFy[$fyLabels[$i - 1]] ?? 0);
    $cur = floatval($overallByFy[$fyLabels[$i]] ?? 0);
    $fyYoY[$fyLabels[$i]] = ($prev > 0) ? (($cur - $prev) / $prev) * 100.0 : null;
}
$topGroups = array_slice($statsRows, 0, 10);
$topGroupMax = 0.0;
foreach ($topGroups as $g) {
    $topGroupMax = max($topGroupMax, floatval($g['stats']['sum']));
}
$topFyGroups = array_slice($statsRows, 0, 5);
$topFyGroupMax = 0.0;
foreach ($topFyGroups as $g) {
    foreach ($fyLabels as $fyLabel) {
        $topFyGroupMax = max($topFyGroupMax, floatval($g['fy'][$fyLabel] ?? 0));
    }
}
$fyPalette = ['#1a3560', '#c9921a', '#0f766e', '#9333ea', '#dc2626', '#2563eb', '#0891b2', '#ca8a04'];
$scopeTitle = ['budget_head' => 'Budget Head', 'subdivision' => 'Subdivision', 'circle' => 'Circle'][$scope];
$sourceTitle = ['cash' => 'Cash Memo Only', 'wim' => 'WIM Only', 'combined' => 'Cash + WIM Combined'][$source];
$rangeTitle = ba_fy_label($fromFy) . ' to ' . ba_fy_label($toFy);

if ($export === 'csv') {
    $fileName = 'budget_analysis_' . $scope . '_' . $source . '_' . ba_fy_label($fromFy) . '_to_' . ba_fy_label($toFy) . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    $out = fopen('php://output', 'w');
    if ($out) {
        fputcsv($out, array_merge(
            ['scope', 'source', 'from_fy', 'to_fy', 'group', 'total', 'mean', 'median', 'std_dev', 'variance', 'p25', 'p75', 'min', 'max', 'cv_percent'],
            array_map(function($fy) { return 'fy_' . $fy; }, $fyLabels)
        ));
        foreach ($statsRows as $r) {
            $s = $r['stats'];
            $row = [
                $scopeTitle,
                $sourceTitle,
                ba_fy_label($fromFy),
                ba_fy_label($toFy),
                $r['label'],
                round($s['sum'], 2),
                round($s['mean'], 2),
                round($s['median'], 2),
                round($s['stddev'], 2),
                round($s['variance'], 2),
                round($s['p25'], 2),
                round($s['p75'], 2),
                round($s['min'], 2),
                round($s['max'], 2),
                round($s['cv'], 2),
            ];
            foreach ($fyLabels as $fyLabel) {
                $row[] = round(floatval($r['fy'][$fyLabel] ?? 0), 2);
            }
            fputcsv($out, $row);
        }
        fputcsv($out, []);
        fputcsv($out, ['Monthly trend (latest 12 months)']);
        fputcsv($out, ['month', 'total']);
        foreach ($latestPeriods as $p) {
            fputcsv($out, [ba_period_label($p), round(floatval($overallByPeriod[$p] ?? 0), 2)]);
        }
        fclose($out);
    }
    exit;
}

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<style>
.chart-wrap{padding:14px 16px}
.bar-chart{display:grid;grid-template-columns:repeat(12,minmax(56px,1fr));gap:10px;align-items:end;min-height:230px}
.bar-col{display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:7px}
.bar-plot{width:100%;max-width:42px;background:linear-gradient(180deg,var(--navy2),var(--gold));border-radius:6px 6px 0 0;min-height:3px}
.bar-value{font-size:11px;color:var(--text2);font-weight:600}
.bar-label{font-size:10px;color:var(--text3);text-align:center;line-height:1.2}
.hbars{display:flex;flex-direction:column;gap:10px}
.hbar-row{display:grid;grid-template-columns:minmax(160px,280px) 1fr 120px;gap:10px;align-items:center}
.hbar-label{font-size:12px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hbar-track{height:12px;background:#e8edf8;border-radius:10px;overflow:hidden}
.hbar-fill{height:12px;background:linear-gradient(90deg,var(--navy2),var(--gold));border-radius:10px}
.hbar-value{font-size:12px;color:var(--text2);text-align:right}
.fy-chart{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:12px;align-items:end;min-height:250px}
.fy-col{display:flex;flex-direction:column;align-items:center;gap:8px}
.fy-bar-wrap{height:190px;display:flex;align-items:flex-end;justify-content:center;width:100%}
.fy-bar{width:min(56px,70%);background:linear-gradient(180deg,var(--gold),var(--navy2));border-radius:8px 8px 0 0;min-height:4px}
.fy-label{font-size:11px;color:var(--text2);font-weight:700}
.fy-value{font-size:11px;color:var(--text2)}
.fy-yoy{font-size:11px;font-weight:700}
.fy-yoy-up{color:var(--ok)}
.fy-yoy-down{color:var(--err)}
.fy-yoy-flat{color:var(--text3)}
.group-fy-wrap{padding:14px 16px}
.group-fy-legend{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
.group-fy-key{display:inline-flex;align-items:center;gap:6px;background:#f8faff;border:1px solid var(--border);border-radius:999px;padding:4px 10px;font-size:11px;color:var(--text2)}
.group-fy-dot{width:10px;height:10px;border-radius:50%}
.group-fy-rows{display:flex;flex-direction:column;gap:14px}
.group-fy-row{display:grid;grid-template-columns:minmax(180px,280px) 1fr;gap:12px;align-items:center}
.group-fy-name{font-size:12px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.group-fy-bars{display:grid;grid-template-columns:repeat(auto-fit,minmax(86px,1fr));gap:8px}
.group-fy-bar-cell{display:flex;flex-direction:column;align-items:center;gap:5px}
.group-fy-bar-track{height:72px;display:flex;align-items:flex-end;justify-content:center;width:100%}
.group-fy-bar{width:min(34px,70%);background:var(--bar-color,#1a3560);border-radius:6px 6px 0 0;min-height:4px}
.group-fy-bar-label{font-size:10px;color:var(--text3);font-weight:600}
.group-fy-bar-value{font-size:10px;color:var(--text2);font-weight:600}
@media (max-width:768px){
  .bar-chart{grid-template-columns:repeat(6,minmax(56px,1fr))}
  .hbar-row{grid-template-columns:1fr}
  .hbar-value{text-align:left}
  .group-fy-row{grid-template-columns:1fr}
}
</style>
<div class="topbar">
  <div>
    <h1>📊 Budget Analysis</h1>
    <p><?= e($scopeTitle) ?> wise | <?= e($sourceTitle) ?> | FY <?= e($rangeTitle) ?> (Indian FY Apr–Mar)</p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/admin/budget_analysis.php?scope=<?= urlencode($scope) ?>&source=<?= urlencode($source) ?>&from_fy=<?= (int)$fromFy ?>&to_fy=<?= (int)$toFy ?>&export=csv" class="btn btn-gold">⬇ Export CSV</a>
    <a href="/jvvnl/admin/budget_heads.php" class="btn btn-secondary">← Budget Admin</a>
  </div>
</div>

<div class="card" style="margin-bottom:16px">
  <div class="card-header"><span class="card-title">Filters</span></div>
  <div class="card-body">
    <form method="GET" action="/jvvnl/admin/budget_analysis.php">
      <div class="filter-bar">
        <select name="scope">
          <option value="budget_head" <?= $scope === 'budget_head' ? 'selected' : '' ?>>Budget Head wise</option>
          <option value="subdivision" <?= $scope === 'subdivision' ? 'selected' : '' ?>>Subdivision wise</option>
          <option value="circle" <?= $scope === 'circle' ? 'selected' : '' ?>>Circle wise</option>
        </select>
        <select name="source">
          <option value="combined" <?= $source === 'combined' ? 'selected' : '' ?>>Cash + WIM</option>
          <option value="cash" <?= $source === 'cash' ? 'selected' : '' ?>>Cash only</option>
          <option value="wim" <?= $source === 'wim' ? 'selected' : '' ?>>WIM only</option>
        </select>
        <input type="number" name="from_fy" min="2000" max="<?= $currentYear + 1 ?>" value="<?= (int)$fromFy ?>" placeholder="From FY start year" style="max-width:180px">
        <input type="number" name="to_fy" min="2000" max="<?= $currentYear + 1 ?>" value="<?= (int)$toFy ?>" placeholder="To FY start year" style="max-width:170px">
        <button type="submit" class="btn btn-primary" style="padding:8px 18px">Apply</button>
      </div>
      <div class="text-sm">Example: FY 2025-26 means from April 2025 to March 2026.</div>
    </form>
  </div>
</div>

<div class="stats-grid">
  <div class="stat-card" data-icon="🧮">
    <div class="stat-label">Groups</div>
    <div class="stat-value"><?= count($statsRows) ?></div>
    <div class="stat-sub"><?= e($scopeTitle) ?> buckets</div>
  </div>
  <div class="stat-card" data-icon="📅">
    <div class="stat-label">Months analysed</div>
    <div class="stat-value"><?= count($periods) ?></div>
    <div class="stat-sub">FY <?= e($rangeTitle) ?></div>
  </div>
  <div class="stat-card" data-icon="💰">
    <div class="stat-label">Grand total</div>
    <div class="stat-value"><?= fmt_lakh($grandTotal) ?></div>
    <div class="stat-sub"><?= e($sourceTitle) ?></div>
  </div>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Visual Chart: Financial Year Comparison</span></div>
  <?php if (empty($fyLabels)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No FY comparison data.</p></div>
  <?php else: ?>
  <div class="chart-wrap">
    <div class="fy-chart">
      <?php foreach ($fyLabels as $fyLabel):
          $v = floatval($overallByFy[$fyLabel] ?? 0);
          $h = ($fyMax > 0) ? max(4, (int)round(($v / $fyMax) * 185)) : 4;
          $yoy = $fyYoY[$fyLabel] ?? null;
          $yoyClass = 'fy-yoy-flat';
          $yoyText = 'Base FY';
          if ($yoy !== null) {
              if ($yoy > 0.001) { $yoyClass = 'fy-yoy-up'; $yoyText = '+' . number_format($yoy, 2) . '%'; }
              elseif ($yoy < -0.001) { $yoyClass = 'fy-yoy-down'; $yoyText = number_format($yoy, 2) . '%'; }
              else { $yoyClass = 'fy-yoy-flat'; $yoyText = '0.00%'; }
          }
      ?>
      <div class="fy-col" title="<?= e($fyLabel) ?>: <?= e(fmt($v)) ?>">
        <div class="fy-label"><?= e($fyLabel) ?></div>
        <div class="fy-bar-wrap"><div class="fy-bar" style="height:<?= (int)$h ?>px"></div></div>
        <div class="fy-value"><?= e(fmt($v)) ?></div>
        <div class="fy-yoy <?= e($yoyClass) ?>">YoY: <?= e($yoyText) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Visual Chart: Monthly Trend (Latest 12 Months)</span></div>
  <?php if (empty($latestPeriods)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No monthly trend data.</p></div>
  <?php else: ?>
  <div class="chart-wrap">
    <div class="bar-chart">
      <?php foreach ($latestPeriods as $idx => $p):
          $v = floatval($overallByPeriod[$p] ?? 0);
          $height = ($latestMax > 0) ? max(4, (int)round(($v / $latestMax) * 180)) : 4;
      ?>
      <div class="bar-col" title="<?= e(ba_period_label($p)) ?>: <?= e(fmt($v)) ?>">
        <div class="bar-value"><?= e(number_format($v, 0)) ?></div>
        <div class="bar-plot" style="height:<?= (int)$height ?>px"></div>
        <div class="bar-label"><?= e($latestPeriodLabels[$idx]) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Visual Chart: Top 10 <?= e($scopeTitle) ?> by Total</span></div>
  <?php if (empty($topGroups)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No ranking data.</p></div>
  <?php else: ?>
  <div class="chart-wrap">
    <div class="hbars">
      <?php foreach ($topGroups as $g):
          $sum = floatval($g['stats']['sum']);
          $w = ($topGroupMax > 0) ? ($sum / $topGroupMax) * 100.0 : 0;
      ?>
      <div class="hbar-row" title="<?= e($g['label']) ?>">
        <div class="hbar-label"><?= e($g['label']) ?></div>
        <div class="hbar-track"><div class="hbar-fill" style="width:<?= number_format($w, 2, '.', '') ?>%"></div></div>
        <div class="hbar-value"><?= e(fmt($sum)) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Visual Chart: Top 5 <?= e($scopeTitle) ?> FY-wise Comparison</span></div>
  <?php if (empty($topFyGroups) || empty($fyLabels)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No group-level FY comparison data.</p></div>
  <?php else: ?>
  <div class="group-fy-wrap">
    <div class="group-fy-legend">
      <?php foreach ($fyLabels as $idx => $fyLabel): $color = $fyPalette[$idx % count($fyPalette)]; ?>
      <span class="group-fy-key"><span class="group-fy-dot" style="background:<?= e($color) ?>"></span><?= e($fyLabel) ?></span>
      <?php endforeach; ?>
    </div>
    <div class="group-fy-rows">
      <?php foreach ($topFyGroups as $g): ?>
      <div class="group-fy-row">
        <div class="group-fy-name" title="<?= e($g['label']) ?>"><?= e($g['label']) ?></div>
        <div class="group-fy-bars">
          <?php foreach ($fyLabels as $idx => $fyLabel):
              $val = floatval($g['fy'][$fyLabel] ?? 0);
              $height = ($topFyGroupMax > 0) ? max(4, (int)round(($val / $topFyGroupMax) * 70)) : 4;
              $color = $fyPalette[$idx % count($fyPalette)];
          ?>
          <div class="group-fy-bar-cell" title="<?= e($g['label']) ?> | <?= e($fyLabel) ?>: <?= e(fmt($val)) ?>">
            <div class="group-fy-bar-track"><div class="group-fy-bar" style="height:<?= (int)$height ?>px;--bar-color:<?= e($color) ?>"></div></div>
            <div class="group-fy-bar-label"><?= e($fyLabel) ?></div>
            <div class="group-fy-bar-value"><?= e(number_format($val, 0)) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Statistical Summary (Monthly Distribution)</span></div>
  <?php if (empty($statsRows)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No data for selected filters.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
      <tr>
        <th><?= e($scopeTitle) ?></th>
        <th>Total</th>
        <th>Mean</th>
        <th>Median</th>
        <th>Std Dev</th>
        <th>Variance</th>
        <th>P25</th>
        <th>P75</th>
        <th>Min</th>
        <th>Max</th>
        <th>CV%</th>
      </tr>
      </thead>
      <tbody>
      <?php foreach ($statsRows as $r): $s = $r['stats']; ?>
      <tr>
        <td class="fw-bold" style="max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?= e($r['label']) ?>"><?= e($r['label']) ?></td>
        <td><?= fmt($s['sum']) ?></td>
        <td><?= fmt($s['mean']) ?></td>
        <td><?= fmt($s['median']) ?></td>
        <td><?= fmt($s['stddev']) ?></td>
        <td><?= fmt($s['variance']) ?></td>
        <td><?= fmt($s['p25']) ?></td>
        <td><?= fmt($s['p75']) ?></td>
        <td><?= fmt($s['min']) ?></td>
        <td><?= fmt($s['max']) ?></td>
        <td><?= number_format($s['cv'], 2) ?>%</td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Financial Year-wise Totals</span></div>
  <?php if (empty($statsRows)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No yearly values.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
      <tr>
        <th><?= e($scopeTitle) ?></th>
        <?php foreach ($fyLabels as $fyLabel): ?><th><?= e($fyLabel) ?></th><?php endforeach; ?>
        <th>Total</th>
      </tr>
      </thead>
      <tbody>
      <?php foreach ($statsRows as $r): ?>
      <tr>
        <td class="fw-bold" style="max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?= e($r['label']) ?>"><?= e($r['label']) ?></td>
        <?php foreach ($fyLabels as $fyLabel): ?>
        <td><?= fmt($r['fy'][$fyLabel] ?? 0) ?></td>
        <?php endforeach; ?>
        <td class="fw-bold"><?= fmt($r['stats']['sum']) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
  <div class="card-header"><span class="card-title">Monthly Trend (Latest 12 Months in Selected FY Range)</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Month</th><th>Total</th></tr></thead>
      <tbody>
      <?php foreach ($latestPeriods as $p): ?>
      <tr>
        <td class="fw-bold"><?= e(ba_period_label($p)) ?> (<?= e(ba_fy_label_from_period($p)) ?>)</td>
        <td><?= fmt($overallByPeriod[$p] ?? 0) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

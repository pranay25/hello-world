<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo = get_db();

$fy    = $_GET['fy']  ?? get_financial_year();
$tab   = $_GET['tab'] ?? 'all';
$q     = trim($_GET['q'] ?? '');
if (!in_array($tab, ['all','pending','provisional','disbursed'], true)) $tab = 'all';

// Lines register tab
$view = $_GET['view'] ?? 'memos'; // 'memos' or 'lines'

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $where = "sm.financial_year = ?";
    $params = [$fy];
    if ($tab !== 'all') { $where .= " AND sm.memo_status = ?"; $params[] = $tab; }
    if ($q !== '') {
        $like = '%' . str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $q) . '%';
        $where .= " AND (sm.ao_number LIKE ? OR sm.contractor_name LIKE ? OR sm.work_order_no LIKE ?)";
        array_push($params, $like, $like, $like);
    }
    $stmt = $pdo->prepare("SELECT sm.*, u.name as creator_name FROM sd_memos sm LEFT JOIN users u ON sm.created_by=u.id WHERE $where ORDER BY sm.id DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="SD_MD_Register_' . $fy . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SD Memo No.','Date','Contractor Name','Work Order No.','Work Order Date','Period of Completion','Pass Order No.','Pass Order Date','Contract Value','Total Amount','Amount in Words','Payment Mode','Status','Provisional At','Disbursed At','Disbursement Ref.','Office','Subdiv','Created By','Remarks']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['ao_number'], $r['memo_date'], $r['contractor_name'],
            $r['work_order_no'], $r['work_order_date'] ?? '', $r['period_of_completion'],
            $r['pass_order_no'] ?? '', $r['pass_order_date'] ?? '',
            $r['contract_value'] ?? '', $r['total_amount'], $r['amount_words'],
            $r['payment_mode'], $r['memo_status'],
            $r['provisional_at'] ?? '', $r['disbursed_at'] ?? '', $r['disbursement_ref'] ?? '',
            $r['office_name'], $r['subdiv_code'], $r['creator_name'] ?? '', $r['remarks'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

// Fetch memos
$where = "sm.financial_year = ?";
$params = [$fy];
if ($tab !== 'all') { $where .= " AND sm.memo_status = ?"; $params[] = $tab; }
if ($q !== '') {
    $like = '%' . str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $q) . '%';
    $where .= " AND (sm.ao_number LIKE ? OR sm.contractor_name LIKE ? OR sm.work_order_no LIKE ?)";
    array_push($params, $like, $like, $like);
}
$stmt = $pdo->prepare("SELECT sm.*, u.name as creator_name FROM sd_memos sm LEFT JOIN users u ON sm.created_by=u.id WHERE $where ORDER BY sm.id DESC");
$stmt->execute($params);
$memos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary stats
$stats = $pdo->prepare("SELECT memo_status, COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as total FROM sd_memos WHERE financial_year=? GROUP BY memo_status");
$stats->execute([$fy]);
$stat_rows = [];
foreach ($stats->fetchAll(PDO::FETCH_ASSOC) as $s) $stat_rows[$s['memo_status']] = $s;

$page_title = 'SD/MD Payment Register';
require_once __DIR__ . '/includes/header.php';
show_flash();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">SD / MD Payment Register</h1>
    <p class="page-sub">Security Deposit &amp; Mobilisation Deposit Payments — <?= e($fy) ?></p>
  </div>
  <div class="page-actions">
    <a href="/jvvnl/new_sd_memo.php" class="btn btn-primary">+ New SD/MD Memo</a>
  </div>
</div>

<!-- Stats -->
<div class="stats-grid" style="margin-bottom:16px">
  <?php
  $stat_defs = ['pending'=>['Pending','#92400e','#fffbeb'],'provisional'=>['Provisional','#1d4ed8','#eff6ff'],'disbursed'=>['Disbursed','#166534','#f0fdf4']];
  foreach ($stat_defs as $st => [$label,$color,$bg]):
    $cnt = $stat_rows[$st]['cnt'] ?? 0;
    $tot = $stat_rows[$st]['total'] ?? 0;
  ?>
  <div class="stat-card" style="border-top:3px solid <?=$color?>">
    <div class="stat-label"><?=$label?></div>
    <div class="stat-value" style="color:<?=$color?>"><?=$cnt?></div>
    <div class="stat-sub"><?=fmt($tot)?></div>
  </div>
  <?php endforeach; ?>
  <div class="stat-card">
    <div class="stat-label">Total Memos</div>
    <div class="stat-value"><?=array_sum(array_column($stat_rows,'cnt'))?></div>
    <div class="stat-sub"><?=fmt(array_sum(array_column($stat_rows,'total')))?></div>
  </div>
</div>

<!-- View switcher -->
<div style="display:flex;gap:10px;margin-bottom:16px">
  <a href="?fy=<?=e($fy)?>&tab=<?=e($tab)?>&view=memos" class="btn btn-secondary" style="<?=$view==='memos'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">Memo Register</a>
  <a href="?fy=<?=e($fy)?>&view=lines" class="btn btn-secondary" style="<?=$view==='lines'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">SD/MD Lines Register</a>
</div>

<?php if($view==='memos'): ?>
<!-- Search & Filter -->
<div class="card" style="margin-bottom:0;border-radius:8px 8px 0 0">
  <div style="padding:12px 16px">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
      <input type="hidden" name="tab" value="<?=e($tab)?>">
      <div class="form-group" style="flex:1;min-width:200px;margin:0">
        <label style="font-size:12px">Search</label>
        <input type="search" name="q" value="<?=e($q)?>" placeholder="SD No., contractor, work order..." style="width:100%">
      </div>
      <div class="form-group" style="margin:0">
        <label style="font-size:12px">Financial Year</label>
        <select name="fy">
          <?php foreach (['2025-26','2024-25','2023-24'] as $y): ?>
          <option <?=$fy===$y?'selected':''?>><?=$y?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary" style="padding:8px 18px">Search</button>
      <?php if ($q): ?><a href="?tab=<?=e($tab)?>&fy=<?=e($fy)?>" class="btn btn-secondary" style="padding:8px 14px">Clear</a><?php endif; ?>
      <a href="?tab=<?=e($tab)?>&fy=<?=e($fy)?>&q=<?=urlencode($q)?>&export=csv" class="btn btn-secondary" style="padding:8px 14px;background:#f0fdf4;color:#166534;border-color:#bbf7d0">
        &#8595; Export CSV
      </a>
    </form>
  </div>
</div>

<!-- Tabs -->
<div style="display:flex;gap:0;border-bottom:2px solid var(--border)">
  <?php foreach (['all'=>'All','pending'=>'Pending','provisional'=>'Provisional','disbursed'=>'Disbursed'] as $t=>$lab): ?>
  <a href="?tab=<?=e($t)?>&fy=<?=e($fy)?><?=$q!==''?'&q='.urlencode($q):''?>" style="padding:10px 18px;font-size:13px;font-weight:600;text-decoration:none;
    border-bottom:3px solid <?=$tab===$t?'var(--navy)':'transparent'?>;
    color:<?=$tab===$t?'var(--navy)':'var(--text2)'?>;margin-bottom:-2px"><?=e($lab)?></a>
  <?php endforeach; ?>
</div>

<!-- Table -->
<div class="card" style="border-radius:0 0 8px 8px;overflow-x:auto">
  <?php if (empty($memos)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No SD/MD memos found.</p>
    <a href="/jvvnl/new_sd_memo.php" class="btn btn-primary" style="margin-top:10px">+ Create First SD Memo</a>
  </div>
  <?php else: ?>
  <div style="font-size:12px;color:var(--text3);padding:8px 16px"><?=count($memos)?> memo(s) found</div>
  <table class="data-table">
    <thead>
      <tr>
        <th>SD Memo No.</th>
        <th>Date</th>
        <th>Contractor</th>
        <th>Work Order No.</th>
        <th>Pass Order No.</th>
        <th>Total Amount</th>
        <th>Mode</th>
        <th>Status</th>
        <th>Created By</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($memos as $m): ?>
      <tr>
        <td><strong style="font-family:'Courier New',monospace;font-size:11px"><?=e($m['ao_number'])?></strong></td>
        <td style="white-space:nowrap;font-size:12px"><?=fmt_date($m['memo_date'])?></td>
        <td style="font-size:12px;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($m['contractor_name'])?>"><?=e($m['contractor_name'])?></td>
        <td style="font-size:11px;max-width:120px;overflow:hidden;text-overflow:ellipsis"><?=e($m['work_order_no'])?></td>
        <td style="font-size:11px;color:var(--text3)"><?=e($m['pass_order_no']??'—')?></td>
        <td style="text-align:right"><strong><?=fmt($m['total_amount'])?></strong></td>
        <td><?=payment_badge($m['payment_mode'])?></td>
        <td><?=status_badge($m['memo_status'])?></td>
        <td style="font-size:12px"><?=e($m['creator_name']??'—')?></td>
        <td>
          <div style="display:flex;gap:5px;flex-wrap:wrap">
            <a href="/jvvnl/print_sd_memo.php?id=<?=$m['id']?>" target="_blank" class="btn-sm btn-sm-view">Print</a>
            <?php if($m['memo_status']==='pending'): ?>
            <span class="btn-sm" style="background:#fffbeb;color:#92400e;border:1px solid #fde68a;font-size:11px">Awaiting Cashier</span>
            <?php elseif($m['memo_status']==='provisional'): ?>
            <span class="btn-sm" style="background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;font-size:11px">Provisional</span>
            <?php elseif($m['memo_status']==='disbursed'): ?>
            <span class="btn-sm" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:11px">Disbursed</span>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php if($view === 'lines'): ?>
<!-- Lines Register: each individual SD/MD entry searchable -->
<div class="card" style="margin-top:16px">
  <div class="card-title">Individual SD/MD Entries Register</div>
  <p style="font-size:12px;color:var(--text3);margin:0 0 12px">
    Each row = one SD/MD line item. Search by work order, pass order, contractor, or amount.
    <strong style="color:#dc2626">Red rows</strong> = already disbursed (cannot be re-passed).
  </p>
  <?php
  $lq = trim($_GET['lq'] ?? '');
  $line_where = "sm.financial_year = ?";
  $line_params = [$fy];
  if ($lq !== '') {
    $llike = '%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$lq).'%';
    $line_where .= " AND (sm.contractor_name LIKE ? OR sl.work_order_no LIKE ? OR sl.pass_order_no LIKE ? OR sl.description LIKE ? OR sm.ao_number LIKE ? OR CAST(sl.amount AS CHAR) LIKE ?)";
    for($i=0;$i<6;$i++) $line_params[]=$llike;
  }
  $line_stmt = $pdo->prepare("
    SELECT sl.*, sm.ao_number, sm.memo_date, sm.memo_status, sm.contractor_name,
           sm.contract_value, sm.office_name, sm.subdiv_code, sm.payment_mode
    FROM sd_memo_lines sl
    JOIN sd_memos sm ON sl.sd_memo_id = sm.id
    WHERE $line_where
    ORDER BY sm.id DESC, sl.line_no ASC
  ");
  $line_stmt->execute($line_params);
  $line_rows = $line_stmt->fetchAll(PDO::FETCH_ASSOC);
  ?>
  <form method="GET" style="display:flex;gap:10px;margin-bottom:12px;flex-wrap:wrap">
    <input type="hidden" name="view" value="lines">
    <input type="hidden" name="fy" value="<?=e($fy)?>">
    <input type="search" name="lq" value="<?=e($lq)?>" placeholder="Search contractor, WO No., pass order, description, amount..."
      style="flex:1;min-width:250px;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px">
    <button type="submit" class="btn btn-primary" style="padding:8px 18px">Search</button>
    <?php if($lq): ?><a href="?view=lines&fy=<?=e($fy)?>" class="btn btn-secondary" style="padding:8px 14px">Clear</a><?php endif; ?>
    <a href="?view=lines&fy=<?=e($fy)?>&lq=<?=urlencode($lq)?>&export=lines_csv" class="btn btn-secondary" style="background:#f0fdf4;color:#166534;border-color:#bbf7d0;padding:8px 14px">&#8595; Export Lines CSV</a>
  </form>
  <?php if(isset($_GET['export']) && $_GET['export']==='lines_csv'):
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="SD_Lines_Register_'.e($fy).'_'.date('Ymd').'.csv"');
    $out=fopen('php://output','w');
    fputcsv($out,['SD Memo No.','Memo Date','Status','Contractor','Line No.','Type','Description','Work Order No.','Work Order Date','Pass Order No.','Pass Order Date','Period','Amount','Amount Words','Office','Subdiv']);
    foreach($line_rows as $lr){
      fputcsv($out,[$lr['ao_number'],$lr['memo_date'],$lr['memo_status'],$lr['contractor_name'],$lr['line_no'],$lr['sd_type'],$lr['description'],$lr['work_order_no'],$lr['work_order_date']??'',$lr['pass_order_no'],$lr['pass_order_date']??'',$lr['period_of_completion'],$lr['amount'],$lr['amount_words'],$lr['office_name'],$lr['subdiv_code']]);
    }
    fclose($out);
    exit;
  endif; ?>
  <div style="font-size:12px;color:var(--text3);margin-bottom:6px"><?=count($line_rows)?> entries found</div>
  <?php if(empty($line_rows)): ?>
  <div class="empty"><div class="e-icon">📭</div><p>No SD/MD entries found.</p></div>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table class="data-table" style="font-size:12px">
    <thead>
      <tr>
        <th>SD Memo No.</th>
        <th>Date</th>
        <th>Status</th>
        <th>Contractor</th>
        <th>#</th>
        <th>Type</th>
        <th>Description</th>
        <th>Work Order No.</th>
        <th>WO Date</th>
        <th>Pass Order No.</th>
        <th>PO Date</th>
        <th>Period</th>
        <th style="text-align:right">Amount (Rs.)</th>
        <th>Print</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($line_rows as $lr):
      $row_bg = $lr['memo_status']==='disbursed' ? 'background:#fef2f2' : ($lr['memo_status']==='provisional'?'background:#eff6ff':'');
    ?>
    <tr style="<?=$row_bg?>">
      <td><strong style="font-family:'Courier New',monospace"><?=e($lr['ao_number'])?></strong></td>
      <td style="white-space:nowrap"><?=fmt_date($lr['memo_date'])?></td>
      <td><?=status_badge($lr['memo_status'])?></td>
      <td style="max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($lr['contractor_name'])?>"><?=e($lr['contractor_name'])?></td>
      <td style="text-align:center"><?=$lr['line_no']?></td>
      <td style="text-align:center;font-weight:700;color:#0f2344"><?=e($lr['sd_type'])?></td>
      <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($lr['description'])?>"><?=e($lr['description'])?></td>
      <td style="font-family:'Courier New',monospace;font-size:11px"><?=e($lr['work_order_no'])?:'-'?></td>
      <td style="white-space:nowrap;color:var(--text3)"><?=$lr['work_order_date']?fmt_date($lr['work_order_date']):'-'?></td>
      <td style="font-family:'Courier New',monospace;font-size:11px"><?=e($lr['pass_order_no'])?:'-'?></td>
      <td style="white-space:nowrap;color:var(--text3)"><?=$lr['pass_order_date']?fmt_date($lr['pass_order_date']):'-'?></td>
      <td style="color:var(--text3)"><?=e($lr['period_of_completion'])?:'-'?></td>
      <td style="text-align:right;font-weight:700"><?=fmt($lr['amount'])?></td>
      <td><a href="/jvvnl/print_sd_memo.php?id=<?=$lr['sd_memo_id']?>" target="_blank" class="btn-sm btn-sm-view">Print</a></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php endif; // end memos view ?>

<!-- Smart SQL Query Box (for reference / query editor) -->
<div class="card" style="margin-top:20px">
  <div class="card-title" style="display:flex;justify-content:space-between;align-items:center">
    <span>Smart SQL Query — Copy to Query Editor</span>
    <button onclick="copySql()" class="btn btn-secondary" style="padding:4px 12px;font-size:12px">Copy</button>
  </div>
  <pre id="smart-sql" style="background:#0f2344;color:#a5f3fc;padding:14px 16px;border-radius:6px;font-size:11px;overflow-x:auto;line-height:1.7;margin:0">SELECT
  sm.ao_number, sm.memo_date, sm.contractor_name,
  sm.work_order_no, sm.work_order_date, sm.period_of_completion,
  sm.pass_order_no, sm.pass_order_date,
  sm.contract_value, sm.total_amount, sm.amount_words,
  sm.payment_mode, sm.memo_status, sm.remarks,
  sm.office_name, sm.subdiv_code, sm.financial_year,
  sm.provisional_at, sm.disbursed_at, sm.disbursement_ref,
  u_create.name AS created_by_name,
  u_disb.name   AS disbursed_by_name,
  GROUP_CONCAT(
    CONCAT(sl.sd_type,': ',sl.description,' = Rs.',sl.amount)
    ORDER BY sl.line_no SEPARATOR ' | '
  ) AS sd_lines_summary
FROM sd_memos sm
LEFT JOIN users u_create ON sm.created_by   = u_create.id
LEFT JOIN users u_disb   ON sm.disbursed_by = u_disb.id
LEFT JOIN sd_memo_lines sl ON sl.sd_memo_id = sm.id
WHERE sm.financial_year = '<?= e($fy) ?>'
GROUP BY sm.id
ORDER BY sm.id DESC;</pre>
</div>

<script>
function copySql() {
  var text = document.getElementById('smart-sql').textContent;
  navigator.clipboard.writeText(text).then(function() {
    alert('SQL copied to clipboard! Paste it in Query Editor.');
  });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

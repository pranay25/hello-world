<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/functions.php';
$pdo=get_db();

// ── CSV EXPORT ────────────────────────────────────────────────────────────────
if(isset($_GET['export'])&&$_GET['export']==='csv'){
    $type=$_GET['type']??'all';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="jvvnl_report_'.$type.'_'.date('Ymd').'.csv"');
    header('Pragma: no-cache');
    $out=fopen('php://output','w');
    fputs($out,"\xEF\xBB\xBF"); // UTF-8 BOM for Excel

    if($type==='all'){
        fputcsv($out,['AO Number','Date','Office','Type','Purpose','Amount (Rs)','Payment Mode','Budget Head Code','Budget Head','Allotted','Available','Status','Prepared By','Ref No.','Disbursed At']);
        $rows=$pdo->query("SELECT ao_number,memo_date,office_name,office_type,purpose,amount,payment_mode,budget_head_code,budget_head_name,budget_allotted,budget_available,memo_status,prepared_by,disbursement_ref,disbursed_at FROM cash_memos ORDER BY created_at DESC")->fetchAll();
        foreach($rows as $r)fputcsv($out,array_values($r));
    }
    if($type==='budget'){
        fputcsv($out,['Budget Head Code','Budget Head Name','Allotted (Rs)','Disbursed (Rs)','Provisional (Rs)','Pending (Rs)','Balance (Rs)']);
        $bhs=$pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();
        foreach($bhs as $bh){
            $dis=get_budget_used($pdo,$bh['code'],null,['disbursed']);
            $pro=get_budget_used($pdo,$bh['code'],null,['provisional']);
            $pen=get_budget_used($pdo,$bh['code'],null,['pending']);
            $bal=floatval($bh['allotted'])-$dis-$pro;
            fputcsv($out,[$bh['code'],$bh['name'],$bh['allotted'],$dis,$pro,$pen,$bal]);
        }
    }
    if($type==='office'){
        fputcsv($out,['Subdivision Code','Office Name','Type','Total Memos','Total Amount (Rs)','Disbursed','Provisional','Pending']);
        $rows=$pdo->query("SELECT subdiv_code,office_name,office_type, COUNT(*) as cnt, SUM(amount) as total, SUM(CASE WHEN memo_status='disbursed' THEN amount ELSE 0 END) as dis, SUM(CASE WHEN memo_status='provisional' THEN amount ELSE 0 END) as pro, SUM(CASE WHEN memo_status='pending' THEN amount ELSE 0 END) as pen FROM cash_memos GROUP BY subdiv_code,office_name,office_type ORDER BY total DESC")->fetchAll();
        foreach($rows as $r)fputcsv($out,[$r['subdiv_code'],$r['office_name'],$r['office_type'],$r['cnt'],$r['total'],$r['dis'],$r['pro'],$r['pen']]);
    }
    if($type==='monthly'){
        fputcsv($out,['Month','Total Memos','Total Amount (Rs)','Disbursed','Provisional','Pending']);
        $rows=$pdo->query("SELECT DATE_FORMAT(memo_date,'%b %Y') as m, DATE_FORMAT(memo_date,'%Y-%m') as mk, COUNT(*) as cnt, SUM(amount) as total, SUM(CASE WHEN memo_status='disbursed' THEN amount ELSE 0 END) as dis, SUM(CASE WHEN memo_status='provisional' THEN amount ELSE 0 END) as pro, SUM(CASE WHEN memo_status='pending' THEN amount ELSE 0 END) as pen FROM cash_memos GROUP BY mk,m ORDER BY mk DESC")->fetchAll();
        foreach($rows as $r)fputcsv($out,[$r['m'],$r['cnt'],$r['total'],$r['dis'],$r['pro'],$r['pen']]);
    }
    if($type==='wim'){
        try{
            fputcsv($out,['WIM Number','Date','Office','Work Name','Sanction No','Amount (Rs)','Status','Prepared By','Budget Head','Created At']);
            $rows=$pdo->query("SELECT wim_number,wim_date,office_name,work_name,sanction_number,amount,wim_status,prepared_by,budget_head_name,created_at FROM wim_memos WHERE is_archived=0 ORDER BY created_at DESC")->fetchAll();
            foreach($rows as $r)fputcsv($out,[
                $r['wim_number'],$r['wim_date'],$r['office_name'],$r['work_name'],$r['sanction_number'],
                $r['amount'],$r['wim_status'],$r['prepared_by'],$r['budget_head_name'],$r['created_at']
            ]);
        }catch(PDOException $e){
            fputcsv($out,['Run migrate_wim.php first']);
        }
    }
    if($type==='contractor'){
        fputcsv($out,['id','System AO','Pass order AO','Work name','Work order No','Sanctioned','Contractor','GST','Invoice','Receipt reg','Subdiv code','Subdiv name','Work type','Liability','Memo date','G schedule amount',
            'IT pct','IT amt','SD pct','SD amt','ESIC pct','ESIC amt','EDLI pct','EDLI amt','PF pct','PF amt','GST pct','GST amt','GST TDS pct','GST TDS amt','Oth TDS pct','Oth TDS amt','Others pct','Others amt',
            'Gross','Gross calc mode','Net','Budget code','Budget name','Status','FY','Mode','Prepared by','Accountant/DA','Remarks','Created at']);
        try{
            $rows=$pdo->query("SELECT id,system_ao_number,pass_order_ao,work_name,work_order_no,sanctioned_amount,contractor_name,contractor_gst,invoice_no,receipt_register_no,subdiv_code,subdiv_name,work_type,liability_type,memo_date,claimed_billed_amount,income_tax_pct,income_tax_amount,security_deposit_pct,security_deposit_amount,esic_pct,esic_amount,edli_pct,edli_amount,pf_pct,pf_amount,gst_pct,gst_amount,gst_tds_pct,gst_tds_amount,other_tds_pct,other_tds_amount,others_pct,others_amount,gross_amount,gross_calc_mode,net_amount,budget_head_code,budget_head_name,memo_status,financial_year,payment_mode,prepared_by,accountant_name,remarks,created_at FROM contractor_payment_memos WHERE is_archived=0 ORDER BY created_at DESC")->fetchAll();
            foreach($rows as $r)fputcsv($out,array_values($r));
        }catch(PDOException $e){ fputcsv($out,['(Re-run migrate_v3.php for latest columns)']); }
    }
    fclose($out);exit;
}

// ── PDF PRINT EXPORT ──────────────────────────────────────────────────────────
if(isset($_GET['export'])&&$_GET['export']==='pdf'){
    $type=$_GET['type']??'all';
    // Render print-ready HTML
    $data=[];
    if($type==='all'){
        $data=$pdo->query("SELECT * FROM cash_memos ORDER BY created_at DESC")->fetchAll();
    }
    // Other types rendered below
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>JVVNL Report</title>
<style>
body{font-family:'Times New Roman',serif;font-size:10pt;color:#000}
h1{font-size:14pt;color:#0f2344;margin-bottom:4px}
h2{font-size:11pt;margin:12px 0 6px}
table{width:100%;border-collapse:collapse;font-size:9pt;margin-bottom:12px}
th{background:#e8edf8;padding:5px 7px;border:1px solid #999;font-weight:600;text-align:left}
td{padding:4px 7px;border:1px solid #bbb}
.header{text-align:center;border-bottom:2px solid #0f2344;padding-bottom:8px;margin-bottom:12px}
@media print{@page{size:A4 landscape;margin:10mm}}
</style>
</head><body>
<div class="header">
  <div style="font-size:8pt;color:#444">Jaipur Vidyut Vitran Nigam Limited (JVVNL)</div>
  <h1>AO Office, Jhalawar — Cash Memo Report</h1>
  <div style="font-size:9pt">Generated: <?=date('d M Y, h:i A')?> | FY 20<?=get_financial_year()?></div>
</div>
<?php
    if($type==='all'):
        $rows=$pdo->query("SELECT * FROM cash_memos ORDER BY created_at DESC")->fetchAll();
?>
<h2>All Cash Memos (<?=count($rows)?>)</h2>
<table><thead><tr><th>#</th><th>AO Number</th><th>Date</th><th>Office</th><th>Purpose</th><th>Amount (₹)</th><th>Mode</th><th>Status</th><th>Prepared By</th></tr></thead>
<tbody><?php $tot=0;foreach($rows as $i=>$r):$tot+=$r['amount'];?>
<tr><td><?=$i+1?></td><td><?=e($r['ao_number'])?></td><td><?=fmt_date($r['memo_date'])?></td><td><?=e($r['office_name'])?></td><td><?=e(substr($r['purpose'],0,50)).(strlen($r['purpose'])>50?'...':'')?></td><td style="text-align:right">₹<?=number_format($r['amount'],2)?></td><td><?=e($r['payment_mode'])?></td><td><?=e($r['memo_status'])?></td><td><?=e_person($r['prepared_by'])?></td></tr>
<?php endforeach;?>
<tr style="font-weight:700;background:#f5f8ff"><td colspan="5" style="text-align:right">Total (<?=count($rows)?>)</td><td style="text-align:right">₹<?=number_format($tot,2)?></td><td colspan="3"></td></tr>
</tbody></table>
<?php endif; ?>
<?php
    if($type==='budget'):
        $bhs=$pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();
?>
<h2>Budget Head Utilisation</h2>
<table><thead><tr><th>Code</th><th>Budget Head</th><th>Allotted (₹)</th><th>Disbursed (₹)</th><th>Provisional (₹)</th><th>Balance (₹)</th></tr></thead>
<tbody><?php foreach($bhs as $bh):
$dis=get_budget_used($pdo,$bh['code'],null,['disbursed']);
$pro=get_budget_used($pdo,$bh['code'],null,['provisional']);
$bal=floatval($bh['allotted'])-$dis-$pro;
?><tr><td style="font-family:monospace"><?=e($bh['code'])?></td><td><?=e($bh['name'])?></td><td style="text-align:right">₹<?=number_format($bh['allotted'],2)?></td><td style="text-align:right">₹<?=number_format($dis,2)?></td><td style="text-align:right">₹<?=number_format($pro,2)?></td><td style="text-align:right;font-weight:700;color:<?=$bal<0?'#dc2626':'#166534'?>">₹<?=number_format($bal,2)?></td></tr>
<?php endforeach;?></tbody></table>
<?php endif; ?>
<script>window.onload=function(){window.print();}</script>
</body></html>
<?php exit; } // end PDF export

// ── NORMAL PAGE ───────────────────────────────────────────────────────────────
$by_office=$pdo->query("SELECT subdiv_code,office_name,office_type,COUNT(*) as cnt,COALESCE(SUM(amount),0) as total, SUM(CASE WHEN memo_status='disbursed' THEN amount ELSE 0 END) as dis, SUM(CASE WHEN memo_status='provisional' THEN amount ELSE 0 END) as pro FROM cash_memos GROUP BY subdiv_code,office_name,office_type ORDER BY total DESC")->fetchAll();
$by_month=$pdo->query("SELECT DATE_FORMAT(memo_date,'%b %Y') as ml,DATE_FORMAT(memo_date,'%Y-%m') as mk,COUNT(*) as cnt,COALESCE(SUM(amount),0) as total FROM cash_memos GROUP BY mk,ml ORDER BY mk DESC")->fetchAll();
$by_bh=$pdo->query("SELECT budget_head_code,budget_head_name,COUNT(*) as cnt,COALESCE(SUM(amount),0) as total,SUM(CASE WHEN memo_status='disbursed' THEN amount ELSE 0 END) as dis FROM cash_memos GROUP BY budget_head_code,budget_head_name ORDER BY total DESC")->fetchAll();
$by_mode=$pdo->query("SELECT payment_mode,COUNT(*) as cnt,COALESCE(SUM(amount),0) as total FROM cash_memos GROUP BY payment_mode ORDER BY total DESC")->fetchAll();
$by_status=$pdo->query("SELECT memo_status,COUNT(*) as cnt,COALESCE(SUM(amount),0) as total FROM cash_memos GROUP BY memo_status")->fetchAll();
$grand=$pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_memos")->fetchColumn();

require_once __DIR__.'/includes/header.php';
?>
<div class="topbar">
  <div><h1>📈 Reports &amp; Insights</h1><p>Grand Total: <?=fmt($grand)?></p></div>
  <div class="topbar-right no-print">
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <!-- CSV exports -->
      <div style="position:relative">
        <button class="btn btn-secondary" onclick="document.getElementById('csv-menu').style.display=document.getElementById('csv-menu').style.display==='none'?'block':'none'"
          style="padding:9px 16px;font-size:13px">⬇ Export CSV ▾</button>
        <div id="csv-menu" style="display:none;position:absolute;right:0;top:100%;background:#fff;border:1px solid var(--border);border-radius:8px;box-shadow:var(--shl);min-width:180px;z-index:50;margin-top:4px">
          <?php foreach(['all'=>'All Memos','budget'=>'Budget Report','office'=>'Office-wise','monthly'=>'Monthly Summary','contractor'=>'Contractor memos (incl. OSL col.)','wim'=>'WIM Register'] as $t=>$label): ?>
          <a href="?export=csv&type=<?=$t?>" style="display:block;padding:10px 16px;font-size:13px;color:var(--text);border-bottom:1px solid var(--border)" onmouseenter="this.style.background='#f5f8ff'" onmouseleave="this.style.background=''">📄 <?=$label?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <!-- PDF exports -->
      <div style="position:relative">
        <button class="btn btn-secondary" onclick="document.getElementById('pdf-menu').style.display=document.getElementById('pdf-menu').style.display==='none'?'block':'none'"
          style="padding:9px 16px;font-size:13px">🖨️ Print/PDF ▾</button>
        <div id="pdf-menu" style="display:none;position:absolute;right:0;top:100%;background:#fff;border:1px solid var(--border);border-radius:8px;box-shadow:var(--shl);min-width:180px;z-index:50;margin-top:4px">
          <?php foreach(['all'=>'All Memos','budget'=>'Budget Report'] as $t=>$label): ?>
          <a href="?export=pdf&type=<?=$t?>" target="_blank" style="display:block;padding:10px 16px;font-size:13px;color:var(--text);border-bottom:1px solid var(--border)" onmouseenter="this.style.background='#f5f8ff'" onmouseleave="this.style.background=''">🖨️ <?=$label?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Status Summary -->
<div class="stats-grid">
  <?php
  $status_map=['pending'=>['⏳','var(--warn)'],'provisional'=>['🔵','#1d4ed8'],'disbursed'=>['✅','var(--ok)']];
  foreach($status_map as $st=>[$icon,$col]):
    $row=array_values(array_filter($by_status,fn($r)=>$r['memo_status']===$st))[0]??['cnt'=>0,'total'=>0];
  ?>
  <div class="stat-card" data-icon="<?=$icon?>">
    <div class="stat-label"><?=ucfirst($st)?></div>
    <div class="stat-value" style="color:<?=$col?>"><?=$row['cnt']?></div>
    <div class="stat-sub"><?=fmt($row['total'])?></div>
  </div>
  <?php endforeach; ?>
  <div class="stat-card" data-icon="📊">
    <div class="stat-label">Grand Total</div>
    <div class="stat-value"><?=fmt_lakh($grand)?></div>
    <div class="stat-sub">All memos</div>
  </div>
</div>

<div class="grid-2">
  <!-- Office wise -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">📍 Office-wise Summary</span>
      <a href="?export=csv&type=office" class="btn-sm btn-sm-print">⬇ CSV</a>
    </div>
    <div class="table-wrap">
      <table><thead><tr><th>#</th><th>Office</th><th>Memos</th><th>Total</th><th>Disbursed</th></tr></thead>
      <tbody>
      <?php foreach($by_office as $i=>$r): ?>
      <tr>
        <td class="text-sm"><?=$i+1?></td>
        <td><div class="fw-bold" style="font-size:13px"><?=e($r['office_name'])?></div><div class="text-sm"><?=e($r['office_type'])?></div></td>
        <td class="text-center fw-bold"><?=$r['cnt']?></td>
        <td class="fw-bold text-navy"><?=fmt($r['total'])?></td>
        <td style="color:var(--ok);font-weight:600"><?=fmt($r['dis'])?></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>

  <!-- Month wise -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">📅 Month-wise Summary</span>
      <a href="?export=csv&type=monthly" class="btn-sm btn-sm-print">⬇ CSV</a>
    </div>
    <div class="table-wrap">
      <table><thead><tr><th>Month</th><th>Memos</th><th>Total Amount</th><th>Avg</th></tr></thead>
      <tbody>
      <?php foreach($by_month as $r): ?>
      <tr>
        <td class="fw-bold"><?=e($r['ml'])?></td>
        <td class="text-center"><?=$r['cnt']?></td>
        <td class="fw-bold text-navy"><?=fmt($r['total'])?></td>
        <td class="text-sm"><?=fmt($r['cnt']>0?$r['total']/$r['cnt']:0)?></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>
</div>

<div class="grid-2">
  <!-- Budget head wise -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">💰 Budget Head-wise</span>
      <a href="?export=csv&type=budget" class="btn-sm btn-sm-print">⬇ CSV</a>
    </div>
    <div class="table-wrap">
      <table><thead><tr><th>Budget Head</th><th>Memos</th><th>Total</th><th>Disbursed</th></tr></thead>
      <tbody>
      <?php foreach($by_bh as $r): ?>
      <tr>
        <td><div style="font-size:12px;font-weight:500"><?=e($r['budget_head_name'])?></div>
          <div style="font-family:'Courier New',monospace;font-size:10px;color:var(--text3)"><?=e($r['budget_head_code'])?></div></td>
        <td class="text-center"><?=$r['cnt']?></td>
        <td class="fw-bold text-navy"><?=fmt($r['total'])?></td>
        <td style="color:var(--ok);font-weight:600"><?=fmt($r['dis'])?></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>

  <!-- Payment mode -->
  <div class="card">
    <div class="card-header"><span class="card-title">💳 Payment Mode</span></div>
    <div class="card-body">
      <?php
      $mode_colors=['Cash'=>'#16a34a','Cheque'=>'#3b82f6','RTGS/NEFT'=>'#8b5cf6'];
      foreach($by_mode as $r):
        $pct=$grand>0?round(($r['total']/$grand)*100):0;
      ?>
      <div style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;margin-bottom:5px">
          <span style="font-weight:600;font-size:13px"><?=e($r['payment_mode'])?></span>
          <span class="text-sm"><?=$r['cnt']?> memos — <?=fmt($r['total'])?> (<?=$pct?>%)</span>
        </div>
        <div class="bar-wrap"><div class="bar" style="width:<?=$pct?>%;background:<?=$mode_colors[$r['payment_mode']]??'#64748b'?>"></div></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php
$wim_by_office = [];
$wim_reports_ok = false;
try {
    $wim_by_office = $pdo->query("SELECT office_name,
        COUNT(*) as cnt,
        SUM(CASE WHEN wim_status='pending' THEN 1 ELSE 0 END) as pend_cnt,
        SUM(CASE WHEN wim_status='approved' THEN 1 ELSE 0 END) as appro_cnt,
        SUM(CASE WHEN wim_status='issued' THEN 1 ELSE 0 END) as issued_cnt,
        SUM(CASE WHEN wim_status='rejected' THEN 1 ELSE 0 END) as rej_cnt,
        COALESCE(SUM(amount),0) as total
        FROM wim_memos WHERE is_archived=0
        GROUP BY office_name ORDER BY total DESC")->fetchAll();
    $wim_reports_ok = true;
} catch (PDOException $e) {
}
?>

<?php if ($wim_reports_ok): ?>
<div class="card" style="margin-top:20px">
  <div class="card-header">
    <span class="card-title">📐 WIM — Office-wise Summary</span>
    <a href="?export=csv&type=wim" class="btn btn-secondary btn-sm">⬇ CSV</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Office</th><th>Total WIMs</th><th>Pending</th><th>Approved</th><th>Issued</th><th>Rejected</th><th>Total Value</th></tr></thead>
      <tbody>
      <?php foreach ($wim_by_office as $r): ?>
      <tr>
        <td class="fw-bold"><?= e($r['office_name']) ?></td>
        <td class="text-center"><?= (int)$r['cnt'] ?></td>
        <td style="color:var(--warn)"><?= (int)$r['pend_cnt'] ?></td>
        <td style="color:#1d4ed8"><?= (int)$r['appro_cnt'] ?></td>
        <td style="color:var(--ok)"><?= (int)$r['issued_cnt'] ?></td>
        <td style="color:var(--err)"><?= (int)$r['rej_cnt'] ?></td>
        <td class="fw-bold text-navy"><?= fmt($r['total']) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<script>
// Close dropdowns on outside click
document.addEventListener('click',function(e){
  if(!e.target.closest('.topbar-right')) {
    document.getElementById('csv-menu').style.display='none';
    document.getElementById('pdf-menu').style.display='none';
  }
});
</script>
<?php require_once __DIR__.'/includes/footer.php'; ?>

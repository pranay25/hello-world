<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/functions.php';
$pdo=get_db();
$id=intval($_GET['id']??0);
$new=isset($_GET['new']);
if(!$id){header('Location: /jvvnl/memo_list.php');exit;}
$stmt=$pdo->prepare("SELECT cm.*,u.name as creator_name,u.designation as creator_desig,
  cu.name as cashier_name FROM cash_memos cm
  LEFT JOIN users u ON cm.created_by=u.id
  LEFT JOIN users cu ON cm.disbursed_by=cu.id
  WHERE cm.id=?");
$stmt->execute([$id]);
$m=$stmt->fetch();
if(!$m){header('Location: /jvvnl/memo_list.php');exit;}

$budget_lines = [];
try {
  $line_stmt = $pdo->prepare("SELECT * FROM memo_budget_lines WHERE memo_id=? ORDER BY line_no ASC, id ASC");
  $line_stmt->execute([$id]);
  $budget_lines = $line_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $budget_lines = [];
}
if (!$budget_lines) {
  $budget_lines = [[
    'budget_head_name' => $m['budget_head_name'],
    'budget_head_code' => $m['budget_head_code'],
    'amount' => $m['amount'],
    'budget_allotted' => $m['budget_allotted'],
    'budget_available' => $m['budget_available'],
  ]];
}

// Live budget recalculation — always show current balance not frozen snapshot
foreach ($budget_lines as &$bl) {
  $bh_code = $bl['budget_head_code'] ?? null;
  $subdiv  = $m['subdiv_code'] ?? null;
  if ($bh_code) {
    $bl['budget_available'] = get_budget_available($pdo, $bh_code, $subdiv, $id);
  }
}
unset($bl);
$m['budget_available'] = $budget_lines[0]['budget_available'] ?? $m['budget_available'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Memo for Payment — <?=e($m['ao_number'])?></title>
<link rel="stylesheet" href="/jvvnl/assets/style.css">
<style>
.print-bg{background:#e8ecf0;min-height:100vh;padding:20px;display:flex;flex-direction:column;align-items:center}
.ptoolbar{width:210mm;max-width:100%;background:#0f2344;border-radius:10px 10px 0 0;padding:12px 18px;display:flex;gap:12px;align-items:center}
.ptoolbar span{color:rgba(255,255,255,.5);font-size:12px;margin-left:auto}
.memo-a4{width:210mm;max-width:100%;background:#fff;padding:13mm 17mm 15mm;box-shadow:0 4px 24px rgba(0,0,0,.2);font-family:'Times New Roman',Times,serif;font-size:11.5pt;color:#111;line-height:1.5}
.mh{text-align:center;border-bottom:2.5px double #0f2344;padding-bottom:11px;margin-bottom:13px}
.mh .d1{font-size:8.5pt;color:#444;letter-spacing:1.2px;text-transform:uppercase}
.mh .d2{font-size:19pt;font-weight:700;color:#0f2344;margin:5px 0}
.mh .d3{font-size:9.5pt;color:#333}
.mtitle{text-align:center;font-size:14pt;font-weight:700;color:#0f2344;letter-spacing:2.5px;text-decoration:underline;text-underline-offset:4px;margin:13px 0}
.mref{display:flex;justify-content:space-between;font-size:10pt;margin-bottom:15px}
.mfields{width:100%;border-collapse:collapse;font-size:10.5pt;margin:10px 0}
.mfields td{padding:7px 10px;border:1px solid #aaa;vertical-align:top}
.mfields .fl{width:38%;font-weight:600;background:#f0f3fa;white-space:nowrap}
.amt-box{border:2px solid #0f2344;border-radius:4px;padding:10px 14px;margin:13px 0}
.amt-num{font-size:17pt;font-weight:700;color:#0f2344}
.amt-word{font-size:10.5pt;font-style:italic;color:#333;margin-top:4px}
.bsec{border:1px solid #bbb;border-radius:4px;padding:11px 13px;margin:13px 0;font-size:10pt}
.bsec h3{font-size:10.5pt;font-weight:700;color:#0f2344;margin-bottom:9px;border-bottom:1px solid #ddd;padding-bottom:5px}
.bgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
.bbal{margin-top:9px;padding-top:7px;border-top:1px dashed #ccc;display:flex;gap:40px;font-size:10pt}
.ssec{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:30px;font-size:10pt}
.sbox{text-align:center}
.sline{border-bottom:1.5px solid #444;height:44px;margin-bottom:7px}
.mfoot{margin-top:18px;border-top:1px solid #ccc;padding-top:8px;font-size:8pt;color:#999;text-align:center}
.status-stamp{display:inline-block;border:2px solid;border-radius:4px;padding:3px 10px;font-size:11pt;font-weight:700;letter-spacing:1px;text-transform:uppercase;margin-left:12px;vertical-align:middle}
.stamp-disbursed{color:#166534;border-color:#166534}
.stamp-provisional{color:#1d4ed8;border-color:#1d4ed8}
.stamp-pending{color:#92400e;border-color:#d97706}
@media print{
  .print-bg{background:#fff;padding:0}
  .ptoolbar{display:none}
  .memo-a4{box-shadow:none;width:100%;padding:0}
  @page{size:A4;margin:13mm 17mm}
}
</style>
</head>
<body>
<div class="print-bg">
  <div class="ptoolbar">
    <button onclick="savePDF()" class="btn btn-secondary" style="padding:8px 18px;font-size:13px">💾 Save as PDF</button>
    <button onclick="window.print()" class="btn btn-gold" style="padding:8px 18px;font-size:13px">🖨️ Print Memo</button>
    <?php if($new): ?>
    <a href="/jvvnl/new_memo.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2)">+ Next Memo</a>
    <?php endif; ?>
    <a href="/jvvnl/memo_list.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.08);color:rgba(255,255,255,.7);border-color:rgba(255,255,255,.15)">← Back to List</a>
    <span><?=e($m['ao_number'])?> | <?=ucfirst($m['memo_status']??'pending')?></span>
  </div>

  <div class="memo-a4">
    <!-- Header -->
    <div class="mh">
      <div class="d1">Jaipur Vidyut Vitran Nigam Limited (JVVNL)</div>
      <div class="d2">AO Office, Jhalawar</div>
      <div class="d3">Jaipur Vidyut Vitran Nigam Limited — Jhalawar Circle, Rajasthan</div>
    </div>

    <div class="mtitle">MEMO FOR PAYMENT / ADVANCE REQUISITION</div>

    <div class="mref">
      <div><strong>AO No.:</strong> &nbsp;<?=e($m['ao_number'])?>
        <span class="status-stamp stamp-<?=e($m['memo_status']??'pending')?>"><?=e($m['memo_status']??'PENDING')?></span>
      </div>
      <div><strong>Date:</strong> &nbsp;<?=fmt_date($m['memo_date'])?></div>
    </div>

    <table class="mfields">
      <tr><td class="fl">1. AO Number</td><td style="font-family:'Courier New',monospace;font-weight:700"><?=e($m['ao_number'])?></td></tr>
      <tr><td class="fl">2. Name of Office / Sub-division</td><td><strong><?=e($m['office_name'])?></strong> <span style="color:#555;font-size:9.5pt">(<?=e($m['office_type'])?>)</span></td></tr>
      <tr><td class="fl">3. Purpose for which<br>amount is required</td><td><?=nl2br(e($m['purpose']))?></td></tr>
      <?php if(!empty($m['pass_order_no']) || !empty($m['pass_order_date'])): ?>
      <tr>
        <td class="fl">Pass Order No. &amp; Date</td>
        <td>
          <?php if(!empty($m['pass_order_no'])): ?><strong><?=e($m['pass_order_no'])?></strong><?php endif; ?>
          <?php if(!empty($m['pass_order_date'])): ?>&nbsp; dated &nbsp;<strong><?=fmt_date($m['pass_order_date'])?></strong><?php endif; ?>
        </td>
      </tr>
      <?php endif; ?>
      <tr><td class="fl">4. Payment Mode</td><td><strong><?=e($m['payment_mode'])?></strong>
        <?php if($m['payment_mode']==='Cheque' && ($m['cheque_number']||$m['bank_name'])): ?>
        <div style="font-size:9pt;color:#555;margin-top:4px">
          <?php if($m['cheque_number']): ?>Cheque No: <strong><?=e($m['cheque_number'])?></strong>&nbsp;<?php endif; ?>
          <?php if($m['cheque_date']): ?>| Date: <?=fmt_date($m['cheque_date'])?>&nbsp;<?php endif; ?>
          <?php if($m['bank_name']): ?>| Bank: <?=e($m['bank_name'])?><?php if($m['branch_name']): ?>, <?=e($m['branch_name'])?><?php endif; ?><?php endif; ?>
        </div>
        <?php elseif($m['payment_mode']==='RTGS/NEFT' && ($m['utr_number']||$m['account_number'])): ?>
        <div style="font-size:9pt;color:#555;margin-top:4px">
          <?php if($m['utr_number']): ?>UTR No: <strong><?=e($m['utr_number'])?></strong>&nbsp;<?php endif; ?>
          <?php if($m['account_number']): ?>| A/C: <?=e($m['account_number'])?>&nbsp;<?php endif; ?>
          <?php if($m['ifsc_code']): ?>| IFSC: <?=e($m['ifsc_code'])?>&nbsp;<?php endif; ?>
          <?php if($m['bank_name']): ?>| Bank: <?=e($m['bank_name'])?><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if($m['disbursement_ref']): ?>
        &nbsp;— Ref: <strong><?=e($m['disbursement_ref'])?></strong>
        <?php endif; ?>
      </td></tr>
      <?php if($m['payment_ref']): ?>
      <tr><td class="fl">Payment Narration</td><td><?=e($m['payment_ref'])?></td></tr>
      <?php endif; ?>
      <?php if($m['remarks']): ?>
      <tr><td class="fl">Remarks</td><td><?=e($m['remarks'])?></td></tr>
      <?php endif; ?>
    </table>

    <div class="amt-box">
      <div style="font-size:9pt;color:#555;margin-bottom:4px;font-weight:600">AMOUNT REQUIRED (₹):</div>
      <div class="amt-num">₹ <?=number_format(floatval($m['amount']),2,'.',',')?> /–</div>
      <div class="amt-word">(<?=e($m['amount_words'])?>)</div>
    </div>

    <div class="bsec">
      <h3>5. Budget Details</h3>
      <?php if(count($budget_lines)===1): ?>
        <div class="bgrid">
          <div><div style="font-size:8.5pt;color:#666">Budget Head Name</div><div style="font-weight:600;margin-top:2px"><?=e($budget_lines[0]['budget_head_name'])?></div></div>
          <div><div style="font-size:8.5pt;color:#666">Budget Head Code</div><div style="font-family:'Courier New',monospace;font-size:10pt;font-weight:600;margin-top:2px"><?=e($budget_lines[0]['budget_head_code'])?></div></div>
          <div><div style="font-size:8.5pt;color:#666">Budget Allotted</div><div style="font-weight:600;margin-top:2px"><?=fmt($budget_lines[0]['budget_allotted'])?></div></div>
        </div>
        <div class="bbal">
          <div><span style="color:#666">Budget Available (live): </span><strong><?=fmt($budget_lines[0]['budget_available'])?></strong></div>
          <div><span style="color:#666">Balance after this memo: </span><strong><?=fmt(floatval($budget_lines[0]['budget_available'])-floatval($budget_lines[0]['amount']))?></strong></div>
        </div>
      <?php else: ?>
        <table class="mfields" style="margin-top:6px">
          <thead>
            <tr>
              <td class="fl" style="width:45%">Budget Head</td>
              <td class="fl" style="width:20%">Line Amount</td>
              <td class="fl" style="width:17%">Available</td>
              <td class="fl" style="width:18%">Balance After</td>
            </tr>
          </thead>
          <tbody>
            <?php foreach($budget_lines as $ln): ?>
            <tr>
              <td>
                <div style="font-weight:600"><?=e($ln['budget_head_name'])?></div>
                <div style="font-family:'Courier New',monospace;font-size:9pt;color:#555"><?=e($ln['budget_head_code'])?></div>
              </td>
              <td><strong><?=fmt($ln['amount'])?></strong></td>
              <td><?=fmt($ln['budget_available'])?></td>
              <td><strong><?=fmt(floatval($ln['budget_available'])-floatval($ln['amount']))?></strong></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div class="ssec">
      <div class="sbox">
        <div class="sline"></div>
        <div style="font-weight:700">6. Prepared By</div>
        <div style="margin-top:4px"><?=e_person($m['prepared_by'])?></div>
        <div style="font-size:9pt;color:#555;margin-top:2px">Designation &amp; Office Stamp</div>
      </div>
      <div class="sbox">
        <div class="sline"></div>
        <div style="font-weight:700">7. Accounts Officer (AO)</div>
        <div style="margin-top:4px">AO Office, Jhalawar</div>
        <div style="font-size:9pt;color:#555;margin-top:2px">JVVNL, Rajasthan</div>
      </div>
    </div>

    <?php if($m['memo_status']==='disbursed'): ?>
    <div style="margin-top:16px;border:1px solid #bbf7d0;background:#f0fdf4;border-radius:4px;padding:9px 13px;font-size:10pt">
      <strong style="color:#166534">✅ DISBURSED</strong> &nbsp;—&nbsp;
      <?=fmt_datetime($m['disbursed_at'])?> by <?=e_person($m['cashier_name']??'Cashier')?> &nbsp;|&nbsp; Ref: <?=e($m['disbursement_ref'])?>
    </div>
    <?php elseif($m['memo_status']==='provisional'): ?>
    <div style="margin-top:16px;border:1px solid #bfdbfe;background:#eff6ff;border-radius:4px;padding:9px 13px;font-size:10pt">
      <strong style="color:#1d4ed8">🔵 PROVISIONAL DEBIT</strong> &nbsp;—&nbsp; <?=fmt_datetime($m['provisional_at'])?>
    </div>
    <?php endif; ?>

    <?php if(!empty($m['edited_at'])): ?>
    <div style="margin-top:12px;border:1px solid #fde68a;background:#fffbeb;border-radius:4px;padding:8px 12px;font-size:9.5pt;color:#92400e">
      ✏️ <strong>Edited:</strong> <?=fmt_datetime($m['edited_at'])?> by <?php
        $ed=$pdo->prepare("SELECT name FROM users WHERE id=?"); $ed->execute([$m['edited_by']]); $edname=$ed->fetchColumn();
        echo e_person($edname ?: 'Unknown');
      ?>
    </div>
    <?php endif; ?>
    <div class="mfoot">
      Generated: <?=date('d M Y, h:i A')?> | By: <?=e_person($m['creator_name']??$_SESSION['user_name'])?> (<?=e($m['creator_desig']??'')?>) | JVVNL Memo for Payment System | AO Office Jhalawar
    </div>
  </div>
</div>

<script>
function savePDF(){
  var orig=document.title;
  document.title='CashMemo_'+'<?=str_replace("/","_",e($m["ao_number"]))?>';
  window.print();
  setTimeout(function(){document.title=orig;},1000);
}
</script>
</body>
</html>

<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo = get_db();
$id  = intval($_GET['id'] ?? 0);
$new = isset($_GET['new']);
if (!$id) { header('Location: /jvvnl/sd_memo_list.php'); exit; }

$stmt = $pdo->prepare("SELECT sm.*, u.name as creator_name, u.designation as creator_desig
    FROM sd_memos sm
    LEFT JOIN users u ON sm.created_by = u.id
    WHERE sm.id = ?");
$stmt->execute([$id]);
$m = $stmt->fetch();
if (!$m) { header('Location: /jvvnl/sd_memo_list.php'); exit; }

// Load SD lines
$lines = $pdo->prepare("SELECT * FROM sd_memo_lines WHERE sd_memo_id = ? ORDER BY line_no ASC");
$lines->execute([$id]);
$sd_lines = $lines->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>SD/MD Memo — <?= e($m['ao_number']) ?></title>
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
/* SD lines table */
.sdtable{width:100%;border-collapse:collapse;font-size:10.5pt;margin:10px 0}
.sdtable th{padding:8px 10px;border:1px solid #aaa;background:#f0f3fa;font-weight:700;text-align:left}
.sdtable td{padding:8px 10px;border:1px solid #aaa;vertical-align:top}
.sdtable .amt-col{text-align:right;white-space:nowrap}
.sdtable .words-col{font-style:italic;font-size:9.5pt;color:#444}
.net-row td{background:#0f2344;color:#fff;font-weight:700;font-size:12pt}
/* Amount box for net total */
.amt-box{border:2.5px solid #0f2344;border-radius:4px;padding:10px 14px;margin:13px 0}
.amt-num{font-size:17pt;font-weight:700;color:#0f2344}
.amt-word{font-size:10.5pt;font-style:italic;color:#333;margin-top:4px}
/* Signature section — 3 columns for SD memo */
.ssec{display:grid;grid-template-columns:1fr 1fr 1fr;gap:30px;margin-top:35px;font-size:10pt}
.sbox{text-align:center}
.sline{border-bottom:1.5px solid #444;height:44px;margin-bottom:7px}
.mfoot{margin-top:18px;border-top:1px solid #ccc;padding-top:8px;font-size:8pt;color:#999;text-align:center}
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
    <button onclick="savePDF()" class="btn btn-secondary" style="padding:8px 18px;font-size:13px">&#128190; Save as PDF</button>
    <button onclick="window.print()" class="btn btn-gold" style="padding:8px 18px;font-size:13px">&#128424; Print Memo</button>
    <?php if ($new): ?>
    <a href="/jvvnl/new_sd_memo.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2)">+ Next SD Memo</a>
    <?php endif; ?>
    <a href="/jvvnl/sd_memo_list.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.08);color:rgba(255,255,255,.7);border-color:rgba(255,255,255,.15)">&#8592; Back to List</a>
    <span><?= e($m['ao_number']) ?></span>
  </div>

  <div class="memo-a4">

    <!-- Header -->
    <div class="mh">
      <div class="d1">Jaipur Vidyut Vitran Nigam Limited (JVVNL)</div>
      <div class="d2">AO Office, Jhalawar</div>
      <div class="d3">Jaipur Vidyut Vitran Nigam Limited — Jhalawar Circle, Rajasthan</div>
    </div>

    <div class="mtitle">SD / MD PAYMENT MEMO</div>

    <div class="mref">
      <div><strong>SD Memo No.:</strong> &nbsp;<?= e($m['ao_number']) ?></div>
      <div><strong>Date:</strong> &nbsp;<?= fmt_date($m['memo_date']) ?></div>
    </div>

    <!-- Main fields -->
    <table class="mfields">
      <tr>
        <td class="fl">1. Name of Office / Sub-division</td>
        <td><strong><?= e($m['office_name']) ?></strong> <span style="color:#555;font-size:9.5pt">(<?= e($m['office_type']) ?>)</span></td>
      </tr>
      <tr>
        <td class="fl">2. Name of Contractor</td>
        <td><strong><?= e($m['contractor_name']) ?></strong></td>
      </tr>
      <?php if ($m['contract_value'] > 0): ?>
      <tr>
        <td class="fl">3. Contract Value</td>
        <td><strong><?= fmt($m['contract_value']) ?></strong>
          <span style="font-style:italic;font-size:9.5pt;color:#444;margin-left:8px">(<?= e(number_to_words($m['contract_value'])) ?>)</span>
        </td>
      </tr>
      <?php endif; ?>
      <tr>
        <td class="fl">4. Work Order No. &amp; Date</td>
        <td>
          <strong><?= e($m['work_order_no']) ?></strong>
          <?php if ($m['work_order_date']): ?>&nbsp; dated &nbsp;<strong><?= fmt_date($m['work_order_date']) ?></strong><?php endif; ?>
        </td>
      </tr>
      <?php if ($m['period_of_completion']): ?>
      <tr>
        <td class="fl">5. Period of Completion</td>
        <td><?= e($m['period_of_completion']) ?></td>
      </tr>
      <?php endif; ?>
      <?php if ($m['pass_order_no'] || $m['pass_order_date']): ?>
      <tr>
        <td class="fl">6. Pass Order Register No. &amp; Date</td>
        <td>
          <?php if ($m['pass_order_no']): ?><strong><?= e($m['pass_order_no']) ?></strong><?php endif; ?>
          <?php if ($m['pass_order_date']): ?>&nbsp; dated &nbsp;<strong><?= fmt_date($m['pass_order_date']) ?></strong><?php endif; ?>
        </td>
      </tr>
      <?php endif; ?>
      <tr>
        <td class="fl">7. Payment Mode</td>
        <td><strong><?= e($m['payment_mode']) ?></strong></td>
      </tr>
      <?php if ($m['remarks']): ?>
      <tr>
        <td class="fl">Remarks</td>
        <td><?= e($m['remarks']) ?></td>
      </tr>
      <?php endif; ?>
    </table>

    <!-- SD/MD Line Items -->
    <div style="margin:16px 0 6px;font-weight:700;font-size:11pt;color:#0f2344;border-bottom:1.5px solid #0f2344;padding-bottom:4px">
      8. SD / MD Amount Details
    </div>

    <table class="sdtable">
      <thead>
        <tr>
          <th style="width:28px">S.No.</th>
          <th style="width:44px">Type</th>
          <th>Description</th>
          <th style="width:105px">Work Order No. &amp; Date</th>
          <th style="width:105px">Pass Order No. &amp; Date</th>
          <th style="width:70px">Period</th>
          <th style="width:55px;text-align:center">Rate %</th>
          <th style="width:100px" class="amt-col">Calculated (Rs.)</th>
          <th style="width:100px" class="amt-col">Collected (Rs.)</th>
          <th style="width:115px" class="amt-col">Payable (Rs.)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sd_lines as $i => $ln): ?>
        <tr>
          <td style="text-align:center"><?= $i + 1 ?></td>
          <td style="text-align:center;font-weight:700;color:#0f2344"><?= e($ln['sd_type']) ?></td>
          <td>
            <strong><?= e($ln['description']) ?></strong>
            <div class="words-col" style="margin-top:2px">(<?= e($ln['amount_words']) ?>)</div>
          </td>
          <td style="font-size:9pt">
            <?php if(!empty($ln['work_order_no'])): ?>
            <strong><?= e($ln['work_order_no']) ?></strong>
            <?php if(!empty($ln['work_order_date'])): ?><br><span style="color:#555">dt. <?= fmt_date($ln['work_order_date']) ?></span><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="font-size:9pt">
            <?php if(!empty($ln['pass_order_no'])): ?>
            <strong><?= e($ln['pass_order_no']) ?></strong>
            <?php if(!empty($ln['pass_order_date'])): ?><br><span style="color:#555">dt. <?= fmt_date($ln['pass_order_date']) ?></span><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="font-size:9pt;color:#555;text-align:center"><?= e($ln['period_of_completion']??'—') ?></td>
          <td style="text-align:center;font-weight:700;color:#3730a3">
            <?= $ln['sd_percentage'] > 0 ? e($ln['sd_percentage']).'%' : '—' ?>
          </td>
          <td class="amt-col" style="font-size:9.5pt;color:#555">
            <?= $ln['calculated_amount'] > 0 ? 'Rs. '.number_format(floatval($ln['calculated_amount']),2) : '—' ?>
          </td>
          <td class="amt-col" style="font-size:9.5pt;color:#166534">
            <?= $ln['actually_collected'] > 0 ? 'Rs. '.number_format(floatval($ln['actually_collected']),2) : '—' ?>
          </td>
          <td class="amt-col">
            <strong>Rs. <?= number_format(floatval($ln['amount']), 2) ?></strong>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="net-row">
          <td colspan="9" style="text-align:right;padding:10px;border:1px solid #0f2344;letter-spacing:1px">
            NET TOTAL PAYABLE
          </td>
          <td class="amt-col" style="padding:10px;border:1px solid #0f2344;font-size:13pt">
            Rs. <?= number_format(floatval($m['total_amount']), 2) ?>
          </td>
        </tr>
      </tfoot>
    </table>

    <!-- Net Amount Box (highlighted) -->
    <div class="amt-box">
      <div style="font-size:9pt;color:#555;margin-bottom:4px;font-weight:600;text-transform:uppercase">Net Amount Payable (Rs.):</div>
      <div class="amt-num">Rs. <?= number_format(floatval($m['total_amount']), 2, '.', ',') ?> /–</div>
      <div class="amt-word">(<?= e($m['amount_words']) ?>)</div>
    </div>

    <!-- Signature Section — 3 columns: Prepared By, Accountant, AO -->
    <div class="ssec">
      <div class="sbox">
        <div class="sline"></div>
        <div style="font-weight:700">Prepared By</div>
        <div style="margin-top:4px"><?= e_person($m['prepared_by']) ?></div>
        <div style="font-size:9pt;color:#555;margin-top:2px">Designation &amp; Office Stamp</div>
      </div>
      <div class="sbox">
        <div class="sline"></div>
        <div style="font-weight:700">Accountant</div>
        <div style="margin-top:4px">AO Office, Jhalawar</div>
        <div style="font-size:9pt;color:#555;margin-top:2px">JVVNL, Rajasthan</div>
      </div>
      <div class="sbox">
        <div class="sline"></div>
        <div style="font-weight:700">Accounts Officer (AO)</div>
        <div style="margin-top:4px">AO Office, Jhalawar</div>
        <div style="font-size:9pt;color:#555;margin-top:2px">JVVNL, Rajasthan</div>
      </div>
    </div>

    <div class="mfoot">
      Generated: <?= date('d M Y, h:i A') ?> | By: <?= e_person($m['creator_name'] ?? '') ?> (<?= e($m['creator_desig'] ?? '') ?>) | JVVNL SD/MD Payment System | AO Office Jhalawar
    </div>
  </div>
</div>

<script>
function savePDF() {
  var orig = document.title;
  document.title = 'SDMemo_' + '<?= str_replace('/', '_', e($m['ao_number'])) ?>';
  window.print();
  setTimeout(function() { document.title = orig; }, 1000);
}
</script>
</body>
</html>

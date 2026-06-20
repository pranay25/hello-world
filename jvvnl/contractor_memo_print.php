<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$id = intval($_GET['id'] ?? 0);
$new = isset($_GET['new']);
if (!$id) {
    header('Location: /jvvnl/contractor_memo_list.php');
    exit;
}
$stmt = $pdo->prepare('SELECT * FROM contractor_payment_memos WHERE id=?');
$stmt->execute([$id]);
$m = $stmt->fetch();
if (!$m) {
    header('Location: /jvvnl/contractor_memo_list.php');
    exit;
}
$m['creator_name'] = null;
$m['cashier_name'] = null;
if (!empty($m['created_by'])) {
    $u = $pdo->prepare('SELECT name FROM users WHERE id=?');
    $u->execute([(int) $m['created_by']]);
    $m['creator_name'] = $u->fetchColumn() ?: null;
}
if (!empty($m['disbursed_by'])) {
    $cu = $pdo->prepare('SELECT name FROM users WHERE id=?');
    $cu->execute([(int) $m['disbursed_by']]);
    $m['cashier_name'] = $cu->fetchColumn() ?: null;
}

$da_sig_name = clean_person_name(trim((string) ($m['accountant_name'] ?? '')));

$net_words = number_to_words($m['net_amount']);
$wt_label = $m['work_type'] === 'deposit' ? 'Deposit work' : 'Departmental work';
$bh_display = ($m['work_type'] === 'departmental' && !empty($m['budget_head_name']))
    ? e($m['budget_head_name']) . ' <span style="font-family:monospace;font-size:9pt">(' . e($m['budget_head_code']) . ')</span>'
    : '<strong>Deposit work</strong> — budget head not applicable';
$isSimplified = (($m['gross_calc_mode'] ?? 'standard') === 'simplified');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Contractor Payment — <?= e($m['system_ao_number']) ?></title>
<link rel="stylesheet" href="/jvvnl/assets/style.css">
<style>
.print-bg{background:#e8ecf0;min-height:100vh;padding:20px;display:flex;flex-direction:column;align-items:stretch}
.ptoolbar{width:210mm;max-width:100%;background:#0f2344;border-radius:10px 10px 0 0;padding:12px 18px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 auto}
.ptoolbar span{color:rgba(255,255,255,.5);font-size:12px;margin-left:auto}
.sheet-scroll{width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 auto;padding-bottom:8px}
.sheet{min-width:720px;width:210mm;max-width:none;background:#fff;padding:11mm 14mm 14mm;box-shadow:0 4px 24px rgba(0,0,0,.2);font-family:'Times New Roman',Times,serif;font-size:10pt;color:#111;line-height:1.45}
.mh{text-align:center;border-bottom:2px solid #0f2344;padding-bottom:8px;margin-bottom:10px}
.mh .d1{font-size:8pt;color:#444;text-transform:uppercase;letter-spacing:1px}
.mh .d2{font-size:16pt;font-weight:700;color:#0f2344;margin:4px 0}
.mtitle{text-align:center;font-size:12pt;font-weight:700;color:#0f2344;text-decoration:underline;margin:10px 0 12px;letter-spacing:1px}
.row10{display:flex;flex-wrap:nowrap;gap:8px 12px;align-items:flex-end;border:1px solid #bbb;border-radius:6px;padding:8px 10px;margin-bottom:10px;font-size:8pt;overflow-x:auto}
.row10 .cell{flex:1 1 auto;min-width:72px;border-right:1px solid #e5e7eb;padding-right:10px}
.row10 .cell:last-child{border-right:none}
.row10 .ln{font-size:7pt;color:#555;font-weight:600}
.row10 .val{font-weight:600;margin-top:2px;word-break:break-word}
.grid19{display:grid;grid-template-columns:1fr 1fr;gap:0 28px;border:1px solid #bbb;border-radius:6px;padding:10px 12px;margin-bottom:10px;font-size:9pt}
.grid19 .col{display:flex;flex-direction:column;gap:0}
.grid19 .row{display:flex;justify-content:space-between;gap:12px;border-bottom:1px dotted #ddd;padding:5px 0;align-items:baseline}
.grid19 .row:last-child{border-bottom:none}
.grid19 .span2{grid-column:1/-1;border-top:1px solid #e5e7eb;margin-top:4px;padding-top:8px}
.mono{font-family:'Courier New',monospace}
.line20,.line21{border:1px solid #bbb;border-radius:6px;padding:8px 12px;margin-bottom:8px;font-size:10pt}
.line21 .big{font-size:13pt;font-weight:700;color:#0f2344}
.words{font-style:italic;margin-top:6px;font-size:9.5pt}
.remarks-box{border:1px solid #bbb;border-radius:6px;padding:10px 12px;min-height:48px;margin:12px 0;font-size:10pt}
.sig{margin-top:28px;display:flex;justify-content:flex-end}
.sigbox{text-align:center;min-width:200px}
.sigline{border-bottom:1.5px solid #333;height:36px;margin-bottom:6px}
.budget-line{margin:10px 0;padding:8px 10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;font-size:9.5pt}
.claimed-bill-line{margin:0 0 12px;padding:10px 12px;background:linear-gradient(135deg,#fffbeb,#fef9c3);border:2px solid #f59e0b;border-radius:8px;font-size:10pt;box-shadow:0 2px 6px rgba(217,119,6,.12)}
.claimed-bill-line strong{color:#92400e}
.claimed-bill-line .mono{font-size:12pt;font-weight:800;color:#0f2344}
.stamp-osl{display:inline-block;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:2px 8px;border-radius:4px;font-size:9pt;font-weight:700;margin-left:8px}
.work-strip{border:1px solid #bbb;border-radius:6px;padding:8px 12px;margin-bottom:10px;font-size:9.5pt;display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px 16px}
.work-strip .wk label{font-size:7.5pt;color:#555;font-weight:600;display:block}
.work-strip .wk div{font-weight:600}
.sig-row{margin-top:28px;display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap}
.sig-row .sigbox{flex:1;min-width:180px;text-align:center}
.sig-row.cols-3 .sigbox{max-width:32%}
.sig-name{font-size:8.5pt;color:#333;margin-top:4px;min-height:14px}
@media print{
  .print-bg{background:#fff;padding:0}
  .ptoolbar{display:none}
  .sheet-scroll{overflow:visible}
  .sheet{box-shadow:none;min-width:0;width:100%;padding:0}
  @page{size:A4;margin:12mm 14mm}
}
</style>
</head>
<body>
<div class="print-bg">
  <div class="ptoolbar">
    <button onclick="window.print()" class="btn btn-gold" style="padding:8px 18px;font-size:13px">🖨️ Print</button>
    <?php if ($new): ?>
    <a href="/jvvnl/contractor_memo_new.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2)">+ Next</a>
    <?php endif; ?>
    <a href="/jvvnl/contractor_memo_list.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.08);color:rgba(255,255,255,.7)">← List</a>
    <span><?= e($m['system_ao_number']) ?> | <?= e($m['memo_status']) ?></span>
  </div>

  <div class="sheet-scroll">
  <div class="sheet">
    <div class="mh">
      <div class="d1">Jaipur Vidyut Vitran Nigam Limited (JVVNL)</div>
      <div class="d2">AO Office, Jhalawar</div>
      <div style="font-size:9pt">Contractor / Vendor payment memo &nbsp;·&nbsp; FY <?= e($m['financial_year'] ?: get_financial_year()) ?></div>
    </div>

    <div class="mtitle">CONTRACTOR / VENDOR PAYMENT (<?= e(strtoupper($m['memo_status'])) ?>)
      <?php if (($m['liability_type'] ?? '') === 'OSL'): ?><span class="stamp-osl">OSL</span><?php endif; ?>
    </div>

    <div class="work-strip">
      <div class="wk"><label>Name of work</label><div><?= ($m['work_name'] ?? '') !== '' ? e($m['work_name']) : '—' ?></div></div>
      <div class="wk"><label>Work order No.</label><div class="mono"><?= ($m['work_order_no'] ?? '') !== '' ? e($m['work_order_no']) : '—' ?></div></div>
      <div class="wk"><label>Bill Type</label><div style="font-weight:700;color:#0f2344"><?= !empty($m['bill_type']) ? e($m['bill_type']) : '—' ?></div></div>
      <div class="wk"><label>Sanctioned amount</label><div><?= isset($m['sanctioned_amount']) && $m['sanctioned_amount'] !== null ? fmt($m['sanctioned_amount']) : '—' ?></div></div>
    </div>

    <!-- S.No 1–8 summary row (horizontal scroll on screen) — G schedule amount is below budget / scheme -->
    <div class="row10">
      <div class="cell"><div class="ln">1. Sys. AO</div><div class="val mono"><?= e($m['system_ao_number']) ?></div></div>
      <div class="cell"><div class="ln">2. Pass order AO</div><div class="val"><?= e($m['pass_order_ao']) ?></div></div>
      <div class="cell"><div class="ln">3. Contractor</div><div class="val"><?= e($m['contractor_name']) ?></div></div>
      <div class="cell"><div class="ln">4. GST</div><div class="val mono"><?= e($m['contractor_gst'] ?: '—') ?></div></div>
      <div class="cell"><div class="ln">5. Invoice</div><div class="val"><?= e($m['invoice_no'] ?: '—') ?></div></div>
      <div class="cell"><div class="ln">6. Receipt reg.</div><div class="val"><?= e($m['receipt_register_no'] ?: '—') ?></div></div>
      <div class="cell"><div class="ln">7. Work type</div><div class="val"><?= e($wt_label) ?></div></div>
      <div class="cell"><div class="ln">8. Subdiv. name</div><div class="val"><?= e($m['subdiv_name']) ?></div></div>
    </div>

    <div class="budget-line"><strong>Budget / scheme:</strong> <?= $bh_display ?></div>

    <div class="claimed-bill-line">
      <strong>9. G schedule amount</strong>
      <span class="mono" style="margin-left:8px"><?= fmt($m['claimed_billed_amount']) ?></span>
    </div>

    <div style="font-size:8.5pt;margin-bottom:10px;padding:7px 10px;border-radius:6px;border:1px solid #cbd5e1;background:<?= $isSimplified ? '#fefce8' : '#eff6ff' ?>">
      <strong>Gross / net method:</strong> <?= $isSimplified ? 'Method B (simplified) — gross = G schedule amount + GST on G schedule amount; net deducts S.No. 11, 12, 15, 17 on G schedule amount.' : 'Method A (standard) — GST on gross; net deducts S.No. 17–18 on gross plus security deposit.' ?>
    </div>

    <!-- 11–19 two columns (left: 11,13,15,17,19 — right: 12,14,16,18) -->
    <div class="grid19">
      <div class="col">
        <div class="row"><span>11. Income Tax @ <?= e($m['income_tax_pct']) ?>% of G schedule amount<?= $isSimplified ? ' <span style="font-size:7.5pt">(in net)</span>' : '' ?></span><strong><?= fmt($m['income_tax_amount']) ?></strong></div>
        <div class="row"><span>13. ESIC @ <?= e($m['esic_pct']) ?>% of G schedule amount<?= $isSimplified ? ' <span style="font-size:7.5pt">(ref.)</span>' : '' ?></span><strong><?= fmt($m['esic_amount']) ?></strong></div>
        <div class="row"><span>15. PF @ <?= e($m['pf_pct']) ?>% of G schedule amount<?= $isSimplified ? ' <span style="font-size:7.5pt">(in net)</span>' : '' ?></span><strong><?= fmt($m['pf_amount']) ?></strong></div>
        <div class="row"><span>17. GST TDS @ <?= e($m['gst_tds_pct']) ?>% of <?= $isSimplified ? 'G schedule amount' : 'gross' ?><?= $isSimplified ? ' <span style="font-size:7.5pt">(in net)</span>' : '' ?></span><strong><?= fmt($m['gst_tds_amount']) ?></strong></div>
        <div class="row span2" style="border-top:none;margin-top:0;padding-top:0"><span>19. Others @ <?= e($m['others_pct']) ?>% of G schedule amount<?= $isSimplified ? ' <span style="font-size:7.5pt">(ref.)</span>' : '' ?></span><strong><?= fmt($m['others_amount']) ?></strong></div>
      </div>
      <div class="col">
        <div class="row"><span>12. Security deposit @ <?= e($m['security_deposit_pct']) ?>% of G schedule amount<?= $isSimplified ? ' <span style="font-size:7.5pt">(in net)</span>' : '' ?></span><strong><?= fmt($m['security_deposit_amount']) ?></strong></div>
        <div class="row"><span>14. EDLI @ <?= e($m['edli_pct']) ?>% of G schedule amount<?= $isSimplified ? ' <span style="font-size:7.5pt">(ref.)</span>' : '' ?></span><strong><?= fmt($m['edli_amount']) ?></strong></div>
        <div class="row"><span>16. GST @ <?= e($m['gst_pct']) ?>% of <?= $isSimplified ? 'G schedule amount' : 'gross' ?></span><strong><?= fmt($m['gst_amount']) ?></strong></div>
        <div class="row"><span>18. Other TDS @ <?= e($m['other_tds_pct']) ?>% of <?= $isSimplified ? 'G schedule amount (ref.)' : 'gross' ?></span><strong><?= fmt($m['other_tds_amount']) ?></strong></div>
      </div>
    </div>

    <?php if ($isSimplified): ?>
    <div class="line20"><strong>20. Gross amount</strong> (G schedule amount + GST, GST = % of G schedule amount per S.No.16): &nbsp; <span class="mono" style="font-size:12pt"><?= fmt($m['gross_amount']) ?></span></div>
    <?php else: ?>
    <div class="line20"><strong>20. Gross amount</strong> (G schedule amount + ESIC + EDLI + PF + others + GST, GST = % of gross per S.No.16): &nbsp; <span class="mono" style="font-size:12pt"><?= fmt($m['gross_amount']) ?></span></div>
    <?php endif; ?>
    <div class="line21">
      <?php if ($isSimplified): ?>
      <div><strong>21. Net amount payable</strong> (gross − income tax − security deposit − PF − GST TDS; S.No. 11–12, 15, 17 on G schedule amount)</div>
      <?php else: ?>
      <div><strong>21. Net amount payable</strong> (gross − GST TDS − security deposit − other TDS)</div>
      <?php endif; ?>
      <div class="big">₹ <?= number_format((float)$m['net_amount'], 2, '.', ',') ?> /–</div>
      <div class="words">(<?= e($net_words) ?>)</div>
    </div>

    <div class="remarks-box">
      <div style="font-size:8pt;color:#666;margin-bottom:4px">Remarks</div>
      <?= $m['remarks'] ? nl2br(e($m['remarks'])) : '—' ?>
    </div>

    <div class="sig-row <?= $m['memo_status'] === 'disbursed' ? 'cols-3' : '' ?>">
      <div class="sigbox">
        <div class="sigline"></div>
        <div style="font-weight:700">Accountant / Dealing Assistant</div>
        <div class="sig-name"><?= $da_sig_name !== '' ? e($da_sig_name) : '&nbsp;' ?></div>
        <div style="font-size:8.5pt;color:#555;margin-top:2px">AO Office, Jhalawar — JVVNL</div>
      </div>
      <div class="sigbox">
        <div class="sigline"></div>
        <div style="font-weight:700">Accounts Officer (AO)</div>
        <div style="font-size:8.5pt;color:#555;margin-top:2px">AO Office, Jhalawar — JVVNL</div>
      </div>
      <?php if ($m['memo_status'] === 'disbursed'): ?>
      <div class="sigbox">
        <div class="sigline"></div>
        <div style="font-weight:700">Head Cashier</div>
        <div class="sig-name"><?= ($m['cashier_name'] ?? '') !== '' ? e_person($m['cashier_name']) : '&nbsp;' ?></div>
        <div style="font-size:8.5pt;color:#555;margin-top:2px">Payment disbursed — JVVNL</div>
      </div>
      <?php endif; ?>
    </div>

    <?php if ($m['memo_status'] === 'disbursed'): ?>
    <div style="border:1px solid #bbf7d0;background:#f0fdf4;border-radius:6px;padding:8px 10px;font-size:9.5pt;margin-top:16px">
      <strong>Payment record:</strong> <?= fmt_datetime($m['disbursed_at']) ?>
      &nbsp;|&nbsp; <strong>Ref:</strong> <?= e($m['disbursement_ref'] ?: '—') ?>
      &nbsp;|&nbsp; <strong>Mode:</strong> <?= e($m['payment_mode']) ?>
    </div>
    <?php endif; ?>

    <div style="margin-top:14px;font-size:7.5pt;color:#999;text-align:center;border-top:1px solid #e5e7eb;padding-top:6px">
      Prepared by: <?= e_person($m['prepared_by'] ?: '—') ?> &nbsp;|&nbsp; Date: <?= fmt_date($m['memo_date']) ?> &nbsp;|&nbsp; System
    </div>
  </div>
  </div>
</div>
</body>
</html>

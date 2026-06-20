<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/wim_material_estimate.php';
$pdo = get_db();

$id = intval($_GET['id'] ?? 0);
if (!$id) {
    header('Location: /jvvnl/wim_list.php');
    exit;
}
try {
    $stmt = $pdo->prepare('SELECT w.*,u.name as creator_name,u.designation as creator_desig FROM wim_memos w LEFT JOIN users u ON w.created_by=u.id WHERE w.id=?');
    $stmt->execute([$id]);
    $w = $stmt->fetch();
} catch (PDOException $e) {
    set_flash('error', 'Run migrate_wim.php first.');
    header('Location: /jvvnl/wim_list.php');
    exit;
}
if (!$w) {
    set_flash('error', 'WIM not found.');
    header('Location: /jvvnl/wim_list.php');
    exit;
}

$approver_name = '';
if (!empty($w['approved_by'])) {
    $aq = $pdo->prepare('SELECT name FROM users WHERE id=?');
    $aq->execute([$w['approved_by']]);
    $approver_name = $aq->fetchColumn();
}

$balance_after = floatval($w['budget_available']) - floatval($w['amount']);
$safe_title = str_replace('/', '_', $w['wim_number']);
$has_estimate_pdf_ref = !empty($w['material_estimate_pdf'] ?? null);
$has_estimate_pdf = $has_estimate_pdf_ref && wim_material_exists($w['material_estimate_pdf']);
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8">
<title>WIM — <?= e($w['wim_number']) ?></title>
<link rel="stylesheet" href="/jvvnl/assets/style.css">
<link rel="stylesheet" href="/jvvnl/assets/print.css">
<style>
.memo-body { font-family: 'Times New Roman', Times, serif; max-width: 720px; margin: 0 auto; padding: 20px; }
.memo-letterhead { text-align: center; border-bottom: 2px solid #0f2344; padding-bottom: 12px; margin-bottom: 16px; }
.memo-title { font-size: 15pt; font-weight: bold; text-align: center; margin: 10px 0; text-transform: uppercase; letter-spacing: 1px; }
.memo-ref { display: flex; justify-content: space-between; margin: 10px 0; font-size: 11pt; border-bottom: 1px solid #ccc; padding-bottom: 8px; flex-wrap: wrap; gap: 8px; }
.memo-table { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 11pt; }
.memo-table td { padding: 7px 10px; border: 1px solid #ccc; vertical-align: top; }
.memo-table .label { background: #f5f5f5; font-weight: bold; width: 30%; }
.amount-box { background: #f9f9f9; border: 2px solid #0f2344; padding: 10px 14px; margin: 14px 0; border-radius: 6px; }
.amount-main { font-size: 22pt; font-weight: bold; color: #0f2344; }
.amount-words-print { font-size: 10pt; font-style: italic; margin-top: 4px; }
.sig-section { display: flex; justify-content: space-between; margin-top: 40px; gap: 20px; }
.sig-box { flex: 1; border-top: 1px solid #333; padding-top: 8px; font-size: 10pt; }
.status-stamp { display: inline-block; padding: 4px 14px; border-radius: 4px; font-weight: bold; font-size: 11pt; border: 2px solid; }
.stamp-approved { color: #1d4ed8; border-color: #1d4ed8; }
.stamp-issued   { color: #166534; border-color: #166534; }
.stamp-pending  { color: #92400e; border-color: #92400e; }
.stamp-rejected { color: #dc2626; border-color: #dc2626; }
.wim-estimate-panel { max-width: 960px; margin: 28px auto 40px; padding: 0 16px; }
.wim-estimate-panel h2 { font-size: 13pt; color: #0f2344; margin-bottom: 10px; border-bottom: 2px solid #c9921a; padding-bottom: 6px; }
.wim-estimate-frame { width: 100%; min-height: 720px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; }
@media print {
  .no-print { display: none !important; }
  .memo-body { padding: 0; }
  body { background: white; }
  .wim-estimate-frame { min-height: 95vh; page-break-before: always; border: none; }
}
</style>
</head><body>

<div class="no-print" style="background:var(--navy);padding:12px 20px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
  <?php if ($has_estimate_pdf): ?>
  <a href="/jvvnl/wim_attachment.php?id=<?= (int)$id ?>" target="_blank" rel="noopener" class="btn btn-secondary" style="padding:8px 18px;font-size:13px" title="Open estimate PDF only">📎 Estimate PDF</a>
  <?php endif; ?>
  <button type="button" onclick="savePDF()" class="btn btn-secondary" style="padding:8px 18px;font-size:13px">💾 Save as PDF</button>
  <button type="button" onclick="window.print()" class="btn btn-gold" style="padding:8px 18px;font-size:13px">🖨️ Print WIM</button>
  <a href="/jvvnl/wim_list.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2)">← Back</a>
  <?php if (!empty($_GET['new'])): ?>
  <a href="/jvvnl/new_wim.php" class="btn btn-secondary" style="padding:8px 16px;font-size:13px;background:rgba(255,255,255,.08);color:rgba(255,255,255,.7);border-color:rgba(255,255,255,.15)">+ Next WIM</a>
  <?php endif; ?>
  <span style="color:rgba(255,255,255,.6);font-size:12px;margin-left:auto">📐 Work Identification Memo — JVVNL AO Office Jhalawar</span>
</div>

<div class="memo-body">

<?php include __DIR__ . '/includes/wim_memo_fragment.php'; ?>

</div>

<?php if ($has_estimate_pdf): ?>
<div class="wim-estimate-panel">
  <h2>Store / estimate PDF (attached)</h2>
  <p class="no-print" style="font-size:12px;color:#64748b;margin:0 0 10px">Shown below for screen and print. If the estimate does not appear in print preview, use <strong>Estimate PDF</strong> to open it and print separately.</p>
  <iframe class="wim-estimate-frame" title="Store estimate PDF" src="/jvvnl/wim_attachment.php?id=<?= (int)$id ?>"></iframe>
</div>
<?php endif; ?>

<?php if ($has_estimate_pdf_ref && !$has_estimate_pdf): ?>
<div class="wim-estimate-panel">
  <h2>Store / estimate PDF</h2>
  <div style="padding:12px 14px;border:1px solid #fecaca;border-radius:10px;background:#fef2f2;color:#991b1b;font-size:13px">
    Attachment reference exists, but the PDF file is missing from server storage.
    <a href="/jvvnl/edit_wim.php?id=<?= (int)$id ?>&attachment_only=1" class="btn btn-secondary no-print" style="margin-left:10px;padding:6px 10px;font-size:12px">Re-upload in Edit WIM</a>
  </div>
</div>
<?php endif; ?>

<script>
function savePDF(){
  var orig = document.title;
  document.title = 'WIM_<?= e($safe_title) ?>';
  window.print();
  setTimeout(function(){ document.title = orig; }, 1000);
}
</script>
</body></html>

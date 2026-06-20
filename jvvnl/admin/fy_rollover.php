<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$pdo = get_db();

$curr_fy = get_financial_year();
// Calculate next FY from current FY (not from server date)
$parts = explode('-', $curr_fy);
$start_yy = intval($parts[0] ?? 0);
$next_start_yy = ($start_yy + 1) % 100;
$next_end_yy   = ($next_start_yy + 1) % 100;
$next_fy = str_pad((string)$next_start_yy, 2, '0', STR_PAD_LEFT) . '-' . str_pad((string)$next_end_yy, 2, '0', STR_PAD_LEFT);

$log_dir  = __DIR__ . '/../logs/';
$log_file = $log_dir . 'fy_rollover_log.txt';
if (!is_dir($log_dir)) mkdir($log_dir, 0755, true);

// Stats
$curr_count  = $pdo->prepare("SELECT COUNT(*) FROM cash_memos WHERE financial_year=? AND is_archived=0");
$curr_count->execute([$curr_fy]); $curr_count = $curr_count->fetchColumn();
$curr_amount = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE financial_year=? AND is_archived=0 AND memo_status='disbursed'");
$curr_amount->execute([$curr_fy]); $curr_amount = $curr_amount->fetchColumn();
$budget_heads_count = $pdo->query("SELECT COUNT(*) FROM budget_heads")->fetchColumn();
$pending_count = $pdo->prepare("SELECT COUNT(*) FROM cash_memos WHERE financial_year=? AND memo_status='pending'");
$pending_count->execute([$curr_fy]); $pending_count = $pending_count->fetchColumn();

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action']??'') === 'rollover') {
    verify_csrf_token();
    if (empty($_POST['confirm1']) || empty($_POST['confirm2'])) {
        set_flash('error', 'You must check both confirmation boxes to proceed.');
        header('Location: /jvvnl/admin/fy_rollover.php'); exit;
    }
    if ($pending_count > 0) {
        set_flash('error', "Cannot rollover — $pending_count pending memos exist. Disburse or delete them first.");
        header('Location: /jvvnl/admin/fy_rollover.php'); exit;
    }

    // Step 1: Archive current FY memos
    $pdo->prepare("UPDATE cash_memos SET is_archived=1 WHERE financial_year=?")->execute([$curr_fy]);

    // Step 2: Move budget heads to next FY and reset allotments
    // NOTE: budget_heads.code is unique, so FY rollover updates existing rows.
    $pdo->prepare("UPDATE budget_heads SET allotted=0, financial_year=?")->execute([$next_fy]);

    // Step 3: Delete old subdivision allotments
    $pdo->prepare("DELETE FROM budget_allotments WHERE financial_year=?")->execute([$curr_fy]);

    // Step 4: Persist active FY in app settings
    $pdo->prepare("INSERT INTO app_settings (setting_key,setting_value,updated_by)
        VALUES ('current_fy',?,?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by), updated_at=NOW()")
        ->execute([$next_fy, $_SESSION['user_id'] ?? null]);

    // Step 5: Log
    file_put_contents($log_file,
        date('d M Y H:i:s') . " | FY: $curr_fy → $next_fy | By: " . $_SESSION['user_name'] . " | Archived: $curr_count memos\n",
        FILE_APPEND
    );

    audit($pdo, 'fy_rollover', 'system', 'FY', ['old_fy'=>$curr_fy], ['new_fy'=>$next_fy,'archived'=>$curr_count]);

    set_flash('success', "Financial Year rolled over from $curr_fy to $next_fy. $curr_count memos archived. Please set new budget allotments for FY $next_fy.");
    header('Location: /jvvnl/admin/budget_allot.php'); exit;
}

// Read rollover log
$log_entries = [];
if (file_exists($log_file)) {
    $lines = array_filter(explode("\n", trim(file_get_contents($log_file))));
    $log_entries = array_slice(array_reverse($lines), 0, 5);
}

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>📅 Financial Year Rollover</h1><p>Close current FY and start fresh for next year</p></div>
</div>

<!-- Warning -->
<div style="background:#fef2f2;border:2px solid #fecaca;border-radius:10px;padding:16px 20px;margin-bottom:20px">
  <div style="font-size:15px;font-weight:700;color:#dc2626;margin-bottom:8px">⚠️ This action cannot be undone</div>
  <div style="font-size:13px;color:#991b1b;line-height:1.7">
    Rollover will: <strong>archive all current FY memos</strong>, copy budget heads to new FY with zero allotments, and delete all subdivision allotments for current FY.
    You will need to manually set new budget allotments after rollover.
    <strong>Take a database backup before proceeding.</strong>
  </div>
</div>

<div class="grid-2">
  <!-- Current FY Summary -->
  <div>
    <div class="stats-grid" style="grid-template-columns:1fr 1fr;margin-bottom:16px">
      <div class="stat-card" data-icon="📋"><div class="stat-label">Current FY</div><div class="stat-value" style="font-size:20px">20<?=e($curr_fy)?></div><div class="stat-sub"><?=$curr_count?> memos</div></div>
      <div class="stat-card" data-icon="📅"><div class="stat-label">Next FY</div><div class="stat-value" style="font-size:20px;color:var(--gold)">20<?=e($next_fy)?></div><div class="stat-sub">After rollover</div></div>
    </div>

    <!-- What will happen -->
    <div class="card" style="margin-bottom:16px">
      <div class="card-header"><span class="card-title">What Will Happen</span></div>
      <div class="card-body">
        <div style="font-size:13px;line-height:1.9;color:var(--text2)">
          <div>📦 <strong><?=$curr_count?></strong> memos will be archived (hidden from normal view)</div>
          <div>📑 <strong><?=$budget_heads_count?></strong> budget heads will be copied to FY <?=e($next_fy)?> with ₹0 allotment</div>
          <div>🎯 All subdivision allotments will be cleared — you reset them for new FY</div>
          <div>📋 Archived memos remain searchable via toggle in All Memos page</div>
          <?php if($pending_count > 0): ?>
          <div style="color:var(--err);font-weight:600;margin-top:8px">⚠️ Cannot proceed — <?=$pending_count?> pending memo(s) must be disbursed or deleted first</div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Confirm form -->
    <?php if($pending_count == 0): ?>
    <div class="card">
      <div class="card-header"><span class="card-title">Confirm Rollover</span></div>
      <div class="card-body">
        <form method="POST" action="">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="rollover">
          <div style="margin-bottom:14px">
            <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;line-height:1.5">
              <input type="checkbox" name="confirm1" id="c1" style="margin-top:2px">
              <span>I have taken a <strong>database backup</strong> before proceeding</span>
            </label>
          </div>
          <div style="margin-bottom:20px">
            <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;line-height:1.5">
              <input type="checkbox" name="confirm2" id="c2" style="margin-top:2px">
              <span>I confirm I want to rollover from FY <strong><?=e($curr_fy)?></strong> to FY <strong><?=e($next_fy)?></strong></span>
            </label>
          </div>
          <button type="submit" id="proceed-btn" class="btn btn-gold" disabled style="opacity:.4">
            📅 Proceed with Rollover FY <?=e($curr_fy)?> → <?=e($next_fy)?>
          </button>
        </form>
      </div>
    </div>
    <?php else: ?>
    <div class="alert alert-err">⚠️ Resolve <?=$pending_count?> pending memo(s) before rollover.</div>
    <?php endif; ?>
  </div>

  <!-- History -->
  <div class="card">
    <div class="card-header"><span class="card-title">Rollover History</span></div>
    <div class="card-body">
      <?php if(empty($log_entries)): ?>
      <div class="empty" style="padding:20px"><p>No rollovers yet</p></div>
      <?php else: ?>
      <?php foreach($log_entries as $line): ?>
      <div style="padding:10px 12px;background:#f8faff;border-radius:7px;margin-bottom:8px;font-size:12px;color:var(--text2)">
        <?=e($line)?>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
function checkBoth(){
  var ok=document.getElementById('c1').checked&&document.getElementById('c2').checked;
  var btn=document.getElementById('proceed-btn');
  btn.disabled=!ok; btn.style.opacity=ok?'1':'0.4';
}
document.getElementById('c1')?.addEventListener('change',checkBoth);
document.getElementById('c2')?.addEventListener('change',checkBoth);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

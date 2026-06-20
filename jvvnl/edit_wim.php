<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/wim_material_estimate.php';
if (is_cashier()) {
    header('Location: /jvvnl/cashier.php');
    exit;
}
if (is_se()) {
    header('Location: /jvvnl/se_dashboard.php');
    exit;
}
require_pending_memo_editor();

$pdo = get_db();
$fy  = get_financial_year();

$id = intval($_GET['id'] ?? 0);
$attachment_only = (($_GET['attachment_only'] ?? '') === '1');
$full_edit = (($_GET['full_edit'] ?? '') === '1');
if (!$id) {
    set_flash('error', 'Invalid WIM ID.');
    header('Location: /jvvnl/wim_list.php');
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT * FROM wim_memos WHERE id=?');
    $stmt->execute([$id]);
    $wim = $stmt->fetch();
} catch (PDOException $e) {
    set_flash('error', 'Run migrate_wim.php first.');
    header('Location: /jvvnl/wim_list.php');
    exit;
}

if (!$wim) {
    set_flash('error', 'WIM not found.');
    header('Location: /jvvnl/wim_list.php');
    exit;
}
if ($wim['wim_status'] !== 'pending') {
    set_flash('error', 'Only PENDING WIMs can be edited.');
    header('Location: /jvvnl/wim_list.php');
    exit;
}
$has_material_pdf_ref = !empty($wim['material_estimate_pdf'] ?? null);
$has_material_pdf_file = $has_material_pdf_ref && wim_material_exists($wim['material_estimate_pdf']);
if ($has_material_pdf_ref && !$has_material_pdf_file && !$full_edit) {
    $attachment_only = true;
}

$subs = $pdo->query("SELECT * FROM subdivisions ORDER BY name")->fetchAll();
$bhs  = $pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();
$errors = [];
$is_deposit_work = strtoupper(trim((string)($wim['budget_head_code'] ?? ''))) === 'DW';

$sub_label = $wim['subdiv_code'];
foreach ($subs as $sx) {
    if ($sx['code'] === $wim['subdiv_code']) {
        $sub_label = $sx['name'] . ' (' . $sx['type'] . ')';
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    if ($attachment_only) {
        if (!empty($_FILES['material_estimate_pdf']['name']) && (int)($_FILES['material_estimate_pdf']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_NO_FILE) {
            $verr = wim_validate_pdf_upload($_FILES['material_estimate_pdf']);
            if ($verr !== null) {
                $errors[] = $verr;
            }
        }
        if (empty($errors)) {
            if (!empty($_POST['remove_material_pdf'])) {
                wim_delete_material_pdf($pdo, $id);
            }
            $attachWarn = '';
            if (!empty($_FILES['material_estimate_pdf']['name']) && (int)$_FILES['material_estimate_pdf']['error'] === UPLOAD_ERR_OK) {
                $up = wim_save_material_pdf($pdo, $id, $_FILES['material_estimate_pdf']);
                if ($up !== null) {
                    $attachWarn = ' PDF attachment failed: ' . $up;
                }
            } elseif (empty($_POST['remove_material_pdf'])) {
                $attachWarn = ' No new PDF selected.';
            }
            audit($pdo, 'wim_attachment_repair', 'wim', $wim['wim_number'], null, ['attachment_only' => true]);
            set_flash($attachWarn !== '' ? 'warn' : 'success', 'Attachment updated for WIM ' . $wim['wim_number'] . '.' . $attachWarn);
            header('Location: /jvvnl/print_wim.php?id=' . $id);
            exit;
        }
    }

    $f = $_POST;
    $is_deposit_work = !empty($f['is_deposit_work']);
    $f['prepared_by'] = clean_person_name($f['prepared_by'] ?? '');
    $f['amount'] = floatval(str_replace(',', '', $f['amount'] ?? 0));

    if (empty($f['work_name'])) {
        $errors[] = 'Work name is required.';
    }
    if ($f['amount'] <= 0) {
        $errors[] = 'Please enter a valid amount.';
    }
    if (!$is_deposit_work && empty($f['budget_head_code'])) {
        $errors[] = 'Please select a budget head.';
    }
    if (!empty($_FILES['material_estimate_pdf']['name']) && (int)($_FILES['material_estimate_pdf']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_NO_FILE) {
        $verr = wim_validate_pdf_upload($_FILES['material_estimate_pdf']);
        if ($verr !== null) {
            $errors[] = $verr;
        }
    }

    if (empty($errors)) {
        if ($is_deposit_work) {
            $f['budget_head_code'] = 'DW';
            $bh = ['name' => 'Deposit Work'];
            $allotted = 0.0;
            $available = 0.0;
        } else {
            $bh_stmt = $pdo->prepare("SELECT * FROM budget_heads WHERE code=?");
            $bh_stmt->execute([$f['budget_head_code']]);
            $bh = $bh_stmt->fetch();

            $sub_allot = get_subdiv_allotment($pdo, $wim['subdiv_code'], $f['budget_head_code']);
            $allotted  = $sub_allot > 0 ? $sub_allot : floatval($bh['allotted'] ?? 0);
            // Circle-level: count all subdivisions' usage against shared pool
            $used_subdiv = $sub_allot > 0 ? $wim['subdiv_code'] : null;
            $wim_used  = get_wim_budget_used($pdo, $f['budget_head_code'], $used_subdiv, $id);
            $available = $allotted - $wim_used;
        }
        $amount_words = number_to_words($f['amount']);

        $upd = $pdo->prepare("UPDATE wim_memos SET
            wim_date=?, work_name=?, sanction_number=?, work_description=?, material_details=?,
            budget_head_code=?, budget_head_name=?, budget_allotted=?, budget_available=?,
            amount=?, amount_words=?, prepared_by=?, remarks=?,
            edited_at=NOW(), edited_by=?
            WHERE id=? AND wim_status='pending'");
        $upd->execute([
            $f['wim_date'], $f['work_name'], $f['sanction_number'] ?? '', $f['work_description'] ?? '', $f['material_details'] ?? '',
            $f['budget_head_code'], $bh['name'] ?? '',
            $allotted, $available,
            $f['amount'], $amount_words, $f['prepared_by'], $f['remarks'] ?? '',
            $_SESSION['user_id'], $id
        ]);

        audit($pdo, 'wim_edited', 'wim', $wim['wim_number'],
            ['amount' => $wim['amount'], 'work_name' => $wim['work_name']],
            ['amount' => $f['amount'], 'work_name' => $f['work_name']]
        );

        if (!empty($_POST['remove_material_pdf'])) {
            wim_delete_material_pdf($pdo, $id);
        }
        $attachWarn = '';
        if (!empty($_FILES['material_estimate_pdf']['name']) && (int)$_FILES['material_estimate_pdf']['error'] === UPLOAD_ERR_OK) {
            $up = wim_save_material_pdf($pdo, $id, $_FILES['material_estimate_pdf']);
            if ($up !== null) {
                $attachWarn = ' PDF attachment failed: ' . $up;
            }
        }

        set_flash($attachWarn !== '' ? 'warning' : 'success', 'WIM ' . $wim['wim_number'] . ' updated.' . $attachWarn);
        header('Location: /jvvnl/print_wim.php?id=' . $id);
        exit;
    }
    $wim = array_merge($wim, $f);
}

$bh_data_js = [];
foreach ($bhs as $bh) {
    $bh_data_js[$bh['code']] = ['code' => $bh['code'], 'name' => $bh['name'], 'allotted' => $bh['allotted']];
}
$init_bh_code = $wim['budget_head_code'];
$bh_selected = null;
foreach ($bhs as $b) {
    if ($b['code'] === $init_bh_code) {
        $bh_selected = $b;
        break;
    }
}
if ($attachment_only) {
    $init_allotted = floatval($wim['budget_allotted'] ?? 0);
    $init_avail = floatval($wim['budget_available'] ?? 0);
    $init_used = max(0.0, $init_allotted - $init_avail);
    $init_pct = $init_allotted > 0 ? min(100, round(($init_used / $init_allotted) * 100)) : 0;
} elseif ($is_deposit_work) {
    $init_allotted = 0.0;
    $init_used = 0.0;
    $init_avail = 0.0;
    $init_pct = 0;
} else {
    $init_sub_allot = $bh_selected ? get_subdiv_allotment($pdo, $wim['subdiv_code'], $init_bh_code) : 0;
    $init_allotted = $init_sub_allot > 0 ? $init_sub_allot : floatval($bh_selected['allotted'] ?? 0);
    // Circle-level: count all subdivisions' usage
    $init_used_subdiv = $init_sub_allot > 0 ? $wim['subdiv_code'] : null;
    $init_used = $bh_selected ? get_wim_budget_used($pdo, $init_bh_code, $init_used_subdiv, $id) : 0;
    $init_avail = $init_allotted - $init_used;
    $init_pct = $init_allotted > 0 ? min(100, round(($init_used / $init_allotted) * 100)) : 0;
}

require_once __DIR__ . '/includes/header.php';
show_flash();
?>

<div class="topbar">
  <div>
    <h1>✏️ Edit Work Identification Memo</h1>
    <p>WIM: <span class="mono"><?= e($wim['wim_number']) ?></span> — <?= wim_status_badge($wim['wim_status']) ?></p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/print_wim.php?id=<?= (int)$id ?>" class="btn btn-secondary" target="_blank">🖨️ Preview</a>
    <a href="/jvvnl/wim_list.php" class="btn btn-secondary">← Back</a>
  </div>
</div>

<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:13px;color:#92400e">
  ⚠️ <strong>Editing a pending WIM.</strong> WIM number and subdivision cannot be changed.
</div>
<?php if ($attachment_only): ?>
<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:13px;color:#1d4ed8">
  📎 <strong>Attachment repair mode.</strong> Only estimate PDF attachment is updated. Budget and amount values remain unchanged.
</div>
<?php endif; ?>

<?php foreach ($errors as $err): ?>
<div class="alert alert-err">⚠️ <?= e($err) ?></div>
<?php endforeach; ?>

<div class="grid-main">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Edit WIM</span>
      <span class="tag">Locked fields below</span>
    </div>
    <div class="card-body">
      <form method="POST" action="" enctype="multipart/form-data">
        <?= csrf_field() ?>

        <div class="form-section-title">1. Reference (Locked)</div>
        <div class="form-row">
          <div class="form-group">
            <label>WIM Number</label>
            <div class="ao-display"><?= e($wim['wim_number']) ?></div>
          </div>
          <div class="form-group">
            <label>WIM Date</label>
            <input type="date" name="wim_date" value="<?= e($wim['wim_date']) ?>" required <?= $attachment_only ? 'readonly' : '' ?>>
          </div>
        </div>
        <div class="form-group">
          <label>Subdivision</label>
          <input type="text" value="<?= e($sub_label) ?>" readonly style="background:#f8faff;color:var(--text2)">
        </div>
        <div class="form-group">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
            <input type="checkbox" name="is_deposit_work" id="is-deposit-work" value="1" <?= $is_deposit_work ? 'checked' : '' ?> <?= $attachment_only ? 'disabled' : '' ?>>
            Deposit work (no budget head required, WIM code uses <strong>DW</strong>)
          </label>
        </div>

        <div class="form-section-title">2. Work Details</div>
        <div class="form-group">
          <label>Name of Work</label>
          <input type="text" name="work_name" value="<?= e($wim['work_name']) ?>" required <?= $attachment_only ? 'readonly' : '' ?>>
        </div>
        <div class="form-group">
          <label>Sanction / Estimate Number</label>
          <input type="text" name="sanction_number" value="<?= e($wim['sanction_number'] ?? '') ?>" <?= $attachment_only ? 'readonly' : '' ?>>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Scope of Work</label>
            <textarea name="work_description" rows="3" <?= $attachment_only ? 'readonly' : '' ?>><?= e($wim['work_description'] ?? '') ?></textarea>
          </div>
          <div class="form-group">
            <label>Store / materials estimate (PDF)</label>
            <?php if ($has_material_pdf_file): ?>
            <div style="margin-bottom:8px;padding:8px 12px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-size:13px">
              ✅ Estimate PDF on file — shown below the WIM on the print page.
              <label style="display:flex;align-items:center;gap:8px;margin-top:8px;font-weight:600;cursor:pointer">
                <input type="checkbox" name="remove_material_pdf" value="1"> Remove attachment on save
              </label>
            </div>
            <?php endif; ?>
            <?php if ($has_material_pdf_ref && !$has_material_pdf_file): ?>
            <div style="margin-bottom:8px;padding:8px 12px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;font-size:13px;color:#991b1b">
              ⚠️ Attachment reference exists, but PDF file is missing on server. Please upload the estimate PDF again.
            </div>
            <?php endif; ?>
            <input type="file" name="material_estimate_pdf" accept="application/pdf,.pdf" style="max-width:100%">
            <p class="text-sm mt-4" style="color:var(--text3)">Replace by uploading a new PDF (optional).</p>
            <label class="text-sm mt-4" style="display:block;color:var(--text2)">Short notes (optional)</label>
            <textarea name="material_details" rows="2" <?= $attachment_only ? 'readonly' : '' ?>><?= e($wim['material_details'] ?? '') ?></textarea>
          </div>
        </div>

        <div class="form-section-title" style="<?= $attachment_only ? 'display:none' : '' ?>">3. Amount</div>
        <div class="form-group" style="<?= $attachment_only ? 'display:none' : '' ?>">
          <label id="amount-label"><?= $is_deposit_work ? 'Sanctioned Amount (₹)' : 'Estimated Amount (₹)' ?></label>
          <input type="number" name="amount" id="amount-input" step="0.01" min="0"
            value="<?= e($wim['amount']) ?>" required style="font-size:18px;font-weight:700" <?= $attachment_only ? 'readonly' : '' ?>>
          <div class="amount-words" id="amount-words"><?= e(number_to_words($wim['amount'])) ?></div>
        </div>

        <div id="budget-section" style="<?= ($is_deposit_work || $attachment_only) ? 'display:none' : '' ?>">
        <div class="form-section-title">4. Budget</div>
        <div class="form-row">
          <div class="form-group">
            <label>Budget Head</label>
            <select name="budget_head_code" id="bh-select" <?= $is_deposit_work ? '' : 'required' ?> <?= $attachment_only ? 'disabled' : '' ?>>
              <?php if ($is_deposit_work): ?>
              <option value="DW" selected>Deposit Work (DW)</option>
              <?php endif; ?>
              <?php foreach ($bhs as $bh): ?>
              <option value="<?= e($bh['code']) ?>" <?= ($wim['budget_head_code'] === $bh['code']) ? 'selected' : '' ?>><?= e($bh['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Budget Head Code</label>
            <input type="text" id="bh-code-display" value="<?= e($init_bh_code) ?>" readonly style="font-family:'Courier New',monospace">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>WIM Budget Allotted (₹)</label>
            <input type="text" id="bh-allotted" value="<?= number_format($init_allotted, 2) ?>" readonly>
          </div>
          <div class="form-group">
            <label>WIM Budget Available (₹)</label>
            <input type="text" id="bh-available" value="<?= number_format($init_avail, 2) ?>" readonly
              style="font-weight:700;color:<?= $init_avail < 0 ? 'var(--err)' : 'var(--ok)' ?>">
          </div>
        </div>
        <div id="budget-warn" class="alert alert-warn" style="display:none">⚠️ Amount exceeds WIM budget available.</div>
        </div>

        <div class="form-section-title" style="<?= $attachment_only ? 'display:none' : '' ?>">5. Prepared By</div>
        <div class="form-row" style="<?= $attachment_only ? 'display:none' : '' ?>">
          <div class="form-group">
            <label>Prepared By</label>
            <input type="text" name="prepared_by" value="<?= e_person($wim['prepared_by']) ?>" required <?= $attachment_only ? 'readonly' : '' ?>>
          </div>
          <div class="form-group">
            <label>Remarks</label>
            <input type="text" name="remarks" value="<?= e($wim['remarks'] ?? '') ?>" <?= $attachment_only ? 'readonly' : '' ?>>
          </div>
        </div>

        <div class="btn-group">
          <?php if ($attachment_only): ?>
          <input type="hidden" name="wim_date" value="<?= e($wim['wim_date']) ?>">
          <input type="hidden" name="work_name" value="<?= e($wim['work_name']) ?>">
          <input type="hidden" name="sanction_number" value="<?= e($wim['sanction_number'] ?? '') ?>">
          <input type="hidden" name="work_description" value="<?= e($wim['work_description'] ?? '') ?>">
          <input type="hidden" name="material_details" value="<?= e($wim['material_details'] ?? '') ?>">
          <input type="hidden" name="amount" value="<?= e($wim['amount']) ?>">
          <input type="hidden" name="budget_head_code" value="<?= e($wim['budget_head_code']) ?>">
          <input type="hidden" name="prepared_by" value="<?= e_person($wim['prepared_by']) ?>">
          <input type="hidden" name="remarks" value="<?= e($wim['remarks'] ?? '') ?>">
          <?php endif; ?>
          <button type="submit" class="btn btn-primary"><?= $attachment_only ? '📎 Save Attachment' : '💾 Save Changes' ?></button>
          <a href="/jvvnl/wim_list.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <div style="<?= $attachment_only ? 'display:none' : '' ?>">
    <div class="card">
      <div class="card-header">
        <span class="card-title">WIM Budget Status</span>
        <span style="font-size:11px;padding:2px 9px;border-radius:12px;font-weight:600;background:#fffbeb;color:#92400e">WIM</span>
      </div>
      <div class="card-body">
        <div style="font-size:13px;font-weight:600;color:var(--navy)" id="panel-bh-name"><?= $is_deposit_work ? 'Deposit Work' : ($bh_selected ? e($bh_selected['name']) : '') ?></div>
        <div style="font-family:'Courier New',monospace;font-size:11px;color:var(--text3);margin-top:3px" id="panel-bh-code"><?= $is_deposit_work ? 'DW' : ($bh_selected ? e($bh_selected['code']) : '') ?></div>
        <div class="bar-wrap" style="margin-top:12px">
          <div class="bar <?= $init_pct > 85 ? 'bar-err' : ($init_pct > 65 ? 'bar-warn' : 'bar-ok') ?>"
            id="panel-bar" style="width:<?= (int)$init_pct ?>%"></div>
        </div>
        <div class="bnum">
          <span id="panel-pct-used"><?= (int)$init_pct ?>% used</span>
          <span id="panel-pct-free"><?= 100 - (int)$init_pct ?>% free</span>
        </div>
        <div class="budget-nums" style="margin-top:12px">
          <div class="bnum-box"><div class="bnum-label">Allotted</div><div class="bnum-val" id="panel-allotted"><?= fmt_lakh($init_allotted) ?></div></div>
          <div class="bnum-box"><div class="bnum-label">WIM Used</div><div class="bnum-val" style="color:var(--gold)" id="panel-used"><?= fmt_lakh($init_used) ?></div></div>
          <div class="bnum-box"><div class="bnum-label">Available</div><div class="bnum-val" id="panel-avail" style="color:<?= $init_avail < 0 ? 'var(--err)' : 'var(--ok)' ?>"><?= fmt_lakh($init_avail) ?></div></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const bhData = <?= json_encode($bh_data_js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
const subdivCode = '<?= e($wim['subdiv_code']) ?>';
const wimId = <?= (int)$id ?>;
const ATTACHMENT_ONLY = <?= $attachment_only ? 'true' : 'false' ?>;

const ONES=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
const TENS=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
function numHelp(n){if(!n)return'';if(n<20)return ONES[n]+' ';if(n<100)return TENS[Math.floor(n/10)]+(n%10?' '+ONES[n%10]:'')+' ';if(n<1000)return ONES[Math.floor(n/100)]+' Hundred '+numHelp(n%100);if(n<100000)return numHelp(Math.floor(n/1000))+'Thousand '+numHelp(n%1000);if(n<10000000)return numHelp(Math.floor(n/100000))+'Lakh '+numHelp(n%100000);return numHelp(Math.floor(n/10000000))+'Crore '+numHelp(n%10000000);}
function toWords(n){var v=parseFloat(n);if(!v||isNaN(v))return'';var p=String(Math.round(v*100)/100).split('.');var r='Rupees '+numHelp(parseInt(p[0],10)).trim();if(p[1]){var px=parseInt(p[1].padEnd(2,'0').slice(0,2),10);if(px>0)r+=' and '+numHelp(px).trim()+' Paise';}return r+' Only';}
function fmtLakh(n){n=parseFloat(n)||0;if(n>=10000000)return(n/10000000).toFixed(2)+'Cr';if(n>=100000)return(n/100000).toFixed(2)+'L';return '₹'+n.toLocaleString('en-IN',{maximumFractionDigits:0});}

function fetchWimBudget(){
  if(ATTACHMENT_ONLY){return;}
  var isDeposit=document.getElementById('is-deposit-work').checked;
  if(isDeposit){
    document.getElementById('bh-code-display').value='DW';
    document.getElementById('bh-allotted').value='N/A';
    document.getElementById('bh-available').value='N/A';
    document.getElementById('panel-bh-name').textContent='Deposit Work';
    document.getElementById('panel-bh-code').textContent='DW';
    document.getElementById('panel-bar').style.width='0%';
    document.getElementById('panel-bar').className='bar bar-ok';
    document.getElementById('panel-pct-used').textContent='0% used';
    document.getElementById('panel-pct-free').textContent='100% free';
    document.getElementById('panel-allotted').textContent='N/A';
    document.getElementById('panel-used').textContent='N/A';
    document.getElementById('panel-avail').textContent='N/A';
    document.getElementById('budget-warn').style.display='none';
    return;
  }
  var bhCode=document.getElementById('bh-select').value;
  var bh=bhData[bhCode]; if(!bh)return;
  document.getElementById('bh-code-display').value=bh.code;
  document.getElementById('panel-bh-name').textContent=bh.name;
  document.getElementById('panel-bh-code').textContent=bh.code;
  fetch('/jvvnl/ajax_budget.php?code='+encodeURIComponent(bhCode)+'&subdiv='+encodeURIComponent(subdivCode)+'&memo_type=wim&exclude='+wimId)
    .then(function(r){return r.json();}).then(function(d){
      var al=parseFloat(d.allotted)||0,us=parseFloat(d.used)||0,av=parseFloat(d.available)||0;
      var pct=al>0?Math.min(100,Math.round((us/al)*100)):0;
      document.getElementById('bh-allotted').value=al.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
      var avEl=document.getElementById('bh-available');
      avEl.value=av.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
      avEl.style.color=av<0?'var(--err)':'var(--ok)';
      var bar=document.getElementById('panel-bar');
      bar.style.width=pct+'%';
      bar.className='bar '+(pct>85?'bar-err':pct>65?'bar-warn':'bar-ok');
      document.getElementById('panel-pct-used').textContent=pct+'% used';
      document.getElementById('panel-pct-free').textContent=(100-pct)+'% free';
      document.getElementById('panel-allotted').textContent=fmtLakh(al);
      document.getElementById('panel-used').textContent=fmtLakh(us);
      var avP=document.getElementById('panel-avail');
      avP.textContent=fmtLakh(av); avP.style.color=av<0?'var(--err)':'var(--ok)';
      checkBudget(av);
    }).catch(function(){});
}

document.getElementById('amount-input').addEventListener('input',function(){
  if(ATTACHMENT_ONLY){return;}
  document.getElementById('amount-words').textContent=toWords(this.value)||'';
  if(document.getElementById('is-deposit-work').checked){return;}
  checkBudget();
});
document.getElementById('bh-select').addEventListener('change',fetchWimBudget);
function syncDepositWork(){
  var isDeposit=document.getElementById('is-deposit-work').checked;
  var budgetSection=document.getElementById('budget-section');
  var bhSelect=document.getElementById('bh-select');
  var amountLabel=document.getElementById('amount-label');
  budgetSection.style.display=isDeposit?'none':'';
  bhSelect.required=!isDeposit;
  amountLabel.textContent=isDeposit?'Sanctioned Amount (₹)':'Estimated Amount (₹)';
}
if(!ATTACHMENT_ONLY){
document.getElementById('is-deposit-work').addEventListener('change',function(){syncDepositWork();fetchWimBudget();});
}
function checkBudget(ov){
  var amt=parseFloat(document.getElementById('amount-input').value)||0;
  var av=ov!==undefined?parseFloat(ov)||0:parseFloat(document.getElementById('bh-available').value.replace(/,/g,''))||0;
  document.getElementById('budget-warn').style.display=(amt>0&&amt>av)?'block':'none';
}
document.addEventListener('DOMContentLoaded',function(){syncDepositWork();fetchWimBudget();});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

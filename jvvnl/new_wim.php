<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/wim_material_estimate.php';
require_once __DIR__ . '/includes/wim_technical_metadata.php';
if (is_cashier()) { header('Location: /jvvnl/cashier.php'); exit; }
if (is_se()) { header('Location: /jvvnl/se_dashboard.php'); exit; }

$pdo = get_db();
$fy  = get_financial_year();

$subs = get_user_subdivisions($pdo, (int)($_SESSION['user_id'] ?? 0));
$bhs  = get_user_budget_heads($pdo,  (int)($_SESSION['user_id'] ?? 0));
$errors = [];

$f = [
    'subdiv_code'      => '',
    'is_deposit_work'  => '0',
    'work_name'        => '',
    'sanction_number'  => '',
    'work_description' => '',
    'material_details' => '',
    'amount'           => '',
    'budget_head_code' => '',
    'secondary_budget_head_code' => '',
    'prepared_by'      => clean_person_name($_SESSION['user_name'] ?? ''),
    'remarks'          => '',
    'wim_date'         => date('Y-m-d'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $f = array_merge($f, $_POST);
    $is_deposit_work = !empty($f['is_deposit_work']);
    $f['prepared_by'] = clean_person_name($f['prepared_by'] ?? '');
    $f['amount'] = floatval(str_replace(',', '', $f['amount'] ?? 0));

    if (empty($f['subdiv_code'])) {
        $errors[] = 'Please select a subdivision.';
    }
    if (empty($f['work_name'])) {
        $errors[] = 'Work name is required.';
    }
    if ($f['amount'] <= 0) {
        $errors[] = $is_deposit_work ? 'Please enter a valid sanctioned amount.' : 'Please enter a valid amount.';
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
        try {
            $primary_head_amount = 0.0;
            $secondary_head_amount = 0.0;
            $secondary_allotted = null;
            $secondary_available = null;
            $secondary_bh_name = null;

            if ($is_deposit_work) {
                $f['budget_head_code'] = 'DW';
                $bh = ['name' => 'Deposit Work'];
                $allotted = 0.0;
                $available = 0.0;
                $primary_head_amount = $f['amount'];
            } else {
                $bh_q = $pdo->prepare('SELECT * FROM budget_heads WHERE code=?');
                $bh_q->execute([$f['budget_head_code']]);
                $bh = $bh_q->fetch();
                if (!$bh) {
                    throw new RuntimeException('Invalid primary budget head selected.');
                }

                $sub_allot = get_subdiv_allotment($pdo, $f['subdiv_code'], $f['budget_head_code']);
                $allotted  = $sub_allot > 0 ? $sub_allot : floatval($bh['allotted'] ?? 0);

                // When budget is at circle level (no subdiv allotment), count usage
                // across ALL subdivisions so the shared pool depletes correctly.
                $used_subdiv = $sub_allot > 0 ? $f['subdiv_code'] : null;
                $wim_used  = get_wim_budget_used($pdo, $f['budget_head_code'], $used_subdiv);
                $available = $allotted - $wim_used;

                $primary_head_amount = min($f['amount'], max(0.0, $available));
                $secondary_head_amount = max(0.0, $f['amount'] - $primary_head_amount);
                if ($secondary_head_amount > 0) {
                    $f['secondary_budget_head_code'] = trim((string)($f['secondary_budget_head_code'] ?? ''));
                    if ($f['secondary_budget_head_code'] === '') {
                        $errors[] = 'Primary budget is short. Please select additional budget head.';
                    } elseif ($f['secondary_budget_head_code'] === $f['budget_head_code']) {
                        $errors[] = 'Additional budget head must be different from primary head.';
                    } else {
                        $sbh_q = $pdo->prepare('SELECT * FROM budget_heads WHERE code=?');
                        $sbh_q->execute([$f['secondary_budget_head_code']]);
                        $sbh = $sbh_q->fetch();
                        if (!$sbh) {
                            $errors[] = 'Invalid additional budget head selected.';
                        } else {
                            $s_sub_allot = get_subdiv_allotment($pdo, $f['subdiv_code'], $f['secondary_budget_head_code']);
                            $secondary_allotted = $s_sub_allot > 0 ? $s_sub_allot : floatval($sbh['allotted'] ?? 0);
                            // Circle-level: count all subdivisions' usage
                            $s_used_subdiv = $s_sub_allot > 0 ? $f['subdiv_code'] : null;
                            $s_wim_used = get_wim_budget_used($pdo, $f['secondary_budget_head_code'], $s_used_subdiv);
                            $secondary_available = $secondary_allotted - $s_wim_used;
                            if ($secondary_available + 0.009 < $secondary_head_amount) {
                                $errors[] = 'Additional budget head does not have enough available balance.';
                            }
                            $secondary_bh_name = $sbh['name'] ?? '';
                        }
                    }
                }
            }
            if (!empty($errors)) {
                throw new RuntimeException('Validation failed.');
            }

            $amount_words = number_to_words($f['amount']);

            $wim_serial_q = $pdo->prepare('SELECT COUNT(*) FROM wim_memos WHERE subdiv_code=? AND financial_year=?');
            $wim_serial_q->execute([$f['subdiv_code'], $fy]);
            $serial = str_pad((string)(intval($wim_serial_q->fetchColumn()) + 1), 3, '0', STR_PAD_LEFT);
            $wim_suffix = $is_deposit_work ? 'DW' : $f['budget_head_code'];
            if (!$is_deposit_work && $secondary_head_amount > 0 && !empty($f['secondary_budget_head_code'])) {
                $wim_suffix .= '-' . $f['secondary_budget_head_code'];
            }
            $wim_number = 'WIM/' . $f['subdiv_code'] . '/' . $serial . '/' . $fy . '/' . $wim_suffix;

            $sub_q = $pdo->prepare('SELECT * FROM subdivisions WHERE code=?');
            $sub_q->execute([$f['subdiv_code']]);
            $sub = $sub_q->fetch();

            $stmt = $pdo->prepare("INSERT INTO wim_memos
                (wim_number, financial_year, subdiv_code, wim_date, office_name, office_type,
                 work_name, sanction_number, work_description, material_details,
                 budget_head_code, budget_head_name, budget_allotted, budget_available,
                 secondary_budget_head_code, secondary_budget_head_name, secondary_budget_allotted, secondary_budget_available,
                 primary_head_amount, secondary_head_amount,
                 amount, amount_words, prepared_by, remarks, technical_metadata, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $wim_number, $fy, $f['subdiv_code'],
                $f['wim_date'] ?: date('Y-m-d'),
                $sub['name'] ?? '', $sub['type'] ?? '',
                $f['work_name'], $f['sanction_number'] ?? '',
                $f['work_description'] ?? '', $f['material_details'] ?? '',
                $f['budget_head_code'], $bh['name'] ?? '',
                $allotted, $available,
                $secondary_head_amount > 0 ? $f['secondary_budget_head_code'] : null,
                $secondary_head_amount > 0 ? $secondary_bh_name : null,
                $secondary_head_amount > 0 ? $secondary_allotted : null,
                $secondary_head_amount > 0 ? $secondary_available : null,
                $primary_head_amount,
                $secondary_head_amount,
                $f['amount'], $amount_words,
                $f['prepared_by'] ?: ($_SESSION['user_name'] ?? ''), $f['remarks'] ?? '',
                wim_technical_metadata_value(),
                $_SESSION['user_id']
            ]);
            $saved_id = $pdo->lastInsertId();

            audit($pdo, 'wim_created', 'wim', $wim_number, null,
                ['work_name' => $f['work_name'], 'amount' => $f['amount'], 'office' => $sub['name'] ?? '']);

            $attachWarn = '';
            if (!empty($_FILES['material_estimate_pdf']['name']) && (int)$_FILES['material_estimate_pdf']['error'] === UPLOAD_ERR_OK) {
                $upErr = wim_save_material_pdf($pdo, (int)$saved_id, $_FILES['material_estimate_pdf']);
                if ($upErr !== null) {
                    $attachWarn = ' Store/estimate PDF was not attached: ' . $upErr . ' You can add it while this WIM is pending.';
                }
            }

            set_flash($attachWarn !== '' ? 'warning' : 'success', 'WIM ' . $wim_number . ' created successfully.' . $attachWarn);
            header('Location: /jvvnl/print_wim.php?id=' . intval($saved_id) . '&new=1');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Database error: run migrate_wim.php, migrate_wim_split_budget.php and migrate_wim_technical_metadata.php if needed. ' . $e->getMessage();
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'Validation failed.') {
                $errors[] = $e->getMessage();
            }
        }
    }
}

// Initial budget-split visibility/state for first render (also works if JS fails).
$init_primary_available = 0.0;
$init_secondary_need = 0.0;
$init_secondary_available = null;
$init_show_secondary = false;
$init_is_deposit = !empty($f['is_deposit_work']);
if (!$init_is_deposit && !empty($f['subdiv_code']) && !empty($f['budget_head_code'])) {
    $ibh = $pdo->prepare('SELECT allotted FROM budget_heads WHERE code=?');
    $ibh->execute([$f['budget_head_code']]);
    $ihead_allotted = floatval($ibh->fetchColumn() ?? 0);
    $isub_allot = get_subdiv_allotment($pdo, $f['subdiv_code'], $f['budget_head_code']);
    $iallotted = $isub_allot > 0 ? $isub_allot : $ihead_allotted;
    // Circle-level: count all subdivisions' usage so pool depletes correctly
    $iused_subdiv = $isub_allot > 0 ? $f['subdiv_code'] : null;
    $iused = get_wim_budget_used($pdo, $f['budget_head_code'], $iused_subdiv);
    $init_primary_available = $iallotted - $iused;
    $iamount = floatval($f['amount'] ?? 0);
    $init_secondary_need = max(0.0, $iamount - max(0.0, $init_primary_available));
    $init_show_secondary = ($init_secondary_need > 0.009) || !empty($f['secondary_budget_head_code']);
    if (!empty($f['secondary_budget_head_code'])) {
        $ibh2 = $pdo->prepare('SELECT allotted FROM budget_heads WHERE code=?');
        $ibh2->execute([$f['secondary_budget_head_code']]);
        $ihead2_allotted = floatval($ibh2->fetchColumn() ?? 0);
        $isub2_allot = get_subdiv_allotment($pdo, $f['subdiv_code'], $f['secondary_budget_head_code']);
        $iallotted2 = $isub2_allot > 0 ? $isub2_allot : $ihead2_allotted;
        // Circle-level: count all subdivisions' usage
        $iused2_subdiv = $isub2_allot > 0 ? $f['subdiv_code'] : null;
        $iused2 = get_wim_budget_used($pdo, $f['secondary_budget_head_code'], $iused2_subdiv);
        $init_secondary_available = $iallotted2 - $iused2;
    }
}

require_once __DIR__ . '/includes/header.php';
show_flash();
?>
<div class="topbar">
  <div>
    <h1>📐 New Work Identification Memo</h1>
    <p>WIM — AO Office Jhalawar | FY 20<?= e($fy) ?></p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/wim_list.php" class="btn btn-secondary">← WIM Register</a>
  </div>
</div>

<?php foreach ($errors as $err): ?>
<div class="alert alert-err">⚠️ <?= e($err) ?></div>
<?php endforeach; ?>

<div class="grid-main">
  <div class="card">
    <div class="card-header">
      <span class="card-title">WIM Details</span>
      <span class="tag">Work Identification Memo</span>
    </div>
    <div class="card-body">
      <form method="POST" action="" id="wim-form" enctype="multipart/form-data">
        <?= csrf_field() ?>

        <div class="form-section-title">1. Office / Subdivision</div>
        <div class="form-row">
          <div class="form-group">
            <label>Subdivision / Office</label>
            <select name="subdiv_code" id="subdiv-select" required>
              <option value="">-- Select Office --</option>
              <?php foreach ($subs as $s): ?>
              <option value="<?= e($s['code']) ?>" <?= ($f['subdiv_code'] === $s['code']) ? 'selected' : '' ?>>
                <?= e($s['name']) ?> (<?= e($s['type']) ?>)
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>WIM Date</label>
            <input type="date" name="wim_date" value="<?= e($f['wim_date']) ?>" required>
          </div>
        </div>
        <div class="form-group">
          <label>WIM Number (Auto-generated)</label>
          <div class="ao-display" id="wim-number-preview">Select subdivision and budget head to preview WIM number</div>
        </div>
        <div class="form-group">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
            <input type="checkbox" name="is_deposit_work" id="is-deposit-work" value="1" <?= !empty($f['is_deposit_work']) ? 'checked' : '' ?>>
            Deposit work (no budget head required, WIM code uses <strong>DW</strong>)
          </label>
        </div>

        <div class="form-section-title">2. Work Details</div>
        <div class="form-group">
          <label>Name of Work <span style="color:var(--err)">*</span></label>
          <input type="text" name="work_name" value="<?= e($f['work_name']) ?>"
            placeholder="e.g. HT Line Extension at Village Rampur, Jhalawar" required>
        </div>
        <div class="form-group">
          <label>Sanction / Estimate Number</label>
          <input type="text" name="sanction_number" value="<?= e($f['sanction_number']) ?>"
            placeholder="e.g. SE/Kota/Est/2024-25/456">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Scope of Work / Description</label>
            <textarea name="work_description" rows="3"
              placeholder="Describe the work to be executed..."><?= e($f['work_description']) ?></textarea>
          </div>
          <div class="form-group">
            <label>Store / materials estimate (PDF)</label>
            <input type="file" name="material_estimate_pdf" accept="application/pdf,.pdf" style="max-width:100%">
            <p class="text-sm mt-4" style="color:var(--text3)">Upload the bill of materials or sanctioned estimate PDF. It appears below the WIM on the print screen (embedded viewer).</p>
            <label class="text-sm mt-4" style="display:block;color:var(--text2)">Short notes (optional)</label>
            <textarea name="material_details" rows="2"
              placeholder="Brief text list if needed (e.g. key items); optional when PDF is attached."><?= e($f['material_details']) ?></textarea>
          </div>
        </div>

        <div class="form-section-title">3. Estimated Work Value</div>
        <div class="form-row">
          <div class="form-group">
            <label id="amount-label">Estimated Amount (₹) <span style="color:var(--err)">*</span></label>
            <input type="number" name="amount" id="amount-input" step="0.01" min="0"
              value="<?= e($f['amount']) ?>" required style="font-size:18px;font-weight:700">
            <div class="amount-words" id="amount-words">
              <?php
              $am = floatval($f['amount']);
              echo $am > 0 ? e(number_to_words($am)) : 'Amount in words will appear here...';
              ?>
            </div>
          </div>
        </div>

        <div id="budget-section">
        <div class="form-section-title">4. Budget Details</div>
        <div class="form-row">
          <div class="form-group">
            <label>Budget Head <span style="color:var(--err)">*</span></label>
            <select name="budget_head_code" id="bh-select">
              <option value="">-- Select Budget Head --</option>
              <?php foreach ($bhs as $bh): ?>
              <option value="<?= e($bh['code']) ?>" <?= ($f['budget_head_code'] === $bh['code']) ? 'selected' : '' ?>>
                <?= e($bh['name']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Budget Head Code</label>
            <input type="text" id="bh-code-display" value="<?= e($f['budget_head_code']) ?>"
              readonly style="font-family:'Courier New',monospace">
          </div>
        </div>
        <div id="secondary-budget-wrap" style="<?= $init_show_secondary ? '' : 'display:none' ?>">
          <div class="form-row">
            <div class="form-group">
              <label>Additional Budget Head (auto-required if primary is short)</label>
              <select name="secondary_budget_head_code" id="bh2-select">
                <option value="">-- Select Additional Budget Head --</option>
                <?php foreach ($bhs as $bh): ?>
                <option value="<?= e($bh['code']) ?>" <?= (($f['secondary_budget_head_code'] ?? '') === $bh['code']) ? 'selected' : '' ?>>
                  <?= e($bh['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Additional Head Code</label>
              <input type="text" id="bh2-code-display" value="<?= e($f['secondary_budget_head_code'] ?? '') ?>"
                readonly style="font-family:'Courier New',monospace">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>Required from Additional Head (₹)</label>
              <input type="text" id="bh2-required" readonly value="<?= number_format($init_secondary_need, 2, '.', ',') ?>">
            </div>
            <div class="form-group">
              <label>Additional Head Available (₹)</label>
              <input type="text" id="bh2-available" readonly value="<?= $init_secondary_available !== null ? number_format($init_secondary_available, 2, '.', ',') : '' ?>">
            </div>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>WIM Budget Allotted (₹)</label>
            <input type="text" id="bh-allotted" readonly value="">
          </div>
          <div class="form-group">
            <label>WIM Budget Available (₹)</label>
            <input type="text" id="bh-available" readonly value="">
          </div>
        </div>
        <div id="budget-warn" class="alert alert-warn" style="display:none">
          ⚠️ Amount exceeds WIM budget available. Verify before saving.
        </div>
        </div>

        <div class="form-section-title">5. Prepared By</div>
        <div class="form-row">
          <div class="form-group">
            <label>Prepared By</label>
            <input type="text" name="prepared_by" value="<?= e($f['prepared_by']) ?>" required>
          </div>
          <div class="form-group">
            <label>Remarks (Optional)</label>
            <input type="text" name="remarks" value="<?= e($f['remarks']) ?>">
          </div>
        </div>

        <div class="btn-group">
          <button type="submit" class="btn btn-primary">💾 Save WIM</button>
          <a href="/jvvnl/wim_list.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">WIM Budget Status</span>
        <span style="font-size:11px;padding:2px 9px;border-radius:12px;font-weight:600;background:#f0fdf4;color:#166534">WIM Budget</span>
      </div>
      <div class="card-body">
        <div style="font-size:13px;font-weight:600;color:var(--navy)" id="panel-bh-name">Select a budget head</div>
        <div style="font-family:'Courier New',monospace;font-size:11px;color:var(--text3);margin-top:3px" id="panel-bh-code"></div>
        <div class="bar-wrap" style="margin-top:12px">
          <div class="bar bar-ok" id="panel-bar" style="width:0%"></div>
        </div>
        <div class="bnum"><span id="panel-pct-used">0% used</span><span id="panel-pct-free">100% free</span></div>
        <div class="budget-nums" style="margin-top:12px">
          <div class="bnum-box"><div class="bnum-label">Allotted</div><div class="bnum-val" id="panel-allotted">—</div></div>
          <div class="bnum-box"><div class="bnum-label">WIM Used</div><div class="bnum-val" style="color:var(--gold)" id="panel-used">—</div></div>
          <div class="bnum-box"><div class="bnum-label">Available</div><div class="bnum-val" id="panel-avail" style="color:var(--ok)">—</div></div>
        </div>
        <p class="text-sm" style="margin-top:12px;color:var(--text3)">WIM pending/approved/issued amounts are counted as used. Cash Memo amounts are separate.</p>
      </div>
    </div>
  </div>
</div>

<script>
const ONES=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten',
  'Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
const TENS=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
function numHelp(n){if(!n)return"";if(n<20)return ONES[n]+" ";if(n<100)return TENS[Math.floor(n/10)]+(n%10?" "+ONES[n%10]:"")+" ";if(n<1000)return ONES[Math.floor(n/100)]+" Hundred "+numHelp(n%100);if(n<100000)return numHelp(Math.floor(n/1000))+"Thousand "+numHelp(n%1000);if(n<10000000)return numHelp(Math.floor(n/100000))+"Lakh "+numHelp(n%100000);return numHelp(Math.floor(n/10000000))+"Crore "+numHelp(n%10000000);}
function toWords(n){var v=parseFloat(n);if(!v||isNaN(v))return"";var p=String(Math.round(v*100)/100).split(".");var r="Rupees "+numHelp(parseInt(p[0],10)).trim();if(p[1]){var px=parseInt(p[1].padEnd(2,"0").slice(0,2),10);if(px>0)r+=" and "+numHelp(px).trim()+" Paise";}return r+" Only";}
function fmtLakh(n){n=parseFloat(n)||0;if(n>=10000000)return(n/10000000).toFixed(2)+"Cr";if(n>=100000)return(n/100000).toFixed(2)+"L";return"₹"+n.toLocaleString("en-IN",{maximumFractionDigits:0});}

function fetchWimBudget(){
  var isDeposit=document.getElementById("is-deposit-work").checked;
  if(isDeposit){
    document.getElementById("secondary-budget-wrap").style.display="none";
    document.getElementById("bh2-select").required=false;
    document.getElementById("bh2-code-display").value="";
    document.getElementById("bh2-required").value="0.00";
    document.getElementById("bh2-available").value="";
    document.getElementById("bh-code-display").value="DW";
    document.getElementById("bh-allotted").value="N/A";
    document.getElementById("bh-available").value="N/A";
    document.getElementById("panel-bh-name").textContent="Deposit Work";
    document.getElementById("panel-bh-code").textContent="DW";
    document.getElementById("panel-bar").style.width="0%";
    document.getElementById("panel-bar").className="bar bar-ok";
    document.getElementById("panel-pct-used").textContent="0% used";
    document.getElementById("panel-pct-free").textContent="100% free";
    document.getElementById("panel-allotted").textContent="N/A";
    document.getElementById("panel-used").textContent="N/A";
    document.getElementById("panel-avail").textContent="N/A";
    document.getElementById("budget-warn").style.display="none";
    return;
  }
  var bhCode=document.getElementById("bh-select").value;
  var subdivCode=document.getElementById("subdiv-select").value;
  if(!bhCode||!subdivCode)return;
  document.getElementById("bh-code-display").value=bhCode;
  fetch("/jvvnl/ajax_budget.php?code="+encodeURIComponent(bhCode)+"&subdiv="+encodeURIComponent(subdivCode)+"&memo_type=wim")
    .then(function(r){return r.json();}).then(function(d){
      var al=parseFloat(d.allotted)||0,us=parseFloat(d.used)||0,av=parseFloat(d.available)||0;
      var pct=al>0?Math.min(100,Math.round((us/al)*100)):0;
      document.getElementById("bh-allotted").value=al.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2});
      var avEl=document.getElementById("bh-available");
      avEl.value=av.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2});
      avEl.style.color=av<0?"var(--err)":"var(--ok)";
      document.getElementById("panel-bh-code").textContent=bhCode;
      var bar=document.getElementById("panel-bar");
      bar.style.width=pct+"%";
      bar.className="bar "+(pct>85?"bar-err":pct>65?"bar-warn":"bar-ok");
      document.getElementById("panel-pct-used").textContent=pct+"% used";
      document.getElementById("panel-pct-free").textContent=(100-pct)+"% free";
      document.getElementById("panel-allotted").textContent=fmtLakh(al);
      document.getElementById("panel-used").textContent=fmtLakh(us);
      var avP=document.getElementById("panel-avail");
      avP.textContent=fmtLakh(av); avP.style.color=av<0?"var(--err)":"var(--ok)";
      var amt=parseFloat(document.getElementById("amount-input").value)||0;
      document.getElementById("budget-warn").style.display=(amt>0&&amt>av)?"block":"none";
      updateSecondaryBudgetRequirement(av);
    }).catch(function(){});
}

function fetchSecondaryBudget(){
  var isDeposit=document.getElementById("is-deposit-work").checked;
  if(isDeposit){return;}
  var bh2=document.getElementById("bh2-select").value;
  var subdivCode=document.getElementById("subdiv-select").value;
  if(!bh2||!subdivCode){document.getElementById("bh2-available").value="";return;}
  document.getElementById("bh2-code-display").value=bh2;
  fetch("/jvvnl/ajax_budget.php?code="+encodeURIComponent(bh2)+"&subdiv="+encodeURIComponent(subdivCode)+"&memo_type=wim")
    .then(function(r){return r.json();})
    .then(function(d){
      var av=parseFloat(d.available)||0;
      var avEl=document.getElementById("bh2-available");
      avEl.value=av.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2});
      avEl.style.color=av<0?"var(--err)":"var(--ok)";
      checkSecondarySufficiency();
    }).catch(function(){});
}

function updateSecondaryBudgetRequirement(primaryAvailable){
  var isDeposit=document.getElementById("is-deposit-work").checked;
  if(isDeposit){return;}
  var amt=parseFloat(document.getElementById("amount-input").value)||0;
  var need=Math.max(0,amt-Math.max(0,parseFloat(primaryAvailable)||0));
  document.getElementById("bh2-required").value=need.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2});
  var wrap=document.getElementById("secondary-budget-wrap");
  var bh2=document.getElementById("bh2-select");
  if(need>0){
    wrap.style.display="";
    bh2.required=true;
  }else{
    wrap.style.display="none";
    bh2.required=false;
    bh2.value="";
    document.getElementById("bh2-code-display").value="";
    document.getElementById("bh2-available").value="";
    document.getElementById("budget-warn").style.display=(amt>0&&amt>(parseFloat(primaryAvailable)||0))?"block":"none";
  }
  updateWimPreview();
}

function checkSecondarySufficiency(){
  var need=parseFloat((document.getElementById("bh2-required").value||"0").replace(/,/g,""))||0;
  var av2=parseFloat((document.getElementById("bh2-available").value||"0").replace(/,/g,""))||0;
  var bh2=document.getElementById("bh2-select").value;
  if(need>0 && (!bh2 || av2<need)){
    document.getElementById("budget-warn").style.display="block";
  }
}

function updateWimPreview(){
  var code=document.getElementById("subdiv-select").value;
  var bhCode=document.getElementById("bh-select").value;
  var bh2=document.getElementById("bh2-select").value;
  var bh2Need=parseFloat((document.getElementById("bh2-required").value||"0").replace(/,/g,""))||0;
  var isDeposit=document.getElementById("is-deposit-work").checked;
  var prev=document.getElementById("wim-number-preview");
  if(!code){prev.textContent="Select subdivision and budget head to preview WIM number";return;}
  if(!isDeposit && !bhCode){prev.textContent="Select budget head to preview WIM number";return;}
  if(!isDeposit && bh2Need>0 && !bh2){prev.textContent="Primary budget is short. Select additional budget head to preview WIM number";return;}
  var q="/jvvnl/ajax_wim_preview.php?subdiv="+encodeURIComponent(code)+"&work_type="+(isDeposit?"deposit":"departmental");
  if(!isDeposit){q+="&bh="+encodeURIComponent(bhCode); if(bh2Need>0&&bh2){q+="&bh2="+encodeURIComponent(bh2);}}
  fetch(q)
    .then(function(r){return r.json();})
    .then(function(d){
      var suffix=isDeposit?"DW":(bhCode||"??");
      if(!isDeposit&&bh2Need>0&&bh2){suffix=suffix+"-"+bh2;}
      prev.textContent=d.next_wim_number||("WIM/"+code+"/001/<?= e($fy) ?>/"+suffix);
    })
    .catch(function(){
      var suffix=isDeposit?"DW":(bhCode||"??");
      if(!isDeposit&&bh2Need>0&&bh2){suffix=suffix+"-"+bh2;}
      prev.textContent="WIM/"+code+"/??/<?= e($fy) ?>/"+suffix;
    });
}

function syncDepositWork(){
  var isDeposit=document.getElementById("is-deposit-work").checked;
  var budgetSection=document.getElementById("budget-section");
  var bhSelect=document.getElementById("bh-select");
  var bh2Select=document.getElementById("bh2-select");
  var amountLabel=document.getElementById("amount-label");
  budgetSection.style.display=isDeposit?"none":"";
  bhSelect.required=!isDeposit;
  bh2Select.required=false;
  amountLabel.innerHTML=(isDeposit?"Sanctioned Amount (₹) ":"Estimated Amount (₹) ")+'<span style="color:var(--err)">*</span>';
}

document.getElementById("amount-input").addEventListener("input",function(){
  document.getElementById("amount-words").textContent=toWords(this.value)||"Amount in words will appear here...";
  if(document.getElementById("is-deposit-work").checked){return;}
  var avStr=document.getElementById("bh-available").value.replace(/,/g,"");
  var av=parseFloat(avStr)||0;
  var amt=parseFloat(this.value)||0;
  document.getElementById("budget-warn").style.display=(amt>0&&amt>av)?"block":"none";
  updateSecondaryBudgetRequirement(av);
});
document.getElementById("bh-select").addEventListener("change",function(){updateWimPreview();fetchWimBudget();});
document.getElementById("subdiv-select").addEventListener("change",function(){updateWimPreview();fetchWimBudget();});
document.getElementById("bh2-select").addEventListener("change",function(){fetchSecondaryBudget();updateWimPreview();});
document.getElementById("is-deposit-work").addEventListener("change",function(){syncDepositWork();updateWimPreview();fetchWimBudget();});
document.addEventListener("DOMContentLoaded",function(){syncDepositWork();updateWimPreview();fetchWimBudget();fetchSecondaryBudget();});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

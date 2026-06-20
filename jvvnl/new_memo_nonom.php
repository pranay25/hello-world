<?php
/**
 * New Cash Memo — Non-O&M Offices
 * Identical workflow to new_memo.php but:
 *   - Only shows subdivisions where is_om = 0
 *   - Only shows budget heads where office_category = 'non_om'
 *   - No cross-contamination with O&M budget pool
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';

$pdo = get_db();
$fy  = get_financial_year();

// ── Load Non-O&M subdivisions (filtered by is_om=0, then user prefs) ─────────
function get_nonom_subdivisions(PDO $pdo, int $user_id): array {
    try {
        $s = $pdo->prepare('SELECT subdiv_code FROM user_subdiv_prefs WHERE user_id = ?');
        $s->execute([$user_id]);
        $codes = $s->fetchAll(PDO::FETCH_COLUMN);
        if (empty($codes)) {
            return $pdo->query("SELECT * FROM subdivisions WHERE is_om = 0 ORDER BY name")->fetchAll();
        }
        $ph = implode(',', array_fill(0, count($codes), '?'));
        $st = $pdo->prepare("SELECT * FROM subdivisions WHERE code IN ($ph) AND is_om = 0 ORDER BY name");
        $st->execute($codes);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return $pdo->query("SELECT * FROM subdivisions WHERE is_om = 0 ORDER BY name")->fetchAll();
    }
}

// ── Load Non-O&M budget heads (filtered by office_category='non_om', then user prefs) ──
function get_nonom_budget_heads(PDO $pdo, int $user_id): array {
    try {
        $s = $pdo->prepare('SELECT budget_head_code FROM user_budget_head_prefs WHERE user_id = ?');
        $s->execute([$user_id]);
        $codes = $s->fetchAll(PDO::FETCH_COLUMN);
        if (empty($codes)) {
            return $pdo->query("SELECT * FROM budget_heads WHERE office_category = 'non_om' ORDER BY name")->fetchAll();
        }
        $ph = implode(',', array_fill(0, count($codes), '?'));
        $st = $pdo->prepare("SELECT * FROM budget_heads WHERE code IN ($ph) AND office_category = 'non_om' ORDER BY name");
        $st->execute($codes);
        // Fallback: if user prefs exist but none are non_om, show all non_om heads
        if (empty($st->fetchAll())) {
            return $pdo->query("SELECT * FROM budget_heads WHERE office_category = 'non_om' ORDER BY name")->fetchAll();
        }
        // Re-run since we consumed the result
        $st->execute($codes);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return $pdo->query("SELECT * FROM budget_heads WHERE office_category = 'non_om' ORDER BY name")->fetchAll();
    }
}

$uid  = (int)($_SESSION['user_id'] ?? 0);
$subs = get_nonom_subdivisions($pdo, $uid);
$bhs  = get_nonom_budget_heads($pdo, $uid);

$errors = [];

$f = [
    'subdiv_code'      => $subs[0]['code'] ?? '',
    'memo_date'        => date('Y-m-d'),
    'office_name'      => $subs[0]['name'] ?? '',
    'office_type'      => $subs[0]['type'] ?? '',
    'purpose'          => '',
    'amount'           => '',
    'payment_mode'     => 'Cash',
    'pass_order_no'    => '',
    'pass_order_date'  => '',
    'budget_head_code' => $bhs[0]['code'] ?? '',
    'prepared_by'      => clean_person_name($_SESSION['user_name'] ?? ''),
    'remarks'          => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $f = array_merge($f, $_POST);
    $f['prepared_by'] = clean_person_name($f['prepared_by'] ?? '');
    $f['amount']      = floatval(str_replace(',', '', $f['amount']));

    $line_codes_raw   = is_array($_POST['line_budget_head_code'] ?? null) ? $_POST['line_budget_head_code'] : [];
    $line_amounts_raw = is_array($_POST['line_amount'] ?? null)           ? $_POST['line_amount']           : [];
    $budget_lines     = [];

    if (empty($f['purpose']))     $errors[] = 'Purpose is required.';
    if ($f['amount'] <= 0)        $errors[] = 'Please enter a valid amount.';
    if (empty($f['office_name'])) $errors[] = 'Office name is required.';

    // Validate subdiv is non-O&M
    $subdiv_check = $pdo->prepare("SELECT is_om FROM subdivisions WHERE code = ?");
    $subdiv_check->execute([$f['subdiv_code']]);
    $subdiv_row = $subdiv_check->fetch();
    if (!$subdiv_row || $subdiv_row['is_om'] == 1) {
        $errors[] = 'Selected subdivision is not a Non-O&M office. Use the standard Memo for Payment form.';
    }

    foreach ($line_codes_raw as $i => $code_raw) {
        $code = trim((string)$code_raw);
        $amt  = floatval(str_replace(',', '', (string)($line_amounts_raw[$i] ?? '0')));
        if ($code === '' && $amt <= 0) continue;
        if ($code === '') { $errors[] = 'Please select budget head for all budget lines.'; continue; }
        if ($amt <= 0)    { $errors[] = 'Each budget line amount must be greater than zero.'; continue; }
        $budget_lines[] = ['code' => $code, 'amount' => $amt];
    }
    if (!empty($budget_lines)) $f['budget_head_code'] = $budget_lines[0]['code'];
    if (count($budget_lines) === 0) $errors[] = 'Please add at least one budget head line.';

    $seen_codes = [];
    foreach ($budget_lines as $ln) {
        if (isset($seen_codes[$ln['code']])) { $errors[] = 'Duplicate budget head selected.'; break; }
        $seen_codes[$ln['code']] = true;
    }

    if (empty($errors)) {
        $line_details = [];
        $sum_lines    = 0.0;
        foreach ($budget_lines as $ln) {
            $bh_stmt = $pdo->prepare("SELECT * FROM budget_heads WHERE code = ? AND office_category = 'non_om'");
            $bh_stmt->execute([$ln['code']]);
            $bh = $bh_stmt->fetch();
            if (!$bh) { $errors[] = "Invalid or non-O&M budget head: {$ln['code']}"; break; }

            // Non-O&M uses same budget logic — subdiv allotment or circle-level pool
            $sub_allot = get_subdiv_allotment($pdo, $f['subdiv_code'], $ln['code']);
            $allotted  = $sub_allot > 0 ? $sub_allot : floatval($bh['allotted'] ?? 0);
            $available = get_budget_available($pdo, $ln['code'], $f['subdiv_code']);

            if ($ln['amount'] > $available) {
                $errors[] = "Line amount exceeds available budget for {$bh['name']} ({$ln['code']}).";
            }
            $sum_lines    += $ln['amount'];
            $line_details[] = [
                'code'      => $ln['code'],
                'name'      => $bh['name'] ?? '',
                'amount'    => $ln['amount'],
                'allotted'  => $allotted,
                'available' => $available,
            ];
        }
        if (abs($sum_lines - floatval($f['amount'])) > 0.009) {
            $errors[] = 'Total amount must match sum of budget head line amounts.';
        }
    }

    if (empty($errors)) {
        $ao_number    = get_next_ao_number($pdo, $f['subdiv_code']);
        $amount_words = number_to_words($f['amount']);

        $sd_stmt = $pdo->prepare("SELECT type FROM subdivisions WHERE code = ?");
        $sd_stmt->execute([$f['subdiv_code']]);
        $sd = $sd_stmt->fetch();
        $f['office_type'] = $sd['type'] ?? 'Other';

        $first_line = $line_details[0];
        $ins = $pdo->prepare("INSERT INTO cash_memos
            (ao_number, financial_year, subdiv_code, memo_date, office_name, office_type,
             purpose, amount, amount_words, payment_mode,
             budget_head_code, budget_head_name, budget_allotted, budget_available,
             prepared_by, remarks, created_by, pass_order_no, pass_order_date)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        try {
            $pdo->beginTransaction();
            $ins->execute([
                $ao_number, $fy, $f['subdiv_code'], $f['memo_date'],
                $f['office_name'], $f['office_type'],
                $f['purpose'], $f['amount'], $amount_words, $f['payment_mode'],
                $first_line['code'], $first_line['name'], $first_line['allotted'], $first_line['available'],
                $f['prepared_by'], $f['remarks'], $_SESSION['user_id'],
                $f['pass_order_no'] ?: null, $f['pass_order_date'] ?: null
            ]);
            $saved_id = intval($pdo->lastInsertId());

            $line_ins = $pdo->prepare("INSERT INTO memo_budget_lines
                (memo_id, line_no, budget_head_code, budget_head_name, amount, budget_allotted, budget_available)
                VALUES (?,?,?,?,?,?,?)");
            foreach ($line_details as $idx => $ln) {
                $line_ins->execute([
                    $saved_id, $idx + 1, $ln['code'], $ln['name'],
                    $ln['amount'], $ln['allotted'], $ln['available']
                ]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Unable to save memo. Please try again.';
        }

        if (empty($errors)) {
            try { notify_memo_created($pdo, $saved_id); } catch (Exception $e) {}
            audit($pdo, 'memo_created', 'memo', $ao_number, null, ['office' => $f['office_name'], 'amount' => $f['amount']]);
            set_flash('success', "Memo for Payment $ao_number saved successfully!");
            header("Location: /jvvnl/print_memo.php?id=$saved_id&new=1");
            exit;
        }
    } elseif ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// ── AO preview map ────────────────────────────────────────────────────────────
$ao_map = [];
foreach ($subs as $s) {
    try { $ao_map[$s['code']] = get_next_ao_number($pdo, $s['code']); }
    catch (Exception $e) { $ao_map[$s['code']] = $s['code'] . '/001/' . $fy; }
}

// ── Initial panel values ──────────────────────────────────────────────────────
$init_subdiv     = $f['subdiv_code'];
$init_bh_code    = $f['budget_head_code'];
$bh_selected     = array_values(array_filter($bhs, fn($b) => $b['code'] === $init_bh_code))[0] ?? null;
$init_sub_allot  = $bh_selected ? get_subdiv_allotment($pdo, $init_subdiv, $init_bh_code) : 0;
$init_allotted   = $init_sub_allot > 0 ? $init_sub_allot : floatval($bh_selected['allotted'] ?? 0);
$is_subdiv_allot = $init_sub_allot > 0;
$init_used       = $bh_selected ? get_budget_used($pdo, $init_bh_code, $is_subdiv_allot ? $init_subdiv : null, ['provisional', 'disbursed']) : 0;
$init_avail      = $init_allotted - $init_used;
$init_pct        = $init_allotted > 0 ? min(100, round(($init_used / $init_allotted) * 100)) : 0;
$preview_ao      = $ao_map[$init_subdiv] ?? '';

$bh_data_js = [];
foreach ($bhs as $bh) {
    $bh_data_js[$bh['code']] = ['code' => $bh['code'], 'name' => $bh['name'], 'allotted' => $bh['allotted']];
}

$line_form_rows = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pc = $_POST['line_budget_head_code'] ?? [];
    $pa = $_POST['line_amount'] ?? [];
    if (is_array($pc) && is_array($pa)) {
        foreach ($pc as $i => $c) {
            $line_form_rows[] = ['code' => trim((string)$c), 'amount' => trim((string)($pa[$i] ?? ''))];
        }
    }
}
if (empty($line_form_rows)) {
    $line_form_rows[] = ['code' => $init_bh_code, 'amount' => $f['amount'] > 0 ? (string)$f['amount'] : ''];
}

// No non-O&M subdivisions configured yet?
$no_subs = empty($subs);
$no_bhs  = empty($bhs);

require_once __DIR__ . '/includes/header.php';
?>

<div class="topbar">
  <div>
    <h1>New Memo for Payment — Non-O&amp;M</h1>
    <p>AO Office, Jhalawar — Jaipur Vidyut Vitran Nigam Limited — FY 20<?= $fy ?></p>
  </div>
  <div>
    <span style="background:#fdf4ff;color:#7e22ce;border:1px solid #e9d5ff;padding:4px 12px;border-radius:12px;font-size:12px;font-weight:600">
      Non-O&amp;M Budget Pool
    </span>
  </div>
</div>

<?php if ($no_subs): ?>
<div class="alert alert-warn">
  ⚠️ No Non-O&amp;M subdivisions configured yet.
  <a href="/jvvnl/admin/subdivisions.php" style="font-weight:600">→ Add Non-O&amp;M subdivisions</a>
</div>
<?php endif; ?>

<?php if ($no_bhs): ?>
<div class="alert alert-warn">
  ⚠️ No Non-O&amp;M budget heads configured yet.
  <a href="/jvvnl/admin/budget_heads.php" style="font-weight:600">→ Add Non-O&amp;M budget heads</a>
</div>
<?php endif; ?>

<?php foreach ($errors as $err): ?>
  <div class="alert alert-err">⚠️ <?= e($err) ?></div>
<?php endforeach; ?>

<?php if (!$no_subs && !$no_bhs): ?>
<div class="grid-main">

  <!-- MAIN FORM -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Memo for Payment Details</span>
      <span class="tag">AO Number auto-generated on save</span>
    </div>
    <div class="card-body">
      <form method="POST" action="" id="memo-form">
        <?= csrf_field() ?>

        <div class="form-section-title">1. Office / Subdivision Details</div>
        <div class="form-row">
          <div class="form-group">
            <label>AO Number Preview</label>
            <div class="ao-display" id="ao-preview"><?= e($preview_ao) ?></div>
            <p class="text-sm mt-4">Code + Serial + Financial Year</p>
          </div>
          <div class="form-group">
            <label>Date</label>
            <input type="date" name="memo_date" value="<?= e($f['memo_date']) ?>" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Select Non-O&amp;M Office</label>
            <select name="subdiv_code" id="subdiv_select">
              <?php foreach ($subs as $s): ?>
              <option value="<?= e($s['code']) ?>"
                data-name="<?= e($s['name']) ?>"
                <?= $f['subdiv_code'] === $s['code'] ? 'selected' : '' ?>>
                <?= e($s['name']) ?> (<?= e($s['type']) ?>)
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Office Name (Editable if needed)</label>
            <input type="text" name="office_name" id="office_name"
              value="<?= e($f['office_name']) ?>" placeholder="Office name" required>
          </div>
        </div>

        <div class="form-section-title">2. Purpose &amp; Amount</div>
        <div class="form-group">
          <label>Purpose (for which amount is required)</label>
          <textarea name="purpose" rows="3" placeholder="Describe the purpose clearly..." required><?= e($f['purpose']) ?></textarea>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Pass Order No. <span style="font-weight:400;color:var(--text3);font-size:12px">(optional)</span></label>
            <input type="text" name="pass_order_no" maxlength="100"
              placeholder="e.g. 123/XEN/2025"
              value="<?= e($f['pass_order_no']) ?>">
          </div>
          <div class="form-group">
            <label>Pass Order Date <span style="font-weight:400;color:var(--text3);font-size:12px">(optional)</span></label>
            <input type="date" name="pass_order_date"
              value="<?= e($f['pass_order_date']) ?>">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Total Amount Required (Rs.)</label>
            <input type="number" name="amount" id="amount-input" step="0.01" min="0"
              value="<?= $f['amount'] > 0 ? e($f['amount']) : '' ?>"
              placeholder="0.00" required readonly style="font-size:18px;font-weight:700;background:#f8faff">
            <div class="amount-words" id="amount-words">
              <?= $f['amount'] > 0 ? e(number_to_words($f['amount'])) : 'Amount in words will appear here...' ?>
            </div>
            <p class="text-sm mt-4">Auto-calculated from budget head line amounts below</p>
          </div>
          <div class="form-group">
            <label>Payment Mode</label>
            <div style="display:flex;flex-wrap:wrap;gap:14px 20px;align-items:center;margin-top:8px">
              <?php foreach (['Cash','Cheque','RTGS/NEFT'] as $pm): ?>
              <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
                <input type="radio" name="payment_mode" value="<?= e($pm) ?>" <?= $f['payment_mode'] === $pm ? 'checked' : '' ?> required>
                <?= e($pm) ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="form-section-title">3. Budget Head Split</div>
        <div id="budget-lines-wrap">
          <?php foreach ($line_form_rows as $i => $row): ?>
          <div class="form-row budget-line-row" data-line-index="<?= $i ?>" style="align-items:flex-end">
            <div class="form-group">
              <label><?= $i === 0 ? 'Budget Head Name' : 'Budget Head Name (Line ' . ($i + 1) . ')' ?></label>
              <select name="line_budget_head_code[]" class="line-bh-select">
                <?php foreach ($bhs as $bh): ?>
                <option value="<?= e($bh['code']) ?>" <?= $row['code'] === $bh['code'] ? 'selected' : '' ?>><?= e($bh['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Head Code</label>
              <input type="text" class="line-bh-code" value="<?= e($row['code']) ?>" readonly style="font-family:'Courier New',monospace">
            </div>
            <div class="form-group">
              <label>Line Amount (Rs.)</label>
              <input type="number" name="line_amount[]" class="line-amount" step="0.01" min="0" value="<?= e($row['amount']) ?>" required>
            </div>
            <div class="form-group">
              <label>Available</label>
              <input type="text" class="line-available" value="Loading..." readonly>
            </div>
            <div class="form-group" style="max-width:120px">
              <button type="button" class="btn btn-secondary line-remove-btn" style="padding:8px 10px">Remove</button>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="btn-group" style="margin-top:8px">
          <button type="button" id="add-budget-line" class="btn btn-secondary">+ Add Budget Head</button>
        </div>
        <div id="budget-warn" class="alert alert-warn" style="display:none">
          ⚠️ One or more budget lines exceed available budget. Please correct before saving.
        </div>

        <div class="form-section-title">4. Authorization</div>
        <div class="form-row">
          <div class="form-group">
            <label>Prepared By</label>
            <input type="text" name="prepared_by" value="<?= e($f['prepared_by']) ?>" required>
          </div>
          <div class="form-group">
            <label>Remarks (Optional)</label>
            <input type="text" name="remarks" value="<?= e($f['remarks']) ?>" placeholder="Any additional remarks...">
          </div>
        </div>

        <div class="btn-group">
          <button type="submit" class="btn btn-primary">💾 Save and Preview Memo</button>
          <a href="/jvvnl/dashboard.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <!-- RIGHT PANEL -->
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Budget Status</span>
        <span id="panel-src-badge" style="font-size:11px;padding:2px 9px;border-radius:12px;font-weight:600;
          background:<?= $is_subdiv_allot ? '#f0fdf4' : '#fdf4ff' ?>;
          color:<?= $is_subdiv_allot ? '#166534' : '#7e22ce' ?>">
          <?= $is_subdiv_allot ? 'Office Allotment' : 'Non-O&M Pool' ?>
        </span>
      </div>
      <div class="card-body">
        <div style="font-size:13px;font-weight:600;color:var(--navy)" id="panel-bh-name">
          <?= $bh_selected ? e($bh_selected['name']) : 'Select a budget head' ?>
        </div>
        <div style="font-family:'Courier New',monospace;font-size:11px;color:var(--text3);margin-top:3px" id="panel-bh-code">
          <?= $bh_selected ? e($bh_selected['code']) : '' ?>
        </div>
        <div class="bar-wrap" style="margin-top:12px">
          <div class="bar <?= $init_pct>85?'bar-err':($init_pct>65?'bar-warn':'bar-ok') ?>"
            id="panel-bar" style="width:<?= $init_pct ?>%"></div>
        </div>
        <div class="bnum">
          <span id="panel-pct-used"><?= $init_pct ?>% used</span>
          <span id="panel-pct-free"><?= 100 - $init_pct ?>% free</span>
        </div>
        <div class="budget-nums" style="margin-top:12px">
          <div class="bnum-box">
            <div class="bnum-label">Allotted</div>
            <div class="bnum-val" id="panel-allotted">Rs.<?= fmt_lakh($init_allotted) ?></div>
          </div>
          <div class="bnum-box">
            <div class="bnum-label">Used</div>
            <div class="bnum-val" style="color:var(--warn)" id="panel-used">Rs.<?= fmt_lakh($init_used) ?></div>
          </div>
          <div class="bnum-box">
            <div class="bnum-label">Available</div>
            <div class="bnum-val" id="panel-avail"
              style="color:<?= $init_avail < 0 ? 'var(--err)' : 'var(--ok)' ?>">Rs.<?= fmt_lakh($init_avail) ?></div>
          </div>
        </div>
      </div>
    </div>

    <div class="card" style="border:1px solid #e9d5ff;background:#fdf4ff">
      <div class="card-header" style="background:#fdf4ff">
        <span class="card-title" style="color:#7e22ce">ℹ️ Non-O&amp;M Form</span>
      </div>
      <div class="card-body">
        <div style="font-size:12px;color:var(--text2);line-height:1.8">
          <p>This form is for <strong>Non-O&amp;M offices only</strong>.</p>
          <p>Budget here is <strong>completely separate</strong> from the O&amp;M circle budget pool.</p>
          <p>Workflow is identical: Clerk creates → AO approves → Cashier disburses.</p>
          <p style="margin-top:10px">For O&amp;M memos use the standard
            <a href="/jvvnl/new_memo.php" style="color:var(--navy);font-weight:600">New Memo for Payment</a> form.
          </p>
        </div>
      </div>
    </div>
  </div>

</div>
<?php endif; ?>

<script>
const bhData    = <?= json_encode($bh_data_js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
const aoPreview = <?= json_encode($ao_map,     JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

const ONES=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten',
  'Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
const TENS=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
function numHelp(n){
  if(!n)return'';
  if(n<20)return ONES[n]+' ';
  if(n<100)return TENS[Math.floor(n/10)]+(n%10?' '+ONES[n%10]:'')+' ';
  if(n<1000)return ONES[Math.floor(n/100)]+' Hundred '+numHelp(n%100);
  if(n<100000)return numHelp(Math.floor(n/1000))+'Thousand '+numHelp(n%1000);
  if(n<10000000)return numHelp(Math.floor(n/100000))+'Lakh '+numHelp(n%100000);
  return numHelp(Math.floor(n/10000000))+'Crore '+numHelp(n%10000000);
}
function toWords(n){
  const v=parseFloat(n); if(!v||isNaN(v))return'';
  const parts=String(Math.round(v*100)/100).split('.');
  let r='Rupees '+numHelp(parseInt(parts[0])).trim();
  if(parts[1]){const p=parseInt(parts[1].padEnd(2,'0').slice(0,2)); if(p>0)r+=' and '+numHelp(p).trim()+' Paise';}
  return r+' Only';
}
function fmtLakh(n){
  n=parseFloat(n)||0;
  if(n>=10000000)return(n/10000000).toFixed(2)+'Cr';
  if(n>=100000)return(n/100000).toFixed(2)+'L';
  return n.toLocaleString('en-IN',{maximumFractionDigits:0});
}

function buildLineTemplate(idx){
  const options=Object.values(bhData).map(bh=>`<option value="${bh.code}">${bh.name}</option>`).join('');
  return `<div class="form-row budget-line-row" data-line-index="${idx}" style="align-items:flex-end">
    <div class="form-group"><label>Budget Head Name (Line ${idx+1})</label>
      <select name="line_budget_head_code[]" class="line-bh-select">${options}</select></div>
    <div class="form-group"><label>Head Code</label>
      <input type="text" class="line-bh-code" readonly style="font-family:'Courier New',monospace"></div>
    <div class="form-group"><label>Line Amount (Rs.)</label>
      <input type="number" name="line_amount[]" class="line-amount" step="0.01" min="0" value="" required></div>
    <div class="form-group"><label>Available</label>
      <input type="text" class="line-available" value="Loading..." readonly></div>
    <div class="form-group" style="max-width:120px">
      <button type="button" class="btn btn-secondary line-remove-btn" style="padding:8px 10px">Remove</button></div>
  </div>`;
}

function recalcTotal(){
  const total=Array.from(document.querySelectorAll('.line-amount')).reduce((s,el)=>s+(parseFloat(el.value)||0),0);
  document.getElementById('amount-input').value=total?total.toFixed(2):'';
  document.getElementById('amount-words').textContent=total?toWords(total):'Amount in words will appear here...';
}

function checkBudget(){
  let hasOver=false;
  document.querySelectorAll('.budget-line-row').forEach(row=>{
    const amt=parseFloat(row.querySelector('.line-amount')?.value||'0');
    const av=parseFloat(row.dataset.available||'0');
    if(amt>0&&amt>av)hasOver=true;
  });
  document.getElementById('budget-warn').style.display=hasOver?'block':'none';
  return!hasOver;
}

function updatePanelFromFirstRow(data,bh){
  if(!data||!bh)return;
  const allotted=parseFloat(data.allotted)||0;
  const used=parseFloat(data.used)||0;
  const available=parseFloat(data.available)||0;
  const pct=allotted>0?Math.min(100,Math.round((used/allotted)*100)):0;
  const isSubdiv=data.source==='subdivision';
  document.getElementById('panel-bh-name').textContent=bh.name;
  document.getElementById('panel-bh-code').textContent=bh.code;
  const barEl=document.getElementById('panel-bar');
  barEl.style.width=pct+'%';
  barEl.className='bar '+(pct>85?'bar-err':(pct>65?'bar-warn':'bar-ok'));
  document.getElementById('panel-pct-used').textContent=pct+'% used';
  document.getElementById('panel-pct-free').textContent=(100-pct)+'% free';
  document.getElementById('panel-allotted').textContent='Rs.'+fmtLakh(allotted);
  document.getElementById('panel-used').textContent='Rs.'+fmtLakh(used);
  const avPanel=document.getElementById('panel-avail');
  avPanel.textContent='Rs.'+fmtLakh(available);
  avPanel.style.color=available<0?'var(--err)':'var(--ok)';
  const badge=document.getElementById('panel-src-badge');
  badge.textContent=isSubdiv?'Office Allotment':'Non-O&M Pool';
  badge.style.background=isSubdiv?'#f0fdf4':'#fdf4ff';
  badge.style.color=isSubdiv?'#166534':'#7e22ce';
}

function bindRow(row,idx){
  const sel=row.querySelector('.line-bh-select');
  const amt=row.querySelector('.line-amount');
  const codeInput=row.querySelector('.line-bh-code');
  const availInput=row.querySelector('.line-available');
  const removeBtn=row.querySelector('.line-remove-btn');
  function refresh(){
    const subdivCode=document.getElementById('subdiv_select').value;
    const bhCode=sel.value;
    const bh=bhData[bhCode];
    if(!bh)return;
    codeInput.value=bh.code;
    fetch('/jvvnl/ajax_budget.php?code='+encodeURIComponent(bhCode)+'&subdiv='+encodeURIComponent(subdivCode))
      .then(r=>r.json()).then(d=>{
        const available=parseFloat(d.available)||0;
        row.dataset.available=String(available);
        availInput.value=available.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
        availInput.style.color=available<0?'var(--err)':'var(--ok)';
        if(idx===0)updatePanelFromFirstRow(d,bh);
        checkBudget();
      }).catch(()=>{});
  }
  if(!row.dataset.bound){
    sel.addEventListener('change',refresh);
    amt.addEventListener('input',()=>{recalcTotal();checkBudget();});
    removeBtn.addEventListener('click',()=>{
      if(document.querySelectorAll('.budget-line-row').length<=1)return;
      row.remove(); reindexRows(); recalcTotal(); checkBudget(); refreshAllRows();
    });
    row.dataset.bound='1';
  }
  refresh();
}

function reindexRows(){
  document.querySelectorAll('.budget-line-row').forEach((row,i)=>{
    row.dataset.lineIndex=String(i);
    const lbl=row.querySelector('label');
    if(lbl)lbl.textContent=i===0?'Budget Head Name':`Budget Head Name (Line ${i+1})`;
  });
}
function refreshAllRows(){
  document.querySelectorAll('.budget-line-row').forEach((row,i)=>bindRow(row,i));
}

const subdivSel=document.getElementById('subdiv_select');
if(subdivSel){
  subdivSel.addEventListener('change',function(){
    const opt=this.options[this.selectedIndex];
    document.getElementById('office_name').value=opt.dataset.name;
    document.getElementById('ao-preview').textContent=aoPreview[this.value]||'';
    refreshAllRows();
  });
}

const addBtn=document.getElementById('add-budget-line');
if(addBtn){
  addBtn.addEventListener('click',function(){
    const wrap=document.getElementById('budget-lines-wrap');
    const idx=wrap.querySelectorAll('.budget-line-row').length;
    wrap.insertAdjacentHTML('beforeend',buildLineTemplate(idx));
    const row=wrap.querySelectorAll('.budget-line-row')[idx];
    bindRow(row,idx);
    recalcTotal();
  });
}

const memoForm=document.getElementById('memo-form');
if(memoForm){
  memoForm.addEventListener('submit',function(e){
    recalcTotal();
    if(!checkBudget()){e.preventDefault();alert('Please correct budget line amounts that exceed available budget.');}
  });
}

document.addEventListener('DOMContentLoaded',function(){
  document.querySelectorAll('.budget-line-row').forEach((row,i)=>bindRow(row,i));
  recalcTotal();
  checkBudget();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

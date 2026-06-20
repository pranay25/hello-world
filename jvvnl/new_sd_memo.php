<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo  = get_db();
$fy   = get_financial_year();
$subs = get_user_subdivisions($pdo, (int)($_SESSION['user_id'] ?? 0));
$errors = [];

$empty_line = [
    'sd_type'             => 'SD',
    'description'         => '',
    'work_order_no'       => '',
    'work_order_date'     => '',
    'pass_order_no'       => '',
    'pass_order_date'     => '',
    'period_of_completion'=> '',
    'sd_percentage'       => '',
    'contract_value_ref'  => '',
    'calculated_amount'   => '',
    'actually_collected'  => '',
    'amount'              => '',
];

$f = [
    'subdiv_code'    => $subs[0]['code'] ?? '',
    'office_name'    => $subs[0]['name'] ?? '',
    'office_type'    => $subs[0]['type'] ?? '',
    'memo_date'      => date('Y-m-d'),
    'contractor_name'=> '',
    'contract_value' => '',
    'payment_mode'   => 'Cash',
    'prepared_by'    => clean_person_name($_SESSION['user_name'] ?? ''),
    'remarks'        => '',
];

$sd_lines = array_fill(0, 2, $empty_line);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $f = array_merge($f, $_POST);
    $f['contract_value'] = floatval(str_replace(',', '', $f['contract_value'] ?? ''));

    $sd_lines    = [];
    $total_amount = 0;
    foreach (($_POST['sd_type'] ?? []) as $i => $type) {
        $amt  = floatval(str_replace(',', '', $_POST['sd_amount'][$i]  ?? ''));
        $desc = trim($_POST['sd_desc'][$i]  ?? '');
        if ($desc === '' && $amt <= 0) continue;
        $sd_lines[] = [
            'sd_type'             => trim($type),
            'description'         => $desc,
            'work_order_no'       => trim($_POST['sd_work_order_no'][$i]   ?? ''),
            'work_order_date'     => trim($_POST['sd_work_order_date'][$i] ?? '') ?: null,
            'pass_order_no'       => trim($_POST['sd_pass_order_no'][$i]   ?? ''),
            'pass_order_date'     => trim($_POST['sd_pass_order_date'][$i] ?? '') ?: null,
            'period_of_completion'=> trim($_POST['sd_period'][$i]          ?? ''),
            'sd_percentage'       => floatval($_POST['sd_percentage'][$i]  ?? 0),
            'contract_value_ref'  => floatval(str_replace(',','', $_POST['sd_cv_ref'][$i]    ?? '0')),
            'calculated_amount'   => floatval(str_replace(',','', $_POST['sd_calc_amt'][$i]  ?? '0')),
            'actually_collected'  => floatval(str_replace(',','', $_POST['sd_collected'][$i] ?? '0')),
            'amount'              => $amt,
        ];
        $total_amount += $amt;
    }

    if (empty(trim($f['contractor_name']))) $errors[] = 'Contractor name is required.';
    if (empty($sd_lines))                   $errors[] = 'At least one SD/MD line is required.';
    if ($total_amount <= 0)                 $errors[] = 'Total payable amount must be greater than zero.';

    foreach ($sd_lines as $li => $ln) {
        $line_no  = $li + 1;
        $calc_amt = floatval($ln['calculated_amount']);
        $collected= floatval($ln['actually_collected']);
        $payable  = floatval($ln['amount']);

        if ($ln['sd_type'] === 'SD' && $collected > 0 && $payable > ($collected + 0.01)) {
            $errors[] = "Line {$line_no} (SD): Payable Rs." . number_format($payable,2)
                . " exceeds SD collected Rs." . number_format($collected,2) . " from running bills.";
        }
        if ($calc_amt > 0 && $payable > ($calc_amt + 0.01)) {
            $errors[] = "Line {$line_no} (" . htmlspecialchars($ln['sd_type']) . "): Payable Rs."
                . number_format($payable,2) . " exceeds calculated Rs." . number_format($calc_amt,2) . ".";
        }

        $line_wo = trim($ln['work_order_no'] ?? '');
        if ($line_wo !== '') {
            $rel_q = $pdo->prepare("SELECT COALESCE(SUM(sl.amount),0) AS released FROM sd_memo_lines sl JOIN sd_memos sm ON sl.sd_memo_id=sm.id WHERE LOWER(TRIM(sm.contractor_name))=LOWER(TRIM(?)) AND LOWER(TRIM(sm.work_order_no))=LOWER(TRIM(?)) AND sl.sd_type=? AND sm.memo_status IN ('pending','provisional','disbursed')");
            $rel_q->execute([trim($f['contractor_name']), $line_wo, $ln['sd_type']]);
            $already_rel = floatval($rel_q->fetchColumn());
            $max_pay = $collected > 0 ? min($calc_amt ?: PHP_FLOAT_MAX, $collected) : ($calc_amt ?: PHP_FLOAT_MAX);
            if ($already_rel > 0 && ($already_rel + $payable) > ($max_pay + 0.01) && $max_pay < PHP_FLOAT_MAX) {
                $errors[] = "Line {$line_no}: Rs." . number_format($already_rel,2) . " already released. Remaining: Rs." . number_format(max(0,$max_pay-$already_rel),2) . ". Requested Rs." . number_format($payable,2) . " exceeds balance.";
            }
        }
    }

    if (empty($errors)) {
        $prefix    = 'SD/' . substr($fy,0,4) . '/';
        $last      = $pdo->query("SELECT ao_number FROM sd_memos WHERE ao_number LIKE " . $pdo->quote($prefix.'%') . " ORDER BY id DESC LIMIT 1")->fetchColumn();
        $seq       = $last ? (intval(substr($last, strrpos($last,'/')+1))+1) : 1;
        $ao_number = $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
        $amount_words = number_to_words($total_amount);

        $pdo->prepare("INSERT INTO sd_memos (ao_number,financial_year,subdiv_code,office_name,office_type,memo_date,contractor_name,contract_value,work_order_no,work_order_date,total_amount,amount_words,payment_mode,prepared_by,remarks,created_by,memo_status,approved_by,approved_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'pending',?,?)")
            ->execute([$ao_number,$fy,$f['subdiv_code'],$f['office_name'],$f['office_type'],$f['memo_date'],trim($f['contractor_name']),$f['contract_value']?:null,$sd_lines[0]['work_order_no']??'',$sd_lines[0]['work_order_date']?:null,$total_amount,$amount_words,$f['payment_mode'],clean_person_name($f['prepared_by']),trim($f['remarks']),$_SESSION['user_id'],$_SESSION['user_id'],date('Y-m-d H:i:s')]);
        $memo_id = $pdo->lastInsertId();

        // Try full insert with all columns; fall back to basic columns if migration not run
        try {
            $ls = $pdo->prepare("INSERT INTO sd_memo_lines (sd_memo_id,line_no,sd_type,description,work_order_no,work_order_date,pass_order_no,pass_order_date,period_of_completion,sd_percentage,contract_value_ref,calculated_amount,actually_collected,amount,amount_words) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            foreach ($sd_lines as $li => $ln) {
                $ls->execute([$memo_id,$li+1,$ln['sd_type'],$ln['description'],$ln['work_order_no'],$ln['work_order_date'],$ln['pass_order_no'],$ln['pass_order_date'],$ln['period_of_completion'],$ln['sd_percentage']?:null,$ln['contract_value_ref']?:null,$ln['calculated_amount']?:null,$ln['actually_collected']?:null,$ln['amount'],number_to_words($ln['amount'])]);
            }
        } catch (PDOException $eLines) {
            // Older table — missing extended columns, insert with basic columns only
            if (strpos($eLines->getMessage(), 'Unknown column') !== false) {
                $ls = $pdo->prepare("INSERT INTO sd_memo_lines (sd_memo_id,line_no,sd_type,description,amount,amount_words) VALUES(?,?,?,?,?,?)");
                foreach ($sd_lines as $li => $ln) {
                    $ls->execute([$memo_id,$li+1,$ln['sd_type'],$ln['description'],$ln['amount'],number_to_words($ln['amount'])]);
                }
            } else {
                throw $eLines; // re-throw if different error
            }
        }
        header("Location: /jvvnl/print_sd_memo.php?id={$memo_id}&new=1");
        exit;
    }
    if (empty($sd_lines)) $sd_lines = array_fill(0, 2, $empty_line);
}

$page_title = 'New SD/MD Payment Memo';
require_once __DIR__ . '/includes/header.php';
?>

<div class="topbar">
  <div>
    <h1>New SD/MD Payment Memo</h1>
    <p>AO Office, Jhalawar — Security Deposit / Mobilisation Deposit — FY <?= e($fy) ?></p>
  </div>
</div>

<?php foreach ($errors as $err): ?>
<div class="alert alert-err">⚠️ <?= $err ?></div>
<?php endforeach; ?>

<div class="grid-main">

  <!-- ── MAIN FORM ── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">SD/MD Memo Details</span>
      <span class="tag">SD Number auto-generated on save</span>
    </div>
    <div class="card-body">
      <form method="POST" id="sd-form">
        <?= csrf_field() ?>

        <!-- Section 1: Office -->
        <div class="form-section-title">1. Office / Subdivision Details</div>
        <div class="form-row">
          <div class="form-group">
            <label>Select Office / Subdivision</label>
            <select name="subdiv_code" id="subdiv_select">
              <?php foreach ($subs as $s): ?>
              <option value="<?= e($s['code']) ?>"
                data-name="<?= e($s['name']) ?>"
                data-type="<?= e($s['type']) ?>"
                <?= $f['subdiv_code']===$s['code']?'selected':'' ?>>
                <?= e($s['name']) ?> (<?= e($s['type']) ?>)
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Office Name</label>
            <input type="text" name="office_name" id="office_name"
              value="<?= e($f['office_name']) ?>" required>
            <input type="hidden" name="office_type" id="office_type"
              value="<?= e($f['office_type']) ?>">
          </div>
          <div class="form-group">
            <label>Date</label>
            <input type="date" name="memo_date" value="<?= e($f['memo_date']) ?>" required>
          </div>
        </div>

        <!-- Section 2: Contractor -->
        <div class="form-section-title">2. Contractor &amp; Contract Details</div>
        <div class="form-row">
          <div class="form-group" style="flex:2">
            <label>Name of Contractor <span style="color:var(--err)">*</span></label>
            <input type="text" name="contractor_name" id="contractor_name_inp"
              value="<?= e($f['contractor_name']) ?>" required
              placeholder="Full name of contractor / firm"
              oninput="onContractorChange()">
          </div>
          <div class="form-group">
            <label>Contract Value (Rs.) <span style="color:var(--err)">*</span>
              <span style="font-weight:400;font-size:11px;color:var(--text3)"> — pure work value</span>
            </label>
            <input type="number" name="contract_value" id="contract_value_inp"
              step="0.01" min="0" value="<?= e($f['contract_value']?:'') ?>"
              placeholder="Excluding GST / PF / ESIC"
              style="font-weight:700"
              oninput="recalcAllLines()">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Payment Mode</label>
            <div style="display:flex;flex-wrap:wrap;gap:14px 20px;align-items:center;margin-top:8px">
              <?php foreach (['Cash','Cheque','RTGS/NEFT','DD'] as $pm): ?>
              <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
                <input type="radio" name="payment_mode" value="<?= e($pm) ?>"
                  <?= $f['payment_mode']===$pm?'checked':'' ?> required>
                <?= e($pm) ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <!-- Section 3: SD/MD Lines -->
        <div class="form-section-title">3. SD / MD Line Items</div>
        <div class="alert alert-warn" style="font-size:12px;margin-bottom:12px">
          Each line is individually validated. Enter SD/MD % rate and click
          <strong>Fetch from Bills</strong> to auto-calculate payable amount from running bills.
          Validation is cross all financial years.
        </div>

        <div id="sd-lines-container">
          <?php foreach ($sd_lines as $i => $ln): ?>
          <?= render_sd_line($i, $ln) ?>
          <?php endforeach; ?>
        </div>

        <!-- Empty line template for JS cloning -->
        <template id="sd-line-template">
          <?= render_sd_line(0, $empty_line) ?>
        </template>

        <div class="btn-group" style="margin-top:8px">
          <button type="button" id="add-sd-line" class="btn btn-secondary"
            onclick="addLine()">+ Add SD/MD Line</button>
        </div>

        <!-- Total -->
        <div class="form-row" style="margin-top:16px">
          <div class="form-group">
            <label>Net Total Payable (Rs.)</label>
            <input type="text" id="grand-total-display"
              value="0.00" readonly
              style="font-size:18px;font-weight:700;background:#f8faff;color:#0f2344">
            <div class="amount-words" id="total-words">
              Amount in words will appear here...
            </div>
          </div>
        </div>

        <!-- Section 4: Authorization -->
        <div class="form-section-title">4. Authorization</div>
        <div class="form-row">
          <div class="form-group">
            <label>Prepared By</label>
            <input type="text" name="prepared_by"
              value="<?= e($f['prepared_by']) ?>" required>
          </div>
          <div class="form-group">
            <label>Remarks (Optional)</label>
            <input type="text" name="remarks"
              value="<?= e($f['remarks']) ?>"
              placeholder="Any additional remarks...">
          </div>
        </div>

        <div class="btn-group">
          <button type="submit" class="btn btn-primary">💾 Save and Preview Memo</button>
          <a href="/jvvnl/sd_memo_list.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <!-- ── RIGHT PANEL ── -->
  <div>
    <!-- Contract Summary -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">Contract Summary</span>
        <span class="tag" id="panel-contractor-name" style="max-width:140px;overflow:hidden;text-overflow:ellipsis">
          —
        </span>
      </div>
      <div class="card-body">
        <div style="font-size:12px;color:var(--text2);line-height:1.9">
          <div><span style="color:var(--text3)">Contract Value:</span>
            <strong id="panel-cv">—</strong></div>
          <div><span style="color:var(--text3)">SD Lines:</span>
            <strong id="panel-lines">0</strong></div>
          <div><span style="color:var(--text3)">Total Payable:</span>
            <strong id="panel-total" style="color:var(--navy);font-size:14px">Rs. 0.00</strong></div>
        </div>
        <div style="margin-top:12px" id="panel-history"></div>
      </div>
    </div>

    <!-- How to fill -->
    <div class="card" style="margin-top:16px">
      <div class="card-header"><span class="card-title">How to Fill</span></div>
      <div class="card-body">
        <div style="font-size:12px;color:var(--text2);line-height:1.8">
          <p>1. Select subdivision — office name fills automatically</p>
          <p>2. Enter contractor name and contract value (pure work value, no GST)</p>
          <p>3. For each SD/MD line: enter Work Order No., select type, enter % rate</p>
          <p>4. Click <strong>Fetch from Bills</strong> — system auto-calculates payable from running bill deductions</p>
          <p>5. Verify payable amount and click Save</p>
          <p style="margin-top:10px;color:var(--navy);font-weight:500">
            After printing, sign and forward to cashier for provisional/disbursement</p>
        </div>
      </div>
    </div>
  </div>

</div><!-- end grid-main -->

<?php
function render_sd_line(int $i, array $ln): string {
    $types = ['SD','MD','Other'];
    $opts  = '';
    foreach ($types as $t) $opts .= '<option value="'.$t.'" '.($ln['sd_type']===$t?'selected':'').'>'.$t.'</option>';
    $wo   = htmlspecialchars($ln['work_order_no']       ?? '');
    $wod  = htmlspecialchars($ln['work_order_date']     ?? '');
    $po   = htmlspecialchars($ln['pass_order_no']       ?? '');
    $pod  = htmlspecialchars($ln['pass_order_date']     ?? '');
    $per  = htmlspecialchars($ln['period_of_completion']?? '');
    $desc = htmlspecialchars($ln['description']         ?? '');
    $pct  = $ln['sd_percentage']    > 0 ? htmlspecialchars($ln['sd_percentage'])    : '';
    $cvr  = $ln['contract_value_ref']>0 ? htmlspecialchars($ln['contract_value_ref']): '';
    $calc = $ln['calculated_amount']>0  ? htmlspecialchars($ln['calculated_amount']) : '';
    $coll = $ln['actually_collected']>0 ? htmlspecialchars($ln['actually_collected']): '';
    $amt  = $ln['amount']>0             ? htmlspecialchars($ln['amount'])             : '';

    return '
<div class="sd-line-block" style="border:1px solid var(--border);border-radius:8px;padding:14px 16px;margin-bottom:12px;background:#fff">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;padding-bottom:8px;border-bottom:1px solid var(--border)">
    <span style="font-weight:700;font-size:13px;color:var(--navy)">SD/MD Line <span class="line-num"></span></span>
    <button type="button" onclick="removeLine(this)" class="btn btn-secondary" style="padding:4px 12px;font-size:12px">Remove</button>
  </div>
  <div class="form-row">
    <div class="form-group" style="max-width:130px">
      <label>Type</label>
      <select name="sd_type[]" onchange="onTypeChange(this)">'.$opts.'</select>
    </div>
    <div class="form-group">
      <label>Description / Nature</label>
      <input type="text" name="sd_desc[]" value="'.$desc.'" placeholder="e.g. Security Deposit @ 5% of contract value">
    </div>
  </div>
  <div class="form-row">
    <div class="form-group">
      <label>Work Order No.</label>
      <input type="text" name="sd_work_order_no[]" value="'.$wo.'" class="wo-input" placeholder="WO/2024-25/001" oninput="onWoChange(this)">
    </div>
    <div class="form-group">
      <label>Work Order Date</label>
      <input type="date" name="sd_work_order_date[]" value="'.$wod.'">
    </div>
    <div class="form-group">
      <label>Period of Completion</label>
      <input type="text" name="sd_period[]" value="'.$per.'" placeholder="e.g. 6 months">
    </div>
  </div>
  <div class="form-row">
    <div class="form-group">
      <label>Pass Order No.</label>
      <input type="text" name="sd_pass_order_no[]" value="'.$po.'" placeholder="123/XEN/2025">
    </div>
    <div class="form-group">
      <label>Pass Order Date</label>
      <input type="date" name="sd_pass_order_date[]" value="'.$pod.'">
    </div>
    <div class="form-group"></div>
  </div>
  <div style="background:#f0f4ff;border:1px solid #c7d2fe;border-radius:6px;padding:12px 14px;margin-top:4px">
    <div style="font-size:11px;font-weight:700;color:#3730a3;margin-bottom:10px">
      Percentage Calculation &nbsp;
      <span class="fetch-status" style="font-weight:400;color:var(--text3)"></span>
    </div>
    <div class="form-row" style="margin-bottom:0">
      <div class="form-group">
        <label>SD/MD Rate (%)</label>
        <input type="number" name="sd_percentage[]" value="'.$pct.'" class="pct-input" step="0.001" min="0" max="100" placeholder="e.g. 5" oninput="recalcLine(this)">
      </div>
      <div class="form-group">
        <label>Contract Value (Ref.)</label>
        <input type="number" name="sd_cv_ref[]" value="'.$cvr.'" class="cv-ref-input" step="0.01" readonly style="background:#e8eaf6">
      </div>
      <div class="form-group">
        <label>Calculated (% × CV)</label>
        <input type="number" name="sd_calc_amt[]" value="'.$calc.'" class="calc-amt-input" step="0.01" readonly style="background:#e8eaf6">
      </div>
      <div class="form-group">
        <label>Collected (from bills)</label>
        <input type="number" name="sd_collected[]" value="'.$coll.'" class="collected-input" step="0.01" readonly style="background:#e8f5e9;font-weight:700">
      </div>
    </div>
    <div class="calc-info" style="font-size:11px;color:var(--text3);margin-top:4px"></div>
    <button type="button" onclick="fetchSdData(this)" class="btn btn-secondary" style="margin-top:8px;padding:5px 14px;font-size:12px">
      🔄 Fetch from Running Bills
    </button>
  </div>
  <div class="form-row" style="margin-top:12px">
    <div class="form-group">
      <label style="font-weight:700;color:var(--navy)">Payable Amount (Rs.) <span style="color:var(--err)">*</span></label>
      <input type="number" name="sd_amount[]" step="0.01" min="0" value="'.$amt.'"
        class="payable-input line-amount"
        style="font-size:18px;font-weight:700;background:#f8faff"
        oninput="calcTotal();validatePayable(this)" placeholder="0.00">
      <div class="amount-words line-words" style="font-size:11px;color:var(--text2);margin-top:4px">
        Amount in words will appear here...
      </div>
    </div>
    <div class="form-group" style="max-width:200px">
      <label>&nbsp;</label>
      <div class="payable-status" style="font-size:12px;padding:8px 12px;border-radius:6px;margin-top:4px"></div>
    </div>
  </div>
  <div class="dup-warning" style="display:none;margin-top:4px;padding:8px 10px;border-radius:5px;background:#fef2f2;border:1px solid #fca5a5;font-size:12px;color:var(--err)"></div>
  <div class="sd-history-panel" style="display:none;margin-top:6px;padding:8px 10px;border-radius:5px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1d4ed8"></div>
</div>';
}
?>

<script>
// ── Number to words ───────────────────────────────────────────────────────────
const ONES=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
const TENS=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
function numHelp(n){
  if(n===0)return'';
  if(n<20)return ONES[n]+' ';
  if(n<100)return TENS[Math.floor(n/10)]+(n%10?' '+ONES[n%10]:'')+' ';
  if(n<1000)return ONES[Math.floor(n/100)]+' Hundred '+(n%100?numHelp(n%100):'');
  if(n<100000)return numHelp(Math.floor(n/1000))+'Thousand '+(n%1000?numHelp(n%1000):'');
  if(n<10000000)return numHelp(Math.floor(n/100000))+'Lakh '+(n%100000?numHelp(n%100000):'');
  return numHelp(Math.floor(n/10000000))+'Crore '+(n%10000000?numHelp(n%10000000):'');
}
function numberToWords(n){
  if(!n||isNaN(n))return'';
  const p=parseFloat(n.toFixed(2));
  const i=Math.floor(p);
  const d=Math.round((p-i)*100);
  let w=i===0?'Zero ':numHelp(i);
  w=w.trim()+' Rupees';
  if(d>0)w+=' and '+(numHelp(d)).trim()+' Paise';
  w+=' Only';
  return w;
}

// ── Subdivision selector ──────────────────────────────────────────────────────
document.getElementById('subdiv_select').addEventListener('change', function(){
  const opt = this.options[this.selectedIndex];
  document.getElementById('office_name').value = opt.dataset.name || '';
  document.getElementById('office_type').value = opt.dataset.type || '';
});

function getContractor(){ return document.getElementById('contractor_name_inp').value.trim(); }
function getGlobalCV(){   return parseFloat(document.getElementById('contract_value_inp').value)||0; }

function onContractorChange(){
  document.getElementById('panel-contractor-name').textContent = getContractor() || '—';
  recalcAllLines();
}

function recalcAllLines(){
  document.querySelectorAll('.sd-line-block').forEach(b => recalcLineBlock(b));
  calcTotal();
  updatePanel();
}

function recalcLineBlock(block){
  const cv = getGlobalCV();
  const cvEl   = block.querySelector('.cv-ref-input');
  const pctEl  = block.querySelector('.pct-input');
  const calcEl = block.querySelector('.calc-amt-input');
  if(cvEl) cvEl.value = cv > 0 ? cv : '';
  if(pctEl && calcEl){
    const pct = parseFloat(pctEl.value)||0;
    if(cv>0 && pct>0){
      const calc = Math.round(cv*pct/100*100)/100;
      calcEl.value = calc;
      const info = block.querySelector('.calc-info');
      if(info) info.innerHTML = 'Rs.'+cv.toLocaleString('en-IN',{minimumFractionDigits:2})
        +' &times; '+pct+'% = <strong>Rs.'+calc.toLocaleString('en-IN',{minimumFractionDigits:2})+'</strong>';
    } else { calcEl.value=''; }
  }
  validatePayable(block.querySelector('.payable-input'));
}

function recalcLine(pctInput){ recalcLineBlock(pctInput.closest('.sd-line-block')); }

function validatePayable(payEl){
  if(!payEl) return;
  const block   = payEl.closest('.sd-line-block');
  const calcEl  = block.querySelector('.calc-amt-input');
  const collEl  = block.querySelector('.collected-input');
  const statEl  = block.querySelector('.payable-status');
  const wordsEl = block.querySelector('.line-words');
  const payable = parseFloat(payEl.value)||0;
  const calc    = parseFloat(calcEl?.value)||0;
  const coll    = parseFloat(collEl?.value)||0;
  const maxPay  = coll>0 ? Math.min(calc||Infinity, coll) : (calc||Infinity);

  if(wordsEl) wordsEl.textContent = payable > 0 ? numberToWords(payable) : 'Amount in words will appear here...';
  if(!statEl) return;
  if(payable<=0){ statEl.innerHTML=''; return; }
  if(isFinite(maxPay) && payable > maxPay+0.01){
    statEl.style.cssText='background:#fef2f2;color:var(--err);border:1px solid #fca5a5;padding:8px 12px;border-radius:6px';
    statEl.innerHTML='⚠️ Exceeds limit<br><strong>Max: Rs.'+maxPay.toLocaleString('en-IN',{minimumFractionDigits:2})+'</strong>';
  } else {
    statEl.style.cssText='background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;padding:8px 12px;border-radius:6px';
    statEl.innerHTML='✓ Within limits';
  }
}

function onTypeChange(sel){ recalcLineBlock(sel.closest('.sd-line-block')); }

function onWoChange(woInput){
  if(woInput.value.trim().length>=5){
    const block = woInput.closest('.sd-line-block');
    const contractor = getContractor();
    const sd_type = block.querySelector('select[name="sd_type[]"]').value;
    if(contractor) fetchSdDataForBlock(block, contractor, woInput.value.trim(), sd_type);
  }
}

function fetchSdData(btn){
  const block = btn.closest('.sd-line-block');
  const contractor = getContractor();
  const wo = block.querySelector('.wo-input').value.trim();
  const sd_type = block.querySelector('select[name="sd_type[]"]').value;
  if(!contractor||!wo){ alert('Enter contractor name and work order number first.'); return; }
  fetchSdDataForBlock(block, contractor, wo, sd_type);
}

function fetchSdDataForBlock(block, contractor, wo, sd_type){
  const status = block.querySelector('.fetch-status');
  if(status) status.textContent = 'Fetching...';
  const contractVal = getGlobalCV();
  fetch('/jvvnl/ajax_sd_calc.php',{
    method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify({contractor, wo, type: sd_type, contract_value: contractVal})
  })
  .then(r=>r.json())
  .then(data=>{
    if(status) status.textContent='';
    if(!data.success){ if(status) status.textContent='Error: '+(data.message||data.error); return; }
    const cvInp = document.getElementById('contract_value_inp');
    if(cvInp && !cvInp.value && data.contract_value>0){ cvInp.value=data.contract_value; recalcAllLines(); }
    const collEl=block.querySelector('.collected-input');
    if(collEl) collEl.value=data.total_collected>0?data.total_collected:'';
    const descEl=block.querySelector('input[name="sd_desc[]"]');
    if(descEl&&!descEl.value&&data.description) descEl.value=data.description;
    recalcLineBlock(block);
    const payEl=block.querySelector('.payable-input');
    if(payEl&&!payEl.value&&data.payable>0){ payEl.value=data.payable; calcTotal(); validatePayable(payEl); }
    const histEl=block.querySelector('.sd-history-panel');
    if(histEl){
      if(data.bill_count>0){
        let html='<strong>Running bills for WO: '+wo+'</strong> <span style="font-size:10px">(all FYs)</span><br>'
          +'Bills: '+data.bill_count+' | G-Sch: Rs.'+parseFloat(data.total_g_schedule||0).toLocaleString('en-IN',{minimumFractionDigits:2})
          +' | SD collected: <strong>Rs.'+parseFloat(data.total_collected||0).toLocaleString('en-IN',{minimumFractionDigits:2})+'</strong>';
        if(data.total_released>0) html+=' | Already released: <strong style="color:var(--err)">Rs.'+parseFloat(data.total_released).toLocaleString('en-IN',{minimumFractionDigits:2})+'</strong>'
          +' | Payable now: <strong style="color:#166534">Rs.'+parseFloat(data.payable||0).toLocaleString('en-IN',{minimumFractionDigits:2})+'</strong>';
        if(data.bill_summary) html+='<div style="margin-top:4px;font-size:10px;color:var(--text3)">'+data.bill_summary+'</div>';
        histEl.style.cssText='display:block;margin-top:6px;padding:8px 10px;border-radius:5px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1d4ed8';
        histEl.innerHTML=html;
      } else {
        histEl.style.cssText='display:block;margin-top:6px;padding:8px 10px;border-radius:5px;background:#fffbeb;border:1px solid #fde68a;font-size:12px;color:#92400e';
        histEl.innerHTML='No running bills found in system for this Work Order + Contractor.';
      }
    }
  })
  .catch(()=>{ if(status) status.textContent='Fetch failed'; });
}

function calcTotal(){
  let total=0;
  document.querySelectorAll('input[name="sd_amount[]"]').forEach(inp=>{ total+=parseFloat(inp.value)||0; });
  document.getElementById('grand-total-display').value=total.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
  document.getElementById('total-words').textContent=total>0?numberToWords(total):'Amount in words will appear here...';
  updatePanel();
}

function updatePanel(){
  const cv=getGlobalCV();
  const contractor=getContractor();
  const lines=document.querySelectorAll('.sd-line-block').length;
  let total=0;
  document.querySelectorAll('input[name="sd_amount[]"]').forEach(inp=>{ total+=parseFloat(inp.value)||0; });
  document.getElementById('panel-cv').textContent=cv>0?'Rs.'+cv.toLocaleString('en-IN',{minimumFractionDigits:2}):'—';
  document.getElementById('panel-lines').textContent=lines;
  document.getElementById('panel-total').textContent='Rs.'+total.toLocaleString('en-IN',{minimumFractionDigits:2});
  document.getElementById('panel-contractor-name').textContent=contractor||'—';
}

function addLine(){
  const tpl=document.getElementById('sd-line-template');
  if(!tpl){alert('Template not found');return;}
  const clone=tpl.content.cloneNode(true);
  document.getElementById('sd-lines-container').appendChild(clone);
  renumberLines();
  recalcAllLines();
}

function removeLine(btn){
  if(document.querySelectorAll('.sd-line-block').length<=1){alert('At least one line is required.');return;}
  btn.closest('.sd-line-block').remove();
  calcTotal();
  renumberLines();
}

function renumberLines(){
  document.querySelectorAll('.sd-line-block').forEach((b,i)=>{
    const s=b.querySelector('.line-num');if(s)s.textContent=i+1;
  });
}

renumberLines();
recalcAllLines();
calcTotal();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

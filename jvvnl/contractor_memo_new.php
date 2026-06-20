<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_not_cashier();

$pdo = get_db();
$fy  = get_financial_year();
$subs = get_user_subdivisions($pdo, (int)($_SESSION['user_id'] ?? 0));
$bhs  = get_user_budget_heads($pdo,  (int)($_SESSION['user_id'] ?? 0));

$errors = [];
$f = [
    'memo_date'           => date('Y-m-d'),
    'pass_order_ao'       => '',
    'contractor_name'     => '',
    'contractor_gst'      => '',
    'invoice_no'          => '',
    'receipt_register_no' => '',
    'work_name'           => '',
    'work_order_no'       => '',
    'sanctioned_amount'   => '',
    'work_type'           => 'departmental',
    'subdiv_code'         => $subs[0]['code'] ?? '',
    'claimed_billed_amount' => '',
    'income_tax_pct'      => '0',
    'security_deposit_pct'=> '0',
    'esic_pct'            => '0',
    'edli_pct'            => '0',
    'pf_pct'              => '0',
    'gst_pct'             => '0',
    'gst_tds_pct'         => '0',
    'other_tds_pct'       => '0',
    'others_pct'          => '0',
    'liability_type'      => 'current',
    'gross_calc_mode'     => 'standard',
    'payment_mode'        => 'RTGS/NEFT',
    'budget_head_code'    => $bhs[0]['code'] ?? '',
    'prepared_by'         => clean_person_name($_SESSION['user_name'] ?? ''),
    'accountant_name'     => '',
    'remarks'             => '',
    'bill_type'           => '',
];

$table_ok = true;
try {
    $pdo->query("SELECT 1 FROM contractor_payment_memos LIMIT 1");
} catch (PDOException $e) {
    $table_ok = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $table_ok) {
    verify_csrf_token();
    $f = array_merge($f, $_POST);
    $f['prepared_by'] = clean_person_name($f['prepared_by'] ?? '');
    $f['accountant_name'] = clean_person_name($f['accountant_name'] ?? '');
    $claimed = floatval(str_replace(',', '', $f['claimed_billed_amount'] ?? '0'));

    $pct_keys = ['income_tax_pct','security_deposit_pct','esic_pct','edli_pct','pf_pct','gst_pct','gst_tds_pct','other_tds_pct','others_pct'];
    $pcts = [];
    foreach ($pct_keys as $k) {
        $pcts[$k] = floatval(str_replace(',', '', $f[$k] ?? '0'));
    }

    if (trim($f['pass_order_ao'] ?? '') === '') {
        $errors[] = 'Pass order / manual AO number (from register) is required.';
    }
    if (trim($f['work_order_no'] ?? '') === '') {
        $errors[] = 'Work Order Number is mandatory. All contractor bills must reference a work order — this is the basis for contract value ceiling validation and preventing double-spending.';
    }
    if (trim($f['work_name'] ?? '') === '') {
        $errors[] = 'Name of work is mandatory.';
    }
    $valid_bill_types = ['1st Running','2nd Running','3rd Running','4th Running','Final Bill','Other'];
    if (!in_array($f['bill_type'] ?? '', $valid_bill_types, true)) {
        $errors[] = 'Bill type is required (1st Running, 2nd Running, etc.).';
    }
    // Work Order No. is now always mandatory.
    // Sanctioned amount (contract value) is therefore always required.
    // Try to auto-fetch from previous bills for same WO first.
    $wo_no = trim($f['work_order_no'] ?? '');
    $sanctioned_input = trim((string)($f['sanctioned_amount'] ?? ''));
    if ($sanctioned_input === '' && $wo_no !== '') {
        $existing_sanc = $pdo->prepare("
            SELECT sanctioned_amount FROM contractor_payment_memos
            WHERE LOWER(TRIM(work_order_no))  = LOWER(TRIM(?))
              AND LOWER(TRIM(contractor_name)) = LOWER(TRIM(?))
              AND sanctioned_amount IS NOT NULL AND sanctioned_amount > 0
            ORDER BY id ASC LIMIT 1
        ");
        $existing_sanc->execute([$wo_no, trim($f['contractor_name'])]);
        $fetched_sanc = $existing_sanc->fetchColumn();
        if ($fetched_sanc) {
            $f['sanctioned_amount'] = $fetched_sanc; // auto-filled from 1st bill
        } else {
            $errors[] = 'Work Order Contract Value (Sanctioned Amount) is required. '
                . 'Enter the total contract value (pure work value, excluding GST/PF/ESIC). '
                . 'This is the ceiling for all running bills on this work order.';
        }
    } elseif ($sanctioned_input === '' && $wo_no === '') {
        // WO is empty — already caught above; skip
    }
    if (trim($f['contractor_name'] ?? '') === '') {
        $errors[] = 'Contractor name is required.';
    }
    if ($claimed <= 0) {
        $errors[] = 'G schedule amount must be greater than zero.';
    }
    if (empty($f['subdiv_code'])) {
        $errors[] = 'Please select subdivision.';
    }
    if (!in_array($f['work_type'] ?? '', ['departmental','deposit'], true)) {
        $errors[] = 'Invalid work type.';
    }
    if (!in_array($f['liability_type'] ?? '', ['current','OSL'], true)) {
        $errors[] = 'Invalid liability type.';
    }
    $gcm = $f['gross_calc_mode'] ?? 'standard';
    if (!in_array($gcm, ['standard', 'simplified'], true)) {
        $errors[] = 'Invalid gross / net calculation method.';
    }

    $budget_head_code = null;
    $budget_head_name = null;
    if (($f['work_type'] ?? '') === 'departmental') {
        $budget_head_code = trim($f['budget_head_code'] ?? '');
        if ($budget_head_code === '') {
            $errors[] = 'Budget head is required for departmental work.';
        } else {
            $bh_row = $pdo->prepare("SELECT name FROM budget_heads WHERE code=?");
            $bh_row->execute([$budget_head_code]);
            $budget_head_name = $bh_row->fetchColumn() ?: '';
        }
    }

    $fin = contractor_compute_financials($claimed, $pcts, $gcm);

    // ── Contract Value Ceiling Check ─────────────────────────────────────────
    // The G-schedule amount (claimed_billed_amount) is the pure work value per bill.
    // Sum of all G-schedule amounts for same contractor + work_order MUST NOT exceed
    // the sanctioned_amount (contract value). GST, PF, ESIC, TDS etc. are deductions
    // and do NOT count toward the contract value ceiling.
    $dedup_hash_val = null;
    $contract_ceiling_ok = true;
    if (empty($errors) && !empty(trim($f['work_order_no'] ?? ''))) {
        $sanc_val = floatval(str_replace(',', '', $f['sanctioned_amount'] ?? '0'));

        // Sum of claimed_billed_amount already passed for this work order + contractor
        // Cross-year ceiling check — no financial_year filter intentional
        // Work orders span multiple FYs; contract value is a lifetime ceiling
        $sum_stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(claimed_billed_amount), 0) AS total_claimed,
                GROUP_CONCAT(
                    CONCAT(
                        COALESCE(bill_type,'—'), ' → ',
                        system_ao_number, ' (', memo_status, ') ',
                        'G-Sch: Rs.', FORMAT(claimed_billed_amount,2)
                    )
                    ORDER BY id ASC SEPARATOR ' | '
                ) AS bill_summary,
                COUNT(*) AS bill_count,
                MAX(CASE WHEN bill_type='Final Bill' THEN 1 ELSE 0 END) AS final_bill_passed
            FROM contractor_payment_memos
            WHERE LOWER(TRIM(work_order_no)) = LOWER(TRIM(?))
              AND LOWER(TRIM(contractor_name)) = LOWER(TRIM(?))
              AND memo_status IN ('pending','provisional','disbursed')
        ");
        $sum_stmt->execute([trim($f['work_order_no']), trim($f['contractor_name'])]);
        $sum_row = $sum_stmt->fetch(PDO::FETCH_ASSOC);
        $already_claimed = floatval($sum_row['total_claimed'] ?? 0);
        $new_claimed     = floatval(str_replace(',', '', $f['claimed_billed_amount'] ?? '0'));
        $total_if_added  = round($already_claimed + $new_claimed, 2);

        // Check 1: Final Bill already passed — no more bills allowed
        if (intval($sum_row['final_bill_passed'] ?? 0) > 0 && ($f['bill_type'] ?? '') !== '') {
            $errors[] = '<strong>Final Bill already passed</strong> for Work Order <strong>' .
                htmlspecialchars($f['work_order_no']) . '</strong> (Contractor: ' .
                htmlspecialchars($f['contractor_name']) . '). No further bills can be raised on this work order. ' .
                'Bills passed: ' . htmlspecialchars($sum_row['bill_summary'] ?? '');
            $contract_ceiling_ok = false;
        }

        // Check 2: New bill type same as already passed bill type (e.g. 2nd Running passed twice)
        if ($contract_ceiling_ok && !empty($f['bill_type'])) {
            $type_check = $pdo->prepare("
                SELECT system_ao_number, memo_status, memo_date
                FROM contractor_payment_memos
                WHERE LOWER(TRIM(work_order_no)) = LOWER(TRIM(?))
                  AND LOWER(TRIM(contractor_name)) = LOWER(TRIM(?))
                  AND bill_type = ?
                  AND memo_status IN ('pending','provisional','disbursed')
                LIMIT 1
            ");
            $type_check->execute([trim($f['work_order_no']), trim($f['contractor_name']), $f['bill_type']]);
            $type_dup = $type_check->fetch();
            if ($type_dup) {
                $errors[] = '<strong>' . htmlspecialchars($f['bill_type']) . ' already exists</strong> for this Work Order.' .
                    ' Memo: <strong>' . htmlspecialchars($type_dup['system_ao_number']) . '</strong>' .
                    ' (Status: ' . ucfirst($type_dup['memo_status']) . ', Date: ' . $type_dup['memo_date'] . ').' .
                    ' Each bill type can be passed only once per work order.';
                $contract_ceiling_ok = false;
            }
        }

        // Check 3: Contract value ceiling — total G-schedule must not exceed sanctioned amount
        if ($contract_ceiling_ok && $sanc_val > 0 && $total_if_added > ($sanc_val + 0.01)) {
            $remaining = max(0, $sanc_val - $already_claimed);
            $errors[] = '<strong>Contract value ceiling exceeded!</strong> ' .
                'Work Order Contract Value: <strong>Rs.' . number_format($sanc_val, 2) . '</strong> | ' .
                'Already passed (G-Schedule total): <strong>Rs.' . number_format($already_claimed, 2) . '</strong> | ' .
                'This bill G-Schedule: <strong>Rs.' . number_format($new_claimed, 2) . '</strong> | ' .
                'Total would be: <strong>Rs.' . number_format($total_if_added, 2) . '</strong> | ' .
                'Remaining allowed: <strong>Rs.' . number_format($remaining, 2) . '</strong>. ' .
                'Bills passed: ' . htmlspecialchars($sum_row['bill_summary'] ?? '') . '. ' .
                'Note: Contract value ceiling applies across ALL financial years — a work order running from 2023-24 to 2025-26 is checked cumulatively. Only G-Schedule (pure work value) counts — GST, PF, ESIC, TDS are excluded.';
            $contract_ceiling_ok = false;
        }

        // Still generate dedup hash for record-keeping (not used as blocker anymore)
        $dedup_hash_val = md5(
            strtolower(trim($f['contractor_name'])) . '|' .
            strtolower(trim($f['work_order_no']))   . '|' .
            strtolower(trim($f['bill_type'] ?? ''))
        );
    }

    if (empty($errors) && ($f['work_type'] ?? '') === 'departmental' && $budget_head_code) {
        $avail = get_budget_available($pdo, $budget_head_code, $f['subdiv_code']);
        if (floatval($fin['net_amount']) > $avail + 0.009) {
            $errors[] = 'Net payable exceeds available budget for the selected budget head.';
        }
    }

    if (empty($errors)) {
        $sub = array_values(array_filter($subs, fn($s) => $s['code'] === $f['subdiv_code']))[0] ?? null;
        $subdiv_name = $sub['name'] ?? '';
        $system_ao = get_next_contractor_ao_number($pdo, $f['subdiv_code']);

        $cols = "system_ao_number,pass_order_ao,contractor_name,contractor_gst,invoice_no,receipt_register_no,work_name,work_order_no,sanctioned_amount,work_type,subdiv_code,subdiv_name,memo_date,
            claimed_billed_amount,income_tax_pct,security_deposit_pct,esic_pct,edli_pct,pf_pct,gst_pct,gst_tds_pct,other_tds_pct,others_pct,
            income_tax_amount,security_deposit_amount,esic_amount,edli_amount,pf_amount,gst_amount,others_amount,gst_tds_amount,other_tds_amount,gross_amount,net_amount,
            budget_head_code,budget_head_name,liability_type,gross_calc_mode,payment_mode,financial_year,memo_status,prepared_by,accountant_name,remarks,created_by,
            bill_type,dedup_hash";
        $vals = array_fill(0, substr_count($cols, ',') + 1, '?');
        $sql = "INSERT INTO contractor_payment_memos ($cols) VALUES (" . implode(',', $vals) . ")";

        $params = [
            $system_ao,
            trim($f['pass_order_ao']),
            trim($f['contractor_name']),
            trim($f['contractor_gst']) ?: null,
            trim($f['invoice_no']) ?: null,
            trim($f['receipt_register_no']) ?: null,
            trim($f['work_name'] ?? '') ?: null,
            trim($f['work_order_no'] ?? '') ?: null,
            (isset($f['sanctioned_amount']) && trim((string) $f['sanctioned_amount']) !== '')
                ? round(floatval(str_replace(',', '', $f['sanctioned_amount'])), 2) : null,
            $f['work_type'],
            $f['subdiv_code'],
            $subdiv_name,
            $f['memo_date'],
            $claimed,
            $pcts['income_tax_pct'],
            $pcts['security_deposit_pct'],
            $pcts['esic_pct'],
            $pcts['edli_pct'],
            $pcts['pf_pct'],
            $pcts['gst_pct'],
            $pcts['gst_tds_pct'],
            $pcts['other_tds_pct'],
            $pcts['others_pct'],
            $fin['income_tax_amount'],
            $fin['security_deposit_amount'],
            $fin['esic_amount'],
            $fin['edli_amount'],
            $fin['pf_amount'],
            $fin['gst_amount'],
            $fin['others_amount'],
            $fin['gst_tds_amount'],
            $fin['other_tds_amount'],
            $fin['gross_amount'],
            $fin['net_amount'],
            $budget_head_code,
            $budget_head_name,
            $f['liability_type'],
            $gcm,
            $f['payment_mode'],
            $fy,
            'pending',
            trim($f['prepared_by']),
            trim($f['accountant_name'] ?? '') ?: null,
            trim($f['remarks']) ?: null,
            $_SESSION['user_id'],
            $f['bill_type'] ?: null,
            $dedup_hash_val ?? null,
        ];

        $pdo->prepare($sql)->execute($params);
        $new_id = (int)$pdo->lastInsertId();
        audit($pdo, 'contractor_memo_created', 'contractor_memo', $system_ao, null, ['net' => $fin['net_amount'], 'work_type' => $f['work_type']]);
        set_flash('success', "Contractor payment memo $system_ao saved.");
        header('Location: /jvvnl/contractor_memo_print.php?id=' . $new_id . '&new=1');
        exit;
    }
}

$ao_preview = [];
foreach ($subs as $s) {
    try {
        $ao_preview[$s['code']] = get_next_contractor_ao_number($pdo, $s['code']);
    } catch (Throwable $e) {
        $ao_preview[$s['code']] = 'CNT/' . $s['code'] . '/001/' . $fy;
    }
}

require_once __DIR__ . '/includes/header.php';
show_flash();
?>
<div class="topbar">
  <div>
    <h1>🏗️ Contractor / Vendor Payment Memo</h1>
    <p>FY 20<?= e($fy) ?> — Separate register from staff cash memo</p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/contractor_memo_list.php" class="btn btn-secondary">📋 List</a>
  </div>
</div>

<?php if (!$table_ok): ?>
<div class="alert alert-err">⚠️ Table <code>contractor_payment_memos</code> not found. Run <a href="/jvvnl/migrate_v3.php"><strong>migrate_v3.php</strong></a> once, then delete it.</div>
<?php endif; ?>

<?php foreach ($errors as $err): ?>
<div class="alert alert-err">⚠️ <?= e($err) ?></div>
<?php endforeach; ?>

<div class="card" style="max-width:1100px">
  <div class="card-header"><span class="card-title">New contractor / vendor payment</span></div>
  <div class="card-body">
    <form method="POST" id="cpm-form" <?= $table_ok ? '' : 'onsubmit="return false"' ?>>
      <?= csrf_field() ?>

      <div class="form-section-title">Identification &amp; subdivision</div>
      <div class="form-row">
        <div class="form-group">
          <label>1. System AO (preview)</label>
          <div class="ao-display" id="sys-ao-preview"><?= e($ao_preview[$f['subdiv_code']] ?? '') ?></div>
          <p class="text-sm mt-4">Generated on save</p>
        </div>
        <div class="form-group">
          <label>2. Pass order AO (manual from register) <span style="color:var(--err)">*</span></label>
          <input name="pass_order_ao" id="pass_order_ao_input" value="<?= e($f['pass_order_ao']) ?>" required placeholder="As per pass order register" oninput="checkContractorDedup()">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>3. Contractor name <span style="color:var(--err)">*</span></label>
          <input name="contractor_name" id="contractor_name_input" value="<?= e($f['contractor_name']) ?>" required oninput="checkContractorDedup()">
        </div>
        <div class="form-group">
          <label>4. Contractor GST</label>
          <input name="contractor_gst" value="<?= e($f['contractor_gst']) ?>" placeholder="GSTIN">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>5. Invoice No.</label>
          <input name="invoice_no" value="<?= e($f['invoice_no']) ?>">
        </div>
        <div class="form-group">
          <label>6. Receipt register No.</label>
          <input name="receipt_register_no" value="<?= e($f['receipt_register_no']) ?>">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Name of work <span style="color:var(--err)">*</span></label>
          <input name="work_name" value="<?= e($f['work_name']) ?>"
            placeholder="Brief description of work / scheme" required>
        </div>
        <div class="form-group">
          <label style="font-weight:700;color:#0f2344">Work Order No. <span style="color:var(--err)">*</span>
            <span style="font-weight:400;font-size:11px;color:var(--text3)"> — mandatory for all bills</span>
          </label>
          <input name="work_order_no" id="wo_no_input"
            value="<?= e($f['work_order_no']) ?>"
            placeholder="e.g. WO/2024-25/001"
            required
            style="border:2px solid #0f2344"
            oninput="checkContractorDedup()">
        </div>
        <div class="form-group">
          <label style="font-weight:700;color:#0f2344">Work Order / Contract Value (Rs.) <span style="color:var(--err)">*</span>
            <span style="font-weight:400;font-size:11px;color:var(--text3)"> — pure work value, exclude GST/PF/ESIC</span>
          </label>
          <input type="number" name="sanctioned_amount" id="sanctioned_amount_input" step="0.01" min="0"
            value="<?= e($f['sanctioned_amount']) ?>"
            placeholder="Total contract value (work value only)"
            style="border:2px solid #0f2344;font-weight:700"
            oninput="fetchContractHistory()">
          <div id="sanc-auto-note" style="display:none;font-size:11px;color:#166534;margin-top:4px">
            &#10003; Auto-filled from previous bill for this work order
          </div>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group" style="max-width:320px">
          <label>Bill Type <span style="color:var(--err)">*</span>
            <span style="font-weight:400;font-size:11px;color:var(--text3)"> — each running bill is a separate payment; same work order is valid for different bill types</span>
          </label>
          <select name="bill_type" id="bill_type_sel" required onchange="checkContractorDedup()">
            <option value="">— Select Bill Type —</option>
            <?php foreach(['1st Running','2nd Running','3rd Running','4th Running','Final Bill','Other'] as $bt): ?>
            <option value="<?=e($bt)?>" <?=($f['bill_type']===$bt)?'selected':''?>><?=e($bt)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="flex:2">
          <div id="contractor-dedup-warn" style="display:none;padding:10px 14px;border-radius:6px;background:#fef2f2;border:1px solid #fca5a5;font-size:13px;color:#dc2626;margin-top:22px">
          </div>
          <div id="contractor-bills-history" style="display:none;padding:10px 14px;border-radius:6px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1d4ed8;margin-top:22px">
          </div>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>7. Type of work</label>
          <div style="display:flex;gap:20px;align-items:center;margin-top:8px">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
              <input type="radio" name="work_type" value="departmental" <?= ($f['work_type']==='departmental')?'checked':'' ?> id="wt-dept"> Departmental work
            </label>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
              <input type="radio" name="work_type" value="deposit" <?= ($f['work_type']==='deposit')?'checked':'' ?> id="wt-dep"> Deposit work
            </label>
          </div>
        </div>
        <div class="form-group">
          <label>Liability</label>
          <div style="display:flex;gap:20px;align-items:center;margin-top:8px">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
              <input type="radio" name="liability_type" value="current" <?= ($f['liability_type']==='current')?'checked':'' ?>> Current year payment
            </label>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
              <input type="radio" name="liability_type" value="OSL" <?= ($f['liability_type']==='OSL')?'checked':'' ?>> OSL (outstanding liability)
            </label>
          </div>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>8. Subdivision</label>
          <select name="subdiv_code" id="subdiv_select" required>
            <?php foreach ($subs as $s): ?>
            <option value="<?= e($s['code']) ?>" data-name="<?= e($s['name']) ?>" <?= $f['subdiv_code'] === $s['code'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>9. Subdivision code</label>
          <input type="text" id="subdiv_code_disp" value="<?= e($f['subdiv_code']) ?>" readonly style="font-family:monospace;background:#f8faff">
        </div>
      </div>
      <div class="form-row" id="budget-head-row">
        <div class="form-group">
          <label>Budget head (departmental only)</label>
          <select name="budget_head_code" id="budget_head_sel">
            <?php foreach ($bhs as $bh): ?>
            <option value="<?= e($bh['code']) ?>" <?= ($f['budget_head_code'] === $bh['code']) ? 'selected' : '' ?>><?= e($bh['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Memo date</label>
          <input type="date" name="memo_date" value="<?= e($f['memo_date']) ?>" required>
        </div>
      </div>

      <div class="form-row" id="claimed-bill-row" style="margin-bottom:8px">
        <div class="form-group" style="max-width:460px;padding:14px 18px;background:linear-gradient(135deg,#fffbeb 0%,#fef9c3 100%);border:2px solid #f59e0b;border-radius:10px;box-shadow:0 2px 10px rgba(217,119,6,.15)">
          <label style="font-weight:800;color:#92400e;letter-spacing:.02em">10. G schedule amount (₹) <span style="color:var(--err)">*</span></label>
          <input type="number" name="claimed_billed_amount" id="claimed" step="0.01" min="0" value="<?= e($f['claimed_billed_amount']) ?>" required style="width:100%;max-width:320px;font-weight:800;font-size:1.08rem;border:2px solid #d97706;background:#fff">
          <p class="text-sm" style="margin:8px 0 0;color:#a16207">Primary G schedule amount — used for % in S.No. 11–15, 19.</p>
        </div>
      </div>

      <div class="form-section-title">Gross / net calculation</div>
      <div style="padding:14px 16px;margin-bottom:16px;background:#f8fafc;border:1px solid var(--border);border-radius:8px">
        <div class="form-group" style="margin:0">
          <label style="margin-bottom:10px">Choose method</label>
          <label style="display:flex;gap:10px;align-items:flex-start;margin-bottom:10px;cursor:pointer">
            <input type="radio" name="gross_calc_mode" value="standard" id="gcm_std" <?= ($f['gross_calc_mode'] ?? 'standard') === 'standard' ? 'checked' : '' ?>>
            <span><strong>Method A (standard):</strong> Gross includes ESIC, EDLI, PF, others; GST is % of gross; net = gross − GST TDS − security deposit − other TDS (S.No. 17–18 on gross).</span>
          </label>
          <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer">
            <input type="radio" name="gross_calc_mode" value="simplified" id="gcm_sim" <?= ($f['gross_calc_mode'] ?? '') === 'simplified' ? 'checked' : '' ?>>
            <span><strong>Method B (simplified):</strong> Gross = G schedule amount + GST% of G schedule amount; net = gross − income tax% of G schedule amount − security deposit% of G schedule amount − PF% of G schedule amount − GST TDS% of G schedule amount.</span>
          </label>
        </div>
      </div>

      <div class="form-section-title">Amounts &amp; rates (%)</div>
      <p class="text-sm" style="margin:0 0 12px;color:var(--text2)">Amounts (₹) update live as you change % — matches memo after save.</p>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px 24px;max-width:900px">
        <?php
        $rate_fields = [
            ['income_tax_pct', '11. Income Tax % of G schedule amount', 'amt_it'],
            ['security_deposit_pct', '12. Security deposit % of G schedule amount', 'amt_sd'],
            ['esic_pct', '13. ESIC % of G schedule amount', 'amt_esic'],
            ['edli_pct', '14. EDLI % of G schedule amount', 'amt_edli'],
            ['pf_pct', '15. PF % of G schedule amount', 'amt_pf'],
            ['gst_pct', '16. GST % (see method above)', 'amt_gst'],
            ['gst_tds_pct', '17. GST TDS % of gross amount', 'amt_gst_tds'],
            ['other_tds_pct', '18. Other TDS % of gross amount', 'amt_oth_tds'],
            ['others_pct', '19. Others % of G schedule amount', 'amt_others'],
        ];
        foreach ($rate_fields as [$name, $label, $hid]): ?>
        <div class="form-group">
          <label style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap">
            <span><?= e($label) ?></span>
            <span class="amt-preview" id="<?= e($hid) ?>" style="font-family:'Courier New',monospace;font-size:13px;font-weight:700;color:var(--navy)">₹0.00</span>
          </label>
          <input type="number" name="<?= e($name) ?>" class="pct-inp" step="0.0001" min="0" value="<?= e($f[$name]) ?>">
        </div>
        <?php endforeach; ?>
      </div>

      <div class="form-row" style="margin-top:16px">
        <div class="form-group">
          <label>20. Gross amount (auto)</label>
          <input type="text" id="gross_disp" readonly style="font-weight:700;background:#f0f4ff">
          <p class="text-sm mt-4" id="gross_help"></p>
        </div>
        <div class="form-group">
          <label>21. Net amount payable (auto)</label>
          <input type="text" id="net_disp" readonly style="font-weight:700;background:#f0fdf4;color:#166534">
          <p class="text-sm mt-4" id="net_help"></p>
        </div>
      </div>

      <div class="form-group">
        <label>Payment mode (for cashier)</label>
        <div style="display:flex;flex-wrap:wrap;gap:14px 20px;align-items:center;margin-top:8px">
          <?php foreach (['Cash','Cheque','RTGS/NEFT'] as $pm): ?>
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
            <input type="radio" name="payment_mode" value="<?= e($pm) ?>" <?= $f['payment_mode'] === $pm ? 'checked' : '' ?> required>
            <?= e($pm) ?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Prepared by</label>
          <input name="prepared_by" value="<?= e($f['prepared_by']) ?>" required>
        </div>
        <div class="form-group">
          <label>Accountant / Dealing Assistant (name on memo)</label>
          <input name="accountant_name" value="<?= e($f['accountant_name']) ?>" placeholder="Name for signature block">
        </div>
      </div>
      <div class="form-group">
        <label>Remarks</label>
        <input name="remarks" value="<?= e($f['remarks']) ?>">
      </div>

      <div class="btn-group">
        <button type="submit" class="btn btn-primary" <?= $table_ok ? '' : 'disabled' ?>>💾 Save &amp; preview print</button>
        <a href="/jvvnl/dashboard.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<script>
const aoPreview = <?= json_encode($ao_preview, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

function syncSubCode(){
  const sel = document.getElementById('subdiv_select');
  document.getElementById('subdiv_code_disp').value = sel.value;
  document.getElementById('sys-ao-preview').textContent = aoPreview[sel.value] || '';
}
function syncWorkType(){
  const dep = document.getElementById('wt-dep').checked;
  document.getElementById('budget-head-row').style.display = dep ? 'none' : '';
  const bh = document.getElementById('budget_head_sel');
  if(bh) bh.required = !dep;
}
function fmtRs(n){
  return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
}
function isSimplified(){
  const el = document.querySelector('input[name="gross_calc_mode"]:checked');
  return el && el.value === 'simplified';
}
function recalc(){
  const claimed = parseFloat(document.getElementById('claimed').value) || 0;
  const g = (name) => parseFloat(document.querySelector('[name="'+name+'"]').value) || 0;
  const fromClaimed = (pct) => Math.round(claimed * pct / 100 * 100) / 100;
  const setAmt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = fmtRs(v); };
  let gross, gstAmt, it, sd, esic, edli, pf, others, gstTds, othTds, net;

  if (isSimplified()) {
    gstAmt = fromClaimed(g('gst_pct'));
    gross = Math.round((claimed + gstAmt) * 100) / 100;
    it = fromClaimed(g('income_tax_pct'));
    sd = fromClaimed(g('security_deposit_pct'));
    pf = fromClaimed(g('pf_pct'));
    gstTds = fromClaimed(g('gst_tds_pct'));
    esic = fromClaimed(g('esic_pct'));
    edli = fromClaimed(g('edli_pct'));
    others = fromClaimed(g('others_pct'));
    othTds = fromClaimed(g('other_tds_pct'));
    net = Math.round((gross - it - sd - pf - gstTds) * 100) / 100;
    document.getElementById('gross_help').textContent = 'G schedule amount + GST (GST % of G schedule amount).';
    document.getElementById('net_help').textContent = 'Gross − income tax − security deposit − PF − GST TDS (all % of G schedule amount). ESIC / EDLI / others / other TDS shown for reference only in Method B.';
  } else {
    it = fromClaimed(g('income_tax_pct'));
    sd = fromClaimed(g('security_deposit_pct'));
    esic = fromClaimed(g('esic_pct'));
    edli = fromClaimed(g('edli_pct'));
    pf = fromClaimed(g('pf_pct'));
    others = fromClaimed(g('others_pct'));
    const baseBeforeGst = Math.round((claimed + esic + edli + pf + others) * 100) / 100;
    const gstRate = g('gst_pct');
    if (gstRate >= 99.999999 || gstRate < 0) {
      gstAmt = 0;
      gross = baseBeforeGst;
    } else {
      const den = 1 - gstRate / 100;
      gross = den > 0 ? Math.round((baseBeforeGst / den) * 100) / 100 : baseBeforeGst;
      gstAmt = Math.round(gross * gstRate / 100 * 100) / 100;
      gross = Math.round((baseBeforeGst + gstAmt) * 100) / 100;
    }
    gstTds = Math.round(gross * g('gst_tds_pct') / 100 * 100) / 100;
    othTds = Math.round(gross * g('other_tds_pct') / 100 * 100) / 100;
    net = Math.round((gross - gstTds - sd - othTds) * 100) / 100;
    document.getElementById('gross_help').textContent = 'G schedule amount + ESIC + EDLI + PF + others + GST (GST % of gross).';
    document.getElementById('net_help').textContent = 'Gross − GST TDS − security deposit − other TDS (S.No. 17–18 on gross).';
  }

  setAmt('amt_it', it);
  setAmt('amt_sd', sd);
  setAmt('amt_esic', esic);
  setAmt('amt_edli', edli);
  setAmt('amt_pf', pf);
  setAmt('amt_gst', gstAmt);
  setAmt('amt_gst_tds', gstTds);
  setAmt('amt_oth_tds', othTds);
  setAmt('amt_others', others);
  document.getElementById('gross_disp').value = gross.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
  document.getElementById('net_disp').value = net.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
}
document.getElementById('subdiv_select').addEventListener('change', syncSubCode);
document.querySelectorAll('#wt-dept,#wt-dep').forEach(el => el.addEventListener('change', syncWorkType));
document.getElementById('claimed').addEventListener('input', function(){ recalc(); checkContractorDedup(); });
document.querySelectorAll('.pct-inp').forEach(el => el.addEventListener('input', recalc));
document.querySelectorAll('input[name="gross_calc_mode"]').forEach(el => el.addEventListener('change', recalc));
document.addEventListener('DOMContentLoaded', function(){
  syncSubCode();
  syncWorkType();
  recalc();
});

// Auto-fetch contract history and sanctioned amount when WO+contractor entered
function fetchContractHistory() {
  checkContractorDedup();
}

// Live contractor memo duplicate check
function checkContractorDedup() {
  const contractor = document.getElementById('contractor_name_input')?.value.trim() || '';
  const wo         = document.getElementById('wo_no_input')?.value.trim() || '';
  const billType   = document.getElementById('bill_type_sel')?.value || '';
  const passOrder  = document.getElementById('pass_order_ao_input')?.value.trim() || '';
  const warnEl     = document.getElementById('contractor-dedup-warn');
  const histEl     = document.getElementById('contractor-bills-history');

  if (!contractor || !wo || !billType) {
    warnEl.style.display='none';
    histEl.style.display='none';
    return;
  }

  fetch('/jvvnl/ajax_contractor_dedup.php', {
    method: 'POST',
    headers: {'Content-Type':'application/json'},
    body: JSON.stringify({contractor, wo, bill_type: billType, pass_order: passOrder})
  })
  .then(r => r.json())
  .then(data => {
    // Auto-fill sanctioned amount from first bill if not entered
    const sancEl   = document.getElementById('sanctioned_amount_input');
    const sancNote = document.getElementById('sanc-auto-note');
    if (sancEl && data.sanctioned_amount && !sancEl.value) {
      sancEl.value = data.sanctioned_amount;
      if (sancNote) sancNote.style.display = 'block';
    }
    // Compose warning messages
    let warnings = [];

    if (data.final_bill_passed && billType !== 'Final Bill') {
      warnings.push('&#128683; <strong>Final Bill already passed</strong> for this Work Order. No further bills can be raised.');
    }
    if (data.duplicate) {
      warnings.push('&#9888; <strong>' + data.bill_type + ' already passed</strong> in memo <strong>' +
        data.ao_number + '</strong> (Status: ' + data.status + ', Date: ' + data.memo_date + '). Each bill type can only be passed once.');
    }
    if (data.ceiling_exceeded) {
      warnings.push('&#128683; <strong>Contract value fully utilised.</strong> Total G-Schedule already passed equals or exceeds contract value. No further bills allowed.');
    } else if (data.sanctioned_amount > 0) {
      const newGSch = parseFloat(document.querySelector('[name="claimed_billed_amount"]')?.value) || 0;
      if (newGSch > 0 && (data.total_claimed + newGSch) > data.sanctioned_amount + 0.01) {
        warnings.push('&#9888; <strong>This bill will exceed contract value.</strong> Current G-Sch: Rs.' +
          data.total_claimed.toLocaleString('en-IN',{minimumFractionDigits:2}) +
          ' + This bill: Rs.' + newGSch.toLocaleString('en-IN',{minimumFractionDigits:2}) +
          ' = Rs.' + (data.total_claimed+newGSch).toLocaleString('en-IN',{minimumFractionDigits:2}) +
          ' > Contract Value: Rs.' + data.sanctioned_amount.toLocaleString('en-IN',{minimumFractionDigits:2}));
      }
    }

    if (warnings.length > 0) {
      warnEl.innerHTML = warnings.map(w => '<div style="margin-bottom:4px">'+w+'</div>').join('');
      warnEl.style.display='block';
    } else {
      warnEl.style.display='none';
    }
    // Show running bill history + contract ceiling summary
    if (data.history && data.history.length > 0) {
      const sanc    = parseFloat(document.getElementById('sanctioned_amount_input')?.value) || 0;
      const already = data.total_claimed || 0;
      const remaining = sanc > 0 ? Math.max(0, sanc - already) : null;

      let html = '<strong>Running bills already raised for Work Order: ' + wo + '</strong> <span style="font-size:11px;color:#555">(all financial years combined)</span>';
      if (sanc > 0) {
        const pct = Math.min(100, Math.round(already / sanc * 100));
        html += '<div style="margin:6px 0;background:#e0e7ff;border-radius:4px;height:8px"><div style="background:' + (pct>90?'#dc2626':pct>70?'#f59e0b':'#1d4ed8') + ';height:8px;border-radius:4px;width:' + pct + '%"></div></div>';
        html += '<div style="font-size:11px;margin-bottom:6px">Contract Value: <strong>Rs.' + sanc.toLocaleString('en-IN',{minimumFractionDigits:2}) + '</strong> | Already Passed (G-Sch): <strong>Rs.' + already.toLocaleString('en-IN',{minimumFractionDigits:2}) + '</strong> | <strong style="color:' + (remaining<1000?'#dc2626':'#166534') + '">Remaining: Rs.' + remaining.toLocaleString('en-IN',{minimumFractionDigits:2}) + '</strong></div>';
      }
      html += '<ul style="margin:4px 0 4px 16px;line-height:1.9;font-size:12px">';
      data.history.forEach(h => {
        const isFinal = h.bill_type === 'Final Bill';
        html += '<li style="color:' + (isFinal?'#dc2626':'inherit') + '">'
          + '<strong>' + h.bill_type + '</strong>'
          + ' — Memo: ' + h.ao_number
          + ' | FY: <strong>' + (h.fin_year||'—') + '</strong>'
          + ' | Status: <strong>' + h.status + '</strong>'
          + ' | G-Sch: Rs.' + h.g_schedule
          + ' | Net: Rs.' + h.net_amount
          + ' | Date: ' + h.memo_date
          + (isFinal ? ' <strong style="color:#dc2626">— FINAL BILL PASSED</strong>' : '')
          + '</li>';
      });
      html += '</ul><span style="font-size:11px;color:#555">Select correct bill type. G-Schedule amounts only count toward contract value ceiling.</span>';
      histEl.innerHTML = html;
      histEl.style.display='block';
    } else {
      histEl.style.display='none';
    }
  })
  .catch(() => { warnEl.style.display='none'; });
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

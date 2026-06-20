<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/functions.php';
require_admin();
$pdo=get_db();

$result=null; $cols=[]; $error=''; $rows_affected=0; $query='';
$exec_time=0; $is_select=false;

$dangerous=['DROP','TRUNCATE','DELETE','UPDATE','INSERT','ALTER','CREATE','GRANT','REVOKE'];

if($_SERVER['REQUEST_METHOD']==='POST'){
    $query=trim($_POST['query']??'');
    $allow_write=!empty($_POST['allow_write']);

    if($query){
        $upper=strtoupper($query);
        $is_select=strpos($upper,'SELECT')===0||strpos($upper,'SHOW')===0||strpos($upper,'DESCRIBE')===0||strpos($upper,'EXPLAIN')===0;

        $found_dangerous=false;
        if(!$allow_write){
            foreach($dangerous as $d){
                if(strpos($upper,$d)!==false){$found_dangerous=true;break;}
            }
        }
        if($found_dangerous){
            $error="Query contains write operations. Check 'Allow write operations' to proceed.";
        } else {
            try{
                $t=microtime(true);
                $stmt=$pdo->prepare($query);
                $stmt->execute();
                $exec_time=round((microtime(true)-$t)*1000,2);
                if($is_select){
                    $result=$stmt->fetchAll();
                    $cols=$result?array_keys($result[0]):[];
                }else{
                    $rows_affected=$stmt->rowCount();
                }
            }catch(PDOException $e){$error=$e->getMessage();}
        }
    }
}

$tables=$pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

// Quick queries — defined in PHP, passed to JS via data attributes
$quick_queries=[
    'All pending memos'      => "SELECT ao_number, office_name, amount, payment_mode, prepared_by FROM cash_memos WHERE memo_status='pending' ORDER BY created_at DESC",
    'All memos'              => "SELECT ao_number, memo_date, office_name, amount, payment_mode, memo_status, prepared_by FROM cash_memos ORDER BY created_at DESC",
    'Budget utilisation (live CM + WIM)' => "SELECT
  bh.code,
  bh.name,
  bh.allotted,
  COALESCE(cm.used_cm,0) AS used_cm,
  COALESCE(wm.used_wim,0) AS used_wim,
  (COALESCE(cm.used_cm,0) + COALESCE(wm.used_wim,0)) AS total_used,
  (bh.allotted - (COALESCE(cm.used_cm,0) + COALESCE(wm.used_wim,0))) AS budget_available
FROM budget_heads bh
LEFT JOIN (
  SELECT budget_head_code, COALESCE(SUM(amount),0) AS used_cm
  FROM cash_memos
  WHERE is_archived=0 AND memo_status IN ('provisional','disbursed')
  GROUP BY budget_head_code
) cm ON cm.budget_head_code = bh.code
LEFT JOIN (
  SELECT budget_head_code, COALESCE(SUM(amount),0) AS used_wim
  FROM wim_memos
  WHERE is_archived=0 AND wim_status IN ('approved','issued')
  GROUP BY budget_head_code
) wm ON wm.budget_head_code = bh.code
ORDER BY bh.name",
    'Disbursed today'        => "SELECT ao_number, office_name, amount, payment_mode, disbursement_ref, disbursed_at FROM cash_memos WHERE memo_status='disbursed' AND DATE(disbursed_at) = CURDATE()",
    'User activity'          => "SELECT u.name, u.role, COUNT(cm.id) as memos, COALESCE(SUM(cm.amount),0) as total FROM users u LEFT JOIN cash_memos cm ON cm.created_by = u.id GROUP BY u.id, u.name, u.role ORDER BY memos DESC",
    'Monthly summary'        => "SELECT DATE_FORMAT(memo_date,'%b %Y') as month, COUNT(*) as cnt, SUM(amount) as total FROM cash_memos GROUP BY DATE_FORMAT(memo_date,'%Y-%m') ORDER BY DATE_FORMAT(memo_date,'%Y-%m') DESC",
    'Subdivision allotments' => "SELECT ba.subdiv_code, s.name as office, bh.name as budget_head, ba.allotted, ba.financial_year FROM budget_allotments ba JOIN subdivisions s ON ba.subdiv_code = s.code JOIN budget_heads bh ON ba.budget_head_code = bh.code ORDER BY s.name",
    'Show all tables'        => "SHOW TABLES",
    'Describe cash_memos'    => "DESCRIBE cash_memos",
    'List all users'         => "SELECT id, username, name, designation, role, active FROM users ORDER BY role, name",
    'OSL contractor (pending pay)' => "SELECT id, system_ao_number, pass_order_ao, contractor_name, subdiv_code, net_amount, memo_status, liability_type, memo_date FROM contractor_payment_memos WHERE liability_type='OSL' AND memo_status!='disbursed' AND is_archived=0 ORDER BY created_at DESC",
    'All contractor memos'   => "SELECT system_ao_number, contractor_name, work_type, liability_type, net_amount, memo_status, memo_date FROM contractor_payment_memos WHERE is_archived=0 ORDER BY created_at DESC LIMIT 200",
    'Vendor memo — ALL columns (11–19 + amounts, G schedule)' => "SELECT id, system_ao_number, pass_order_ao, work_name, work_order_no, sanctioned_amount, contractor_name, contractor_gst, invoice_no, receipt_register_no, work_type, subdiv_code, subdiv_name, memo_date, claimed_billed_amount AS g_schedule_amount, income_tax_pct, income_tax_amount, security_deposit_pct, security_deposit_amount, esic_pct, esic_amount, edli_pct, edli_amount, pf_pct, pf_amount, gst_pct, gst_amount, gst_tds_pct, gst_tds_amount, other_tds_pct, other_tds_amount, others_pct, others_amount, gross_amount, gross_calc_mode, net_amount, budget_head_code, budget_head_name, liability_type, payment_mode, financial_year, memo_status, prepared_by, accountant_name, remarks, provisional_at, disbursed_at, disbursement_ref, created_at FROM contractor_payment_memos WHERE is_archived=0 ORDER BY created_at DESC LIMIT 500",
    'WIM register — standard columns + user names (active only)' => "SELECT
      w.id, w.wim_number, w.financial_year, w.subdiv_code, w.wim_date, w.office_name, w.office_type,
      w.work_name, w.sanction_number, w.work_description, w.material_details, w.material_estimate_pdf,
      w.budget_head_code, w.budget_head_name,
      COALESCE(
        (SELECT ba.allotted
         FROM budget_allotments ba
         WHERE ba.subdiv_code=w.subdiv_code AND ba.budget_head_code=w.budget_head_code AND ba.financial_year=w.financial_year
         LIMIT 1),
        (SELECT bh.allotted
         FROM budget_heads bh
         WHERE bh.code=w.budget_head_code
         ORDER BY (bh.financial_year=w.financial_year) DESC
         LIMIT 1),
        0
      ) AS budget_allotted,
      (
        COALESCE(
          (SELECT ba.allotted
           FROM budget_allotments ba
           WHERE ba.subdiv_code=w.subdiv_code AND ba.budget_head_code=w.budget_head_code AND ba.financial_year=w.financial_year
           LIMIT 1),
          (SELECT bh.allotted
           FROM budget_heads bh
           WHERE bh.code=w.budget_head_code
           ORDER BY (bh.financial_year=w.financial_year) DESC
           LIMIT 1),
          0
        )
        - CASE
            -- Subdiv-specific allotment exists: count only that subdivision's usage
            WHEN (SELECT ba2.allotted FROM budget_allotments ba2
                  WHERE ba2.subdiv_code=w.subdiv_code AND ba2.budget_head_code=w.budget_head_code AND ba2.financial_year=w.financial_year
                  LIMIT 1) IS NOT NULL
            THEN COALESCE(
              (SELECT SUM(wx.amount)
               FROM wim_memos wx
               WHERE wx.subdiv_code=w.subdiv_code
                 AND wx.budget_head_code=w.budget_head_code
                 AND wx.financial_year=w.financial_year
                 AND wx.wim_status IN ('pending','approved','issued')
                 AND wx.is_archived=0
                 AND (
                   wx.created_at < w.created_at
                   OR (wx.created_at = w.created_at AND wx.id <= w.id)
                 )), 0)
            -- Circle-level budget: count ALL subdivisions' usage against shared pool
            ELSE COALESCE(
              (SELECT SUM(wx.amount)
               FROM wim_memos wx
               WHERE wx.budget_head_code=w.budget_head_code
                 AND wx.financial_year=w.financial_year
                 AND wx.wim_status IN ('pending','approved','issued')
                 AND wx.is_archived=0
                 AND (
                   wx.created_at < w.created_at
                   OR (wx.created_at = w.created_at AND wx.id <= w.id)
                 )), 0)
          END
      ) AS budget_available,
      w.amount, w.amount_words, w.prepared_by, w.remarks, w.wim_status,
      w.approved_at, w.approved_by, w.issued_at, w.issued_by, w.store_ref,
      w.rejected_at, w.rejected_by, w.rejection_reason, w.edited_at, w.edited_by,
      w.is_archived, w.created_by, w.created_at,
      uc.name AS creator_name, ua.name AS approver_name, ui.name AS issuer_name, ur.name AS rejector_name, ue.name AS editor_name
      FROM wim_memos w
      LEFT JOIN users uc ON w.created_by = uc.id
      LEFT JOIN users ua ON w.approved_by = ua.id
      LEFT JOIN users ui ON w.issued_by = ui.id
      LEFT JOIN users ur ON w.rejected_by = ur.id
      LEFT JOIN users ue ON w.edited_by = ue.id
      WHERE w.is_archived = 0
      ORDER BY w.created_at DESC",
    'WIM register — standard columns (includes archived)' => "SELECT
      w.id, w.wim_number, w.financial_year, w.subdiv_code, w.wim_date, w.office_name, w.office_type,
      w.work_name, w.sanction_number, w.work_description, w.material_details, w.material_estimate_pdf,
      w.budget_head_code, w.budget_head_name,
      COALESCE(
        (SELECT ba.allotted
         FROM budget_allotments ba
         WHERE ba.subdiv_code=w.subdiv_code AND ba.budget_head_code=w.budget_head_code AND ba.financial_year=w.financial_year
         LIMIT 1),
        (SELECT bh.allotted
         FROM budget_heads bh
         WHERE bh.code=w.budget_head_code
         ORDER BY (bh.financial_year=w.financial_year) DESC
         LIMIT 1),
        0
      ) AS budget_allotted,
      (
        COALESCE(
          (SELECT ba.allotted
           FROM budget_allotments ba
           WHERE ba.subdiv_code=w.subdiv_code AND ba.budget_head_code=w.budget_head_code AND ba.financial_year=w.financial_year
           LIMIT 1),
          (SELECT bh.allotted
           FROM budget_heads bh
           WHERE bh.code=w.budget_head_code
           ORDER BY (bh.financial_year=w.financial_year) DESC
           LIMIT 1),
          0
        )
        - CASE
            -- Subdiv-specific allotment exists: count only that subdivision's usage
            WHEN (SELECT ba2.allotted FROM budget_allotments ba2
                  WHERE ba2.subdiv_code=w.subdiv_code AND ba2.budget_head_code=w.budget_head_code AND ba2.financial_year=w.financial_year
                  LIMIT 1) IS NOT NULL
            THEN COALESCE(
              (SELECT SUM(wx.amount)
               FROM wim_memos wx
               WHERE wx.subdiv_code=w.subdiv_code
                 AND wx.budget_head_code=w.budget_head_code
                 AND wx.financial_year=w.financial_year
                 AND wx.wim_status IN ('pending','approved','issued')
                 AND wx.is_archived=0
                 AND (
                   wx.created_at < w.created_at
                   OR (wx.created_at = w.created_at AND wx.id <= w.id)
                 )), 0)
            -- Circle-level budget: count ALL subdivisions' usage against shared pool
            ELSE COALESCE(
              (SELECT SUM(wx.amount)
               FROM wim_memos wx
               WHERE wx.budget_head_code=w.budget_head_code
                 AND wx.financial_year=w.financial_year
                 AND wx.wim_status IN ('pending','approved','issued')
                 AND wx.is_archived=0
                 AND (
                   wx.created_at < w.created_at
                   OR (wx.created_at = w.created_at AND wx.id <= w.id)
                 )), 0)
          END
      ) AS budget_available,
      w.amount, w.amount_words, w.prepared_by, w.remarks, w.wim_status,
      w.approved_at, w.approved_by, w.issued_at, w.issued_by, w.store_ref,
      w.rejected_at, w.rejected_by, w.rejection_reason, w.edited_at, w.edited_by,
      w.is_archived, w.created_by, w.created_at
      FROM wim_memos w
      ORDER BY w.created_at DESC",
    'WIM — technical_metadata only (ledger / proof)' => "SELECT id, wim_number, created_at, technical_metadata FROM wim_memos ORDER BY id DESC LIMIT 50",
];

require_once __DIR__.'/includes/header.php';
?>
<div class="topbar">
  <div><h1>🔍 SQL Query Editor</h1><p>Direct database access — Admin only</p></div>
</div>

<div class="grid-main">
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Query Editor</span>
        <span style="background:#fef2f2;color:#dc2626;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600">Admin Access</span>
      </div>
      <div class="card-body">
        <form method="POST" action="" id="query-form">
          <div class="form-group">
            <label>SQL Query</label>
            <textarea name="query" id="query-textarea" rows="9"
              style="font-family:'Courier New',monospace;font-size:13px;resize:vertical;line-height:1.6"
              placeholder="SELECT * FROM cash_memos ORDER BY created_at DESC LIMIT 20;"><?= e($query) ?></textarea>
          </div>
          <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px">
            <label style="display:flex;align-items:center;gap:7px;cursor:pointer;font-size:13px;color:var(--err)">
              <input type="checkbox" name="allow_write" <?= !empty($_POST['allow_write']) ? 'checked' : '' ?>>
              Allow write operations (UPDATE / DELETE / INSERT)
            </label>
          </div>
          <?php if($error): ?>
          <div class="alert alert-err">⚠️ <?= e($error) ?></div>
          <?php endif; ?>
          <div class="btn-group">
            <button type="submit" class="btn btn-primary">▶ Execute Query</button>
            <button type="button" class="btn btn-secondary" id="clear-btn">✕ Clear</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Results -->
    <?php if($result !== null): ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Results — <?= count($result) ?> rows</span>
        <span class="text-sm"><?= $exec_time ?>ms</span>
      </div>
      <?php if(empty($result)): ?>
        <div class="empty" style="padding:24px"><p>Query returned 0 rows</p></div>
      <?php else: ?>
      <div class="table-wrap" style="max-height:480px;overflow-y:auto">
        <table>
          <thead><tr>
            <?php foreach($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?>
          </tr></thead>
          <tbody>
          <?php foreach($result as $row): ?>
          <tr><?php foreach($row as $v): ?>
            <td style="font-size:12px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"
              title="<?= e($v) ?>"><?= e($v) ?></td>
          <?php endforeach; ?></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div style="padding:12px 16px;border-top:1px solid var(--border);display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <button type="button" onclick="exportResultCSV()" class="btn-sm btn-sm-print">⬇ Export for Excel (.csv)</button>
        <span class="text-sm" style="color:var(--text3)">UTF-8 with BOM — open in Excel or Save As .xlsx from Excel if needed.</span>
      </div>
      <?php endif; ?>
    </div>
    <?php elseif($query && !$error): ?>
    <div class="card">
      <div class="card-body">
        <div class="alert alert-ok">✅ Query executed. <?= $rows_affected ?> row(s) affected. (<?= $exec_time ?>ms)</div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- Sidebar -->
  <div>
    <!-- Tables -->
    <div class="card">
      <div class="card-header"><span class="card-title">Database Tables</span></div>
      <div style="padding:0">
        <?php foreach($tables as $t): ?>
        <div style="padding:9px 16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
          <span style="font-family:'Courier New',monospace;font-size:12px;font-weight:600"><?= e($t) ?></span>
          <button class="btn-sm btn-sm-view table-select-btn"
            data-query="SELECT * FROM `<?= e($t) ?>` LIMIT 50">
            SELECT
          </button>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Quick Queries -->
    <div class="card">
      <div class="card-header"><span class="card-title">Quick Queries</span></div>
      <div style="padding:8px 10px">
        <?php foreach($quick_queries as $label => $q): ?>
        <button class="btn-sm btn-sm-view quick-query-btn"
          style="display:block;width:100%;text-align:left;margin-bottom:6px;white-space:normal;height:auto;padding:7px 10px;line-height:1.4"
          data-query="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>">
          <?= e($label) ?>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script>
const textarea = document.getElementById('query-textarea');
const form     = document.getElementById('query-form');

// ── Set query text and auto-submit ────────────────────────────────────────────
function setQuery(q, autoRun) {
  textarea.value = q;
  textarea.focus();
  if (autoRun) form.submit();
}

// ── Quick query buttons (use data-query attribute — no inline onclick) ────────
document.querySelectorAll('.quick-query-btn').forEach(function(btn) {
  btn.addEventListener('click', function() {
    setQuery(this.dataset.query, true);  // set + auto-run
  });
});

// ── Table SELECT buttons ──────────────────────────────────────────────────────
document.querySelectorAll('.table-select-btn').forEach(function(btn) {
  btn.addEventListener('click', function() {
    setQuery(this.dataset.query, true);  // set + auto-run
  });
});

// ── Clear button ──────────────────────────────────────────────────────────────
document.getElementById('clear-btn').addEventListener('click', function() {
  textarea.value = '';
  textarea.focus();
});

// ── Tab key in textarea → insert 2 spaces ────────────────────────────────────
textarea.addEventListener('keydown', function(e) {
  if (e.key === 'Tab') {
    e.preventDefault();
    const s = this.selectionStart;
    this.value = this.value.slice(0, s) + '  ' + this.value.slice(this.selectionEnd);
    this.selectionStart = this.selectionEnd = s + 2;
  }
});

// ── Ctrl+Enter to submit ──────────────────────────────────────────────────────
textarea.addEventListener('keydown', function(e) {
  if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
    e.preventDefault();
    form.submit();
  }
});

// ── CSV export of visible results ─────────────────────────────────────────────
function exportResultCSV() {
  const table = document.querySelector('.table-wrap table');
  if (!table) return;
  const rows = [...table.querySelectorAll('tr')];
  const csv  = rows.map(r =>
    [...r.querySelectorAll('th,td')]
      .map(c => '"' + c.textContent.trim().replace(/"/g, '""') + '"')
      .join(',')
  ).join('\n');
  const a = document.createElement('a');
  a.href     = 'data:text/csv;charset=utf-8,\uFEFF' + encodeURIComponent(csv);
  a.download = 'query_export_' + Date.now() + '.csv';
  a.click();
}
</script>

<?php require_once __DIR__.'/includes/footer.php'; ?>

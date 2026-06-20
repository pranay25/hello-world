<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_pending_memo_editor();
$pdo = get_db();
$fy  = get_financial_year();

$id = intval($_GET['id'] ?? 0);
if (!$id) { set_flash('error','Invalid memo ID.'); header('Location: /jvvnl/memo_list.php'); exit; }

// Load memo
$stmt = $pdo->prepare("SELECT * FROM cash_memos WHERE id=?");
$stmt->execute([$id]);
$memo = $stmt->fetch();
if (!$memo) { set_flash('error','Memo not found.'); header('Location: /jvvnl/memo_list.php'); exit; }
if ($memo['memo_status'] !== 'pending') {
    set_flash('error','Only PENDING memos can be edited. This memo is ' . strtoupper($memo['memo_status']) . '.');
    header('Location: /jvvnl/memo_list.php'); exit;
}

// Multi-head memos are created through split lines and are not editable in legacy single-head editor.
try{
    $lc = $pdo->prepare("SELECT COUNT(*) FROM memo_budget_lines WHERE memo_id=?");
    $lc->execute([$id]);
    if (intval($lc->fetchColumn()) > 1) {
        set_flash('error','This memo has multiple budget heads and cannot be edited from this screen.');
        header('Location: /jvvnl/print_memo.php?id='.$id); exit;
    }
}catch(PDOException $e){
    // Ignore if table is not migrated yet.
}

$subs = $pdo->query("SELECT * FROM subdivisions ORDER BY name")->fetchAll();
$bhs  = $pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();
$errors = [];

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $f = $_POST;
    $f['prepared_by'] = clean_person_name($f['prepared_by'] ?? '');
    $f['amount'] = floatval(str_replace(',', '', $f['amount'] ?? 0));

    if (empty($f['purpose']))          $errors[] = 'Purpose is required.';
    if ($f['amount'] <= 0)             $errors[] = 'Please enter a valid amount.';
    if (empty($f['office_name']))      $errors[] = 'Office name is required.';
    if (empty($f['budget_head_code'])) $errors[] = 'Please select a budget head.';

    if (empty($errors)) {
        $bh_stmt = $pdo->prepare("SELECT * FROM budget_heads WHERE code=?");
        $bh_stmt->execute([$f['budget_head_code']]);
        $bh = $bh_stmt->fetch();

        $sub_allot    = get_subdiv_allotment($pdo, $memo['subdiv_code'], $f['budget_head_code']);
        $allotted     = $sub_allot > 0 ? $sub_allot : floatval($bh['allotted'] ?? 0);
        $available    = get_budget_available($pdo, $f['budget_head_code'], $memo['subdiv_code'], $id);
        $amount_words = number_to_words($f['amount']);

        $upd = $pdo->prepare("UPDATE cash_memos SET
            memo_date=?, office_name=?, purpose=?, amount=?, amount_words=?,
            payment_mode=?, budget_head_code=?, budget_head_name=?,
            budget_allotted=?, budget_available=?, prepared_by=?, remarks=?,
            edited_at=NOW(), edited_by=?
            WHERE id=?");
        $upd->execute([
            $f['memo_date'], $f['office_name'], $f['purpose'],
            $f['amount'], $amount_words, $f['payment_mode'],
            $f['budget_head_code'], $bh['name'] ?? '',
            $allotted, $available, $f['prepared_by'], $f['remarks'] ?? '',
            $_SESSION['user_id'], $id
        ]);

        audit($pdo, 'memo_edited', 'memo', $memo['ao_number'],
            ['purpose'=>$memo['purpose'],'amount'=>$memo['amount'],'payment_mode'=>$memo['payment_mode']],
            ['purpose'=>$f['purpose'],'amount'=>$f['amount'],'payment_mode'=>$f['payment_mode']]
        );

        set_flash('success', "Memo {$memo['ao_number']} updated successfully.");
        header("Location: /jvvnl/print_memo.php?id=$id"); exit;
    }
    // Re-populate form on error
    $memo = array_merge($memo, $f);
}

// Build AO previews and budget data
$bh_data_js = [];
foreach ($bhs as $bh) $bh_data_js[$bh['code']] = ['code'=>$bh['code'],'name'=>$bh['name'],'allotted'=>$bh['allotted']];
$init_bh_code   = $memo['budget_head_code'];
$bh_selected    = array_values(array_filter($bhs, fn($b)=>$b['code']===$init_bh_code))[0] ?? null;
$init_sub_allot = $bh_selected ? get_subdiv_allotment($pdo, $memo['subdiv_code'], $init_bh_code) : 0;
$init_allotted  = $init_sub_allot > 0 ? $init_sub_allot : floatval($bh_selected['allotted'] ?? 0);
$init_used      = $bh_selected ? get_budget_used($pdo, $init_bh_code, $memo['subdiv_code']!=='' ? $memo['subdiv_code'] : null, ['provisional','disbursed']) : 0;
$init_avail     = $init_allotted - $init_used;
$init_pct       = $init_allotted > 0 ? min(100,round(($init_used/$init_allotted)*100)) : 0;
$is_subdiv_allot = $init_sub_allot > 0;

require_once __DIR__ . '/includes/header.php';
show_flash();
?>

<div class="topbar">
  <div>
    <h1>✏️ Edit Memo for Payment</h1>
    <p>AO Number: <span class="mono" style="font-size:14px"><?=e($memo['ao_number'])?></span> &nbsp;—&nbsp; <?=status_badge($memo['memo_status'])?></p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/print_memo.php?id=<?=$id?>" class="btn btn-secondary" target="_blank">🖨️ View Current Memo</a>
    <a href="/jvvnl/memo_list.php" class="btn btn-secondary">← Back</a>
  </div>
</div>

<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:13px;color:#92400e">
  ⚠️ <strong>Editing a pending memo.</strong> AO Number and Subdivision cannot be changed. Only <strong>PENDING</strong> memos can be edited.
</div>

<?php foreach($errors as $err): ?>
<div class="alert alert-err">⚠️ <?=e($err)?></div>
<?php endforeach; ?>

<div class="grid-main">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Edit Memo Details</span>
      <span class="tag">Subdivision &amp; AO Number are locked</span>
    </div>
    <div class="card-body">
      <form method="POST" action="">
        <?= csrf_field() ?>

        <div class="form-section-title">1. Office Details (Locked)</div>
        <div class="form-row">
          <div class="form-group">
            <label>AO Number (Cannot Change)</label>
            <div class="ao-display"><?=e($memo['ao_number'])?></div>
          </div>
          <div class="form-group">
            <label>Date</label>
            <input type="date" name="memo_date" value="<?=e($memo['memo_date'])?>" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Subdivision (Cannot Change)</label>
            <input type="text" value="<?php
              $sub = array_values(array_filter($subs, fn($s)=>$s['code']===$memo['subdiv_code']))[0] ?? null;
              echo e($sub ? $sub['name'] . ' (' . $sub['type'] . ')' : $memo['subdiv_code']);
            ?>" readonly style="background:#f8faff;color:var(--text2)">
          </div>
          <div class="form-group">
            <label>Office Name (Editable)</label>
            <input type="text" name="office_name" value="<?=e($memo['office_name'])?>" required>
          </div>
        </div>

        <div class="form-section-title">2. Purpose &amp; Amount</div>
        <div class="form-group">
          <label>Purpose</label>
          <textarea name="purpose" rows="3" required><?=e($memo['purpose'])?></textarea>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Amount Required (Rs.)</label>
            <input type="number" name="amount" id="amount-input" step="0.01" min="0"
              value="<?=e($memo['amount'])?>" required style="font-size:18px;font-weight:700">
            <div class="amount-words" id="amount-words"><?=e(number_to_words($memo['amount']))?></div>
          </div>
          <div class="form-group">
            <label>Payment Mode</label>
            <div style="display:flex;flex-wrap:wrap;gap:14px 20px;align-items:center;margin-top:8px">
              <?php foreach(['Cash','Cheque','RTGS/NEFT'] as $pm): ?>
              <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:500">
                <input type="radio" name="payment_mode" value="<?=e($pm)?>" <?=$memo['payment_mode']===$pm?'checked':''?> required>
                <?=e($pm)?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="form-section-title">3. Budget Details</div>
        <div class="form-row">
          <div class="form-group">
            <label>Budget Head</label>
            <select name="budget_head_code" id="bh-select">
              <?php foreach($bhs as $bh): ?>
              <option value="<?=e($bh['code'])?>" <?=$memo['budget_head_code']===$bh['code']?'selected':''?>>
                <?=e($bh['name'])?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Budget Head Code</label>
            <input type="text" id="bh-code-display" value="<?=e($init_bh_code)?>" readonly style="font-family:'Courier New',monospace">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Budget Allotted (Rs.) <span id="allot-src-label" style="font-size:10px;color:var(--text3);font-weight:400;text-transform:none;letter-spacing:0"><?=$is_subdiv_allot?'(subdivision specific)':'(overall head total)'?></span></label>
            <input type="text" id="bh-allotted" value="<?=number_format($init_allotted,2)?>" readonly>
          </div>
          <div class="form-group">
            <label>Budget Available (Rs.)</label>
            <input type="text" id="bh-available" value="<?=number_format($init_avail,2)?>" readonly
              style="font-weight:700;color:<?=$init_avail<0?'var(--err)':'var(--ok)'?>">
          </div>
        </div>
        <div id="budget-warn" class="alert alert-warn" style="display:none">
          ⚠️ Amount exceeds available budget. Please verify before saving.
        </div>

        <div class="form-section-title">4. Authorization</div>
        <div class="form-row">
          <div class="form-group">
            <label>Prepared By</label>
            <input type="text" name="prepared_by" value="<?=e_person($memo['prepared_by'])?>" required>
          </div>
          <div class="form-group">
            <label>Remarks (Optional)</label>
            <input type="text" name="remarks" value="<?=e($memo['remarks']??'')?>">
          </div>
        </div>

        <div class="btn-group">
          <button type="submit" class="btn btn-primary">💾 Save Changes</button>
          <a href="/jvvnl/memo_list.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <!-- Right panel -->
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Budget Status</span>
        <span id="panel-src-badge" style="font-size:11px;padding:2px 9px;border-radius:12px;font-weight:600;
          background:<?=$is_subdiv_allot?'#f0fdf4':'#f0f4ff'?>;
          color:<?=$is_subdiv_allot?'#166534':'#1a3560'?>">
          <?=$is_subdiv_allot?'Subdivision Allotment':'Overall Budget'?>
        </span>
      </div>
      <div class="card-body">
        <div style="font-size:13px;font-weight:600;color:var(--navy)" id="panel-bh-name">
          <?=$bh_selected?e($bh_selected['name']):'Select a budget head'?>
        </div>
        <div style="font-family:'Courier New',monospace;font-size:11px;color:var(--text3);margin-top:3px" id="panel-bh-code">
          <?=$bh_selected?e($bh_selected['code']):''?>
        </div>
        <div class="bar-wrap" style="margin-top:12px">
          <div class="bar <?=$init_pct>85?'bar-err':($init_pct>65?'bar-warn':'bar-ok')?>"
            id="panel-bar" style="width:<?=$init_pct?>%"></div>
        </div>
        <div class="bnum">
          <span id="panel-pct-used"><?=$init_pct?>% used</span>
          <span id="panel-pct-free"><?=100-$init_pct?>% free</span>
        </div>
        <div class="budget-nums" style="margin-top:12px">
          <div class="bnum-box"><div class="bnum-label">Allotted</div><div class="bnum-val" id="panel-allotted">Rs.<?=fmt_lakh($init_allotted)?></div></div>
          <div class="bnum-box"><div class="bnum-label">Used</div><div class="bnum-val" style="color:var(--warn)" id="panel-used">Rs.<?=fmt_lakh($init_used)?></div></div>
          <div class="bnum-box"><div class="bnum-label">Available</div><div class="bnum-val" id="panel-avail" style="color:<?=$init_avail<0?'var(--err)':'var(--ok)'?>">Rs.<?=fmt_lakh($init_avail)?></div></div>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><span class="card-title">Edit History</span></div>
      <div class="card-body" style="font-size:12px;color:var(--text2)">
        <p><strong>Created:</strong> <?=fmt_datetime($memo['created_at']??'')?></p>
        <?php if(!empty($memo['edited_at'])): ?>
        <p style="margin-top:8px;color:var(--warn)"><strong>Last Edited:</strong> <?=fmt_datetime($memo['edited_at'])?></p>
        <?php else: ?>
        <p style="margin-top:8px;color:var(--text3)">Not edited before</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
const bhData    = <?=json_encode($bh_data_js, JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?>;
const subdivCode = '<?=e($memo['subdiv_code'])?>';

const ONES=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
const TENS=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
function numHelp(n){if(!n)return'';if(n<20)return ONES[n]+' ';if(n<100)return TENS[Math.floor(n/10)]+(n%10?' '+ONES[n%10]:'')+' ';if(n<1000)return ONES[Math.floor(n/100)]+' Hundred '+numHelp(n%100);if(n<100000)return numHelp(Math.floor(n/1000))+'Thousand '+numHelp(n%1000);if(n<10000000)return numHelp(Math.floor(n/100000))+'Lakh '+numHelp(n%100000);return numHelp(Math.floor(n/10000000))+'Crore '+numHelp(n%10000000);}
function toWords(n){const v=parseFloat(n);if(!v||isNaN(v))return'';const p=String(Math.round(v*100)/100).split('.');let r='Rupees '+numHelp(parseInt(p[0])).trim();if(p[1]){const px=parseInt(p[1].padEnd(2,'0').slice(0,2));if(px>0)r+=' and '+numHelp(px).trim()+' Paise';}return r+' Only';}
function fmtLakh(n){n=parseFloat(n)||0;if(n>=10000000)return(n/10000000).toFixed(2)+'Cr';if(n>=100000)return(n/100000).toFixed(2)+'L';return n.toLocaleString('en-IN',{maximumFractionDigits:0});}

function fetchAndUpdate(){
  const bhCode=document.getElementById('bh-select').value;
  const bh=bhData[bhCode]; if(!bh)return;
  document.getElementById('bh-code-display').value=bh.code;
  document.getElementById('panel-bh-name').textContent=bh.name;
  document.getElementById('panel-bh-code').textContent=bh.code;
  fetch('/jvvnl/ajax_budget.php?code='+encodeURIComponent(bhCode)+'&subdiv='+encodeURIComponent(subdivCode)+'&exclude=<?=$id?>')
    .then(r=>r.json()).then(d=>{
      const al=parseFloat(d.allotted)||0,us=parseFloat(d.used)||0,av=parseFloat(d.available)||0;
      const pct=al>0?Math.min(100,Math.round((us/al)*100)):0;
      const isSub=d.source==='subdivision';
      document.getElementById('bh-allotted').value=al.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
      const avEl=document.getElementById('bh-available');
      avEl.value=av.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
      avEl.style.color=av<0?'var(--err)':'var(--ok)';
      document.getElementById('allot-src-label').textContent=isSub?'(subdivision specific)':'(overall head total)';
      const bar=document.getElementById('panel-bar');
      bar.style.width=pct+'%'; bar.className='bar '+(pct>85?'bar-err':pct>65?'bar-warn':'bar-ok');
      document.getElementById('panel-pct-used').textContent=pct+'% used';
      document.getElementById('panel-pct-free').textContent=(100-pct)+'% free';
      document.getElementById('panel-allotted').textContent='Rs.'+fmtLakh(al);
      document.getElementById('panel-used').textContent='Rs.'+fmtLakh(us);
      const avP=document.getElementById('panel-avail');
      avP.textContent='Rs.'+fmtLakh(av); avP.style.color=av<0?'var(--err)':'var(--ok)';
      const badge=document.getElementById('panel-src-badge');
      badge.textContent=isSub?'Subdivision Allotment':'Overall Budget';
      badge.style.background=isSub?'#f0fdf4':'#f0f4ff';
      badge.style.color=isSub?'#166534':'#1a3560';
      checkBudget(av);
    });
}
document.getElementById('amount-input').addEventListener('input',function(){
  document.getElementById('amount-words').textContent=toWords(this.value)||'Amount in words will appear here...';
  checkBudget();
});
document.getElementById('bh-select').addEventListener('change',fetchAndUpdate);
function checkBudget(ov){
  const amt=parseFloat(document.getElementById('amount-input').value)||0;
  const av=ov!==undefined?parseFloat(ov)||0:parseFloat(document.getElementById('bh-available').value.replace(/,/g,''))||0;
  document.getElementById('budget-warn').style.display=(amt>0&&amt>av)?'block':'none';
}
document.addEventListener('DOMContentLoaded',fetchAndUpdate);
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();
$pdo=get_db();
$fy=get_financial_year();

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf_token();
    $action=$_POST['action']??'';
    if($action==='allot'){
        $subdiv=$_POST['subdiv_code']??'';
        $bh_code=$_POST['budget_head_code']??'';
        $amount=floatval(str_replace(',','',$_POST['allotted']??0));
        if($subdiv&&$bh_code&&$amount>0){
            $pdo->prepare("INSERT INTO budget_allotments (subdiv_code,budget_head_code,financial_year,allotted,allotted_by)
                VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE allotted=VALUES(allotted), allotted_by=VALUES(allotted_by), updated_at=NOW()")
                ->execute([$subdiv,$bh_code,$fy,$amount,$_SESSION['user_id']]);
            set_flash('success','Budget allotment saved.');
        }else{set_flash('error','All fields required.');}
    }
    if($action==='remove'){
        $subdiv=$_POST['subdiv_code']??'';
        $bh_code=$_POST['budget_head_code']??'';
        $pdo->prepare("DELETE FROM budget_allotments WHERE subdiv_code=? AND budget_head_code=? AND financial_year=?")->execute([$subdiv,$bh_code,$fy]);
        set_flash('success','Allotment removed.');
    }
    header('Location: /jvvnl/admin/budget_allot.php');exit;
}

$subs=$pdo->query("SELECT * FROM subdivisions ORDER BY name")->fetchAll();
$bhs=$pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();
$allotments=$pdo->query("SELECT ba.*, s.name as sub_name, bh.name as bh_name, bh.allotted as total_allotted FROM budget_allotments ba JOIN subdivisions s ON ba.subdiv_code=s.code JOIN budget_heads bh ON ba.budget_head_code=bh.code WHERE ba.financial_year='$fy' ORDER BY s.name, bh.name")->fetchAll();

// Summary: per budget head, how much allotted to subdivisions vs total
$bh_summary=[];
foreach($bhs as $bh){
    $s=$pdo->prepare("SELECT COALESCE(SUM(allotted),0) FROM budget_allotments WHERE budget_head_code=? AND financial_year=?");
    $s->execute([$bh['code'],$fy]);
    $sub_total=floatval($s->fetchColumn());
    $bh_summary[$bh['code']]=['allotted'=>floatval($bh['allotted']),'sub_total'=>$sub_total,'remaining'=>floatval($bh['allotted'])-$sub_total];
}

require_once __DIR__.'/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>🎯 Budget Allotment to Subdivisions</h1><p>FY 20<?=e($fy)?> — Allocate budget head amounts to specific offices</p></div>
</div>

<!-- Allot form -->
<div class="card">
  <div class="card-header"><span class="card-title">Allot Budget to Subdivision</span></div>
  <div class="card-body">
    <form method="POST">
      <input type="hidden" name="action" value="allot">
      <?= csrf_field() ?>
      <div class="form-row-3">
        <div class="form-group">
          <label>Subdivision / Office</label>
          <select name="subdiv_code" required>
            <option value="">-- Select Office --</option>
            <?php foreach($subs as $s): ?>
            <option value="<?=e($s['code'])?>"><?=e($s['name'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Budget Head</label>
          <select name="budget_head_code" id="bh-sel" required onchange="updateMax(this)">
            <option value="">-- Select Budget Head --</option>
            <?php foreach($bhs as $bh): ?>
            <option value="<?=e($bh['code'])?>"
              data-total="<?=e($bh['allotted'])?>"
              data-remaining="<?=e($bh_summary[$bh['code']]['remaining'])?>">
              <?=e($bh['name'])?> (Remaining: <?=fmt($bh_summary[$bh['code']]['remaining'])?>)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Amount to Allot (₹)</label>
          <input type="number" name="allotted" id="allot-amt" step="0.01" min="1" placeholder="Enter amount" required>
          <p id="allot-hint" class="text-sm mt-4"></p>
        </div>
      </div>
      <div class="btn-group">
        <button type="submit" class="btn btn-primary">💾 Save Allotment</button>
      </div>
    </form>
  </div>
</div>

<!-- Existing allotments -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Current Allotments — FY 20<?=e($fy)?></span>
    <span class="tag"><?=count($allotments)?> entries</span>
  </div>
  <?php if(empty($allotments)): ?>
    <div class="empty"><div class="e-icon">📭</div><p>No allotments made yet</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Subdivision</th><th>Budget Head</th><th>Total Budget</th><th>Allotted to This Subdivision</th><th>Used</th><th>Available</th><th></th></tr></thead>
      <tbody>
      <?php foreach($allotments as $a):
        $used=get_budget_used($pdo,$a['budget_head_code'],$a['subdiv_code'],['provisional','disbursed']);
        $avail=floatval($a['allotted'])-$used;
        $pct=$a['allotted']>0?round(($used/$a['allotted'])*100):0;
      ?>
      <tr>
        <td class="fw-bold"><?=e($a['sub_name'])?></td>
        <td style="font-size:12px"><?=e($a['bh_name'])?></td>
        <td class="text-sm"><?=fmt($a['total_allotted'])?></td>
        <td>
          <div class="fw-bold"><?=fmt($a['allotted'])?></div>
          <div class="bar-wrap" style="margin-top:4px;height:5px">
            <div class="bar <?=$pct>85?'bar-err':($pct>65?'bar-warn':'bar-ok')?>" style="width:<?=$pct?>%;height:5px"></div>
          </div>
        </td>
        <td style="color:var(--warn);font-weight:600"><?=fmt($used)?></td>
        <td style="font-weight:700;color:<?=$avail<0?'var(--err)':'var(--ok)'?>"><?=fmt($avail)?></td>
        <td>
          <form method="POST" style="display:inline">
            <input type="hidden" name="action" value="remove">
            <?= csrf_field() ?>
            <input type="hidden" name="subdiv_code" value="<?=e($a['subdiv_code'])?>">
            <input type="hidden" name="budget_head_code" value="<?=e($a['budget_head_code'])?>">
            <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Remove allotment?')">🗑️</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Budget head summary -->
<div class="card">
  <div class="card-header"><span class="card-title">Budget Head Allotment Summary</span></div>
  <div class="card-body">
    <?php foreach($bhs as $bh):
      $s=$bh_summary[$bh['code']];
      $pct=$s['allotted']>0?round(($s['sub_total']/$s['allotted'])*100):0;
    ?>
    <div style="margin-bottom:16px">
      <div style="display:flex;justify-content:space-between;margin-bottom:5px">
        <div>
          <span class="fw-bold" style="font-size:12px"><?=e($bh['name'])?></span>
          <span class="text-sm" style="margin-left:8px"><?=e($bh['code'])?></span>
        </div>
        <span class="text-sm">Allotted to subdivisions: <?=fmt($s['sub_total'])?> / <?=fmt($s['allotted'])?></span>
      </div>
      <div class="bar-wrap"><div class="bar <?=$pct>100?'bar-err':($pct>85?'bar-warn':'bar-ok')?>" style="width:<?=min(100,$pct)?>%"></div></div>
      <div class="bnum"><span><?=$pct?>% distributed</span><span style="color:<?=$s['remaining']<0?'var(--err)':'var(--ok)'?>">Unallotted: <?=fmt($s['remaining'])?></span></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
function updateMax(sel){
  const opt=sel.options[sel.selectedIndex];
  const remaining=parseFloat(opt.dataset.remaining)||0;
  const total=parseFloat(opt.dataset.total)||0;
  document.getElementById('allot-hint').textContent=
    'Total budget: ₹'+total.toLocaleString('en-IN')+' | Still unallotted: ₹'+remaining.toLocaleString('en-IN');
}
</script>
<?php require_once __DIR__.'/../includes/footer.php'; ?>

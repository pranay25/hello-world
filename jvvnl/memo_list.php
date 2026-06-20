<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo  = get_db();
$subs = $pdo->query("SELECT * FROM subdivisions ORDER BY name")->fetchAll();
$bhs  = $pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    verify_csrf_token();
    if (is_se()) {
        set_flash('error', 'Read-only access. You cannot delete memos.');
        header('Location: /jvvnl/memo_list.php'); exit;
    }
    $del_id = intval($_POST['delete_id']);
    $ms = $pdo->prepare("SELECT ao_number,amount,memo_status FROM cash_memos WHERE id=?");
    $ms->execute([$del_id]); $dm = $ms->fetch();
    if ($dm && $dm['memo_status'] === 'pending') {
        audit($pdo,'memo_deleted','memo',$dm['ao_number'],['ao_number'=>$dm['ao_number'],'amount'=>$dm['amount']]);
        $pdo->prepare("DELETE FROM cash_memos WHERE id=?")->execute([$del_id]);
        set_flash('success','Memo deleted.');
    } else {
        set_flash('error','Only PENDING memos can be deleted.');
    }
    header('Location: /jvvnl/memo_list.php'); exit;
}

$search=$_GET['q']??''; $filter_mode=$_GET['mode']??''; $filter_sub=$_GET['sub']??''; $filter_bh=$_GET['bh']??'';
$show_archive=!empty($_GET['archived']);

$where=['1=1']; $params=[];
$where[]="cm.is_archived=?"; $params[]=$show_archive?1:0;
if($search){$where[]="(cm.ao_number LIKE ? OR cm.purpose LIKE ? OR cm.office_name LIKE ? OR cm.prepared_by LIKE ?)";$like="%$search%";$params=array_merge($params,[$like,$like,$like,$like]);}
if($filter_mode){$where[]="cm.payment_mode=?";$params[]=$filter_mode;}
if($filter_sub){$where[]="cm.subdiv_code=?";$params[]=$filter_sub;}
if($filter_bh){$where[]="cm.budget_head_code=?";$params[]=$filter_bh;}

$stmt=$pdo->prepare("SELECT cm.* FROM cash_memos cm WHERE ".implode(' AND ',$where)." ORDER BY cm.created_at DESC");
$stmt->execute($params); $memos=$stmt->fetchAll();
$total_filtered=count($memos); $total_amount=array_sum(array_column($memos,'amount'));

require_once __DIR__ . '/includes/header.php';
show_flash();
?>
<div class="topbar">
  <div>
    <h1><?=$show_archive?'📦 Archived Memos':'📋 All Memos'?></h1>
    <p><?=$total_filtered?> records — Total: <?=fmt($total_amount)?><?=$show_archive?' (Previous FY)':''?></p>
  </div>
  <div class="topbar-right">
    <?php if(!$show_archive):?>
    <a href="?archived=1" class="btn btn-secondary">📦 Archived</a>
    <?php if (!is_se()): ?><a href="/jvvnl/new_memo.php" class="btn btn-primary">+ New Memo</a><?php endif; ?>
    <?php else:?>
    <a href="/jvvnl/memo_list.php" class="btn btn-secondary">← Current FY</a>
    <?php endif;?>
  </div>
</div>

<div style="display:flex;gap:0;margin-bottom:20px;border-bottom:2px solid var(--border)">
  <a href="/jvvnl/memo_list.php" style="padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid var(--navy);color:var(--navy);background:#fff;margin-bottom:-2px">💰 Memo for Payment</a>
  <a href="/jvvnl/wim_list.php" style="padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid transparent;color:var(--text2);margin-bottom:-2px">📐 WIM Register</a>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Memo Register<?=$show_archive?' — Archive':''?></span><span class="tag"><?=$total_filtered?> showing</span></div>
  <div class="card-body" style="padding-bottom:0">
    <form method="GET">
      <?php if($show_archive):?><input type="hidden" name="archived" value="1"><?php endif;?>
      <div class="filter-bar">
        <input type="text" name="q" value="<?=e($search)?>" placeholder="🔍 Search AO No., purpose, office..." style="flex:1;min-width:200px">
        <select name="mode"><option value="">All Modes</option><?php foreach(['Cash','Cheque','RTGS/NEFT'] as $pm):?><option <?=$filter_mode===$pm?'selected':''?>><?=$pm?></option><?php endforeach;?></select>
        <select name="sub"><option value="">All Offices</option><?php foreach($subs as $s):?><option value="<?=e($s['code'])?>" <?=$filter_sub===$s['code']?'selected':''?>><?=e($s['name'])?></option><?php endforeach;?></select>
        <select name="bh"><option value="">All Budget Heads</option><?php foreach($bhs as $bh):?><option value="<?=e($bh['code'])?>" <?=$filter_bh===$bh['code']?'selected':''?>><?=e($bh['name'])?></option><?php endforeach;?></select>
        <button type="submit" class="btn btn-primary" style="padding:8px 18px">Search</button>
        <a href="/jvvnl/memo_list.php<?=$show_archive?'?archived=1':''?>" class="btn btn-secondary" style="padding:8px 14px">Clear</a>
      </div>
    </form>
  </div>
  <?php if(empty($memos)):?>
  <div class="empty"><div class="e-icon">📭</div><p>No memos found.</p></div>
  <?php else:?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>AO Number</th><th>Date</th><th>Office</th><th>Purpose</th><th>Amount (₹)</th><th>Mode</th><th>Cheque / UTR</th><th>Status</th><th>Prepared By</th><?php if(!$show_archive):?><th>Actions</th><?php endif;?></tr></thead>
      <tbody>
      <?php foreach($memos as $i=>$m):?>
      <tr>
        <td class="text-sm"><?=$i+1?></td>
        <td><span class="mono"><?=e($m['ao_number'])?></span><?php if(!empty($m['edited_at'])):?><br><span style="font-size:10px;color:var(--warn)">✏️ Edited</span><?php endif;?></td>
        <td style="white-space:nowrap;font-size:12px"><?=fmt_date($m['memo_date'])?></td>
        <td style="font-size:12px;max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($m['office_name'])?>"><?=e($m['office_name'])?></td>
        <td style="font-size:12px;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($m['purpose'])?>"><?=e($m['purpose'])?></td>
        <td class="fw-bold text-navy" style="white-space:nowrap"><?=fmt($m['amount'])?></td>
        <td><?=payment_badge($m['payment_mode'])?></td>
        <td class="text-sm mono" style="max-width:100px"><?php
          $ref = '—';
          if (($m['payment_mode'] ?? '') === 'Cheque' && !empty($m['cheque_number'])) {
              $ref = 'Ch: ' . e($m['cheque_number']);
          } elseif (($m['payment_mode'] ?? '') === 'RTGS/NEFT' && !empty($m['utr_number'])) {
              $ref = 'UTR: ' . e($m['utr_number']);
          }
          echo $ref;
        ?></td>
        <td><?=status_badge($m['memo_status'])?></td>
        <td style="font-size:12px"><?=e_person($m['prepared_by'])?></td>
        <?php if(!$show_archive):?>
        <td><div style="display:flex;gap:5px;flex-wrap:wrap">
          <a href="/jvvnl/print_memo.php?id=<?=$m['id']?>" target="_blank" class="btn-sm btn-sm-print">🖨️</a>
          <?php if(can_edit_pending_memo() && $m['memo_status']==='pending'):?><a href="/jvvnl/edit_memo.php?id=<?=$m['id']?>" class="btn-sm btn-sm-view">✏️</a><?php endif;?>
          <?php if(!is_se() && $m['memo_status']==='pending'):?>
          <form method="POST" style="display:inline"><?= csrf_field() ?><input type="hidden" name="delete_id" value="<?=$m['id']?>">
          <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Delete <?=e($m['ao_number'])?>?')">🗑️</button></form>
          <?php endif;?>
        </div></td>
        <?php endif;?>
      </tr>
      <?php endforeach;?>
      </tbody>
      <tfoot><tr style="background:#f5f8ff"><td colspan="<?=$show_archive?9:10?>" class="fw-bold text-right" style="padding:12px 14px">Total (<?=$total_filtered?>)</td><td class="fw-bold text-navy" style="font-size:15px"><?=fmt($total_amount)?></td><?php if(!$show_archive):?><td></td><?php endif;?></tr></tfoot>
    </table>
  </div>
  <?php endif;?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

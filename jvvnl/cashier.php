<?php
if(session_status()===PHP_SESSION_NONE)session_start();
if(empty($_SESSION['user_id'])){header('Location: /jvvnl/login.php');exit;}
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/mailer.php';
$pdo=get_db();

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf_token();
    $action=$_POST['action']??'';
    $memo_id=intval($_POST['memo_id']??0);
    $contractor_id=intval($_POST['contractor_id']??0);
    $sd_id=intval($_POST['sd_id']??0);
    $redirect_qs = '';
    if(isset($_POST['redirect_queue']) && $_POST['redirect_queue']==='sd'){
        $redirect_qs = '?view=panel&queue=sd&tab='.urlencode($_POST['redirect_tab']??'pending');
    }elseif(isset($_POST['redirect_queue']) && $_POST['redirect_queue']==='contractor'){
        $redirect_qs = '?view=panel&queue=contractor&tab='.urlencode($_POST['redirect_tab']??'pending');
    }

    if($action==='provisional'){
        if($sd_id>0){
            try{
                $st=$pdo->prepare("SELECT * FROM sd_memos WHERE id=? AND memo_status='pending'");
                $st->execute([$sd_id]); $sd=$st->fetch();
                if($sd){
                    $pdo->prepare("UPDATE sd_memos SET memo_status='provisional',provisional_at=NOW(),provisional_by=? WHERE id=? AND memo_status='pending'")->execute([$_SESSION['user_id'],$sd_id]);
                    audit($pdo,'sd_provisional','sd_memo',$sd['ao_number'],null,['id'=>$sd_id]);
                    set_flash('success','SD Memo marked Provisional.');
                }
            }catch(Throwable $e){ set_flash('error','SD table not available: '.$e->getMessage()); }
        }elseif($contractor_id>0){
            try{
                $st=$pdo->prepare("SELECT * FROM contractor_payment_memos WHERE id=? AND memo_status='pending'");
                $st->execute([$contractor_id]);
                $cp=$st->fetch();
                if($cp){
                    if(($cp['work_type']??'')==='departmental' && !empty($cp['budget_head_code'])){
                        $avail=get_budget_available($pdo,$cp['budget_head_code'],$cp['subdiv_code']);
                        if(floatval($cp['net_amount']) > $avail + 0.009){
                            set_flash('error','Insufficient budget for this contractor memo (departmental).');
                            header('Location: /jvvnl/cashier.php'.$redirect_qs);exit;
                        }
                    }
                    $pdo->prepare("UPDATE contractor_payment_memos SET memo_status='provisional',provisional_at=NOW(),provisional_by=? WHERE id=? AND memo_status='pending'")
                        ->execute([$_SESSION['user_id'],$contractor_id]);
                    audit($pdo,'contractor_provisional','contractor_memo',$cp['system_ao_number']??'',null,['id'=>$contractor_id]);
                    set_flash('success','Contractor memo marked Provisional.');
                }
            }catch(Throwable $e){ set_flash('error','Contractor table not available.'); }
        }elseif($memo_id>0){
            $pdo->prepare("UPDATE cash_memos SET memo_status='provisional',provisional_at=NOW(),provisional_by=? WHERE id=? AND memo_status='pending'")
                ->execute([$_SESSION['user_id'],$memo_id]);
            $m=$pdo->prepare("SELECT ao_number FROM cash_memos WHERE id=?"); $m->execute([$memo_id]); $m=$m->fetch();
            audit($pdo,'memo_provisional','memo',$m['ao_number']??'',null,['id'=>$memo_id,'at'=>date('Y-m-d H:i:s')]);
            set_flash('success','Memo marked Provisional.');
        }
    }
    if($action==='disburse'){
        $ref=trim($_POST['disbursement_ref']??'');
        $pay_ref=trim($_POST['payment_ref']??'');
        if(!$ref){set_flash('error','Disbursement reference is required.');header('Location: /jvvnl/cashier.php'.$redirect_qs);exit;}

        $cheque_number=trim($_POST['cheque_number']??'')?:null;
        $cheque_date=$_POST['cheque_date']??null?:null;
        $bank_name=trim($_POST['bank_name']??'')?:null;
        $branch_name=trim($_POST['branch_name']??'')?:null;
        $utr_number=trim($_POST['utr_number']??'')?:null;
        $account_number=trim($_POST['account_number']??'')?:null;
        $ifsc_code=trim($_POST['ifsc_code']??'')?:null;

        if($sd_id>0){
            try{
                $pdo->prepare("UPDATE sd_memos SET memo_status='disbursed',disbursed_at=NOW(),disbursed_by=?,
                    disbursement_ref=?,cheque_number=?,cheque_date=?,bank_name=?,branch_name=?,
                    utr_number=?,account_number=?,ifsc_code=?
                    WHERE id=? AND memo_status IN('pending','provisional')")
                    ->execute([$_SESSION['user_id'],$ref,
                        $cheque_number,$cheque_date,$bank_name,$branch_name,
                        $utr_number,$account_number,$ifsc_code,$sd_id]);
                $sdm=$pdo->prepare("SELECT ao_number,total_amount FROM sd_memos WHERE id=?");
                $sdm->execute([$sd_id]); $sdm=$sdm->fetch();
                audit($pdo,'sd_disbursed','sd_memo',$sdm['ao_number']??'',null,['ref'=>$ref,'amount'=>$sdm['total_amount']??0]);
                set_flash('success','SD Payment disbursed.');
            }catch(Throwable $e){ set_flash('error','Could not disburse SD memo: '.$e->getMessage()); }
        }elseif($contractor_id>0){
            try{
                $pdo->prepare("UPDATE contractor_payment_memos SET memo_status='disbursed',disbursed_at=NOW(),disbursed_by=?,
                    disbursement_ref=?,payment_ref=?,
                    cheque_number=?,cheque_date=?,bank_name=?,branch_name=?,
                    utr_number=?,account_number=?,ifsc_code=?
                    WHERE id=? AND memo_status IN('pending','provisional')")
                    ->execute([$_SESSION['user_id'],$ref,$pay_ref,
                        $cheque_number,$cheque_date,$bank_name,$branch_name,
                        $utr_number,$account_number,$ifsc_code,$contractor_id]);
                $m=$pdo->prepare("SELECT system_ao_number,net_amount FROM contractor_payment_memos WHERE id=?");
                $m->execute([$contractor_id]); $m=$m->fetch();
                audit($pdo,'contractor_disbursed','contractor_memo',$m['system_ao_number']??'',null,['ref'=>$ref,'net'=>$m['net_amount']??0]);
                set_flash('success','Contractor payment disbursed.');
            }catch(Throwable $e){ set_flash('error','Could not disburse contractor memo.'); }
        }elseif($memo_id>0){
            $pdo->prepare("UPDATE cash_memos SET memo_status='disbursed',disbursed_at=NOW(),disbursed_by=?,
                disbursement_ref=?,payment_ref=?,
                cheque_number=?,cheque_date=?,bank_name=?,branch_name=?,
                utr_number=?,account_number=?,ifsc_code=?
                WHERE id=? AND memo_status IN('pending','provisional')")
                ->execute([$_SESSION['user_id'],$ref,$pay_ref,
                    $cheque_number,$cheque_date,$bank_name,$branch_name,
                    $utr_number,$account_number,$ifsc_code,$memo_id]);

            $m=$pdo->prepare("SELECT ao_number,amount FROM cash_memos WHERE id=?"); $m->execute([$memo_id]); $m=$m->fetch();
            audit($pdo,'memo_disbursed','memo',$m['ao_number']??'',null,['ref'=>$ref,'amount'=>$m['amount']??0]);
            try { notify_memo_disbursed($pdo,$memo_id); } catch(Exception $e){}
            set_flash('success','Payment disbursed. Budget finally debited.');
        }
    }
    if($action==='revert'){
        if(is_admin()){
            if($sd_id>0){
                try{
                    $sdm=$pdo->prepare("SELECT ao_number FROM sd_memos WHERE id=?");
                    $sdm->execute([$sd_id]); $sdm=$sdm->fetch();
                    $pdo->prepare("UPDATE sd_memos SET memo_status='pending',provisional_at=NULL,provisional_by=NULL WHERE id=? AND memo_status='provisional'")->execute([$sd_id]);
                    audit($pdo,'sd_revert_pending','sd_memo',$sdm['ao_number']??'',null,['id'=>$sd_id,'reverted_by'=>$_SESSION['user_id'],'at'=>date('Y-m-d H:i:s')]);
                    set_flash('success','SD Memo reverted to Pending.');
                }catch(Throwable $e){ set_flash('error','Could not revert SD memo.'); }
            }elseif($contractor_id>0){
                try{
                    $pdo->prepare("UPDATE contractor_payment_memos SET memo_status='pending',provisional_at=NULL,provisional_by=NULL WHERE id=? AND memo_status='provisional'")->execute([$contractor_id]);
                    $cm=$pdo->prepare("SELECT system_ao_number FROM contractor_payment_memos WHERE id=?");
                    $cm->execute([$contractor_id]); $cm=$cm->fetch();
                    audit($pdo,'contractor_revert_pending','contractor_memo',$cm['system_ao_number']??'',null,['id'=>$contractor_id,'reverted_by'=>$_SESSION['user_id'],'at'=>date('Y-m-d H:i:s')]);
                    set_flash('success','Contractor memo reverted to Pending. Budget released.');
                }catch(Throwable $e){}
            }elseif($memo_id>0){
                $rm=$pdo->prepare("SELECT ao_number,amount,budget_head_code FROM cash_memos WHERE id=?");
                $rm->execute([$memo_id]); $rm=$rm->fetch();
                $pdo->prepare("UPDATE cash_memos SET memo_status='pending',provisional_at=NULL,provisional_by=NULL WHERE id=? AND memo_status='provisional'")->execute([$memo_id]);
                audit($pdo,'memo_revert_pending','memo',$rm['ao_number']??'',null,['id'=>$memo_id,'amount'=>$rm['amount']??0,'budget_head'=>$rm['budget_head_code']??'','reverted_by'=>$_SESSION['user_id'],'at'=>date('Y-m-d H:i:s')]);
                set_flash('success','Memo reverted to Pending. Budget released. You may now delete it from Memo List.');
            }
        } else {
            set_flash('error','Only ADMIN can revert a provisional memo.');
        }
    }
    header('Location: /jvvnl/cashier.php'.$redirect_qs);exit;
}

$pending=$pdo->query("SELECT COUNT(*),COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status='pending' AND is_archived=0")->fetch(PDO::FETCH_NUM);
$provisional=$pdo->query("SELECT COUNT(*),COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status='provisional' AND is_archived=0")->fetch(PDO::FETCH_NUM);
$dis_today=$pdo->query("SELECT COUNT(*),COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status='disbursed' AND is_archived=0 AND DATE(disbursed_at)=CURDATE()")->fetch(PDO::FETCH_NUM);
$dis_month=$pdo->query("SELECT COUNT(*),COALESCE(SUM(amount),0) FROM cash_memos WHERE memo_status='disbursed' AND is_archived=0 AND MONTH(disbursed_at)=MONTH(NOW()) AND YEAR(disbursed_at)=YEAR(NOW())")->fetch(PDO::FETCH_NUM);

$contractor_table_ok=false;
$c_pending=[0,0];$c_provisional=[0,0];$c_dis_today=[0,0];$c_dis_month=[0,0];
try{
    $pdo->query("SELECT 1 FROM contractor_payment_memos LIMIT 1");
    $contractor_table_ok=true;
    $c_pending=$pdo->query("SELECT COUNT(*),COALESCE(SUM(net_amount),0) FROM contractor_payment_memos WHERE memo_status='pending' AND is_archived=0")->fetch(PDO::FETCH_NUM);
    $c_provisional=$pdo->query("SELECT COUNT(*),COALESCE(SUM(net_amount),0) FROM contractor_payment_memos WHERE memo_status='provisional' AND is_archived=0")->fetch(PDO::FETCH_NUM);
    $c_dis_today=$pdo->query("SELECT COUNT(*),COALESCE(SUM(net_amount),0) FROM contractor_payment_memos WHERE memo_status='disbursed' AND is_archived=0 AND DATE(disbursed_at)=CURDATE()")->fetch(PDO::FETCH_NUM);
    $c_dis_month=$pdo->query("SELECT COUNT(*),COALESCE(SUM(net_amount),0) FROM contractor_payment_memos WHERE memo_status='disbursed' AND is_archived=0 AND MONTH(disbursed_at)=MONTH(NOW()) AND YEAR(disbursed_at)=YEAR(NOW())")->fetch(PDO::FETCH_NUM);
}catch(Throwable $e){ $contractor_table_ok=false; }

// SD Memo stats
$sd_table_ok=false;
$sd_pending=[0,0];$sd_provisional=[0,0];$sd_dis_today=[0,0];$sd_dis_month=[0,0];
try{
    $pdo->query("SELECT 1 FROM sd_memos LIMIT 1");
    $sd_table_ok=true;
    $sd_pending=$pdo->query("SELECT COUNT(*),COALESCE(SUM(total_amount),0) FROM sd_memos WHERE memo_status='pending'")->fetch(PDO::FETCH_NUM);
    $sd_provisional=$pdo->query("SELECT COUNT(*),COALESCE(SUM(total_amount),0) FROM sd_memos WHERE memo_status='provisional'")->fetch(PDO::FETCH_NUM);
    $sd_dis_today=$pdo->query("SELECT COUNT(*),COALESCE(SUM(total_amount),0) FROM sd_memos WHERE memo_status='disbursed' AND DATE(disbursed_at)=CURDATE()")->fetch(PDO::FETCH_NUM);
    $sd_dis_month=$pdo->query("SELECT COUNT(*),COALESCE(SUM(total_amount),0) FROM sd_memos WHERE memo_status='disbursed' AND MONTH(disbursed_at)=MONTH(NOW()) AND YEAR(disbursed_at)=YEAR(NOW())")->fetch(PDO::FETCH_NUM);
}catch(Throwable $e){ $sd_table_ok=false; }

$view = $_GET['view'] ?? 'panel';
if(!in_array($view, ['panel','register'], true)) $view = 'panel';

$queue = $_GET['queue'] ?? 'cash';
if(!in_array($queue, ['cash','contractor','sd'], true)) $queue = 'cash';

$allowed_tabs = ['pending','provisional','disbursed'];
$tab = $_GET['tab'] ?? 'pending';
if(!in_array($tab, $allowed_tabs, true)) $tab = 'pending';

$show_archived = false;
$search = '';
$filter_mode = '';
$filter_cheque = '';
$filter_utr = '';
$filter_sub = '';
$filter_bh = '';
$cq = trim($_GET['cq'] ?? '');

$memos_kind = 'cash';

if($view === 'panel') {
    if($queue==='contractor'){
        $memos_kind='contractor';
        if($contractor_table_ok){
            $cw = 'c.memo_status=? AND c.is_archived=0';
            $cpar = [$tab];
            if($cq!==''){
                $clike = '%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$cq).'%';
                $cw .= " AND (c.system_ao_number LIKE ? OR c.pass_order_ao LIKE ? OR c.contractor_name LIKE ? OR COALESCE(c.work_name,'') LIKE ? OR COALESCE(c.work_order_no,'') LIKE ? OR COALESCE(c.invoice_no,'') LIKE ? OR COALESCE(c.receipt_register_no,'') LIKE ?)";
                for($i=0;$i<7;$i++) $cpar[] = $clike;
            }
            $stmt=$pdo->prepare("SELECT c.*,u.name as creator_name
                FROM contractor_payment_memos c
                LEFT JOIN users u ON c.created_by=u.id
                WHERE $cw
                ORDER BY c.created_at DESC");
            $stmt->execute($cpar);
            $memos=$stmt->fetchAll();
        }else{
            $memos=[];
        }
    }else{
        $stmt = $pdo->prepare("SELECT cm.*,u.name as creator_name
            FROM cash_memos cm
            LEFT JOIN users u ON cm.created_by=u.id
            WHERE cm.memo_status=? AND cm.is_archived=0
            ORDER BY cm.created_at DESC");
        $stmt->execute([$tab]);
        $memos = $stmt->fetchAll();
    }
} else {
    $show_archived = !empty($_GET['archived']);
    $search = trim($_GET['q'] ?? '');
    $filter_mode = trim($_GET['mode'] ?? '');
    $filter_cheque = trim($_GET['cheque'] ?? '');
    $filter_utr = trim($_GET['utr'] ?? '');
    $filter_sub = trim($_GET['sub'] ?? '');
    $filter_bh = trim($_GET['bh'] ?? '');

    $subs = $pdo->query("SELECT * FROM subdivisions ORDER BY name")->fetchAll();
    $bhs  = $pdo->query("SELECT * FROM budget_heads ORDER BY name")->fetchAll();

    $where = ["cm.is_archived=?"];
    $params = [$show_archived ? 1 : 0];

    if($search !== ''){
        $where[] = "(cm.ao_number LIKE ? OR cm.purpose LIKE ? OR cm.office_name LIKE ? OR cm.prepared_by LIKE ?)";
        $like = "%{$search}%";
        $params = array_merge($params, [$like,$like,$like,$like]);
    }
    if($filter_mode !== ''){
        $where[] = "cm.payment_mode=?";
        $params[] = $filter_mode;
    }
    if($filter_cheque !== ''){
        $where[] = "cm.cheque_number LIKE ?";
        $params[] = "%{$filter_cheque}%";
    }
    if($filter_utr !== ''){
        $where[] = "cm.utr_number LIKE ?";
        $params[] = "%{$filter_utr}%";
    }
    if($filter_sub !== ''){
        $where[] = "cm.subdiv_code=?";
        $params[] = $filter_sub;
    }
    if($filter_bh !== ''){
        $where[] = "cm.budget_head_code=?";
        $params[] = $filter_bh;
    }

    $sql = "SELECT cm.*,u.name as creator_name
        FROM cash_memos cm
        LEFT JOIN users u ON cm.created_by=u.id
        WHERE ".implode(' AND ', $where)."
        ORDER BY cm.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $memos = $stmt->fetchAll();

    $total_filtered = count($memos);
    $total_amount = array_sum(array_column($memos,'amount'));

    // CSV export for the register view
    if(($_GET['export'] ?? '') === 'csv'){
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="jvvnl_cashier_register_'.$tab.'_'.date('Ymd').'.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['AO Number','FY','Date','Office','Purpose','Amount (Rs)','Payment Mode','Cheque Number','UTR Number','Status','Prepared By','Provisional At','Ref No.','Disbursed At','Archived']);
        foreach($memos as $m){
            fputcsv($out, [
                $m['ao_number'] ?? '',
                $m['financial_year'] ?? '',
                $m['memo_date'] ?? '',
                $m['office_name'] ?? '',
                $m['purpose'] ?? '',
                $m['amount'] ?? '',
                $m['payment_mode'] ?? '',
                $m['cheque_number'] ?? '',
                $m['utr_number'] ?? '',
                $m['memo_status'] ?? '',
                $m['prepared_by'] ?? '',
                $m['provisional_at'] ?? '',
                $m['disbursement_ref'] ?? '',
                $m['disbursed_at'] ?? '',
                $show_archived ? '1' : '0',
            ]);
        }
        fclose($out);
        exit;
    }
}

require_once __DIR__.'/includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>💳 Cashier Disbursement Panel</h1><p>Manage provisional and final payment disbursements</p></div>
</div>
<?php
$stats_queue = ($view==='panel' && $queue==='contractor' && $contractor_table_ok) ? 'contractor' : (($view==='panel' && $queue==='sd' && $sd_table_ok) ? 'sd' : 'cash');
$s0=$stats_queue==='contractor'?$c_pending[0]:($stats_queue==='sd'?$sd_pending[0]:$pending[0]); $s0a=$stats_queue==='contractor'?$c_pending[1]:($stats_queue==='sd'?$sd_pending[1]:$pending[1]);
$s1=$stats_queue==='contractor'?$c_provisional[0]:($stats_queue==='sd'?$sd_provisional[0]:$provisional[0]); $s1a=$stats_queue==='contractor'?$c_provisional[1]:($stats_queue==='sd'?$sd_provisional[1]:$provisional[1]);
$s2=$stats_queue==='contractor'?$c_dis_today[0]:($stats_queue==='sd'?$sd_dis_today[0]:$dis_today[0]); $s2a=$stats_queue==='contractor'?$c_dis_today[1]:($stats_queue==='sd'?$sd_dis_today[1]:$dis_today[1]);
$s3=$stats_queue==='contractor'?$c_dis_month[0]:($stats_queue==='sd'?$sd_dis_month[0]:$dis_month[0]); $s3a=$stats_queue==='contractor'?$c_dis_month[1]:($stats_queue==='sd'?$sd_dis_month[1]:$dis_month[1]);
?>
<div class="stats-grid">
  <div class="stat-card" data-icon="⏳"><div class="stat-label">Pending</div><div class="stat-value"><?=$s0?></div><div class="stat-sub"><?=fmt($s0a)?></div></div>
  <div class="stat-card" data-icon="🔵"><div class="stat-label">Provisional</div><div class="stat-value" style="color:#1d4ed8"><?=$s1?></div><div class="stat-sub"><?=fmt($s1a)?></div></div>
  <div class="stat-card" data-icon="✅"><div class="stat-label">Disbursed Today</div><div class="stat-value" style="color:var(--ok)"><?=$s2?></div><div class="stat-sub"><?=fmt($s2a)?></div></div>
  <div class="stat-card" data-icon="📅"><div class="stat-label">This Month</div><div class="stat-value"><?=$s3?></div><div class="stat-sub"><?=fmt($s3a)?></div></div>
</div>
<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:13px;color:#1d4ed8">
  <strong>Workflow:</strong> &nbsp;
  <span style="background:#fffbeb;color:#92400e;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600">Pending</span>
  → Mark Provisional →
  <span style="background:#eff6ff;color:#1d4ed8;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600">Provisional</span>
  → Enter Ref. No. →
  <span style="background:#f0fdf4;color:#166534;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600">Disbursed</span>
  <?php if($stats_queue==='contractor'): ?> &nbsp;<span style="color:#64748b">(Contractor / vendor — net payable)</span><?php endif; ?>
</div>
<!-- View Switch -->
<div style="display:flex;gap:10px;margin-bottom:12px;flex-wrap:wrap;align-items:center">
  <a href="/jvvnl/cashier.php?view=panel&queue=cash&tab=<?=$tab?>" class="btn btn-secondary" style="<?=$view==='panel'&&$queue==='cash'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">
    Staff Memo for Payment
  </a>
  <a href="/jvvnl/cashier.php?view=panel&queue=contractor&tab=<?=$tab?>" class="btn btn-secondary" style="<?=$view==='panel'&&$queue==='contractor'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">
    Contractor / vendor
  </a>
  <?php if($sd_table_ok): ?>
  <a href="/jvvnl/cashier.php?view=panel&queue=sd&tab=<?=$tab?>" class="btn btn-secondary" style="<?=$view==='panel'&&$queue==='sd'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">
    SD / MD Payments
  </a>
  <?php endif; ?>
  <span style="width:1px;height:28px;background:var(--border);margin:0 4px"></span>
  <a href="/jvvnl/cashier.php?view=panel&queue=<?=$queue?>&tab=<?=$tab?>" class="btn btn-secondary" style="<?=$view==='panel'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">
    Disbursement Panel
  </a>
  <a href="/jvvnl/cashier.php?view=register" class="btn btn-secondary" style="<?=$view==='register'?'background:#fff;color:var(--navy);border-color:var(--navy)':''?>">
    Memo Register
  </a>
</div>
<?php if($view==='panel' && $queue==='contractor' && !$contractor_table_ok): ?>
<div class="alert alert-err" style="margin-bottom:16px">Contractor table missing — run <a href="/jvvnl/migrate_v3.php">migrate_v3.php</a>.</div>
<?php endif; ?>

<?php if($view==='panel'): ?>
  <!-- Tabs -->
  <div style="display:flex;gap:0;margin-bottom:0;border-bottom:2px solid var(--border)">
    <?php foreach(['pending'=>'⏳ Pending','provisional'=>'🔵 Provisional','disbursed'=>'✅ Disbursed'] as $t=>$label):?>
    <a href="?view=panel&queue=<?=$queue?>&tab=<?=$t?><?= $cq!==''?'&cq='.urlencode($cq):'' ?>" style="padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;
      border-bottom:3px solid <?=$tab===$t?'var(--navy)':'transparent'?>;
      color:<?=$tab===$t?'var(--navy)':'var(--text2)'?>;background:<?=$tab===$t?'#fff':'transparent'?>;margin-bottom:-2px">
      <?=$label?>
    </a>
    <?php endforeach;?>
  </div>

  <div class="card" style="border-radius:0 8px 8px 8px">
    <?php if($memos_kind==='contractor' && $contractor_table_ok): ?>
    <div class="card-body" style="padding:12px 16px;border-bottom:1px solid var(--border)">
      <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <input type="hidden" name="view" value="panel">
        <input type="hidden" name="queue" value="contractor">
        <input type="hidden" name="tab" value="<?=e($tab)?>">
        <div class="form-group" style="flex:1;min-width:220px;margin:0">
          <label style="font-size:11px;color:var(--text2)">Find vendor memo</label>
          <input type="search" name="cq" value="<?=e($cq)?>" placeholder="System AO, pass AO, contractor, work name, order no., invoice…" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--border)">
        </div>
        <button type="submit" class="btn btn-secondary" style="padding:8px 16px">Search</button>
        <?php if($cq!==''): ?><a href="?view=panel&queue=contractor&tab=<?=e($tab)?>" class="btn btn-secondary" style="padding:8px 14px">Clear</a><?php endif; ?>
      </form>
    </div>
    <?php endif; ?>
    <?php if($memos_kind==='contractor' && !$contractor_table_ok): ?>
    <div class="empty"><div class="e-icon">⚠️</div><p>Contractor module not installed</p></div>
    <?php elseif(empty($memos)):?>
    <div class="empty"><div class="e-icon"><?=$tab==='disbursed'?'✅':'📭'?></div><p>No <?=$tab?> <?=$memos_kind==='contractor'?'contractor memos':'memos'?></p></div>
    <?php elseif($memos_kind==='contractor'):?>
    <div class="table-wrap">
      <table>
        <thead><tr>
          <th>System AO</th><th>Pass AO</th><th>Contractor</th><th>OSL</th>
          <th>Net (₹)</th><th>Mode</th><th>Cheque / UTR</th><th>Prepared By</th>
          <?php if($tab==='disbursed'):?><th>Ref No.</th><th>Disbursed</th><?php endif;?>
          <?php if($tab==='provisional'):?><th>Since</th><?php endif;?>
          <th>Action</th>
        </tr></thead>
        <tbody>
        <?php foreach($memos as $m):?>
        <tr>
          <td><span class="mono" style="font-size:11px"><?=e($m['system_ao_number'])?></span></td>
          <td style="font-size:12px"><?=e($m['pass_order_ao'])?></td>
          <td style="font-size:12px;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($m['contractor_name'])?>"><?=e($m['contractor_name'])?></td>
          <td><?= ($m['liability_type']??'')==='OSL' ? '<span style="background:#fef2f2;color:#991b1b;padding:2px 6px;border-radius:8px;font-size:10px;font-weight:700">OSL</span>' : '—' ?></td>
          <td class="fw-bold text-navy">₹<?=number_format($m['net_amount'],2)?></td>
          <td><?=payment_badge($m['payment_mode'])?></td>
          <td class="text-sm mono" style="max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php
            $ref='—';
            if(($m['payment_mode'] ?? '')==='Cheque' && !empty($m['cheque_number'])) $ref='Ch: '.$m['cheque_number'];
            elseif(($m['payment_mode'] ?? '')==='RTGS/NEFT' && !empty($m['utr_number'])) $ref='UTR: '.$m['utr_number'];
            echo e($ref);
          ?></td>
          <td style="font-size:12px"><?=e_person($m['prepared_by'])?></td>
          <?php if($tab==='disbursed'):?>
          <td style="font-size:12px;font-family:'Courier New',monospace"><?=e($m['disbursement_ref'])?></td>
          <td style="font-size:11px;color:var(--text2)"><?=fmt_datetime($m['disbursed_at'])?></td>
          <?php endif;?>
          <?php if($tab==='provisional'):?>
          <td style="font-size:11px;color:var(--text2)"><?=fmt_datetime($m['provisional_at'])?></td>
          <?php endif;?>
          <td><div style="display:flex;gap:5px;flex-wrap:wrap">
            <a href="/jvvnl/contractor_memo_print.php?id=<?=$m['id']?>" target="_blank" class="btn-sm btn-sm-view">🖨️</a>
            <?php if($tab==='pending'):?>
            <form method="POST" style="display:inline"><?=csrf_field()?>
              <input type="hidden" name="action" value="provisional"><input type="hidden" name="contractor_id" value="<?=$m['id']?>"><input type="hidden" name="memo_id" value="0">
              <input type="hidden" name="redirect_queue" value="contractor"><input type="hidden" name="redirect_tab" value="<?=$tab?>">
            <button type="submit" class="btn-sm" style="background:#eff6ff;color:#1d4ed8" onclick="return confirm('Mark Provisional?')">🔵 Provisional</button></form>
            <?php endif;?>
            <?php if($tab==='pending'||$tab==='provisional'):?>
            <button type="button" class="btn-sm btn-sm-print" onclick="showDisburseContractor(<?=$m['id']?>,'<?=e($m['payment_mode'])?>')">✅ Disburse</button>
            <?php endif;?>
            <?php if($tab==='provisional'&&is_admin()):?>
            <form method="POST" style="display:inline"><?=csrf_field()?>
              <input type="hidden" name="action" value="revert"><input type="hidden" name="contractor_id" value="<?=$m['id']?>"><input type="hidden" name="memo_id" value="0">
              <input type="hidden" name="redirect_queue" value="contractor"><input type="hidden" name="redirect_tab" value="<?=$tab?>">
            <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Revert to Pending?')">↩️</button></form>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table>
    </div>
    <?php else:?>
    <div class="table-wrap">
      <table>
        <thead><tr>
          <th>AO Number</th><th>Date</th><th>Office</th><th>Purpose</th>
          <th>Amount</th><th>Mode</th><th>Cheque / UTR</th><th>Prepared By</th>
          <?php if($tab==='disbursed'):?><th>Ref No.</th><th>Disbursed</th><?php endif;?>
          <?php if($tab==='provisional'):?><th>Since</th><?php endif;?>
          <th>Action</th>
        </tr></thead>
        <tbody>
        <?php foreach($memos as $m):?>
        <tr>
          <td><span class="mono"><?=e($m['ao_number'])?></span></td>
          <td style="font-size:12px;white-space:nowrap"><?=fmt_date($m['memo_date'])?></td>
          <td style="font-size:12px;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=e($m['office_name'])?></td>
          <td style="font-size:12px;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($m['purpose'])?>"><?=e($m['purpose'])?></td>
          <td class="fw-bold text-navy">₹<?=number_format($m['amount'],2)?></td>
          <td><?=payment_badge($m['payment_mode'])?></td>
          <td class="text-sm mono" style="max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php
            $ref='—';
            if(($m['payment_mode'] ?? '')==='Cheque' && !empty($m['cheque_number'])) $ref='Ch: '.$m['cheque_number'];
            elseif(($m['payment_mode'] ?? '')==='RTGS/NEFT' && !empty($m['utr_number'])) $ref='UTR: '.$m['utr_number'];
            echo e($ref);
          ?></td>
          <td style="font-size:12px"><?=e_person($m['prepared_by'])?></td>
          <?php if($tab==='disbursed'):?>
          <td style="font-size:12px;font-family:'Courier New',monospace"><?=e($m['disbursement_ref'])?></td>
          <td style="font-size:11px;color:var(--text2)"><?=fmt_datetime($m['disbursed_at'])?></td>
          <?php endif;?>
          <?php if($tab==='provisional'):?>
          <td style="font-size:11px;color:var(--text2)"><?=fmt_datetime($m['provisional_at'])?></td>
          <?php endif;?>
          <td><div style="display:flex;gap:5px;flex-wrap:wrap">
            <a href="/jvvnl/print_memo.php?id=<?=$m['id']?>" target="_blank" class="btn-sm btn-sm-view">🖨️</a>
            <?php if($tab==='pending'):?>
            <form method="POST" style="display:inline"><?=csrf_field()?><input type="hidden" name="action" value="provisional"><input type="hidden" name="memo_id" value="<?=$m['id']?>"><input type="hidden" name="contractor_id" value="0">
            <button type="submit" class="btn-sm" style="background:#eff6ff;color:#1d4ed8" onclick="return confirm('Mark Provisional?')">🔵 Provisional</button></form>
            <?php endif;?>
            <?php if($tab==='pending'||$tab==='provisional'):?>
            <button type="button" class="btn-sm btn-sm-print" onclick="showDisburse(<?=$m['id']?>,'<?=e($m['payment_mode'])?>')">✅ Disburse</button>
            <?php endif;?>
            <?php if($tab==='provisional'&&is_admin()):?>
            <form method="POST" style="display:inline"><?=csrf_field()?><input type="hidden" name="action" value="revert"><input type="hidden" name="memo_id" value="<?=$m['id']?>"><input type="hidden" name="contractor_id" value="0">
            <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Revert to Pending?')">↩️</button></form>
            <?php endif;?>
          </div></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table>
    </div>
    <?php endif;?>
  </div>
<?php endif; // end panel view ?>

<?php if($view==='panel' && $queue==='sd' && $sd_table_ok): ?>
<div class="card">
  <div style="display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:0">
    <?php foreach(['pending'=>'Pending','provisional'=>'Provisional','disbursed'=>'Disbursed'] as $t=>$lab): ?>
    <a href="/jvvnl/cashier.php?view=panel&queue=sd&tab=<?=e($t)?>" style="padding:10px 18px;font-size:13px;font-weight:600;text-decoration:none;
      border-bottom:3px solid <?=$tab===$t?'var(--navy)':'transparent'?>;
      color:<?=$tab===$t?'var(--navy)':'var(--text2)'?>;margin-bottom:-2px"><?=e($lab)?></a>
    <?php endforeach; ?>
  </div>
  <div class="table-wrap">
    <?php
    $sd_stmt=$pdo->prepare("SELECT sm.*,u.name as creator_name FROM sd_memos sm LEFT JOIN users u ON sm.created_by=u.id WHERE sm.memo_status=? ORDER BY sm.created_at DESC");
    $sd_stmt->execute([$tab]);
    $sd_memos=$sd_stmt->fetchAll();
    ?>
    <?php if(empty($sd_memos)): ?>
    <div class="empty"><div class="e-icon">📭</div><p>No SD/MD memos in <?=ucfirst($tab)?></p></div>
    <?php else: ?>
    <table>
      <thead><tr>
        <th>SD Memo No.</th><th>Date</th><th>Contractor</th><th>Work Order No.</th>
        <th>Total (Rs.)</th><th>Mode</th><th>Prepared By</th>
        <?php if($tab==='disbursed'):?><th>Disbursed At</th><th>Ref.</th><?php endif;?>
        <?php if($tab==='provisional'):?><th>Since</th><?php endif;?>
        <th>Action</th>
      </tr></thead>
      <tbody>
      <?php foreach($sd_memos as $sdm): ?>
      <tr>
        <td class="mono" style="font-size:11px"><?=e($sdm['ao_number'])?></td>
        <td style="font-size:12px;white-space:nowrap"><?=fmt_date($sdm['memo_date'])?></td>
        <td style="font-size:12px;max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=e($sdm['contractor_name'])?></td>
        <td style="font-size:11px;max-width:110px;overflow:hidden;text-overflow:ellipsis"><?=e($sdm['work_order_no'])?></td>
        <td class="fw-bold text-navy">Rs.<?=number_format($sdm['total_amount'],2)?></td>
        <td><?=payment_badge($sdm['payment_mode'])?></td>
        <td style="font-size:12px"><?=e_person($sdm['prepared_by'])?></td>
        <?php if($tab==='disbursed'):?>
        <td style="font-size:11px;color:var(--text2)"><?=fmt_datetime($sdm['disbursed_at'])?></td>
        <td style="font-size:11px;font-family:'Courier New',monospace"><?=e($sdm['disbursement_ref']??'—')?></td>
        <?php endif;?>
        <?php if($tab==='provisional'):?>
        <td style="font-size:11px;color:var(--text2)"><?=fmt_datetime($sdm['provisional_at'])?></td>
        <?php endif;?>
        <td><div style="display:flex;gap:5px;flex-wrap:wrap">
          <a href="/jvvnl/print_sd_memo.php?id=<?=$sdm['id']?>" target="_blank" class="btn-sm btn-sm-view">Print</a>
          <?php if($tab==='pending'):?>
          <form method="POST" style="display:inline"><?=csrf_field()?>
            <input type="hidden" name="action" value="provisional">
            <input type="hidden" name="sd_id" value="<?=$sdm['id']?>">
            <input type="hidden" name="memo_id" value="0">
            <input type="hidden" name="contractor_id" value="0">
            <input type="hidden" name="redirect_queue" value="sd">
            <input type="hidden" name="redirect_tab" value="<?=$tab?>">
            <button type="submit" class="btn-sm" style="background:#eff6ff;color:#1d4ed8">Provisional</button>
          </form>
          <?php endif;?>
          <?php if($tab==='pending'||$tab==='provisional'):?>
          <button type="button" class="btn-sm btn-sm-print" onclick="showSdDisburse(<?=$sdm['id']?>,'<?=e($sdm['payment_mode'])?>',<?=$sdm['total_amount']?>)">Disburse</button>
          <?php endif;?>
          <?php if($tab==='provisional'&&is_admin()):?>
          <form method="POST" style="display:inline"><?=csrf_field()?>
            <input type="hidden" name="action" value="revert">
            <input type="hidden" name="sd_id" value="<?=$sdm['id']?>">
            <input type="hidden" name="memo_id" value="0">
            <input type="hidden" name="contractor_id" value="0">
            <input type="hidden" name="redirect_queue" value="sd">
            <input type="hidden" name="redirect_tab" value="<?=$tab?>">
            <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Revert SD memo to Pending?')">Revert</button>
          </form>
          <?php endif;?>
        </div></td>
      </tr>
      <?php endforeach;?>
      </tbody>
    </table>
    <?php endif;?>
  </div>
</div>
<?php endif; // end SD queue ?>

<?php if($view==='panel' && !in_array($queue,['sd'],true)): // original panel
?>
<?php else: // register view
?>
<?php endif;?>

<?php if(false): // dummy
?>
<?php else: ?>
  <div class="card" style="margin-bottom:16px">
    <div class="card-header">
      <span class="card-title">Memo Register (Cheque/RTGS-NEFT)</span>
      <span class="tag"><?=($total_filtered ?? count($memos))?> showing</span>
    </div>
    <div class="card-body" style="padding-bottom:0">
      <?php
        $export_params = ['view'=>'register','export'=>'csv'];
        if($show_archived) $export_params['archived']=1;
        if($search!=='') $export_params['q']=$search;
        if($filter_mode!=='') $export_params['mode']=$filter_mode;
        if($filter_sub!=='') $export_params['sub']=$filter_sub;
        if($filter_bh!=='') $export_params['bh']=$filter_bh;
        if($filter_cheque!=='') $export_params['cheque']=$filter_cheque;
        if($filter_utr!=='') $export_params['utr']=$filter_utr;
        $export_qs = http_build_query($export_params);
      ?>
      <form method="GET" action="/jvvnl/cashier.php">
        <input type="hidden" name="view" value="register">
        <div class="filter-bar">
          <input type="text" name="q" value="<?=e($search)?>" placeholder="🔍 Search AO No., purpose, office, prepared by..." style="flex:1;min-width:220px">
          <select name="mode">
            <option value="">All Modes</option>
            <?php foreach(['Cash','Cheque','RTGS/NEFT'] as $pm): ?>
              <option <?=$filter_mode===$pm?'selected':''?>><?=$pm?></option>
            <?php endforeach; ?>
          </select>
          <select name="sub">
            <option value="">All Offices</option>
            <?php foreach($subs as $s): ?>
              <option value="<?=e($s['code'])?>" <?=$filter_sub===$s['code']?'selected':''?>><?=e($s['name'])?></option>
            <?php endforeach; ?>
          </select>
          <input type="text" name="cheque" value="<?=e($filter_cheque)?>" placeholder="Cheque No." style="min-width:140px">
          <input type="text" name="utr" value="<?=e($filter_utr)?>" placeholder="UTR No." style="min-width:160px">
          <select name="bh">
            <option value="">All Budget Heads</option>
            <?php foreach($bhs as $bh): ?>
              <option value="<?=e($bh['code'])?>" <?=$filter_bh===$bh['code']?'selected':''?>><?=e($bh['name'])?></option>
            <?php endforeach; ?>
          </select>
          <label style="display:flex;align-items:center;gap:8px;font-size:12px;color:var(--text2);white-space:nowrap">
            <input type="checkbox" name="archived" value="1" <?=$show_archived?'checked':''?>> Archived
          </label>
          <button type="submit" class="btn btn-primary" style="padding:8px 18px">Search</button>
          <a href="/jvvnl/cashier.php?view=register" class="btn btn-secondary" style="padding:8px 14px">Clear</a>
          <a href="/jvvnl/cashier.php?<?=$export_qs?>" class="btn btn-secondary" style="padding:8px 14px">⬇ Export CSV</a>
        </div>
      </form>
    </div>
  </div>

  <div class="card" style="border-radius:0 8px 8px 8px">
    <?php if(empty($memos)):?>
    <div class="empty"><div class="e-icon">📭</div><p>No memos found.</p></div>
    <?php else:?>
    <div class="table-wrap">
      <table>
        <thead><tr>
          <th>#</th>
          <th>AO Number</th><th>Date</th><th>Office</th><th>Purpose</th>
          <th>Amount</th><th>Mode</th><th>Cheque / UTR</th>
          <th>Status</th><th>Prepared By</th>
          <th>Action</th>
        </tr></thead>
        <tbody>
        <?php foreach($memos as $i=>$m):?>
        <tr>
          <td class="text-sm"><?=$i+1?></td>
          <td><span class="mono"><?=e($m['ao_number'])?></span></td>
          <td style="font-size:12px;white-space:nowrap"><?=fmt_date($m['memo_date'])?></td>
          <td style="font-size:12px;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=e($m['office_name'])?></td>
          <td style="font-size:12px;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=e($m['purpose'])?>"><?=e($m['purpose'])?></td>
          <td class="fw-bold text-navy">₹<?=number_format($m['amount'],2)?></td>
          <td><?=payment_badge($m['payment_mode'])?></td>
          <td class="text-sm mono" style="max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php
            $ref='—';
            if(($m['payment_mode'] ?? '')==='Cheque' && !empty($m['cheque_number'])) $ref='Ch: '.$m['cheque_number'];
            elseif(($m['payment_mode'] ?? '')==='RTGS/NEFT' && !empty($m['utr_number'])) $ref='UTR: '.$m['utr_number'];
            echo e($ref);
          ?></td>
          <td><?=status_badge($m['memo_status'])?></td>
          <td style="font-size:12px"><?=e_person($m['prepared_by'])?></td>
          <td><div style="display:flex;gap:5px;flex-wrap:wrap">
            <a href="/jvvnl/print_memo.php?id=<?=$m['id']?>" target="_blank" class="btn-sm btn-sm-view">🖨️</a>
            <?php if($m['memo_status']==='pending'):?>
              <form method="POST" style="display:inline"><?=csrf_field()?><input type="hidden" name="action" value="provisional"><input type="hidden" name="memo_id" value="<?=$m['id']?>">
              <button type="submit" class="btn-sm" style="background:#eff6ff;color:#1d4ed8" onclick="return confirm('Mark Provisional?')">🔵 Provisional</button></form>
              <button class="btn-sm btn-sm-print" onclick="showDisburse(<?=$m['id']?>,'<?=e($m['payment_mode'])?>')">✅ Disburse</button>
            <?php elseif($m['memo_status']==='provisional'):?>
              <button class="btn-sm btn-sm-print" onclick="showDisburse(<?=$m['id']?>,'<?=e($m['payment_mode'])?>')">✅ Disburse</button>
              <?php if(is_admin()):?>
                <form method="POST" style="display:inline"><?=csrf_field()?><input type="hidden" name="action" value="revert"><input type="hidden" name="memo_id" value="<?=$m['id']?>">
                <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Revert to Pending?')">↩️</button></form>
              <?php endif; ?>
            <?php endif; ?>
          </div></td>
        </tr>
        <?php endforeach;?>
        </tbody>
      </table>
    </div>
    <?php endif;?>
  </div>
<?php endif; ?>

<!-- Disburse Modal -->
<div id="disburse-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:14px;padding:28px 30px;max-width:500px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.2);max-height:90vh;overflow-y:auto">
    <h3 style="color:var(--navy);margin-bottom:16px">✅ Confirm Disbursement</h3>
    <form method="POST">
      <?=csrf_field()?>
      <input type="hidden" name="action" value="disburse">
      <input type="hidden" name="memo_id" id="disburse-memo-id" value="0">
      <input type="hidden" name="contractor_id" id="disburse-contractor-id" value="0">
      <input type="hidden" name="sd_id" id="disburse-sd-id" value="0">
      <input type="hidden" name="redirect_queue" id="disburse-redirect-queue" value="">
      <input type="hidden" name="redirect_tab" id="disburse-redirect-tab" value="">
      <div class="form-group">
        <label>Disbursement Reference No. <span style="color:var(--err)">*</span></label>
        <input name="disbursement_ref" placeholder="Cheque No. / UTR No. / Cash Voucher No." required>
        <p class="text-sm mt-4">Required — official payment reference</p>
      </div>
      <div class="form-group">
        <label>Payment Narration (Optional)</label>
        <input name="payment_ref" placeholder="e.g. SBI Cheque 123456 dated 15 Mar 2025">
      </div>

      <!-- Cheque fields -->
      <div id="cheque-fields" style="display:none">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:var(--text3);font-weight:600;padding:10px 0 8px;border-top:1px solid var(--border);margin-top:4px">Cheque Details</div>
        <div class="form-row">
          <div class="form-group"><label>Cheque Number</label><input name="cheque_number" placeholder="e.g. 001234"></div>
          <div class="form-group"><label>Cheque Date</label><input type="date" name="cheque_date"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label>Bank Name</label><input name="bank_name" placeholder="e.g. State Bank of India"></div>
          <div class="form-group"><label>Branch Name</label><input name="branch_name" placeholder="e.g. Jhalawar Main Branch"></div>
        </div>
      </div>

      <!-- RTGS/NEFT fields -->
      <div id="rtgs-fields" style="display:none">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:var(--text3);font-weight:600;padding:10px 0 8px;border-top:1px solid var(--border);margin-top:4px">RTGS / NEFT Details</div>
        <div class="form-row">
          <div class="form-group"><label>UTR Number</label><input name="utr_number" placeholder="e.g. SBIN250315XXXXX"></div>
          <div class="form-group"><label>Account Number</label><input name="account_number" placeholder="Beneficiary A/C"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label>IFSC Code</label><input name="ifsc_code" placeholder="e.g. SBIN0001234"></div>
          <div class="form-group"><label>Bank Name</label><input name="bank_name" placeholder="e.g. State Bank of India"></div>
        </div>
      </div>

      <div class="btn-group" style="margin-top:16px">
        <button type="submit" class="btn btn-primary">✅ Confirm Disbursement</button>
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('disburse-modal').style.display='none'">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
function showDisburse(id, mode) {
    document.getElementById('disburse-memo-id').value = id;
    document.getElementById('disburse-contractor-id').value = '0';
    document.getElementById('disburse-sd-id').value = '0';
    document.getElementById('disburse-redirect-queue').value = '';
    document.getElementById('disburse-redirect-tab').value = '';
    document.getElementById('cheque-fields').style.display = mode === 'Cheque' ? 'block' : 'none';
    document.getElementById('rtgs-fields').style.display   = mode === 'RTGS/NEFT' ? 'block' : 'none';
    document.getElementById('disburse-modal').style.display = 'flex';
}
function showDisburseContractor(id, mode) {
    document.getElementById('disburse-memo-id').value = '0';
    document.getElementById('disburse-contractor-id').value = id;
    document.getElementById('disburse-sd-id').value = '0';
    document.getElementById('disburse-redirect-queue').value = 'contractor';
    var tabMatch = window.location.search.match(/tab=([^&]+)/);
    document.getElementById('disburse-redirect-tab').value = tabMatch ? decodeURIComponent(tabMatch[1]) : 'pending';
    document.getElementById('cheque-fields').style.display = mode === 'Cheque' ? 'block' : 'none';
    document.getElementById('rtgs-fields').style.display   = mode === 'RTGS/NEFT' ? 'block' : 'none';
    document.getElementById('disburse-modal').style.display = 'flex';
}
function showSdDisburse(id, mode) {
    document.getElementById('disburse-memo-id').value = '0';
    document.getElementById('disburse-contractor-id').value = '0';
    document.getElementById('disburse-sd-id').value = id;
    document.getElementById('disburse-redirect-queue').value = 'sd';
    var tabMatch = window.location.search.match(/tab=([^&]+)/);
    document.getElementById('disburse-redirect-tab').value = tabMatch ? decodeURIComponent(tabMatch[1]) : 'pending';
    document.getElementById('cheque-fields').style.display = mode === 'Cheque' ? 'block' : 'none';
    document.getElementById('rtgs-fields').style.display   = mode === 'RTGS/NEFT' ? 'block' : 'none';
    document.getElementById('disburse-modal').style.display = 'flex';
}
</script>
<?php require_once __DIR__.'/includes/footer.php'; ?>

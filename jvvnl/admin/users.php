<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();
$pdo=get_db();

// Handle POST actions
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf_token();
    $action=$_POST['action']??'';

    if($action==='create'){
        $un=trim($_POST['username']??'');
        $pw=$_POST['password']??'';
        $name=trim($_POST['name']??'');
        $desig=trim($_POST['designation']??'');
        $role=$_POST['role']??'CLERK';
        if($un&&$pw&&$name){
            try{
                $s=$pdo->prepare("INSERT INTO users (username,password,name,designation,role) VALUES (?,?,?,?,?)");
                $s->execute([$un,password_hash($pw,PASSWORD_DEFAULT),$name,$desig,$role]);
                set_flash('success',"User '$name' created successfully.");
            }catch(PDOException $e){set_flash('error','Username already exists or DB error: '.$e->getMessage());}
        }else{set_flash('error','Username, password and name are required.');}
    }

    if($action==='toggle'){
        $uid=intval($_POST['uid']??0);
        $active=intval($_POST['active']??0);
        $pdo->prepare("UPDATE users SET active=? WHERE id=?")->execute([$active?0:1,$uid]);
        set_flash('success','User status updated.');
    }

    if($action==='change_password'){
        $uid=intval($_POST['uid']??0);
        $pw=$_POST['new_password']??'';
        if($pw&&strlen($pw)>=6){
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($pw,PASSWORD_DEFAULT),$uid]);
            set_flash('success','Password changed successfully.');
        }else{set_flash('error','Password must be at least 6 characters.');}
    }

    if($action==='delete'){
        $uid=intval($_POST['uid']??0);
        if($uid!==$_SESSION['user_id']){
            $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$uid]);
            set_flash('success','User deleted.');
        }else{set_flash('error','Cannot delete your own account.');}
    }

    header('Location: /jvvnl/admin/users.php');exit;
}

$users=$pdo->query("SELECT * FROM users ORDER BY role,name")->fetchAll();
$roles=['ADMIN','AO','CLERK','JRA','IA','CASHIER','SE','AAO-I','AAO-II'];
require_once __DIR__.'/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>👥 User Management</h1><p>Create, activate/deactivate, and manage portal users</p></div>
</div>

<!-- Create User -->
<div class="card" style="margin-bottom:20px">
  <div class="card-header"><span class="card-title">Create New User</span></div>
  <div class="card-body">
    <form method="POST">
      <input type="hidden" name="action" value="create">
      <?= csrf_field() ?>
      <div class="form-row-3">
        <div class="form-group"><label>Full Name</label><input name="name" placeholder="Sh. / Km. Full Name" required></div>
        <div class="form-group"><label>Username</label><input name="username" placeholder="e.g. clerk02" required></div>
        <div class="form-group"><label>Password</label><input type="password" name="password" placeholder="Min 6 characters" required></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Designation</label><input name="designation" placeholder="e.g. Senior Clerk"></div>
        <div class="form-group"><label>Role</label>
          <select name="role">
            <?php foreach($roles as $r): ?><option value="<?=e($r)?>"><?=e($r)?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="btn-group">
        <button type="submit" class="btn btn-primary">+ Create User</button>
      </div>
    </form>
  </div>
</div>

<!-- User List -->
<div class="card">
  <div class="card-header"><span class="card-title">All Users (<?=count($users)?>)</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th>Name</th><th>Username</th><th>Designation</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach($users as $i=>$u): ?>
      <tr>
        <td class="text-sm"><?=$i+1?></td>
        <td class="fw-bold"><?=e($u['name'])?></td>
        <td><span class="mono"><?=e($u['username'])?></span></td>
        <td class="text-sm"><?=e($u['designation'])?></td>
        <td><span style="background:#f0f4ff;color:#1a3560;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600"><?=e($u['role'])?></span></td>
        <td>
          <?php if($u['active']): ?>
            <span style="background:#f0fdf4;color:#166534;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600">✓ Active</span>
          <?php else: ?>
            <span style="background:#fef2f2;color:#dc2626;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600">✕ Inactive</span>
          <?php endif; ?>
        </td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <!-- Toggle active -->
            <form method="POST" style="display:inline">
              <input type="hidden" name="action" value="toggle">
              <?= csrf_field() ?>
              <input type="hidden" name="uid" value="<?=$u['id']?>">
              <input type="hidden" name="active" value="<?=$u['active']?>">
              <button type="submit" class="btn-sm <?=$u['active']?'btn-sm-delete':'btn-sm-print'?>"
                onclick="return confirm('<?=$u['active']?'Deactivate':'Activate'?> this user?')">
                <?=$u['active']?'🔒 Deactivate':'✅ Activate'?>
              </button>
            </form>
            <!-- Change password -->
            <button class="btn-sm btn-sm-view" onclick="document.getElementById('pw-<?=$u['id']?>').style.display='block'">🔑 Password</button>
            <!-- Delete -->
            <?php if($u['id']!==$_SESSION['user_id']): ?>
            <form method="POST" style="display:inline">
              <input type="hidden" name="action" value="delete">
              <?= csrf_field() ?>
              <input type="hidden" name="uid" value="<?=$u['id']?>">
              <button type="submit" class="btn-sm btn-sm-delete" onclick="return confirm('Delete user <?=e($u['name'])?>?')">🗑️</button>
            </form>
            <?php endif; ?>
          </div>
          <!-- Password change form (hidden) -->
          <div id="pw-<?=$u['id']?>" style="display:none;margin-top:8px">
            <form method="POST" style="display:flex;gap:8px;align-items:center">
              <input type="hidden" name="action" value="change_password">
              <?= csrf_field() ?>
              <input type="hidden" name="uid" value="<?=$u['id']?>">
              <input type="password" name="new_password" placeholder="New password" style="padding:6px 10px;border:1.5px solid #dde3ef;border-radius:6px;font-size:13px;width:160px">
              <button type="submit" class="btn-sm btn-sm-print">Save</button>
              <button type="button" class="btn-sm btn-sm-delete" onclick="document.getElementById('pw-<?=$u['id']?>').style.display='none'">✕</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div style="background:#f0f4ff;border:1px solid #c7d2fe;border-radius:8px;padding:14px 16px;font-size:12px;color:#3730a3;margin-top:4px">
  <strong>Role Guide:</strong> &nbsp;
  <strong>ADMIN</strong> = System administration (users, backup, settings, FY rollover, SQL editor) &nbsp;|&nbsp;
  <strong>AO</strong> = Accounts Officer workflow (no admin panel; can edit pending memos) &nbsp;|&nbsp;
  <strong>CLERK/JRA/IA/AAO-I/AAO-II</strong> = Create memos, view reports &nbsp;|&nbsp;
  <strong>CASHIER</strong> = Disbursement panel only &nbsp;|&nbsp;
  <strong>SE</strong> = SE dashboard / read-focused views
</div>

<?php require_once __DIR__.'/../includes/footer.php'; ?>

<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['user_id'])) { header('Location: /jvvnl/dashboard.php'); exit; }
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF for login (token generated fresh each time)
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username && $password) {
        $pdo = get_db();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username=? AND active=1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['user_desig'] = $user['designation'];
            unset($_SESSION['csrf_token']); // Fresh token on login

            // Audit
            try { audit($pdo,'login_success','user',$username,null,['ip'=>$_SERVER['REMOTE_ADDR']??'']); } catch(Exception $e){}

            // Role-based redirect
            if ($user['role'] === 'CASHIER') { header('Location: /jvvnl/cashier.php'); exit; }
            if ($user['role'] === 'SE')      { header('Location: /jvvnl/se_dashboard.php'); exit; }
            header('Location: /jvvnl/dashboard.php'); exit;
        }
        // Failed login audit
        try { $pdo2=get_db(); audit($pdo2,'login_failed','user',$username,null,['ip'=>$_SERVER['REMOTE_ADDR']??'']); } catch(Exception $e){}
        $error = 'Invalid username or password. Please try again.';
    } else {
        $error = 'Please enter both username and password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Login — JVVNL Cash Memo Portal</title>
<link rel="stylesheet" href="/jvvnl/assets/style.css">
</head>
<body>
<div class="login-page">
  <div class="login-card">
    <div class="login-logo">
      <div class="login-bolt">⚡</div>
      <h1>Jaipur Vidyut Vitran Nigam Limited</h1>
      <p>AO Office, Jhalawar — Memo for Payment System</p>
    </div>
    <div class="login-div"></div>
    <?php if($error): ?><div class="alert alert-err"><?=htmlspecialchars($error)?></div><?php endif; ?>
    <form method="POST" action="">
      <div class="form-group">
        <label>Username</label>
        <input name="username" type="text" placeholder="Enter username" value="<?=htmlspecialchars($_POST['username']??'')?>" autofocus required>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input name="password" type="password" placeholder="Enter password" required>
      </div>
      <button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">Sign In →</button>
    </form>
    <div style="text-align:center;margin-top:16px;font-size:11px;color:#8e96af;border-top:1px solid #e8ecf0;padding-top:12px">
      Created by <strong>engr_pr@nay#purohit</strong>
    </div>
  </div>
</div>
</body>
</html>

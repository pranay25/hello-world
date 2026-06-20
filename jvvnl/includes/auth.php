<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: /jvvnl/login.php'); exit;
}
// Role-based redirects
$role    = $_SESSION['user_role'] ?? '';
$current = basename($_SERVER['PHP_SELF']);
$allowed_pages = ['logout.php'];

// CASHIER: disbursement panel + print previews for payment verification
$cashier_ok = array_merge($allowed_pages, ['cashier.php', 'print_memo.php', 'contractor_memo_print.php']);
if ($role === 'CASHIER' && !in_array($current, $cashier_ok)) {
    header('Location: /jvvnl/cashier.php'); exit;
}
// SE: only SE-permitted pages
$se_allowed = ['se_dashboard.php','memo_list.php','reports.php','logout.php','wim_list.php','print_wim.php','subdivision_dashboard.php'];
if ($role === 'SE' && !in_array($current, $se_allowed)) {
    header('Location: /jvvnl/se_dashboard.php'); exit;
}

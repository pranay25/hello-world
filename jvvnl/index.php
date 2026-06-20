<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['user_id'])) {
    header('Location: /jvvnl/dashboard.php');
} else {
    header('Location: /jvvnl/login.php');
}
exit;

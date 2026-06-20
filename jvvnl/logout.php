<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['user_id'])) {
    require_once __DIR__ . '/config/db.php';
    require_once __DIR__ . '/includes/functions.php';
    try { audit(get_db(),'logout','user',$_SESSION['user_name']??''); } catch(Exception $e){}
}
session_destroy();
header('Location: /jvvnl/login.php');
exit;

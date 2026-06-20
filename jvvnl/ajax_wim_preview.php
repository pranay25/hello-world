<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { http_response_code(403); exit; }
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json');
$pdo    = get_db();
$subdiv = trim($_GET['subdiv'] ?? '');
$bh     = trim($_GET['bh'] ?? '');
$bh2    = trim($_GET['bh2'] ?? '');
$work_type = trim($_GET['work_type'] ?? 'departmental');
$fy     = get_financial_year();
if (!$subdiv) { echo json_encode(['error'=>'No subdiv']); exit; }
if (!in_array($work_type, ['departmental', 'deposit'], true)) {
    $work_type = 'departmental';
}
if ($work_type === 'departmental' && $bh === '') {
    echo json_encode(['error' => 'No budget head']);
    exit;
}
$stmt = $pdo->prepare('SELECT COUNT(*) FROM wim_memos WHERE subdiv_code=? AND financial_year=?');
$stmt->execute([$subdiv, $fy]);
$serial = str_pad((string)(intval($stmt->fetchColumn()) + 1), 3, '0', STR_PAD_LEFT);
$suffix = ($work_type === 'deposit') ? 'DW' : $bh;
if ($work_type !== 'deposit' && $bh2 !== '') {
    $suffix .= '-' . $bh2;
}
echo json_encode(['next_wim_number' => 'WIM/' . $subdiv . '/' . $serial . '/' . $fy . '/' . $suffix]);

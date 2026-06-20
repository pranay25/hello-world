<?php
/**
 * POST JSON — save reverse estimator run (ADMIN only).
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data || !isset($data['config'], $data['grandTotal'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload']);
    exit;
}

$cfg = $data['config'];
$voltKV = (int) ($cfg['voltageKV'] ?? 11);
$poleType = htmlspecialchars((string) ($cfg['poleType'] ?? ''), ENT_QUOTES, 'UTF-8');
$poleN = (int) ($cfg['poleCount'] ?? 0);
$lineLen = (int) ($cfg['lineLength'] ?? 0);
$condType = htmlspecialchars((string) ($cfg['conductorType'] ?? 'rabbit'), ENT_QUOTES, 'UTF-8');
$budget = (float) ($data['budget'] ?? 0);
$baseline = (float) ($data['baseline'] ?? 0);
$total = (float) ($data['grandTotal'] ?? 0);
$gap = isset($data['actualGap']) ? (float) $data['actualGap'] : ($budget - $total);
$dtCount = (int) (isset($data['transformers']) ? count($data['transformers']) : 0);
$sections = json_encode($data['sections'] ?? [], JSON_UNESCAPED_UNICODE);
$txJson = json_encode($data['transformers'] ?? [], JSON_UNESCAPED_UNICODE);
$now = date('Y-m-d H:i:s');
$uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

$pdo = get_db();

try {
    $stmt = $pdo->prepare('
        INSERT INTO vm_estimates
          (voltage_kv, pole_type, pole_count, line_length, conductor_type,
           dt_count, budget_amount, baseline_cost, extrapolated_total,
           budget_gap, sections_json, transformers_json, created_by, created_at)
        VALUES
          (:vkv,:pt,:pn,:ll,:ct,:dc,:ba,:bc,:et,:bg,:sj,:tj,:cb,:ca)
    ');
    $stmt->execute([
        ':vkv' => $voltKV,
        ':pt' => $poleType,
        ':pn' => $poleN,
        ':ll' => $lineLen,
        ':ct' => $condType,
        ':dc' => $dtCount,
        ':ba' => $budget,
        ':bc' => $baseline,
        ':et' => $total,
        ':bg' => $gap,
        ':sj' => $sections,
        ':tj' => $txJson,
        ':cb' => $uid,
        ':ca' => $now,
    ]);
    echo json_encode(['success' => true, 'id' => (int) $pdo->lastInsertId()]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
}

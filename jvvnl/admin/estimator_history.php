<?php
/**
 * GET JSON — list saved estimator runs (ADMIN only).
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

$pdo = get_db();

try {
    $stmt = $pdo->query('
        SELECT id, voltage_kv, pole_type, pole_count, line_length,
               dt_count, budget_amount, extrapolated_total, budget_gap,
               baseline_cost, sections_json, transformers_json, created_at
        FROM vm_estimates
        ORDER BY created_at DESC
        LIMIT 50
    ');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $rows]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage(), 'data' => []]);
}

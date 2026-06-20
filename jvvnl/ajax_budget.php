<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { http_response_code(403); exit; }

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

$bh_code    = trim($_GET['code']   ?? '');
$subdiv     = trim($_GET['subdiv'] ?? '');
$exclude_id = intval($_GET['exclude'] ?? 0);
$memo_type  = trim($_GET['memo_type'] ?? 'cash');
$pdo        = get_db();

if (!$bh_code) {
    echo json_encode(['error' => 'No budget head code provided']);
    exit;
}

// Check if a subdivision-specific allotment exists
$sub_allot = 0;
$source    = 'total';

if ($subdiv) {
    $sub_allot = get_subdiv_allotment($pdo, $subdiv, $bh_code);
    if ($sub_allot > 0) {
        $source = 'subdivision';
    }
}

$used_statuses = ['provisional', 'disbursed'];

$bh_stmt = $pdo->prepare("SELECT allotted FROM budget_heads WHERE code=?");
$bh_stmt->execute([$bh_code]);
$circle_total = floatval($bh_stmt->fetchColumn() ?? 0);

if ($source === 'subdivision') {
    $allotted = $sub_allot;
} else {
    $allotted = $circle_total;
}

if ($memo_type === 'wim') {
    try {
        if ($source === 'subdivision') {
            $q = "SELECT COALESCE(SUM(
                    CASE WHEN budget_head_code=?
                         THEN COALESCE(primary_head_amount, amount, 0)
                         ELSE 0 END
                    +
                    CASE WHEN secondary_budget_head_code=?
                         THEN COALESCE(secondary_head_amount, 0)
                         ELSE 0 END
                ),0)
                FROM wim_memos
                WHERE subdiv_code=? AND wim_status IN ('pending','approved','issued')";
            $p = [$bh_code, $bh_code, $subdiv];
            if ($exclude_id) {
                $q .= " AND id!=?";
                $p[] = $exclude_id;
            }
        } else {
            $q = "SELECT COALESCE(SUM(
                    CASE WHEN budget_head_code=?
                         THEN COALESCE(primary_head_amount, amount, 0)
                         ELSE 0 END
                    +
                    CASE WHEN secondary_budget_head_code=?
                         THEN COALESCE(secondary_head_amount, 0)
                         ELSE 0 END
                ),0)
                FROM wim_memos
                WHERE wim_status IN ('pending','approved','issued')";
            $p = [$bh_code, $bh_code];
            if ($exclude_id) {
                $q .= " AND id!=?";
                $p[] = $exclude_id;
            }
        }
        $uq = $pdo->prepare($q);
        $uq->execute($p);
        $used = floatval($uq->fetchColumn());
    } catch (PDOException $e) {
        if ($source === 'subdivision') {
            $q = "SELECT COALESCE(SUM(amount),0) FROM wim_memos WHERE budget_head_code=? AND subdiv_code=?
                AND wim_status IN ('pending','approved','issued')";
            $p = [$bh_code, $subdiv];
            if ($exclude_id) {
                $q .= " AND id!=?";
                $p[] = $exclude_id;
            }
        } else {
            $q = "SELECT COALESCE(SUM(amount),0) FROM wim_memos WHERE budget_head_code=?
                AND wim_status IN ('pending','approved','issued')";
            $p = [$bh_code];
            if ($exclude_id) {
                $q .= " AND id!=?";
                $p[] = $exclude_id;
            }
        }
        $uq = $pdo->prepare($q);
        $uq->execute($p);
        $used = floatval($uq->fetchColumn());
    }
} else {
    if ($source === 'subdivision') {
        $used = get_budget_used($pdo, $bh_code, $subdiv, $used_statuses, $exclude_id ?: null);
    } else {
        $used = get_budget_used($pdo, $bh_code, null, $used_statuses, $exclude_id ?: null);
    }
}

$available = $allotted - $used;
$pct       = $allotted > 0 ? round(($used / $allotted) * 100) : 0;

$circle_used  = ($source === 'total') ? $used : get_budget_used($pdo, $bh_code, null, $used_statuses);
$circle_avail = $circle_total - $circle_used;
$circle_pct   = $circle_total > 0 ? round(($circle_used / $circle_total) * 100) : 0;

echo json_encode([
    'source'       => $source,
    'allotted'     => $allotted,
    'used'         => $used,
    'available'    => $available,
    'pct'          => $pct,
    'subdiv'       => $subdiv,
    'bh_code'      => $bh_code,
    'memo_type'    => $memo_type,
    'circle_total' => $circle_total,
    'circle_used'  => $circle_used,
    'circle_avail' => $circle_avail,
    'circle_pct'   => $circle_pct,
]);

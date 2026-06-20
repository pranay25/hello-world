<?php
// Live SD/MD duplicate and ceiling check — cross ALL financial years
// Logic: same sd_type already deducted for same contractor+work_order = duplicate
//        sum of all SD amounts must not exceed contract_value
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
header('Content-Type: application/json');

$pdo  = get_db();
$body = json_decode(file_get_contents('php://input'), true);

$contractor    = trim($body['contractor']    ?? '');
$wo            = trim($body['wo']            ?? '');
$sd_type       = trim($body['type']          ?? '');
$amount        = floatval($body['amount']    ?? 0);
$contract_val  = floatval($body['contract_value'] ?? 0);

if (!$contractor || !$wo) {
    echo json_encode(['duplicate' => false, 'history' => [], 'total_sd' => 0]);
    exit;
}

try {
    // 1. Full SD history for this contractor + work_order — ALL financial years
    $hist = $pdo->prepare("
        SELECT
            sm.ao_number, sm.financial_year, sm.memo_date, sm.memo_status,
            sm.contract_value, sm.work_order_no AS memo_wo,
            sl.sd_type, sl.description, sl.amount,
            COALESCE(sl.pass_order_no, '') AS pass_order_no,
            sl.pass_order_date
        FROM sd_memo_lines sl
        JOIN sd_memos sm ON sl.sd_memo_id = sm.id
        WHERE LOWER(TRIM(sm.contractor_name)) = LOWER(TRIM(?))
          AND LOWER(TRIM(sm.work_order_no))   = LOWER(TRIM(?))
          AND sm.memo_status IN ('pending','provisional','disbursed')
        ORDER BY sm.id ASC, sl.line_no ASC
        -- No financial_year filter: work orders span multiple years
        -- Using sm.work_order_no for compatibility with older sd_memo_lines tables
    ");
    $hist->execute([$contractor, $wo]);
    $rows = $hist->fetchAll(PDO::FETCH_ASSOC);

    $total_sd      = 0;
    $duplicate     = false;
    $dup_row       = null;
    $cv_from_db    = null;
    $history       = [];

    foreach ($rows as $r) {
        $total_sd += floatval($r['amount']);
        if ($cv_from_db === null && floatval($r['contract_value'] ?? 0) > 0) {
            $cv_from_db = floatval($r['contract_value']);
        }
        // Check same sd_type already exists for this work order
        if ($sd_type && strtolower($r['sd_type']) === strtolower($sd_type)) {
            $duplicate = true;
            $dup_row   = $r;
        }
        $history[] = [
            'ao_number'   => $r['ao_number'],
            'fin_year'    => $r['financial_year'],
            'memo_date'   => $r['memo_date'],
            'status'      => ucfirst($r['memo_status']),
            'sd_type'     => $r['sd_type'],
            'description' => $r['description'],
            'amount'      => number_format(floatval($r['amount']), 2),
            'pass_order'  => $r['pass_order_no'] ?? '—',
        ];
    }

    // Use contract_value from request if provided, else from DB history
    $effective_cv  = $contract_val > 0 ? $contract_val : ($cv_from_db ?? 0);
    $new_total     = $total_sd + $amount;
    $remaining     = $effective_cv > 0 ? max(0, $effective_cv - $total_sd) : null;
    $ceil_exceeded = $effective_cv > 0 && $new_total > ($effective_cv + 0.01);

    echo json_encode([
        'duplicate'      => $duplicate,
        'ao_number'      => $dup_row['ao_number']    ?? '',
        'sd_type'        => $dup_row['sd_type']       ?? '',
        'status'         => isset($dup_row['memo_status']) ? ucfirst($dup_row['memo_status']) : '',
        'memo_date'      => $dup_row['memo_date']     ?? '',
        'fin_year'       => $dup_row['financial_year']?? '',
        'total_sd'       => $total_sd,
        'contract_value' => $effective_cv,
        'cv_from_db'     => $cv_from_db,
        'remaining'      => $remaining,
        'ceil_exceeded'  => $ceil_exceeded,
        'history'        => $history,
    ]);

} catch (Throwable $e) {
    echo json_encode(['duplicate' => false, 'history' => [], 'total_sd' => 0, 'error' => $e->getMessage()]);
}

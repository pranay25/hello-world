<?php
// Contractor memo — contract value ceiling check and running bill history
// Logic: Sum of G-schedule (claimed_billed_amount) across all bills for same
// contractor + work_order must not exceed sanctioned_amount (contract value).
// GST, PF, ESIC, TDS etc. are excluded — pure work value only.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
header('Content-Type: application/json');

$pdo  = get_db();
$body = json_decode(file_get_contents('php://input'), true);

$contractor = trim($body['contractor'] ?? '');
$wo         = trim($body['wo']         ?? '');
$bill_type  = trim($body['bill_type']  ?? '');

if (!$contractor || !$wo) {
    echo json_encode(['duplicate' => false, 'history' => [], 'total_claimed' => 0]);
    exit;
}

try {
    // 1. Get full running bill history for this work order + contractor
    $hist_stmt = $pdo->prepare("
        SELECT
            system_ao_number, bill_type, memo_status, memo_date,
            claimed_billed_amount, net_amount, sanctioned_amount,
            pass_order_ao, work_order_no, financial_year
        FROM contractor_payment_memos
        WHERE LOWER(TRIM(contractor_name)) = LOWER(TRIM(?))
          AND LOWER(TRIM(work_order_no))   = LOWER(TRIM(?))
          AND memo_status IN ('pending','provisional','disbursed')
        ORDER BY
            FIELD(bill_type,'1st Running','2nd Running','3rd Running','4th Running','Final Bill','Other'),
            created_at ASC
        -- NOTE: No financial_year filter — work orders span multiple years
    ");
    $hist_stmt->execute([$contractor, $wo]);
    $history_rows = $hist_stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_claimed     = 0;
    $sanctioned_amount = null;
    $final_bill_passed = false;
    $duplicate         = false;
    $dup_row           = null;

    $history = [];
    foreach ($history_rows as $r) {
        $total_claimed += floatval($r['claimed_billed_amount']);
        if ($sanctioned_amount === null && $r['sanctioned_amount'] > 0) {
            $sanctioned_amount = floatval($r['sanctioned_amount']);
        }
        if ($r['bill_type'] === 'Final Bill') {
            $final_bill_passed = true;
        }
        // Check if same bill_type already passed
        if ($bill_type && $r['bill_type'] === $bill_type) {
            $duplicate = true;
            $dup_row   = $r;
        }
        $history[] = [
            'ao_number'   => $r['system_ao_number'],
            'bill_type'   => $r['bill_type'] ?? '—',
            'status'      => ucfirst($r['memo_status']),
            'memo_date'   => $r['memo_date'],
            'fin_year'    => $r['financial_year'] ?? '',
            'g_schedule'  => number_format(floatval($r['claimed_billed_amount']), 2),
            'net_amount'  => number_format(floatval($r['net_amount']), 2),
            'pass_order'  => $r['pass_order_ao'],
        ];
    }

    // 2. Contract ceiling warning (for live JS display — hard block is server-side)
    $ceiling_exceeded = false;
    $remaining        = null;
    if ($sanctioned_amount > 0) {
        $remaining        = max(0, $sanctioned_amount - $total_claimed);
        $ceiling_exceeded = ($total_claimed >= $sanctioned_amount - 0.01);
    }

    echo json_encode([
        'duplicate'         => $duplicate,
        'ao_number'         => $dup_row['system_ao_number'] ?? '',
        'bill_type'         => $dup_row['bill_type']        ?? '',
        'status'            => isset($dup_row['memo_status']) ? ucfirst($dup_row['memo_status']) : '',
        'memo_date'         => $dup_row['memo_date']         ?? '',
        'final_bill_passed' => $final_bill_passed,
        'total_claimed'     => $total_claimed,
        'sanctioned_amount' => $sanctioned_amount,
        'remaining'         => $remaining,
        'ceiling_exceeded'  => $ceiling_exceeded,
        'history'           => $history,
    ]);

} catch (Throwable $e) {
    echo json_encode([
        'duplicate'    => false,
        'history'      => [],
        'total_claimed'=> 0,
        'error'        => $e->getMessage()
    ]);
}

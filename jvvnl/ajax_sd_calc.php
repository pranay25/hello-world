<?php
// Fetch SD/MD collected amounts from contractor_payment_memos for a work order
// This allows the SD Payment Memo form to auto-calculate payable amounts
// based on what was actually deducted from running bills
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
header('Content-Type: application/json');

$pdo  = get_db();
$body = json_decode(file_get_contents('php://input'), true);

$contractor = trim($body['contractor'] ?? '');
$wo         = trim($body['wo']         ?? '');
$sd_type    = trim($body['sd_type']    ?? 'SD'); // SD or MD

if (!$contractor || !$wo) {
    echo json_encode(['success' => false, 'message' => 'Contractor and work order required']);
    exit;
}

try {
    if ($sd_type === 'SD') {
        // Security Deposit: sum of security_deposit_amount deducted from all running bills
        // across ALL financial years for this contractor + work order
        $stmt = $pdo->prepare("
            SELECT
                COUNT(*)                                        AS bill_count,
                COALESCE(SUM(claimed_billed_amount),   0)      AS total_g_schedule,
                COALESCE(SUM(security_deposit_amount), 0)      AS total_sd_collected,
                COALESCE(MAX(security_deposit_pct),    0)      AS sd_pct,
                COALESCE(MAX(sanctioned_amount),        0)      AS contract_value,
                GROUP_CONCAT(
                    CONCAT(
                        COALESCE(bill_type,'—'), ' | FY:', financial_year,
                        ' | G-Sch: Rs.', FORMAT(claimed_billed_amount,2),
                        ' | SD @ ', security_deposit_pct, '% = Rs.', FORMAT(security_deposit_amount,2),
                        ' (', memo_status, ')'
                    )
                    ORDER BY id ASC SEPARATOR ' || '
                )                                              AS bill_summary
            FROM contractor_payment_memos
            WHERE LOWER(TRIM(contractor_name)) = LOWER(TRIM(?))
              AND LOWER(TRIM(work_order_no))   = LOWER(TRIM(?))
              AND memo_status IN ('pending','provisional','disbursed')
            -- No financial_year filter: collect across all years
        ");
        $stmt->execute([$contractor, $wo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        // Check if SD already released in any existing SD memo
        $released_stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(sl.amount), 0) AS total_sd_released,
                GROUP_CONCAT(
                    CONCAT(sm.ao_number,' (FY:',sm.financial_year,', ',sm.memo_status,')')
                    ORDER BY sm.id ASC SEPARATOR ', '
                ) AS release_summary
            FROM sd_memo_lines sl
            JOIN sd_memos sm ON sl.sd_memo_id = sm.id
            WHERE LOWER(TRIM(sm.contractor_name)) = LOWER(TRIM(?))
              AND LOWER(TRIM(sm.work_order_no))   = LOWER(TRIM(?))
              AND sl.sd_type = 'SD'
              AND sm.memo_status IN ('pending','provisional','disbursed')
        ");
        $released_stmt->execute([$contractor, $wo]);
        $released = $released_stmt->fetch(PDO::FETCH_ASSOC);

        $total_collected = floatval($row['total_sd_collected'] ?? 0);
        $total_released  = floatval($released['total_sd_released'] ?? 0);
        $payable         = max(0, round($total_collected - $total_released, 2));

        echo json_encode([
            'success'          => true,
            'sd_type'          => 'SD',
            'sd_pct'           => floatval($row['sd_pct'] ?? 0),
            'contract_value'   => floatval($row['contract_value'] ?? 0),
            'total_g_schedule' => floatval($row['total_g_schedule'] ?? 0),
            'total_collected'  => $total_collected,
            'total_released'   => $total_released,
            'payable'          => $payable,
            'bill_count'       => intval($row['bill_count'] ?? 0),
            'bill_summary'     => $row['bill_summary'] ?? '',
            'release_summary'  => $released['release_summary'] ?? '',
            'description'      => 'Security Deposit @ ' . floatval($row['sd_pct'] ?? 0) . '% of G-Schedule',
        ]);

    } elseif ($sd_type === 'MD') {
        // Mobilisation Deposit: advance given = md_pct × contract_value
        // Recovered from running bills via other_tds or others field
        // For now calculate as: given advance - recovered from bills
        // MD is typically tracked separately; fetch from contractor memo 'others' deduction
        $stmt = $pdo->prepare("
            SELECT
                COUNT(*)                                     AS bill_count,
                COALESCE(SUM(claimed_billed_amount),  0)    AS total_g_schedule,
                COALESCE(SUM(others_amount),          0)    AS total_md_recovered,
                COALESCE(MAX(sanctioned_amount),       0)   AS contract_value,
                GROUP_CONCAT(
                    CONCAT(
                        COALESCE(bill_type,'—'), ' | FY:', financial_year,
                        ' | MD recovered: Rs.', FORMAT(others_amount,2),
                        ' (', memo_status, ')'
                    )
                    ORDER BY id ASC SEPARATOR ' || '
                )                                           AS bill_summary
            FROM contractor_payment_memos
            WHERE LOWER(TRIM(contractor_name)) = LOWER(TRIM(?))
              AND LOWER(TRIM(work_order_no))   = LOWER(TRIM(?))
              AND memo_status IN ('pending','provisional','disbursed')
        ");
        $stmt->execute([$contractor, $wo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'success'          => true,
            'sd_type'          => 'MD',
            'contract_value'   => floatval($row['contract_value'] ?? 0),
            'total_g_schedule' => floatval($row['total_g_schedule'] ?? 0),
            'total_collected'  => 0,   // MD is given as advance, not deducted
            'total_recovered'  => floatval($row['total_md_recovered'] ?? 0),
            'bill_count'       => intval($row['bill_count'] ?? 0),
            'bill_summary'     => $row['bill_summary'] ?? '',
            'description'      => 'Mobilisation Deposit',
            'note'             => 'Enter MD advance amount given to contractor and % rate. System will show recovery status.',
        ]);

    } else {
        echo json_encode(['success' => false, 'message' => 'Unknown SD type']);
    }

} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

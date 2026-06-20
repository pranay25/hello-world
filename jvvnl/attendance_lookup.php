<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { http_response_code(403); exit; }
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json');

$pdo   = get_db();
$name  = trim($_GET['employee_name'] ?? '');
$month = trim($_GET['month'] ?? '');  // YYYY-MM

if (!$name || !$month) {
    echo json_encode(['error' => 'employee_name and month (YYYY-MM) are required']);
    exit;
}

// Check if attendance_records table exists
try {
    $pdo->query("SELECT 1 FROM attendance_records LIMIT 1");
} catch (PDOException $e) {
    echo json_encode(['error' => 'Attendance module not set up. Run migrate_v3.php first.']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM attendance_records
    WHERE employee_name LIKE ? AND DATE_FORMAT(att_date,'%Y-%m')=?
    ORDER BY att_date ASC");
$stmt->execute(["%$name%", $month]);
$rows = $stmt->fetchAll();

$present = 0; $absent = 0; $leave = 0; $holiday = 0;
$leaves = [];
foreach ($rows as $r) {
    switch ($r['status']) {
        case 'present': $present++; break;
        case 'absent':  $absent++;  break;
        case 'holiday': $holiday++; break;
        case 'leave':
            $leave++;
            $leaves[] = ['date' => $r['att_date'], 'type' => $r['leave_type'] ?? 'Leave'];
            break;
    }
}

echo json_encode([
    'employee_name' => $name,
    'month'         => $month,
    'present_days'  => $present,
    'absent_days'   => $absent,
    'leave_days'    => $leave,
    'holiday_days'  => $holiday,
    'total_records' => count($rows),
    'leaves'        => $leaves,
]);

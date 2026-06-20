<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$pdo = get_db();

$import_result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action']??'') === 'import') {
    verify_csrf_token();
    if (!empty($_FILES['csv_file']['tmp_name']) && is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
        $total = 0; $inserted = 0; $skipped = 0; $errors_csv = [];
        $header_skipped = false;
        $stmt = $pdo->prepare("INSERT IGNORE INTO attendance_records (employee_code,employee_name,att_date,in_time,out_time,status,leave_type,imported_by)
            VALUES (?,?,?,?,?,?,?,?)");

        while (($row = fgetcsv($handle)) !== false) {
            // Skip header row
            if (!$header_skipped && (strtolower(trim($row[0]??'')) === 'employee code' || strtolower(trim($row[0]??'')) === 'emp code' || !is_numeric(trim($row[0]??'')))) {
                $header_skipped = true; continue;
            }
            $total++;
            // Expected: [emp_code, emp_name, date(DD/MM/YYYY or YYYY-MM-DD), in_time, out_time, status, leave_type(optional)]
            if (count($row) < 5) { $errors_csv[] = "Row $total: insufficient columns"; $skipped++; continue; }
            $emp_code   = trim($row[0] ?? '');
            $emp_name   = trim($row[1] ?? '');
            $raw_date   = trim($row[2] ?? '');
            $in_time    = trim($row[3] ?? '') ?: null;
            $out_time   = trim($row[4] ?? '') ?: null;
            $raw_status = strtolower(trim($row[5] ?? 'present'));
            $leave_type = trim($row[6] ?? '') ?: null;

            // Parse date
            $att_date = null;
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_date)) {
                $att_date = $raw_date;
            } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw_date, $m)) {
                $att_date = $m[3] . '-' . str_pad($m[2],2,'0',STR_PAD_LEFT) . '-' . str_pad($m[1],2,'0',STR_PAD_LEFT);
            } elseif (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $raw_date, $m)) {
                $att_date = $m[3] . '-' . str_pad($m[2],2,'0',STR_PAD_LEFT) . '-' . str_pad($m[1],2,'0',STR_PAD_LEFT);
            }
            if (!$att_date) { $errors_csv[] = "Row $total: invalid date '$raw_date'"; $skipped++; continue; }

            // Normalise status
            $status = 'present';
            if (str_contains($raw_status,'absent')) $status='absent';
            elseif (str_contains($raw_status,'leave') || str_contains($raw_status,'lv')) $status='leave';
            elseif (str_contains($raw_status,'holiday') || str_contains($raw_status,'h')) $status='holiday';

            $stmt->execute([$emp_code,$emp_name,$att_date,$in_time,$out_time,$status,$leave_type,$_SESSION['user_id']]);
            if ($stmt->rowCount() > 0) $inserted++; else $skipped++;
        }
        fclose($handle);
        $import_result = compact('total','inserted','skipped','errors_csv');
        audit($pdo,'attendance_import','attendance','csv',null,['total'=>$total,'inserted'=>$inserted]);
    } else {
        set_flash('error','Please upload a valid CSV file.');
    }
}

// Filters
$filter_emp  = trim($_GET['emp'] ?? '');
$filter_date = $_GET['date'] ?? date('Y-m');

$w = "DATE_FORMAT(att_date,'%Y-%m')=?"; $p = [$filter_date];
if ($filter_emp) { $w .= " AND employee_name LIKE ?"; $p[] = "%$filter_emp%"; }

try {
    $records = $pdo->prepare("SELECT * FROM attendance_records WHERE $w ORDER BY att_date DESC, employee_name ASC LIMIT 200");
    $records->execute($p); $records = $records->fetchAll();
    $total_rec = $pdo->prepare("SELECT COUNT(DISTINCT employee_name) FROM attendance_records");
    $total_rec->execute(); $total_emp = $total_rec->fetchColumn();
} catch (PDOException $e) {
    $records = []; $total_emp = 0;
    set_flash('error', 'Attendance table not found. Run migrate_v3.php first.');
}

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>🖐 Attendance Import</h1><p>Import biometric CSV and view attendance records</p></div>
</div>

<div class="grid-main">
  <div>
    <!-- Import result -->
    <?php if($import_result): ?>
    <div class="card" style="margin-bottom:16px">
      <div class="card-header"><span class="card-title">Import Result</span></div>
      <div class="card-body">
        <div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:0">
          <div class="stat-card" data-icon="📄"><div class="stat-label">Total Rows</div><div class="stat-value"><?=$import_result['total']?></div></div>
          <div class="stat-card" data-icon="✅"><div class="stat-label">Imported</div><div class="stat-value" style="color:var(--ok)"><?=$import_result['inserted']?></div></div>
          <div class="stat-card" data-icon="⏭️"><div class="stat-label">Skipped</div><div class="stat-value" style="color:var(--warn)"><?=$import_result['skipped']?></div></div>
        </div>
        <?php if(!empty($import_result['errors_csv'])): ?>
        <div style="margin-top:14px;font-size:12px;color:var(--err)">
          <strong>Row errors:</strong><br>
          <?php foreach(array_slice($import_result['errors_csv'],0,10) as $e): ?>
          <div><?=e($e)?></div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Attendance table -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">Attendance Records</span>
        <span class="tag"><?=count($records)?> rows</span>
      </div>
      <div class="card-body" style="padding-bottom:0">
        <form method="GET" action="">
          <div class="filter-bar">
            <input type="text" name="emp" value="<?=e($filter_emp)?>" placeholder="🔍 Employee name...">
            <input type="month" name="date" value="<?=e($filter_date)?>">
            <button type="submit" class="btn btn-primary" style="padding:8px 16px">Filter</button>
          </div>
        </form>
      </div>
      <?php if(empty($records)): ?>
      <div class="empty" style="padding:30px"><div class="e-icon">📭</div><p>No records found. Import a CSV first.</p></div>
      <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Employee Code</th><th>Name</th><th>Date</th><th>In</th><th>Out</th><th>Status</th><th>Leave Type</th></tr></thead>
          <tbody>
          <?php
          $status_colors=['present'=>'#f0fdf4:#166534','absent'=>'#fef2f2:#dc2626','leave'=>'#fffbeb:#92400e','holiday'=>'#f0f4ff:#1a3560'];
          foreach($records as $r):
            [$bg,$col]=explode(':',$status_colors[$r['status']]??'#f1f5f9:#475569');
          ?>
          <tr>
            <td><span class="mono" style="font-size:11px"><?=e($r['employee_code'])?></span></td>
            <td style="font-size:12px;font-weight:500"><?=e($r['employee_name'])?></td>
            <td style="font-size:12px"><?=fmt_date($r['att_date'])?></td>
            <td class="text-sm"><?=e($r['in_time']??'—')?></td>
            <td class="text-sm"><?=e($r['out_time']??'—')?></td>
            <td><span style="background:<?=$bg?>;color:<?=$col?>;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:600"><?=e($r['status'])?></span></td>
            <td class="text-sm"><?=e($r['leave_type']??'—')?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Upload card -->
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">Upload Attendance CSV</span></div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="import">
          <div class="form-group">
            <label>Select CSV File</label>
            <input type="file" name="csv_file" accept=".csv" required>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">⬆ Import CSV</button>
        </form>
        <div style="margin-top:16px;font-size:12px;color:var(--text2);line-height:1.8">
          <strong style="color:var(--navy)">Expected CSV columns:</strong><br>
          1. Employee Code<br>
          2. Employee Name<br>
          3. Date (DD/MM/YYYY or YYYY-MM-DD)<br>
          4. In Time (HH:MM or blank)<br>
          5. Out Time (HH:MM or blank)<br>
          6. Status (present/absent/leave/holiday)<br>
          7. Leave Type (optional)
        </div>
        <div style="margin-top:12px;font-size:12px;color:var(--text3)">Duplicate entries (same employee + date) are automatically skipped.</div>
        <?php if($total_emp > 0): ?>
        <div style="margin-top:12px;background:#f8faff;border-radius:8px;padding:10px 12px;font-size:12px;color:var(--navy)">
          📊 <strong><?=$total_emp?></strong> employees in database
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

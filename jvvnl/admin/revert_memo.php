<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pdo = get_db();
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $memo_id = intval($_POST['memo_id'] ?? 0);
    $reason  = trim($_POST['reason'] ?? '');

    if (!$memo_id) {
        $error = 'Invalid memo.';
    } elseif (!$reason) {
        $error = 'Please provide a reason for reverting.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM cash_memos WHERE id=? AND memo_status='provisional'");
            $stmt->execute([$memo_id]);
            $m = $stmt->fetch();
            if (!$m) {
                $error = 'Memo not found or is not in Provisional status.';
            } else {
                $pdo->prepare("UPDATE cash_memos SET memo_status='pending', provisional_at=NULL, provisional_by=NULL WHERE id=? AND memo_status='provisional'")->execute([$memo_id]);
                audit($pdo, 'memo_revert_pending', 'memo', $m['ao_number'], null, [
                    'id' => $memo_id, 'amount' => $m['amount'],
                    'budget_head' => $m['budget_head_code'],
                    'reason' => $reason,
                    'reverted_by' => $_SESSION['user_id'],
                    'at' => date('Y-m-d H:i:s'),
                ]);
                $success = "Memo <strong>{$m['ao_number']}</strong> reverted to Pending. Budget of Rs." . number_format($m['amount'], 2) . " released. AO can now delete it from Memo List.";
            }
        } catch (Throwable $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

try {
    $provisional_memos = $pdo->query("
        SELECT cm.*, u.name as creator_name, s.name as subdiv_name
        FROM cash_memos cm
        LEFT JOIN users u ON cm.created_by = u.id
        LEFT JOIN subdivisions s ON cm.subdiv_code = s.code
        WHERE cm.memo_status = 'provisional'
        ORDER BY cm.provisional_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $provisional_memos = [];
    $error = 'DB Error: ' . $e->getMessage();
}

$page_title = 'Revert Provisional Memo';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">[Revert] Revert Provisional Memo</h1>
    <p class="page-sub">Admin tool — revert a provisional memo back to pending and release budget</p>
  </div>
</div>

<?php if ($success): ?>
<div class="alert alert-ok" style="margin-bottom:18px">&#10003; <?= $success ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-err" style="margin-bottom:18px">&#10007; <?= $error ?></div>
<?php endif; ?>

<div style="background:#fff8e1;border:1px solid #f6c000;border-radius:8px;padding:14px 18px;margin-bottom:22px;font-size:13px;color:#7a5700;line-height:1.8">
  <strong>Use with caution.</strong> Reverting a provisional memo will:
  <ul style="margin:6px 0 0 18px">
    <li>Reset status back to <strong>Pending</strong></li>
    <li>Release the budget amount back to the pool <strong>immediately</strong></li>
    <li>Allow the AO to delete it from Memo List</li>
    <li>Be recorded in the <strong>Audit Log</strong> with your name and reason</li>
  </ul>
  Only works on <strong>Provisional</strong> memos — not Disbursed.
</div>

<?php if (empty($provisional_memos)): ?>
<div class="card" style="text-align:center;padding:40px;color:var(--text3)">
  No provisional memos found.
</div>
<?php else: ?>
<div class="card" style="overflow-x:auto">
  <table class="data-table">
    <thead>
      <tr>
        <th>AO Number</th>
        <th>Subdivision</th>
        <th>Purpose</th>
        <th>Amount (Rs.)</th>
        <th>Budget Head</th>
        <th>Created By</th>
        <th>Provisional At</th>
        <th>Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($provisional_memos as $m): ?>
      <tr>
        <td><strong><?= e($m['ao_number']) ?></strong></td>
        <td><?= e($m['subdiv_name'] ?? $m['subdiv_code']) ?></td>
        <td style="max-width:200px;white-space:normal;font-size:12px"><?= e($m['purpose']) ?></td>
        <td style="text-align:right"><strong>Rs.<?= number_format($m['amount'], 2) ?></strong></td>
        <td style="font-family:monospace;font-size:12px"><?= e($m['budget_head_code']) ?></td>
        <td><?= e($m['creator_name'] ?? '-') ?></td>
        <td style="font-size:12px;color:var(--text3)"><?= e($m['provisional_at'] ?? '-') ?></td>
        <td>
          <button class="btn-sm btn-sm-delete"
            onclick="openRevert(<?= $m['id'] ?>, '<?= e(addslashes($m['ao_number'])) ?>', '<?= number_format($m['amount'],2) ?>')">
            Revert
          </button>
          &nbsp;
          <a href="/jvvnl/print_memo.php?id=<?= $m['id'] ?>" target="_blank" class="btn-sm">Print</a>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div id="revert-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:12px;padding:28px 32px;width:440px;max-width:95vw;box-shadow:0 8px 40px rgba(0,0,0,.25)">
    <h2 style="margin:0 0 6px;font-size:17px;color:#0f2344">Revert to Pending</h2>
    <p id="revert-desc" style="font-size:13px;color:#555;margin:0 0 18px"></p>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="memo_id" id="revert-memo-id">
      <label style="font-size:13px;font-weight:600;color:#333;display:block;margin-bottom:6px">
        Reason for reverting <span style="color:#dc2626">*</span>
      </label>
      <textarea name="reason" id="revert-reason" rows="3" required
        placeholder="e.g. Wrong budget head selected, needs correction"
        style="width:100%;box-sizing:border-box;border:1px solid #d1d5db;border-radius:6px;padding:8px 10px;font-size:13px;resize:vertical"></textarea>
      <div style="display:flex;gap:10px;margin-top:16px;justify-content:flex-end">
        <button type="button" onclick="closeRevert()"
          style="padding:8px 18px;border:1px solid #d1d5db;border-radius:6px;background:#fff;cursor:pointer;font-size:13px">
          Cancel
        </button>
        <button type="submit"
          style="padding:8px 18px;border:none;border-radius:6px;background:#dc2626;color:#fff;cursor:pointer;font-size:13px;font-weight:600">
          Yes, Revert to Pending
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function openRevert(id, aoNum, amount) {
  document.getElementById('revert-memo-id').value = id;
  document.getElementById('revert-desc').textContent = 'Memo ' + aoNum + ' - Rs.' + amount + ' will be released back to budget pool.';
  document.getElementById('revert-reason').value = '';
  document.getElementById('revert-modal').style.display = 'flex';
}
function closeRevert() {
  document.getElementById('revert-modal').style.display = 'none';
}
document.getElementById('revert-modal').addEventListener('click', function(e) {
  if (e.target === this) closeRevert();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

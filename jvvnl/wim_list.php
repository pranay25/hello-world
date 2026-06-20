<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$pdo  = get_db();
$subs = $pdo->query("SELECT * FROM subdivisions ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';
    $id     = intval($_POST['wim_id'] ?? 0);

    if ($action === 'approve' && can_manage_wim_workflow()) {
        try {
            $pdo->prepare("UPDATE wim_memos SET wim_status='approved',approved_at=NOW(),approved_by=? WHERE id=? AND wim_status='pending'")
                ->execute([$_SESSION['user_id'], $id]);
            $m = $pdo->prepare('SELECT wim_number FROM wim_memos WHERE id=?');
            $m->execute([$id]);
            $mn = $m->fetchColumn();
            audit($pdo, 'wim_approved', 'wim', $mn, null, ['id' => $id, 'approved_by' => $_SESSION['user_name'] ?? '']);
            set_flash('success', 'WIM approved successfully. Goes to Store for material issuance.');
        } catch (PDOException $e) {
            set_flash('error', 'Run migrate_wim.php or check database.');
        }
    } elseif ($action === 'issue' && can_manage_wim_workflow()) {
        $store_ref = trim($_POST['store_ref'] ?? '');
        if (!$store_ref) {
            set_flash('error', 'Store reference number is required.');
            header('Location: /jvvnl/wim_list.php');
            exit;
        }
        try {
            $pdo->prepare("UPDATE wim_memos SET wim_status='issued',issued_at=NOW(),issued_by=?,store_ref=? WHERE id=? AND wim_status='approved'")
                ->execute([$_SESSION['user_id'], $store_ref, $id]);
            $m = $pdo->prepare('SELECT wim_number FROM wim_memos WHERE id=?');
            $m->execute([$id]);
            $mn = $m->fetchColumn();
            audit($pdo, 'wim_issued', 'wim', $mn, null, ['store_ref' => $store_ref]);
            set_flash('success', 'WIM marked as Issued to Store. Budget finally debited.');
        } catch (PDOException $e) {
            set_flash('error', 'Could not update WIM.');
        }
    } elseif ($action === 'reject' && can_manage_wim_workflow()) {
        $reason = trim($_POST['rejection_reason'] ?? '');
        if (!$reason) {
            set_flash('error', 'Please enter a rejection reason.');
            header('Location: /jvvnl/wim_list.php');
            exit;
        }
        try {
            $pdo->prepare("UPDATE wim_memos SET wim_status='rejected',rejected_at=NOW(),rejected_by=?,rejection_reason=? WHERE id=? AND wim_status='pending'")
                ->execute([$_SESSION['user_id'], $reason, $id]);
            $m = $pdo->prepare('SELECT wim_number FROM wim_memos WHERE id=?');
            $m->execute([$id]);
            $mn = $m->fetchColumn();
            audit($pdo, 'wim_rejected', 'wim', $mn, ['status' => 'pending'], ['status' => 'rejected', 'reason' => $reason]);
            set_flash('success', 'WIM rejected.');
        } catch (PDOException $e) {
            set_flash('error', 'Could not reject WIM.');
        }
    } elseif ($action === 'delete') {
        if (is_se()) {
            set_flash('error', 'Read-only access.');
            header('Location: /jvvnl/wim_list.php');
            exit;
        }
        try {
            $m = $pdo->prepare("SELECT wim_number,wim_status FROM wim_memos WHERE id=?");
            $m->execute([$id]);
            $dm = $m->fetch();
            if ($dm && $dm['wim_status'] === 'pending') {
                audit($pdo, 'wim_deleted', 'wim', $dm['wim_number'], ['wim_number' => $dm['wim_number']]);
                $pdo->prepare('DELETE FROM wim_memos WHERE id=?')->execute([$id]);
                set_flash('success', 'WIM deleted.');
            } else {
                set_flash('error', 'Only PENDING WIMs can be deleted.');
            }
        } catch (PDOException $e) {
            set_flash('error', 'WIM table missing — run migrate_wim.php.');
        }
    }
    header('Location: /jvvnl/wim_list.php');
    exit;
}

$search        = trim($_GET['q'] ?? '');
$filter_status = $_GET['status'] ?? '';
$filter_sub    = $_GET['sub'] ?? '';
$show_archive  = !empty($_GET['archived']);

$has_archive_col = false;
try {
    $pdo->query('SELECT is_archived FROM wim_memos LIMIT 1');
    $has_archive_col = true;
} catch (PDOException $e) {
}

$where = ['1=1'];
$params = [];
if ($has_archive_col) {
    $where[] = 'is_archived=?';
    $params[] = $show_archive ? 1 : 0;
}
if ($search !== '') {
    $where[] = '(wim_number LIKE ? OR work_name LIKE ? OR sanction_number LIKE ? OR office_name LIKE ? OR prepared_by LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($filter_status !== '') {
    $where[] = 'wim_status=?';
    $params[] = $filter_status;
}
if ($filter_sub !== '') {
    $where[] = 'subdiv_code=?';
    $params[] = $filter_sub;
}

$wims = [];
$total_amount = 0;
try {
    $stmt = $pdo->prepare('SELECT * FROM wim_memos WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC');
    $stmt->execute($params);
    $wims = $stmt->fetchAll();
    $total_amount = array_sum(array_column($wims, 'amount'));
} catch (PDOException $e) {
    set_flash('error', 'WIM module not installed — open migrate_wim.php once.');
}

$total_count = count($wims);

require_once __DIR__ . '/includes/header.php';
show_flash();
?>

<div style="display:flex;gap:0;margin-bottom:20px;border-bottom:2px solid var(--border)">
  <a href="/jvvnl/memo_list.php" style="padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid transparent;color:var(--text2);margin-bottom:-2px">💰 Memo for Payment</a>
  <a href="/jvvnl/wim_list.php" style="padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid var(--navy);color:var(--navy);background:#fff;margin-bottom:-2px">📐 WIM Register</a>
</div>

<div class="topbar">
  <div>
    <h1><?= $show_archive ? '📦 Archived WIMs' : '📐 WIM Register' ?></h1>
    <p><?= $total_count ?> records — Total: <?= fmt($total_amount) ?><?= $show_archive ? ' (Previous FY)' : '' ?></p>
  </div>
  <div class="topbar-right">
    <?php if (!$show_archive && !is_se()): ?>
    <a href="/jvvnl/new_wim.php" class="btn btn-gold">+ New WIM</a>
    <?php endif; ?>
    <?php if (is_admin()): ?>
    <a href="/jvvnl/admin/wim_attachment_repair.php" class="btn btn-secondary">🧰 Repair Attachments</a>
    <?php endif; ?>
    <?php if (!$show_archive && $has_archive_col): ?>
    <a href="?archived=1" class="btn btn-secondary">📦 Archived</a>
    <?php elseif ($show_archive): ?>
    <a href="/jvvnl/wim_list.php" class="btn btn-secondary">← Current FY</a>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">WIM Register<?= $show_archive ? ' — Archive' : '' ?></span><span class="tag"><?= $total_count ?> showing</span></div>
  <div class="card-body" style="padding-bottom:0">
    <form method="GET" action="">
      <?php if ($show_archive): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
      <div class="filter-bar">
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="🔍 Search WIM No., work name, sanction no., office..." style="flex:1;min-width:200px">
        <select name="status">
          <option value="">All Status</option>
          <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'issued' => 'Issued to Store', 'rejected' => 'Rejected'] as $v => $l): ?>
          <option value="<?= e($v) ?>" <?= ($filter_status === $v) ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="sub">
          <option value="">All Offices</option>
          <?php foreach ($subs as $s): ?>
          <option value="<?= e($s['code']) ?>" <?= ($filter_sub === $s['code']) ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary" style="padding:8px 18px">Search</button>
        <a href="/jvvnl/wim_list.php<?= $show_archive ? '?archived=1' : '' ?>" class="btn btn-secondary" style="padding:8px 14px">Clear</a>
      </div>
    </form>
  </div>

  <?php if (empty($wims)): ?>
  <div class="empty"><div class="e-icon">📐</div><p>No WIMs found. <?php if (!is_se()): ?><a href="/jvvnl/new_wim.php">Create one →</a><?php endif; ?></p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr>
        <th>#</th><th>WIM Number</th><th>Date</th><th>Office</th><th>Name of Work</th>
        <th>Sanction No.</th><th>Amount (₹)</th><th>Status</th><th>Prepared By</th>
        <?php if (!$show_archive): ?><th>Actions</th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($wims as $i => $w): ?>
      <tr>
        <td class="text-sm"><?= $i + 1 ?></td>
        <td>
          <span class="mono" style="font-size:11px"><?= e($w['wim_number']) ?></span>
          <?php if (!empty($w['edited_at'])): ?><br><span style="font-size:10px;color:var(--warn)">✏️ Edited</span><?php endif; ?>
        </td>
        <td style="font-size:12px;white-space:nowrap"><?= fmt_date($w['wim_date']) ?></td>
        <td style="font-size:12px;max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e($w['office_name']) ?>"><?= e($w['office_name']) ?></td>
        <td style="font-size:12px;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e($w['work_name']) ?>"><?= e($w['work_name']) ?></td>
        <td style="font-size:11px;font-family:'Courier New',monospace"><?= e($w['sanction_number']) ?></td>
        <td class="fw-bold text-navy" style="white-space:nowrap"><?= fmt($w['amount']) ?></td>
        <td><?= wim_status_badge($w['wim_status']) ?></td>
        <td style="font-size:12px"><?= e_person($w['prepared_by']) ?></td>
        <?php if (!$show_archive): ?>
        <td>
          <div style="display:flex;gap:4px;flex-wrap:wrap">
            <a href="/jvvnl/print_wim.php?id=<?= (int)$w['id'] ?>" target="_blank" class="btn-sm btn-sm-print" title="Print">🖨️</a>
            <?php if (can_manage_wim_workflow() && $w['wim_status'] === 'pending'): ?>
            <button type="button" class="btn-sm" style="background:#eff6ff;color:#1d4ed8" title="Approve"
              onclick="showApproveModal(<?= (int)$w['id'] ?>, '<?= e(addslashes($w['wim_number'])) ?>')">&#10003; Approve</button>
            <?php endif; ?>
            <?php if (can_edit_pending_memo() && $w['wim_status'] === 'pending'): ?>
            <a href="/jvvnl/edit_wim.php?id=<?= (int)$w['id'] ?>" class="btn-sm btn-sm-view" title="Edit">✏️</a>
            <?php endif; ?>
            <?php if (can_manage_wim_workflow() && $w['wim_status'] === 'pending'): ?>
            <button type="button" class="btn-sm btn-sm-delete" title="Reject" onclick="showRejectModal(<?= (int)$w['id'] ?>)">❌</button>
            <?php endif; ?>
            <?php if (!is_se() && $w['wim_status'] === 'pending'): ?>
            <button type="button" class="btn-sm btn-sm-delete" title="Delete" onclick="showDeleteModal(<?= (int)$w['id'] ?>, '<?= e(addslashes($w['wim_number'])) ?>')">&#128465;</button>
            <?php endif; ?>
            <?php if (can_manage_wim_workflow() && $w['wim_status'] === 'approved'): ?>
            <button type="button" class="btn-sm btn-sm-print" title="Mark Issued" onclick="showIssueModal(<?= (int)$w['id'] ?>)">🏪 Issue</button>
            <?php endif; ?>
          </div>
        </td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr style="background:#f5f8ff">
        <?php if ($show_archive): ?>
        <td colspan="8" class="fw-bold text-right" style="padding:12px 14px">Total (<?= $total_count ?>)</td>
        <td class="fw-bold text-navy" style="font-size:15px"><?= fmt($total_amount) ?></td>
        <?php else: ?>
        <td colspan="9" class="fw-bold text-right" style="padding:12px 14px">Total (<?= $total_count ?>)</td>
        <td class="fw-bold text-navy" style="font-size:15px"><?= fmt($total_amount) ?></td>
        <td></td>
        <?php endif; ?>
      </tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>

<div id="issue-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:14px;padding:28px 30px;max-width:440px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.2)">
    <h3 style="color:var(--navy);margin-bottom:16px">🏪 Mark as Issued to Store</h3>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="issue">
      <input type="hidden" name="wim_id" id="issue-wim-id">
      <div class="form-group">
        <label>Store Issue Reference Number <span style="color:var(--err)">*</span></label>
        <input name="store_ref" placeholder="Store voucher / issue slip number" required style="font-family:'Courier New',monospace">
        <p class="text-sm mt-4">Enter the store's material issue voucher number</p>
      </div>
      <div class="btn-group">
        <button type="submit" class="btn btn-primary">🏪 Confirm Issued</button>
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('issue-modal').style.display='none'">Cancel</button>
      </div>
    </form>
  </div>
</div>


<!-- Approve WIM Modal -->
<div id="approve-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:12px;padding:26px 30px;width:400px;max-width:95vw;box-shadow:0 8px 40px rgba(0,0,0,.25)">
    <h3 style="margin:0 0 10px;color:#1d4ed8">&#10003; Approve WIM</h3>
    <p style="font-size:13px;color:#555;margin:0 0 18px">Are you sure you want to approve WIM <strong id="approve-wim-num"></strong>? It will go to Store for material issuance.</p>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="approve">
      <input type="hidden" name="wim_id" id="approve-wim-id">
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('approve-modal').style.display='none'">Cancel</button>
        <button type="submit" class="btn" style="background:#1d4ed8;color:#fff">&#10003; Yes, Approve</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete WIM Modal -->
<div id="delete-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:12px;padding:26px 30px;width:400px;max-width:95vw;box-shadow:0 8px 40px rgba(0,0,0,.25)">
    <h3 style="margin:0 0 10px;color:#dc2626">&#128465; Delete WIM</h3>
    <p style="font-size:13px;color:#555;margin:0 0 18px">Are you sure you want to <strong>permanently delete</strong> WIM <strong id="delete-wim-num"></strong>? This cannot be undone.</p>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="wim_id" id="delete-wim-id">
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('delete-modal').style.display='none'">Cancel</button>
        <button type="submit" class="btn" style="background:#dc2626;color:#fff">&#128465; Yes, Delete</button>
      </div>
    </form>
  </div>
</div>
<div id="reject-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:200;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:14px;padding:28px 30px;max-width:440px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.2)">
    <h3 style="color:var(--err);margin-bottom:16px">❌ Reject WIM</h3>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reject">
      <input type="hidden" name="wim_id" id="reject-wim-id">
      <div class="form-group">
        <label>Reason for Rejection <span style="color:var(--err)">*</span></label>
        <textarea name="rejection_reason" rows="3" placeholder="State the reason for rejection..." required></textarea>
      </div>
      <div class="btn-group">
        <button type="submit" class="btn btn-secondary" style="background:var(--err);color:#fff">❌ Confirm Reject</button>
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('reject-modal').style.display='none'">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
function showIssueModal(id){document.getElementById("issue-wim-id").value=id;document.getElementById("issue-modal").style.display="flex";}
function showRejectModal(id){document.getElementById("reject-wim-id").value=id;document.getElementById("reject-modal").style.display="flex";}
function showApproveModal(id,num){document.getElementById("approve-wim-id").value=id;document.getElementById("approve-wim-num").textContent=num;document.getElementById("approve-modal").style.display="flex";}
function showDeleteModal(id,num){document.getElementById("delete-wim-id").value=id;document.getElementById("delete-wim-num").textContent=num;document.getElementById("delete-modal").style.display="flex";}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

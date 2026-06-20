<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/wim_material_estimate.php';
require_admin();

$pdo = get_db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'clear_one') {
            $id = intval($_POST['wim_id'] ?? 0);
            if ($id > 0) {
                $q = $pdo->prepare('SELECT wim_number, material_estimate_pdf FROM wim_memos WHERE id=?');
                $q->execute([$id]);
                $w = $q->fetch(PDO::FETCH_ASSOC);
                if ($w && !wim_material_exists($w['material_estimate_pdf'] ?? null)) {
                    $pdo->prepare('UPDATE wim_memos SET material_estimate_pdf=NULL WHERE id=?')->execute([$id]);
                    audit($pdo, 'wim_attachment_reference_cleared', 'wim', $w['wim_number'] ?? (string)$id, ['attachment_ref' => $w['material_estimate_pdf'] ?? ''], ['attachment_ref' => null]);
                    set_flash('success', 'Broken attachment reference cleared for WIM ' . ($w['wim_number'] ?? ('ID ' . $id)) . '.');
                } else {
                    set_flash('warn', 'Attachment is not broken for this WIM, so nothing was changed.');
                }
            }
        } elseif ($action === 'clear_all_broken') {
            $rows = $pdo->query("SELECT id, wim_number, material_estimate_pdf FROM wim_memos WHERE COALESCE(material_estimate_pdf,'') <> ''")->fetchAll(PDO::FETCH_ASSOC);
            $cleared = 0;
            foreach ($rows as $r) {
                if (!wim_material_exists($r['material_estimate_pdf'] ?? null)) {
                    $pdo->prepare('UPDATE wim_memos SET material_estimate_pdf=NULL WHERE id=?')->execute([(int)$r['id']]);
                    audit($pdo, 'wim_attachment_reference_cleared', 'wim', $r['wim_number'] ?? (string)$r['id'], ['attachment_ref' => $r['material_estimate_pdf'] ?? ''], ['attachment_ref' => null]);
                    $cleared++;
                }
            }
            set_flash('success', $cleared . ' broken attachment reference(s) cleared.');
        }
    } catch (PDOException $e) {
        $errors[] = 'Database error: ' . $e->getMessage();
    }
    if (empty($errors)) {
        header('Location: /jvvnl/admin/wim_attachment_repair.php');
        exit;
    }
}

$broken_rows = [];
$ok_rows = 0;
try {
    $rows = $pdo->query("SELECT id, wim_number, wim_date, office_name, work_name, wim_status, material_estimate_pdf FROM wim_memos WHERE COALESCE(material_estimate_pdf,'') <> '' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        if (wim_material_exists($r['material_estimate_pdf'] ?? null)) {
            $ok_rows++;
            continue;
        }
        $broken_rows[] = $r;
    }
} catch (PDOException $e) {
    $errors[] = 'WIM table not available. Run migrate_wim.php and migrate_wim_material_estimate.php.';
}

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div>
    <h1>🧰 WIM Attachment Repair</h1>
    <p>Find and clean WIM rows where PDF reference exists but file is missing.</p>
  </div>
  <div class="topbar-right">
    <a href="/jvvnl/wim_list.php" class="btn btn-secondary">← WIM Register</a>
  </div>
</div>

<?php foreach ($errors as $err): ?>
<div class="alert alert-err">⚠️ <?= e($err) ?></div>
<?php endforeach; ?>

<div class="stats-grid">
  <div class="stat-card" data-icon="📎">
    <div class="stat-label">Valid attachments</div>
    <div class="stat-value" style="color:var(--ok)"><?= (int)$ok_rows ?></div>
    <div class="stat-sub">File exists</div>
  </div>
  <div class="stat-card" data-icon="🧯">
    <div class="stat-label">Broken references</div>
    <div class="stat-value" style="color:var(--err)"><?= count($broken_rows) ?></div>
    <div class="stat-sub">Needs re-upload/cleanup</div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Broken attachment references</span>
    <?php if (!empty($broken_rows)): ?>
    <form method="POST" onsubmit="return confirm('Clear all broken attachment references?');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="clear_all_broken">
      <button type="submit" class="btn btn-secondary" style="background:#fef2f2;color:#991b1b;border-color:#fecaca">Clear all broken refs</button>
    </form>
    <?php endif; ?>
  </div>

  <?php if (empty($broken_rows)): ?>
  <div class="empty"><div class="e-icon">✅</div><p>No broken WIM attachment references found.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
      <tr>
        <th>WIM Number</th>
        <th>Date</th>
        <th>Office</th>
        <th>Work</th>
        <th>Status</th>
        <th>Stored Path</th>
        <th>Actions</th>
      </tr>
      </thead>
      <tbody>
      <?php foreach ($broken_rows as $r): ?>
      <tr>
        <td class="mono" style="font-size:11px"><?= e($r['wim_number']) ?></td>
        <td><?= fmt_date($r['wim_date']) ?></td>
        <td><?= e($r['office_name']) ?></td>
        <td style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?= e($r['work_name']) ?>"><?= e($r['work_name']) ?></td>
        <td><?= wim_status_badge($r['wim_status']) ?></td>
        <td class="mono" style="font-size:11px;color:#7f1d1d"><?= e($r['material_estimate_pdf']) ?></td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <a href="/jvvnl/edit_wim.php?id=<?= (int)$r['id'] ?>&attachment_only=1" class="btn-sm btn-sm-view">Re-upload</a>
            <a href="/jvvnl/print_wim.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn-sm btn-sm-print">Preview</a>
            <form method="POST" style="display:inline" onsubmit="return confirm('Clear broken attachment reference for <?= e($r['wim_number']) ?>?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="clear_one">
              <input type="hidden" name="wim_id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="btn-sm btn-sm-delete">Clear ref</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

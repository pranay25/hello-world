<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    $has_om_col = false;
    try { $pdo->query("SELECT is_om FROM subdivisions LIMIT 1"); $has_om_col = true; } catch (PDOException $e) {}

    if ($action === 'create') {
        $code  = strtoupper(trim($_POST['code'] ?? ''));
        $name  = trim($_POST['name'] ?? '');
        $type  = trim($_POST['type'] ?? 'Sub Division');
        $is_om = isset($_POST['is_om']) ? 1 : 0;
        if ($code && $name) {
            try {
                if ($has_om_col) {
                    $pdo->prepare("INSERT INTO subdivisions (code,name,type,is_om) VALUES (?,?,?,?)")
                        ->execute([$code, $name, $type, $is_om]);
                } else {
                    $pdo->prepare("INSERT INTO subdivisions (code,name,type) VALUES (?,?,?)")
                        ->execute([$code, $name, $type]);
                }
                set_flash('success', "Subdivision '$name' created.");
            } catch (PDOException $e) {
                set_flash('error', 'Code already exists: ' . $e->getMessage());
            }
        } else {
            set_flash('error', 'Code and name are required.');
        }
    }

    if ($action === 'delete') {
        $code = $_POST['code'] ?? '';
        $s = $pdo->prepare("SELECT COUNT(*) FROM cash_memos WHERE subdiv_code=?");
        $s->execute([$code]);
        if ($s->fetchColumn() > 0) {
            set_flash('error', 'Cannot delete — memos exist for this subdivision.');
        } else {
            $pdo->prepare("DELETE FROM subdivisions WHERE code=?")->execute([$code]);
            set_flash('success', 'Subdivision deleted.');
        }
    }

    if ($action === 'edit') {
        $code  = $_POST['code'] ?? '';
        $name  = trim($_POST['name'] ?? '');
        $type  = trim($_POST['type'] ?? '');
        $is_om = isset($_POST['is_om']) ? 1 : 0;
        if ($name) {
            if ($has_om_col) {
                $pdo->prepare("UPDATE subdivisions SET name=?,type=?,is_om=? WHERE code=?")
                    ->execute([$name, $type, $is_om, $code]);
            } else {
                $pdo->prepare("UPDATE subdivisions SET name=?,type=? WHERE code=?")
                    ->execute([$name, $type, $code]);
            }
            set_flash('success', 'Subdivision updated.');
        }
    }

    header('Location: /jvvnl/admin/subdivisions.php'); exit;
}

$has_om_col = false;
try { $pdo->query("SELECT is_om FROM subdivisions LIMIT 1"); $has_om_col = true; } catch (PDOException $e) {}
$order = $has_om_col ? "s.is_om DESC, s.name" : "s.name";

$subs  = $pdo->query("SELECT s.*,
    (SELECT COUNT(*) FROM cash_memos WHERE subdiv_code=s.code) as memo_count
    FROM subdivisions s ORDER BY $order")->fetchAll();
$types = ['Sub Division','Division','AO Office','Circle Office','Other'];
require_once __DIR__.'/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>🏢 Subdivision Management</h1><p>Add or remove office subdivisions</p></div>
</div>

<div class="grid-main">
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">All Subdivisions (<?= count($subs) ?>)</span></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Category</th><th>Memos</th><th>Actions</th></tr></thead>
          <tbody>
          <?php foreach ($subs as $s): ?>
          <tr>
            <td><span class="mono"><?= e($s['code']) ?></span></td>
            <td class="fw-bold"><?= e($s['name']) ?></td>
            <td class="text-sm"><?= e($s['type']) ?></td>
            <td>
              <?php $is_om_val = $s['is_om'] ?? 1; ?>
              <?php if ($is_om_val): ?>
                <span style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600">O&amp;M</span>
              <?php else: ?>
                <span style="background:#fdf4ff;color:#7e22ce;border:1px solid #e9d5ff;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600">Non-O&amp;M</span>
              <?php endif; ?>
            </td>
            <td class="text-center"><?= $s['memo_count'] ?></td>
            <td>
              <div style="display:flex;gap:6px">
                <button class="btn-sm btn-sm-view"
                  onclick="editSub('<?= e($s['code']) ?>','<?= e(addslashes($s['name'])) ?>','<?= e($s['type']) ?>',<?= ($s['is_om'] ?? 1) ? 1 : 0 ?>)">
                  ✏️ Edit
                </button>
                <?php if ($s['memo_count'] == 0): ?>
                <form method="POST" style="display:inline">
                  <input type="hidden" name="action" value="delete">
                  <?= csrf_field() ?>
                  <input type="hidden" name="code" value="<?= e($s['code']) ?>">
                  <button type="submit" class="btn-sm btn-sm-delete"
                    onclick="return confirm('Delete <?= e($s['name']) ?>?')">🗑️</button>
                </form>
                <?php else: ?>
                <span class="text-sm" style="color:var(--text3);font-size:11px">Has memos</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <!-- Create -->
    <div class="card">
      <div class="card-header"><span class="card-title">Add Subdivision</span></div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="create">
          <?= csrf_field() ?>
          <div class="form-group"><label>Code (e.g. JC)</label>
            <input name="code" placeholder="JC" maxlength="10" required style="text-transform:uppercase"></div>
          <div class="form-group"><label>Full Name</label>
            <input name="name" placeholder="AEN Jhalawar City" required></div>
          <div class="form-group"><label>Type</label>
            <select name="type">
              <?php foreach ($types as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
              <input type="checkbox" name="is_om" value="1" checked style="width:16px;height:16px">
              <span>O&amp;M Office <span style="color:var(--text3);font-size:12px;font-weight:400">(uncheck for Non-O&amp;M)</span></span>
            </label>
            <p class="text-sm mt-4" style="color:var(--text3)">
              O&amp;M offices share the circle O&amp;M budget pool.<br>
              Non-O&amp;M offices use their own separate budget heads.
            </p>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">+ Add Subdivision</button>
        </form>
      </div>
    </div>

    <!-- Edit -->
    <div class="card" id="edit-card" style="display:none">
      <div class="card-header"><span class="card-title">Edit Subdivision</span></div>
      <div class="card-body">
        <form method="POST" id="edit-form">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="code" id="edit-code">
          <?= csrf_field() ?>
          <div class="form-group"><label>Code</label>
            <input id="edit-code-display" readonly style="background:#f8faff;color:var(--text2)"></div>
          <div class="form-group"><label>Full Name</label>
            <input name="name" id="edit-name" required></div>
          <div class="form-group"><label>Type</label>
            <select name="type" id="edit-type">
              <?php foreach ($types as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
              <input type="checkbox" name="is_om" value="1" id="edit-is-om" style="width:16px;height:16px">
              <span>O&amp;M Office</span>
            </label>
          </div>
          <div class="btn-group">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <button type="button" class="btn btn-secondary"
              onclick="document.getElementById('edit-card').style.display='none'">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
function editSub(code, name, type, isOm) {
  document.getElementById('edit-card').style.display = 'block';
  document.getElementById('edit-code').value = code;
  document.getElementById('edit-code-display').value = code;
  document.getElementById('edit-name').value = name;
  document.getElementById('edit-is-om').checked = isOm === 1;
  const sel = document.getElementById('edit-type');
  for (let o of sel.options) { if (o.value === type) o.selected = true; }
  document.getElementById('edit-card').scrollIntoView({ behavior: 'smooth' });
}
</script>
<?php require_once __DIR__.'/../includes/footer.php'; ?>

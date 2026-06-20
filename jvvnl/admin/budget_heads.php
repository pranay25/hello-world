<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    // Detect column availability once for all POST actions
    $has_cat_col = false;
    try { $pdo->query("SELECT office_category FROM budget_heads LIMIT 1"); $has_cat_col = true; } catch (PDOException $e) {}

    if ($action === 'create') {
        $code     = trim($_POST['code'] ?? '');
        $name     = trim($_POST['name'] ?? '');
        $allotted = floatval(str_replace(',', '', $_POST['allotted'] ?? 0));
        $fy       = trim($_POST['financial_year'] ?? get_financial_year());
        $cat      = (($_POST['office_category'] ?? '') === 'non_om') ? 'non_om' : 'om';
        if ($code && $name && $allotted > 0) {
            try {
                if ($has_cat_col) {
                    $pdo->prepare("INSERT INTO budget_heads (code,name,allotted,financial_year,office_category) VALUES (?,?,?,?,?)")
                        ->execute([$code, $name, $allotted, $fy, $cat]);
                } else {
                    $pdo->prepare("INSERT INTO budget_heads (code,name,allotted,financial_year) VALUES (?,?,?,?)")
                        ->execute([$code, $name, $allotted, $fy]);
                }
                set_flash('success', "Budget head '$name' created.");
            } catch (PDOException $e) {
                set_flash('error', 'Code already exists.');
            }
        } else {
            set_flash('error', 'All fields required and allotment must be > 0.');
        }
    }

    if ($action === 'update') {
        $code     = $_POST['code'] ?? '';
        $name     = trim($_POST['name'] ?? '');
        $allotted = floatval(str_replace(',', '', $_POST['allotted'] ?? 0));
        $cat      = (($_POST['office_category'] ?? '') === 'non_om') ? 'non_om' : 'om';
        if ($name && $allotted > 0) {
            if ($has_cat_col) {
                $pdo->prepare("UPDATE budget_heads SET name=?,allotted=?,office_category=? WHERE code=?")
                    ->execute([$name, $allotted, $cat, $code]);
            } else {
                $pdo->prepare("UPDATE budget_heads SET name=?,allotted=? WHERE code=?")
                    ->execute([$name, $allotted, $code]);
            }
            set_flash('success', 'Budget head updated.');
        }
    }

    if ($action === 'delete') {
        $code = $_POST['code'] ?? '';
        $s = $pdo->prepare("SELECT COUNT(*) FROM cash_memos WHERE budget_head_code=?");
        $s->execute([$code]);
        if ($s->fetchColumn() > 0) {
            set_flash('error', 'Cannot delete — memos linked to this head.');
        } else {
            $pdo->prepare("DELETE FROM budget_heads WHERE code=?")->execute([$code]);
            set_flash('success', 'Budget head deleted.');
        }
    }

    header('Location: /jvvnl/admin/budget_heads.php'); exit;
}

// Detect if office_category column exists (added by migrate_nonom.php / migrate_nonom_db.php)
$has_cat = false;
try { $pdo->query("SELECT office_category FROM budget_heads LIMIT 1"); $has_cat = true; } catch (PDOException $e) {}
$order = $has_cat ? "bh.office_category, bh.name" : "bh.name";

$bhs = $pdo->query("SELECT bh.*,
    (SELECT COUNT(*) FROM cash_memos WHERE budget_head_code=bh.code) as memo_count,
    (SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE budget_head_code=bh.code AND memo_status='disbursed') as disbursed_total
    FROM budget_heads bh ORDER BY $order")->fetchAll();
$current_fy = get_financial_year();
require_once __DIR__.'/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>📑 Budget Heads Management</h1><p>Manage O&amp;M and Non-O&amp;M budget heads</p></div>
</div>

<!-- Tab filter — only shown when office_category column exists -->
<?php if ($has_cat): ?>
<div style="display:flex;gap:8px;margin-bottom:16px;padding:0 4px">
  <button class="btn btn-primary" id="tab-all"   onclick="filterTable('all')">All</button>
  <button class="btn btn-secondary" id="tab-om"  onclick="filterTable('om')">O&amp;M Only</button>
  <button class="btn btn-secondary" id="tab-nonom" onclick="filterTable('non_om')">Non-O&amp;M Only</button>
</div>
<?php endif; ?>

<div class="grid-main">
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">Budget Heads (<span id="bh-count"><?= count($bhs) ?></span>)</span></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Allotted</th><th>Disbursed</th><th>Balance</th><th>FY</th><th>Actions</th></tr></thead>
          <tbody>
          <?php foreach ($bhs as $bh):
            $balance = floatval($bh['allotted']) - floatval($bh['disbursed_total']);
            $pct = $bh['allotted'] > 0 ? round(($bh['disbursed_total'] / $bh['allotted']) * 100) : 0;
            $cat = $bh['office_category'] ?? 'om';
          ?>
          <tr data-cat="<?= e($cat) ?>">
            <td><span style="font-family:'Courier New',monospace;font-size:11px;background:#eff4ff;padding:2px 6px;border-radius:4px"><?= e($bh['code']) ?></span></td>
            <td style="max-width:160px">
              <div class="fw-bold" style="font-size:12px"><?= e($bh['name']) ?></div>
              <div class="bar-wrap" style="margin-top:5px;height:5px">
                <div class="bar <?= $pct>85?'bar-err':($pct>65?'bar-warn':'bar-ok') ?>" style="width:<?= $pct ?>%;height:5px"></div>
              </div>
            </td>
            <td>
              <?php if ($cat === 'om'): ?>
                <span style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600">O&amp;M</span>
              <?php else: ?>
                <span style="background:#fdf4ff;color:#7e22ce;border:1px solid #e9d5ff;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600">Non-O&amp;M</span>
              <?php endif; ?>
            </td>
            <td class="fw-bold"><?= fmt($bh['allotted']) ?></td>
            <td style="color:var(--warn)"><?= fmt($bh['disbursed_total']) ?></td>
            <td style="font-weight:700;color:<?= $balance < 0 ? 'var(--err)' : 'var(--ok)' ?>"><?= fmt($balance) ?></td>
            <td class="text-sm"><?= e($bh['financial_year']) ?></td>
            <td>
              <div style="display:flex;gap:5px">
                <button class="btn-sm btn-sm-view"
                  onclick="editBH('<?= e($bh['code']) ?>','<?= e(addslashes($bh['name'])) ?>','<?= e($bh['allotted']) ?>','<?= e($cat) ?>')">✏️</button>
                <?php if ($bh['memo_count'] == 0): ?>
                <form method="POST" style="display:inline">
                  <input type="hidden" name="action" value="delete">
                  <?= csrf_field() ?>
                  <input type="hidden" name="code" value="<?= e($bh['code']) ?>">
                  <button type="submit" class="btn-sm btn-sm-delete"
                    onclick="return confirm('Delete this budget head?')">🗑️</button>
                </form>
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
    <div class="card">
      <div class="card-header"><span class="card-title">Add Budget Head</span></div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="create">
          <?= csrf_field() ?>
          <div class="form-group"><label>Budget Head Code</label>
            <input name="code" placeholder="e.g. 2220-04-105-09-08" required style="font-family:'Courier New',monospace"></div>
          <div class="form-group"><label>Budget Head Name</label>
            <input name="name" placeholder="e.g. New Works" required></div>
          <div class="form-group"><label>Annual Allotment (₹)</label>
            <input name="allotted" type="number" step="0.01" min="1" placeholder="500000" required></div>
          <div class="form-group"><label>Financial Year</label>
            <input name="financial_year" value="<?= e($current_fy) ?>" placeholder="24-25" required></div>
          <div class="form-group"><label>Office Category</label>
            <select name="office_category">
              <option value="om">O&amp;M (Operations &amp; Maintenance)</option>
              <option value="non_om">Non-O&amp;M</option>
            </select>
            <p class="text-sm mt-4" style="color:var(--text3)">
              O&amp;M heads appear only in the O&amp;M cash memo form.<br>
              Non-O&amp;M heads appear only in the Non-O&amp;M memo form.
            </p>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">+ Add Budget Head</button>
        </form>
      </div>
    </div>

    <div class="card" id="edit-bh-card" style="display:none">
      <div class="card-header"><span class="card-title">Edit Budget Head</span></div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="update">
          <?= csrf_field() ?>
          <input type="hidden" name="code" id="edit-bh-code">
          <div class="form-group"><label>Code</label>
            <input id="edit-bh-code-d" readonly style="background:#f8faff;font-family:'Courier New',monospace"></div>
          <div class="form-group"><label>Name</label>
            <input name="name" id="edit-bh-name" required></div>
          <div class="form-group"><label>Allotment (₹)</label>
            <input name="allotted" id="edit-bh-allotted" type="number" step="0.01" required></div>
          <div class="form-group"><label>Office Category</label>
            <select name="office_category" id="edit-bh-cat">
              <option value="om">O&amp;M</option>
              <option value="non_om">Non-O&amp;M</option>
            </select>
          </div>
          <div class="btn-group">
            <button type="submit" class="btn btn-primary">Save</button>
            <button type="button" class="btn btn-secondary"
              onclick="document.getElementById('edit-bh-card').style.display='none'">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
function editBH(code, name, allotted, cat) {
  document.getElementById('edit-bh-card').style.display = 'block';
  document.getElementById('edit-bh-code').value    = code;
  document.getElementById('edit-bh-code-d').value  = code;
  document.getElementById('edit-bh-name').value    = name;
  document.getElementById('edit-bh-allotted').value = allotted;
  const sel = document.getElementById('edit-bh-cat');
  for (let o of sel.options) { if (o.value === cat) o.selected = true; }
  document.getElementById('edit-bh-card').scrollIntoView({ behavior: 'smooth' });
}

function filterTable(cat) {
  const rows = document.querySelectorAll('tbody tr[data-cat]');
  let visible = 0;
  rows.forEach(r => {
    const show = cat === 'all' || r.dataset.cat === cat;
    r.style.display = show ? '' : 'none';
    if (show) visible++;
  });
  document.getElementById('bh-count').textContent = visible;
  document.querySelectorAll('[id^=tab-]').forEach(b => b.className = 'btn btn-secondary');
  const active = { all: 'tab-all', om: 'tab-om', non_om: 'tab-nonom' }[cat];
  if (active) document.getElementById(active).className = 'btn btn-primary';
}
</script>
<?php require_once __DIR__.'/../includes/footer.php'; ?>

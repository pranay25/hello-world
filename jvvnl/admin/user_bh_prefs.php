<?php
/**
 * Admin: Manage per-user form preferences — budget heads and subdivisions.
 * Admin can see and override which items appear in each user's memo dropdowns.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pdo = get_db();

// Detect which tables exist
$bh_table_ok = false;
try { $pdo->query('SELECT 1 FROM user_budget_head_prefs LIMIT 1'); $bh_table_ok = true; } catch (PDOException $e) {}

$sub_table_ok = false;
try { $pdo->query('SELECT 1 FROM user_subdiv_prefs LIMIT 1'); $sub_table_ok = true; } catch (PDOException $e) {}

$form_table_ok = false;
try { $pdo->query('SELECT 1 FROM user_form_prefs LIMIT 1'); $form_table_ok = true; } catch (PDOException $e) {}

// ── Handle save: Budget Heads ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bh']) && $bh_table_ok) {
    verify_csrf_token();
    $target_uid = intval($_POST['target_user_id'] ?? 0);
    if (!$target_uid) { set_flash('error', 'Invalid user.'); header('Location: /jvvnl/admin/user_bh_prefs.php'); exit; }

    $selected  = is_array($_POST['budget_heads'] ?? null) ? $_POST['budget_heads'] : [];
    $all_codes = $pdo->query('SELECT code FROM budget_heads')->fetchAll(PDO::FETCH_COLUMN);
    $valid     = array_values(array_intersect($selected, $all_codes));

    $pdo->prepare('DELETE FROM user_budget_head_prefs WHERE user_id = ?')->execute([$target_uid]);
    if (!empty($valid)) {
        $ins = $pdo->prepare('INSERT INTO user_budget_head_prefs (user_id, budget_head_code) VALUES (?, ?)');
        foreach ($valid as $c) { $ins->execute([$target_uid, $c]); }
    }
    $uname = (string)($pdo->prepare('SELECT name FROM users WHERE id=?')->execute([$target_uid]) ? $target_uid : $target_uid);
    $uq = $pdo->prepare('SELECT name FROM users WHERE id=?'); $uq->execute([$target_uid]); $uname = (string)($uq->fetchColumn() ?: $target_uid);
    audit($pdo, 'admin_bh_prefs_set', 'user', (string)$target_uid, null, ['for' => $uname, 'count' => count($valid)]);
    set_flash('success', empty($valid) ? "BH prefs cleared for $uname — all heads shown." : count($valid)." budget head(s) saved for $uname.");
    header('Location: /jvvnl/admin/user_bh_prefs.php?uid='.$target_uid.'&tab=bh'); exit;
}

// ── Handle save: Subdivisions ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sub']) && $sub_table_ok) {
    verify_csrf_token();
    $target_uid = intval($_POST['target_user_id'] ?? 0);
    if (!$target_uid) { set_flash('error', 'Invalid user.'); header('Location: /jvvnl/admin/user_bh_prefs.php'); exit; }

    $selected  = is_array($_POST['subdivisions'] ?? null) ? $_POST['subdivisions'] : [];
    $all_codes = $pdo->query('SELECT code FROM subdivisions')->fetchAll(PDO::FETCH_COLUMN);
    $valid     = array_values(array_intersect($selected, $all_codes));

    $pdo->prepare('DELETE FROM user_subdiv_prefs WHERE user_id = ?')->execute([$target_uid]);
    if (!empty($valid)) {
        $ins = $pdo->prepare('INSERT INTO user_subdiv_prefs (user_id, subdiv_code) VALUES (?, ?)');
        foreach ($valid as $c) { $ins->execute([$target_uid, $c]); }
    }
    $uq = $pdo->prepare('SELECT name FROM users WHERE id=?'); $uq->execute([$target_uid]); $uname = (string)($uq->fetchColumn() ?: $target_uid);
    audit($pdo, 'admin_subdiv_prefs_set', 'user', (string)$target_uid, null, ['for' => $uname, 'count' => count($valid)]);
    set_flash('success', empty($valid) ? "Subdiv prefs cleared for $uname — all shown." : count($valid)." subdivision(s) saved for $uname.");
    header('Location: /jvvnl/admin/user_bh_prefs.php?uid='.$target_uid.'&tab=sub'); exit;
}

// ── Handle save: Form Preferences ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_forms']) && $form_table_ok) {
    verify_csrf_token();
    $target_uid = intval($_POST['target_user_id'] ?? 0);
    if (!$target_uid) { set_flash('error', 'Invalid user.'); header('Location: /jvvnl/admin/user_bh_prefs.php'); exit; }

    $all_form_ids = [];
    foreach (get_all_forms() as $group => $forms) {
        foreach ($forms as $f) { $all_form_ids[] = $f[0]; }
    }
    $selected = is_array($_POST['forms'] ?? null) ? $_POST['forms'] : [];
    $valid    = array_values(array_intersect($selected, $all_form_ids));

    $pdo->prepare('DELETE FROM user_form_prefs WHERE user_id = ?')->execute([$target_uid]);
    if (!empty($valid)) {
        $ins = $pdo->prepare('INSERT INTO user_form_prefs (user_id, form_id) VALUES (?, ?)');
        foreach ($valid as $fid) { $ins->execute([$target_uid, $fid]); }
    }
    $uq = $pdo->prepare('SELECT name FROM users WHERE id=?'); $uq->execute([$target_uid]);
    $uname = (string)($uq->fetchColumn() ?: $target_uid);
    audit($pdo, 'admin_form_prefs_set', 'user', (string)$target_uid, null, ['for' => $uname, 'forms' => $valid]);
    set_flash('success', empty($valid) ? "Form prefs cleared for $uname — all forms shown." : count($valid)." form(s) saved for $uname.");
    header('Location: /jvvnl/admin/user_bh_prefs.php?uid='.$target_uid.'&tab=forms'); exit;
}

// ── Load data ────────────────────────────────────────────────────────────────
// Users who use memo forms (exclude CASHIER, SE)
$users = $pdo->query(
    "SELECT id, name, username, role, designation FROM users
     WHERE active=1 AND role NOT IN ('CASHIER','SE') ORDER BY role, name"
)->fetchAll();

$all_bhs  = $pdo->query('SELECT * FROM budget_heads ORDER BY name')->fetchAll();
$all_subs = $pdo->query('SELECT * FROM subdivisions ORDER BY name')->fetchAll();

// Selected user
$sel_uid  = intval($_GET['uid'] ?? ($users[0]['id'] ?? 0));
$sel_user = null;
foreach ($users as $u) { if ((int)$u['id'] === $sel_uid) { $sel_user = $u; break; } }

$sel_bh_codes = [];
if ($bh_table_ok && $sel_uid) {
    $s = $pdo->prepare('SELECT budget_head_code FROM user_budget_head_prefs WHERE user_id=?');
    $s->execute([$sel_uid]);
    $sel_bh_codes = $s->fetchAll(PDO::FETCH_COLUMN);
}
$sel_bh_set = array_flip($sel_bh_codes);

$sel_sub_codes = [];
if ($sub_table_ok && $sel_uid) {
    $s = $pdo->prepare('SELECT subdiv_code FROM user_subdiv_prefs WHERE user_id=?');
    $s->execute([$sel_uid]);
    $sel_sub_codes = $s->fetchAll(PDO::FETCH_COLUMN);
}
$sel_sub_set = array_flip($sel_sub_codes);

$sel_form_ids = [];
if ($form_table_ok && $sel_uid) {
    $sel_form_ids = get_user_form_prefs($pdo, $sel_uid);
}
$sel_form_set = array_flip($sel_form_ids);

// Per-user summary counts
$bh_counts   = [];
$sub_counts  = [];
$form_counts = [];
if ($bh_table_ok) {
    foreach ($pdo->query('SELECT user_id, COUNT(*) as c FROM user_budget_head_prefs GROUP BY user_id')->fetchAll() as $r) {
        $bh_counts[(int)$r['user_id']] = (int)$r['c'];
    }
}
if ($sub_table_ok) {
    foreach ($pdo->query('SELECT user_id, COUNT(*) as c FROM user_subdiv_prefs GROUP BY user_id')->fetchAll() as $r) {
        $sub_counts[(int)$r['user_id']] = (int)$r['c'];
    }
}
if ($form_table_ok) {
    foreach ($pdo->query('SELECT user_id, COUNT(*) as c FROM user_form_prefs GROUP BY user_id')->fetchAll() as $r) {
        $form_counts[(int)$r['user_id']] = (int)$r['c'];
    }
}

$active_tab = $_GET['tab'] ?? 'bh';

// Type badge colors for subdivisions
$type_colors = [
    'Sub Division'  => ['#eff6ff','#1d4ed8'],
    'Division'      => ['#f0fdf4','#166534'],
    'AO Office'     => ['#fffbeb','#92400e'],
    'Circle Office' => ['#fdf4ff','#7e22ce'],
    'Other'         => ['#f8fafc','#475569'],
];

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>

<div class="topbar">
  <div>
    <h1>⚙️ User Form Preferences</h1>
    <p>Set which budget heads and subdivisions each user sees in their memo form dropdowns</p>
  </div>
</div>

<!-- Migration notices -->
<?php if (!$bh_table_ok || !$sub_table_ok): ?>
<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:14px 18px;font-size:13px;color:#b91c1c;margin-bottom:16px;max-width:760px">
  <?php if (!$bh_table_ok): ?>
  <div>⚠️ Budget head prefs table missing — run <a href="/jvvnl/migrate_user_bh_prefs.php" style="color:#2563eb"><code>migrate_user_bh_prefs.php</code></a> once.</div>
  <?php endif; ?>
  <?php if (!$sub_table_ok): ?>
  <div style="margin-top:4px">⚠️ Subdivision prefs table missing — run <a href="/jvvnl/migrate_user_subdiv_prefs.php" style="color:#2563eb"><code>migrate_user_subdiv_prefs.php</code></a> once.</div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid-main">

  <!-- Left: User list -->
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">Users</span></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Name</th><th>Role</th><th>BH</th><th>Sub</th><th>Forms</th></tr></thead>
          <tbody>
          <?php foreach ($users as $u):
            $bc = $bh_counts[(int)$u['id']]  ?? 0;
            $sc = $sub_counts[(int)$u['id']] ?? 0;
            $is_sel = (int)$u['id'] === $sel_uid; ?>
          <tr style="cursor:pointer;<?= $is_sel ? 'background:#eff6ff' : '' ?>"
              onclick="window.location='/jvvnl/admin/user_bh_prefs.php?uid=<?= (int)$u['id'] ?>&tab=<?= e($active_tab) ?>'">
            <td>
              <div style="font-weight:600;font-size:13px"><?= e($u['name']) ?></div>
              <div style="font-size:10px;color:#64748b"><?= e($u['username']) ?></div>
            </td>
            <td><span style="background:#f0f4ff;color:#1a3560;padding:2px 8px;border-radius:12px;font-size:11px"><?= e($u['role']) ?></span></td>
            <td><?= $bc > 0 ? "<span style='background:#eff6ff;color:#1d4ed8;padding:2px 7px;border-radius:10px;font-size:11px'>$bc</span>" : "<span style='color:#94a3b8;font-size:11px'>all</span>" ?></td>
            <td><?= $sc > 0 ? "<span style='background:#f0fdf4;color:#166534;padding:2px 7px;border-radius:10px;font-size:11px'>$sc</span>" : "<span style='color:#94a3b8;font-size:11px'>all</span>" ?></td>
            <?php $fc = $form_counts[(int)$u['id']] ?? 0; ?>
            <td><?= $fc > 0 ? "<span style='background:#fdf4ff;color:#7e22ce;padding:2px 7px;border-radius:10px;font-size:11px'>$fc</span>" : "<span style='color:#94a3b8;font-size:11px'>all</span>" ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Right: Preferences for selected user -->
  <div>
    <?php if ($sel_user): ?>

    <!-- Tab strip -->
    <div style="display:flex;gap:0;border-bottom:2px solid #e2e8f0;margin-bottom:16px">
      <a href="?uid=<?= $sel_uid ?>&tab=bh"
         style="padding:9px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $active_tab==='bh'?'#2563eb':'transparent' ?>;color:<?= $active_tab==='bh'?'#2563eb':'#64748b' ?>;margin-bottom:-2px">
        📑 Budget Heads
        <?php if (!empty($sel_bh_codes)): ?>
        <span style="background:#2563eb;color:#fff;border-radius:10px;padding:1px 7px;font-size:10px;margin-left:4px"><?= count($sel_bh_codes) ?></span>
        <?php endif; ?>
      </a>
      <a href="?uid=<?= $sel_uid ?>&tab=sub"
         style="padding:9px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $active_tab==='sub'?'#2563eb':'transparent' ?>;color:<?= $active_tab==='sub'?'#2563eb':'#64748b' ?>;margin-bottom:-2px">
        🏢 Subdivisions
        <?php if (!empty($sel_sub_codes)): ?>
        <span style="background:#2563eb;color:#fff;border-radius:10px;padding:1px 7px;font-size:10px;margin-left:4px"><?= count($sel_sub_codes) ?></span>
        <?php endif; ?>
      </a>
      <a href="?uid=<?= $sel_uid ?>&tab=forms"
         style="padding:9px 20px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $active_tab==='forms'?'#7c3aed':'transparent' ?>;color:<?= $active_tab==='forms'?'#7c3aed':'#64748b' ?>;margin-bottom:-2px">
        📋 Form Access
        <?php if (!empty($sel_form_ids)): ?>
        <span style="background:#7c3aed;color:#fff;border-radius:10px;padding:1px 7px;font-size:10px;margin-left:4px"><?= count($sel_form_ids) ?></span>
        <?php endif; ?>
      </a>
    </div>

    <?php if ($active_tab === 'bh'): ?>
    <!-- Budget Heads tab -->
    <?php if (!$bh_table_ok): ?>
    <div class="card"><div class="card-body" style="color:#b91c1c;font-size:13px">Run <code>migrate_user_bh_prefs.php</code> first.</div></div>
    <?php else: ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title">
          Budget Heads for <strong><?= e($sel_user['name']) ?></strong>
          <span style="background:#f0f4ff;color:#1a3560;padding:2px 8px;border-radius:12px;font-size:11px;margin-left:5px"><?= e($sel_user['role']) ?></span>
        </span>
      </div>
      <div class="card-body">
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px 14px;font-size:12px;color:#92400e;margin-bottom:14px">
          Ticked heads appear in this user's dropdowns. Un-tick all to show every head (default).
        </div>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="target_user_id" value="<?= $sel_uid ?>">
          <div style="display:flex;gap:8px;margin-bottom:12px">
            <button type="button" onclick="setAll('budget_heads',true)"  class="btn btn-secondary" style="font-size:12px;padding:5px 12px">✅ All</button>
            <button type="button" onclick="setAll('budget_heads',false)" class="btn btn-secondary" style="font-size:12px;padding:5px 12px">⬜ None</button>
          </div>
          <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:16px">
            <?php foreach ($all_bhs as $bh):
              $chk = isset($sel_bh_set[$bh['code']]); ?>
            <label class="pref-label" style="display:flex;align-items:flex-start;gap:10px;padding:9px 12px;border:1.5px solid <?= $chk?'#93c5fd':'#e2e8f0' ?>;border-radius:8px;cursor:pointer;background:<?= $chk?'#eff6ff':'#fafbff' ?>">
              <input type="checkbox" name="budget_heads[]" value="<?= e($bh['code']) ?>"
                <?= $chk ? 'checked' : '' ?> class="pref-cb" onchange="toggleLabel(this)"
                style="margin-top:2px;width:15px;height:15px;accent-color:#2563eb;flex-shrink:0">
              <div>
                <div style="font-weight:600;font-size:13px;color:#0f2344"><?= e($bh['name']) ?></div>
                <div style="font-family:'Courier New',monospace;font-size:10px;color:#64748b;margin-top:2px"><?= e($bh['code']) ?></div>
              </div>
            </label>
            <?php endforeach; ?>
          </div>
          <button type="submit" name="save_bh" class="btn btn-primary">💾 Save BH Preferences</button>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <?php elseif ($active_tab === 'sub'): ?>
    <!-- Subdivisions tab -->
    <?php if (!$sub_table_ok): ?>
    <div class="card"><div class="card-body" style="color:#b91c1c;font-size:13px">Run <code>migrate_user_subdiv_prefs.php</code> first.</div></div>
    <?php else: ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title">
          Subdivisions for <strong><?= e($sel_user['name']) ?></strong>
          <span style="background:#f0f4ff;color:#1a3560;padding:2px 8px;border-radius:12px;font-size:11px;margin-left:5px"><?= e($sel_user['role']) ?></span>
        </span>
      </div>
      <div class="card-body">
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px 14px;font-size:12px;color:#92400e;margin-bottom:14px">
          Ticked subdivisions appear in this user's office dropdown. Un-tick all to show every subdivision (default).
        </div>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="target_user_id" value="<?= $sel_uid ?>">
          <div style="display:flex;gap:8px;margin-bottom:12px">
            <button type="button" onclick="setAll('subdivisions',true)"  class="btn btn-secondary" style="font-size:12px;padding:5px 12px">✅ All</button>
            <button type="button" onclick="setAll('subdivisions',false)" class="btn btn-secondary" style="font-size:12px;padding:5px 12px">⬜ None</button>
          </div>
          <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:16px">
            <?php foreach ($all_subs as $sub):
              $chk = isset($sel_sub_set[$sub['code']]);
              $tc  = $type_colors[$sub['type']] ?? ['#f8fafc','#475569']; ?>
            <label class="pref-label" style="display:flex;align-items:flex-start;gap:10px;padding:9px 12px;border:1.5px solid <?= $chk?'#93c5fd':'#e2e8f0' ?>;border-radius:8px;cursor:pointer;background:<?= $chk?'#eff6ff':'#fafbff' ?>">
              <input type="checkbox" name="subdivisions[]" value="<?= e($sub['code']) ?>"
                <?= $chk ? 'checked' : '' ?> class="pref-cb" onchange="toggleLabel(this)"
                style="margin-top:2px;width:15px;height:15px;accent-color:#2563eb;flex-shrink:0">
              <div>
                <div style="font-weight:600;font-size:13px;color:#0f2344"><?= e($sub['name']) ?></div>
                <div style="display:flex;align-items:center;gap:6px;margin-top:3px">
                  <span style="font-family:'Courier New',monospace;font-size:10px;color:#64748b"><?= e($sub['code']) ?></span>
                  <span style="background:<?= $tc[0] ?>;color:<?= $tc[1] ?>;padding:1px 7px;border-radius:10px;font-size:10px;font-weight:600"><?= e($sub['type']) ?></span>
                </div>
              </div>
            </label>
            <?php endforeach; ?>
          </div>
          <button type="submit" name="save_sub" class="btn btn-primary">💾 Save Subdivision Preferences</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <?php elseif ($active_tab === 'forms'): ?>
    <!-- Form Access tab -->
    <?php if (!$form_table_ok): ?>
    <div class="card"><div class="card-body" style="color:#b91c1c;font-size:13px">
      Run the migration SQL to create the <code>user_form_prefs</code> table first.
    </div></div>
    <?php else: ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title">
          Form Access for <strong><?= e($sel_user['name']) ?></strong>
          <span style="background:#fdf4ff;color:#7e22ce;padding:2px 8px;border-radius:12px;font-size:11px;margin-left:5px"><?= e($sel_user['role']) ?></span>
        </span>
      </div>
      <div class="card-body">
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px 14px;font-size:12px;color:#92400e;margin-bottom:14px">
          Tick the forms this user can access. <strong>Untick all to show all forms</strong> (default).
          This controls which items appear in their sidebar navigation.
        </div>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="target_user_id" value="<?= $sel_uid ?>">
          <div style="display:flex;gap:8px;margin-bottom:16px">
            <button type="button" onclick="setAll('forms',true)"  class="btn btn-secondary" style="font-size:12px;padding:5px 12px">✅ All</button>
            <button type="button" onclick="setAll('forms',false)" class="btn btn-secondary" style="font-size:12px;padding:5px 12px">⬜ None</button>
          </div>
          <?php foreach (get_all_forms() as $group => $forms): ?>
          <div style="margin-bottom:16px">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#64748b;margin-bottom:8px;padding-bottom:4px;border-bottom:1px solid #e2e8f0">
              <?= e($group) ?>
            </div>
            <div style="display:flex;flex-direction:column;gap:6px">
              <?php foreach ($forms as [$fid, $flabel, $fdesc]):
                $chk = empty($sel_form_ids) ? true : isset($sel_form_set[$fid]); ?>
              <label class="pref-label" style="display:flex;align-items:flex-start;gap:10px;padding:9px 12px;border:1.5px solid <?= $chk?'#c4b5fd':'#e2e8f0' ?>;border-radius:8px;cursor:pointer;background:<?= $chk?'#fdf4ff':'#fafbff' ?>">
                <input type="checkbox" name="forms[]" value="<?= e($fid) ?>"
                  <?= $chk ? 'checked' : '' ?> class="pref-cb" onchange="toggleLabel(this)"
                  style="margin-top:2px;width:15px;height:15px;accent-color:#7c3aed;flex-shrink:0">
                <div>
                  <div style="font-weight:600;font-size:13px;color:#0f2344"><?= e($flabel) ?></div>
                  <div style="font-size:11px;color:#64748b;margin-top:2px"><?= e($fdesc) ?></div>
                  <div style="font-family:'Courier New',monospace;font-size:10px;color:#94a3b8;margin-top:2px"><?= e($fid) ?></div>
                </div>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endforeach; ?>
          <button type="submit" name="save_forms" class="btn btn-primary" style="background:#7c3aed;border-color:#7c3aed">
            💾 Save Form Access Preferences
          </button>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>

    <?php else: ?>
    <div class="card">
      <div class="card-body" style="color:#64748b;font-size:13px">Select a user from the list to manage their preferences.</div>
    </div>
    <?php endif; ?>
  </div>

</div>

<script>
function toggleLabel(cb) {
  const lbl = cb.closest('label');
  if (!lbl) return;
  lbl.style.borderColor = cb.checked ? '#93c5fd' : '#e2e8f0';
  lbl.style.background  = cb.checked ? '#eff6ff' : '#fafbff';
}
function setAll(name, state) {
  document.querySelectorAll('input[name="' + name + '[]"]').forEach(cb => {
    cb.checked = state;
    toggleLabel(cb);
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

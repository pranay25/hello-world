<?php
/**
 * My Form Preferences — users choose which budget heads and subdivisions appear
 * in their memo form dropdowns (Cash Memo, WIM, Contractor Payment).
 * If nothing is selected for a section, all items are shown (default/safe behaviour).
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (is_cashier()) { header('Location: /jvvnl/cashier.php');     exit; }
if (is_se())      { header('Location: /jvvnl/se_dashboard.php'); exit; }

$pdo     = get_db();
$user_id = (int)($_SESSION['user_id'] ?? 0);

// Detect which tables exist
$bh_table_ok = false;
try { $pdo->query('SELECT 1 FROM user_budget_head_prefs LIMIT 1'); $bh_table_ok = true; } catch (PDOException $e) {}

$sub_table_ok = false;
try { $pdo->query('SELECT 1 FROM user_subdiv_prefs LIMIT 1'); $sub_table_ok = true; } catch (PDOException $e) {}

// ── Handle save: Budget Heads ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bh']) && $bh_table_ok) {
    verify_csrf_token();
    $selected  = is_array($_POST['budget_heads'] ?? null) ? $_POST['budget_heads'] : [];
    $all_codes = $pdo->query('SELECT code FROM budget_heads')->fetchAll(PDO::FETCH_COLUMN);
    $valid     = array_values(array_intersect($selected, $all_codes));

    $pdo->prepare('DELETE FROM user_budget_head_prefs WHERE user_id = ?')->execute([$user_id]);
    if (!empty($valid)) {
        $ins = $pdo->prepare('INSERT INTO user_budget_head_prefs (user_id, budget_head_code) VALUES (?, ?)');
        foreach ($valid as $c) { $ins->execute([$user_id, $c]); }
    }
    audit($pdo, 'bh_prefs_updated', 'user', (string)$user_id, null, ['count' => count($valid)]);
    set_flash(empty($valid) ? 'warning' : 'success',
        empty($valid) ? 'Budget head preferences cleared — all heads will be shown.' : count($valid) . ' budget head(s) saved.');
    header('Location: /jvvnl/my_preferences.php?tab=bh'); exit;
}

// ── Handle save: Subdivisions ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sub']) && $sub_table_ok) {
    verify_csrf_token();
    $selected  = is_array($_POST['subdivisions'] ?? null) ? $_POST['subdivisions'] : [];
    $all_codes = $pdo->query('SELECT code FROM subdivisions')->fetchAll(PDO::FETCH_COLUMN);
    $valid     = array_values(array_intersect($selected, $all_codes));

    $pdo->prepare('DELETE FROM user_subdiv_prefs WHERE user_id = ?')->execute([$user_id]);
    if (!empty($valid)) {
        $ins = $pdo->prepare('INSERT INTO user_subdiv_prefs (user_id, subdiv_code) VALUES (?, ?)');
        foreach ($valid as $c) { $ins->execute([$user_id, $c]); }
    }
    audit($pdo, 'subdiv_prefs_updated', 'user', (string)$user_id, null, ['count' => count($valid)]);
    set_flash(empty($valid) ? 'warning' : 'success',
        empty($valid) ? 'Subdivision preferences cleared — all subdivisions will be shown.' : count($valid) . ' subdivision(s) saved.');
    header('Location: /jvvnl/my_preferences.php?tab=sub'); exit;
}

// ── Load data ────────────────────────────────────────────────────────────────
$all_bhs  = $pdo->query('SELECT * FROM budget_heads ORDER BY name')->fetchAll();
$all_subs = $pdo->query('SELECT * FROM subdivisions ORDER BY name')->fetchAll();

$my_bh_codes = [];
if ($bh_table_ok) {
    $s = $pdo->prepare('SELECT budget_head_code FROM user_budget_head_prefs WHERE user_id = ?');
    $s->execute([$user_id]);
    $my_bh_codes = $s->fetchAll(PDO::FETCH_COLUMN);
}
$my_bh_set = array_flip($my_bh_codes);

$my_sub_codes = [];
if ($sub_table_ok) {
    $s = $pdo->prepare('SELECT subdiv_code FROM user_subdiv_prefs WHERE user_id = ?');
    $s->execute([$user_id]);
    $my_sub_codes = $s->fetchAll(PDO::FETCH_COLUMN);
}
$my_sub_set = array_flip($my_sub_codes);

$active_tab = $_GET['tab'] ?? 'bh';

require_once __DIR__ . '/includes/header.php';
show_flash();

// Type badge colors
$type_colors = [
    'Sub Division'  => ['#eff6ff','#1d4ed8'],
    'Division'      => ['#f0fdf4','#166534'],
    'AO Office'     => ['#fffbeb','#92400e'],
    'Circle Office' => ['#fdf4ff','#7e22ce'],
    'Other'         => ['#f8fafc','#475569'],
];
?>

<div class="topbar">
  <div>
    <h1>⚙️ My Form Preferences</h1>
    <p>Personalise the dropdown options shown when you create memos</p>
  </div>
</div>

<!-- Tab strip -->
<div style="display:flex;gap:0;border-bottom:2px solid #e2e8f0;margin-bottom:20px;max-width:900px">
  <a href="?tab=bh"
     style="padding:10px 24px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $active_tab==='bh' ? '#2563eb' : 'transparent' ?>;color:<?= $active_tab==='bh' ? '#2563eb' : '#64748b' ?>;margin-bottom:-2px">
    📑 Budget Heads
    <?php if (!empty($my_bh_codes)): ?>
    <span style="background:#2563eb;color:#fff;border-radius:10px;padding:1px 7px;font-size:10px;margin-left:4px"><?= count($my_bh_codes) ?></span>
    <?php endif; ?>
  </a>
  <a href="?tab=sub"
     style="padding:10px 24px;font-size:13px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $active_tab==='sub' ? '#2563eb' : 'transparent' ?>;color:<?= $active_tab==='sub' ? '#2563eb' : '#64748b' ?>;margin-bottom:-2px">
    🏢 Subdivisions
    <?php if (!empty($my_sub_codes)): ?>
    <span style="background:#2563eb;color:#fff;border-radius:10px;padding:1px 7px;font-size:10px;margin-left:4px"><?= count($my_sub_codes) ?></span>
    <?php endif; ?>
  </a>
</div>

<?php if ($active_tab === 'bh'): ?>
<!-- ══════════════ BUDGET HEADS TAB ══════════════ -->
<?php if (!$bh_table_ok): ?>
<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:18px 22px;color:#b91c1c;font-size:13px;max-width:700px">
  <strong>Migration not run.</strong> Ask admin to open
  <code>/jvvnl/migrate_user_bh_prefs.php</code> once, then delete it.
</div>
<?php else: ?>
<div class="grid-main">
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">
          Select Your Budget Heads
          <span style="margin-left:8px;background:<?= empty($my_bh_codes)?'#f0fdf4':'#eff6ff' ?>;color:<?= empty($my_bh_codes)?'#166534':'#1d4ed8' ?>;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600">
            <?= empty($my_bh_codes) ? 'All heads shown' : count($my_bh_codes).' selected' ?>
          </span>
        </span>
      </div>
      <div class="card-body">
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 14px;font-size:12px;color:#92400e;margin-bottom:18px">
          <strong>How it works:</strong> Tick the budget heads you work with.
          Only those will appear in the dropdowns of <strong>Memo for Payment</strong>, <strong>WIM</strong>, and <strong>Contractor Payment</strong> forms.
          Leaving everything un-ticked shows <strong>all heads</strong>.
        </div>
        <form method="POST">
          <?= csrf_field() ?>
          <div style="display:flex;gap:8px;margin-bottom:14px">
            <button type="button" onclick="setAll('budget_heads',true)"  class="btn btn-secondary" style="font-size:12px;padding:6px 14px">✅ Select All</button>
            <button type="button" onclick="setAll('budget_heads',false)" class="btn btn-secondary" style="font-size:12px;padding:6px 14px">⬜ Clear All</button>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:10px;margin-bottom:20px">
            <?php foreach ($all_bhs as $bh):
              $chk = isset($my_bh_set[$bh['code']]); ?>
            <label class="pref-label" style="display:flex;align-items:flex-start;gap:10px;padding:10px 14px;border:1.5px solid <?= $chk?'#93c5fd':'#e2e8f0' ?>;border-radius:8px;cursor:pointer;background:<?= $chk?'#eff6ff':'#fafbff' ?>">
              <input type="checkbox" name="budget_heads[]" value="<?= e($bh['code']) ?>"
                <?= $chk ? 'checked' : '' ?> class="pref-cb"
                onchange="toggleLabel(this)"
                style="margin-top:2px;width:15px;height:15px;accent-color:#2563eb;flex-shrink:0">
              <div>
                <div style="font-weight:600;font-size:13px;color:#0f2344"><?= e($bh['name']) ?></div>
                <div style="font-family:'Courier New',monospace;font-size:10px;color:#64748b;margin-top:2px"><?= e($bh['code']) ?></div>
              </div>
            </label>
            <?php endforeach; ?>
            <?php if (empty($all_bhs)): ?>
            <p style="color:#64748b;font-size:13px">No budget heads found. Ask admin to add budget heads first.</p>
            <?php endif; ?>
          </div>
          <button type="submit" name="save_bh" class="btn btn-primary">💾 Save Budget Head Preferences</button>
        </form>
      </div>
    </div>
  </div>
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">ℹ️ About Budget Head Preferences</span></div>
      <div class="card-body" style="font-size:13px;color:var(--text2);line-height:1.8">
        <p><strong>Affects:</strong> Only you — other users keep their own settings.</p>
        <p><strong>Applied on:</strong> New Memo for Payment · New WIM · Contractor Payment</p>
        <p><strong>Default:</strong> Nothing ticked = all budget heads shown.</p>
        <p><strong>Tip:</strong> Select only the 2–3 heads you use regularly to avoid clutter.</p>
      </div>
    </div>
    <?php if (!empty($my_bh_codes)): ?>
    <div class="card" style="margin-top:16px">
      <div class="card-header"><span class="card-title">Your Active Selection</span></div>
      <div class="card-body">
        <?php foreach (array_filter($all_bhs, fn($b) => isset($my_bh_set[$b['code']])) as $bh): ?>
        <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #f1f5f9">
          <span style="width:8px;height:8px;background:#2563eb;border-radius:50%;flex-shrink:0;display:inline-block"></span>
          <div>
            <div style="font-size:13px;font-weight:600"><?= e($bh['name']) ?></div>
            <div style="font-family:monospace;font-size:10px;color:#64748b"><?= e($bh['code']) ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php elseif ($active_tab === 'sub'): ?>
<!-- ══════════════ SUBDIVISIONS TAB ══════════════ -->
<?php if (!$sub_table_ok): ?>
<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:18px 22px;color:#b91c1c;font-size:13px;max-width:700px">
  <strong>Migration not run.</strong> Ask admin to open
  <code>/jvvnl/migrate_user_subdiv_prefs.php</code> once, then delete it.
</div>
<?php else: ?>
<div class="grid-main">
  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">
          Select Your Subdivisions
          <span style="margin-left:8px;background:<?= empty($my_sub_codes)?'#f0fdf4':'#eff6ff' ?>;color:<?= empty($my_sub_codes)?'#166534':'#1d4ed8' ?>;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600">
            <?= empty($my_sub_codes) ? 'All subdivisions shown' : count($my_sub_codes).' selected' ?>
          </span>
        </span>
      </div>
      <div class="card-body">
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 14px;font-size:12px;color:#92400e;margin-bottom:18px">
          <strong>How it works:</strong> Tick the offices/subdivisions you work with.
          Only those will appear in the <strong>Office/Subdivision</strong> dropdown on all memo forms.
          Leaving everything un-ticked shows <strong>all subdivisions</strong>.
        </div>
        <form method="POST">
          <?= csrf_field() ?>
          <div style="display:flex;gap:8px;margin-bottom:14px">
            <button type="button" onclick="setAll('subdivisions',true)"  class="btn btn-secondary" style="font-size:12px;padding:6px 14px">✅ Select All</button>
            <button type="button" onclick="setAll('subdivisions',false)" class="btn btn-secondary" style="font-size:12px;padding:6px 14px">⬜ Clear All</button>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:10px;margin-bottom:20px">
            <?php foreach ($all_subs as $sub):
              $chk = isset($my_sub_set[$sub['code']]);
              $tc  = $type_colors[$sub['type']] ?? ['#f8fafc','#475569']; ?>
            <label class="pref-label" style="display:flex;align-items:flex-start;gap:10px;padding:10px 14px;border:1.5px solid <?= $chk?'#93c5fd':'#e2e8f0' ?>;border-radius:8px;cursor:pointer;background:<?= $chk?'#eff6ff':'#fafbff' ?>">
              <input type="checkbox" name="subdivisions[]" value="<?= e($sub['code']) ?>"
                <?= $chk ? 'checked' : '' ?> class="pref-cb"
                onchange="toggleLabel(this)"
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
            <?php if (empty($all_subs)): ?>
            <p style="color:#64748b;font-size:13px">No subdivisions found. Ask admin to add subdivisions first.</p>
            <?php endif; ?>
          </div>
          <button type="submit" name="save_sub" class="btn btn-primary">💾 Save Subdivision Preferences</button>
        </form>
      </div>
    </div>
  </div>
  <div>
    <div class="card">
      <div class="card-header"><span class="card-title">ℹ️ About Subdivision Preferences</span></div>
      <div class="card-body" style="font-size:13px;color:var(--text2);line-height:1.8">
        <p><strong>Affects:</strong> Only you — other users keep their own settings.</p>
        <p><strong>Applied on:</strong> New Cash Memo · New WIM · Contractor Payment</p>
        <p><strong>Default:</strong> Nothing ticked = all subdivisions shown.</p>
        <p><strong>Tip:</strong> If you only prepare memos for 1–2 sub-divisions, select just those.</p>
      </div>
    </div>
    <?php if (!empty($my_sub_codes)): ?>
    <div class="card" style="margin-top:16px">
      <div class="card-header"><span class="card-title">Your Active Selection</span></div>
      <div class="card-body">
        <?php foreach (array_filter($all_subs, fn($s) => isset($my_sub_set[$s['code']])) as $sub):
          $tc = $type_colors[$sub['type']] ?? ['#f8fafc','#475569']; ?>
        <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #f1f5f9">
          <span style="width:8px;height:8px;background:#2563eb;border-radius:50%;flex-shrink:0;display:inline-block"></span>
          <div>
            <div style="font-size:13px;font-weight:600"><?= e($sub['name']) ?></div>
            <div style="display:flex;gap:6px;margin-top:2px">
              <span style="font-family:monospace;font-size:10px;color:#64748b"><?= e($sub['code']) ?></span>
              <span style="background:<?= $tc[0] ?>;color:<?= $tc[1] ?>;padding:1px 6px;border-radius:10px;font-size:10px;font-weight:600"><?= e($sub['type']) ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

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

<?php require_once __DIR__ . '/includes/footer.php'; ?>

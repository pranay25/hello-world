<?php
$current_page = basename($_SERVER['PHP_SELF'], '.php');
$role = $_SESSION['user_role'] ?? '';
$is_admin    = ($role === 'ADMIN');
$is_cashier  = ($role === 'CASHIER');
$is_se       = ($role === 'SE');
$active_fy = function_exists('get_financial_year') ? get_financial_year() : '';
$tab_visibility = get_default_tab_visibility();

// ── App context (om / non_om) ──────────────────────────────────────────────
$app_ctx    = $_SESSION['app_context'] ?? 'om';
$is_nonom   = ($app_ctx === 'non_om');
$ctx_label  = $is_nonom ? 'Non-O&M View' : 'O&M View';
$ctx_switch = $is_nonom ? 'om' : 'non_om';
$ctx_switch_label = $is_nonom ? 'Switch to O&M' : 'Switch to Non-O&M';

try {
    if (function_exists('get_db')) {
        $tab_visibility = get_tab_visibility(get_db());
    }
} catch (Throwable $e) {
    // Keep defaults if settings table/db is unavailable.
}

$nav_main = [
    ['dashboard',  '📊', 'Dashboard'],
    ['new_memo',   '📝', 'New Memo for Payment'],
    ['new_sd_memo', '[SD]', 'New SD/MD Memo'],
    ['sd_memo_list','[SD]', 'SD/MD Memo List'],
    ['new_wim',    '📐', 'New WIM'],
    ['wim_list',   '📋', 'WIM Register'],
    ['subdivision_dashboard', '🏢', 'Subdivision Budget'],
    ['contractor_memo_new', '🏗️', 'Contractor payment'],
    ['contractor_memo_list', '📑', 'Contractor memos'],
    ['memo_list',  '📋', 'All Memos'],
    ['budget',     '💰', 'Budget Control'],
    ['reports',    '📈', 'Reports'],
    ['my_preferences', '⚙️', 'My Form Preferences'],
];
$nav_se = [
    ['se_dashboard', '📊', 'SE Dashboard'],
    ['memo_list',    '📋', 'All Memos'],
    ['wim_list',     '📋', 'WIM Register'],
    ['subdivision_dashboard', '🏢', 'Subdivision Budget'],
    ['budget',       '💰', 'Budget Status'],
    ['reports',      '📈', 'Reports'],
];
$nav_admin = [
    ['admin/users',         '👥', 'User Management'],
    ['admin/user_bh_prefs', '⚙️', 'User Form Preferences'],
    ['admin/subdivisions',  '🏢', 'Subdivisions'],
    ['admin/budget_heads',  '📑', 'Budget Heads'],
    ['admin/budget_allot',  '🎯', 'Budget Allotment'],
    ['edit_memo',         '✏️',  'Edit Memo'],
    ['admin/fy_rollover', '📅', 'FY Rollover'],
    ['admin/backup',      '💾', 'Database Backup'],
    ['admin/biometric',   '🖐', 'Attendance Import'],
    ['admin/settings',    '⚙️',  'Settings'],
    ['admin/budget_analysis', '📊', 'Budget Analysis'],
    ['admin/revert_memo',    '[Revert]', 'Revert Provisional Memo'],
    ['audit_log',         '📋', 'Audit Log'],
    ['query_editor',      '🔍', 'SQL Query Editor'],
    ['admin/line_estimator', '⚡', 'Line Estimator'],
    ['admin/wim_attachment_repair', '🧰', 'WIM Attachment Repair'],
];

if (!$is_admin) {
    // Load per-user form prefs for nav filtering
    $_user_form_prefs = [];
    try {
        $pdo_hdr = get_db();
        $_user_form_prefs = get_user_form_prefs($pdo_hdr, (int)($_SESSION['user_id'] ?? 0));
    } catch (Throwable $e) {}

    $nav_main = array_values(array_filter($nav_main, function($item) use ($tab_visibility, $_user_form_prefs) {
        $id = $item[0] ?? '';
        if ($id === 'budget') return false; // Budget Control hidden for all non-admin users.
        if (!is_tab_visible($tab_visibility, $id, true)) return false;
        // Per-user form prefs: if user has specific prefs set, only show those forms
        if (!empty($_user_form_prefs) && !in_array($id, $_user_form_prefs, true)) return false;
        return true;
    }));
    $nav_se = array_values(array_filter($nav_se, function($item) use ($tab_visibility, $_user_form_prefs) {
        $id = $item[0] ?? '';
        if ($id === 'budget') return false;
        if (!is_tab_visible($tab_visibility, $id, true)) return false;
        if (!empty($_user_form_prefs) && !in_array($id, $_user_form_prefs, true)) return false;
        return true;
    }));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>JVVNL AO Portal — AO Jhalawar</title>
<link rel="stylesheet" href="/jvvnl/assets/style.css">
</head>
<body>
<button type="button" class="sb-menu-toggle no-print" id="sbMenuToggle" aria-label="Open navigation menu" aria-expanded="false">☰</button>
<div class="app-wrap">
<aside class="sidebar" style="<?= $is_nonom ? 'border-right:3px solid #a855f7' : '' ?>">
  <div class="sb-header">
    <div class="sb-logo">⚡</div>
    <div>
      <div class="sb-title">JVVNL Jhalawar</div>
      <div class="sb-sub">Memo for Payment Portal</div>
    </div>
  </div>

  <!-- ── Context Switcher ──────────────────────────────────────────────── -->
  <div style="margin:0 12px 10px;background:<?= $is_nonom ? '#fdf4ff' : '#f0f9ff' ?>;border:1px solid <?= $is_nonom ? '#e9d5ff' : '#bae6fd' ?>;border-radius:10px;padding:10px 12px">
    <div style="font-size:10px;font-weight:700;letter-spacing:.6px;color:<?= $is_nonom ? '#7e22ce' : '#0369a1' ?>;text-transform:uppercase;margin-bottom:6px">
      Active View
    </div>
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
      <span style="font-size:15px"><?= $is_nonom ? '🏛️' : '⚙️' ?></span>
      <span style="font-size:13px;font-weight:700;color:<?= $is_nonom ? '#7e22ce' : '#0f2344' ?>"><?= $ctx_label ?></span>
    </div>
    <!-- Toggle pill -->
    <a href="/jvvnl/switch_context.php?ctx=<?= $ctx_switch ?>"
       style="display:flex;align-items:center;justify-content:space-between;background:<?= $is_nonom ? '#7e22ce' : '#0f2344' ?>;color:#fff;border-radius:20px;padding:5px 12px 5px 8px;font-size:11px;font-weight:600;text-decoration:none;gap:6px">
      <span style="background:rgba(255,255,255,.25);border-radius:12px;padding:2px 8px;font-size:10px">
        <?= $is_nonom ? 'O&M' : 'Non-O&M' ?>
      </span>
      <span>&#8644; <?= $ctx_switch_label ?></span>
    </a>
  </div>
  <!-- ── End Context Switcher ──────────────────────────────────────────── -->
  <div class="sb-user">
    <div class="sb-user-name"><?=htmlspecialchars($_SESSION['user_name']??'',ENT_QUOTES,'UTF-8')?></div>
    <div class="sb-user-role"><?=htmlspecialchars($_SESSION['user_desig']??'',ENT_QUOTES,'UTF-8')?> · <?=htmlspecialchars($role,ENT_QUOTES,'UTF-8')?></div>
    <?php if($active_fy !== ''): ?>
    <div style="margin-top:8px;display:inline-block;padding:3px 10px;border-radius:20px;background:<?= $is_nonom ? '#fdf4ff' : '#fffbeb' ?>;color:<?= $is_nonom ? '#7e22ce' : '#92400e' ?>;font-size:11px;font-weight:700">
      Active FY: 20<?=htmlspecialchars($active_fy,ENT_QUOTES,'UTF-8')?>
    </div>
    <?php endif; ?>
  </div>
  <nav class="sb-nav">
    <?php if(!$is_cashier && !$is_se): ?>
    <div class="sb-nav-label">Main</div>
    <?php foreach($nav_main as [$id,$icon,$label]): ?>
    <a href="/jvvnl/<?=$id?>.php" class="sb-nav-item <?=$current_page===basename($id)?'active':''?>">
      <span><?=$icon?></span> <?=$label?>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>

    <?php if($is_se): ?>
    <div class="sb-nav-label">SE Panel</div>
    <?php foreach($nav_se as [$id,$icon,$label]): ?>
    <a href="/jvvnl/<?=$id?>.php" class="sb-nav-item <?=$current_page===basename($id)?'active':''?>">
      <span><?=$icon?></span> <?=$label?>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>

    <?php if($is_cashier): ?>
    <div class="sb-nav-label">Cashier</div>
    <?php if($is_admin || is_tab_visible($tab_visibility, 'cashier', true)): ?>
      <a href="/jvvnl/cashier.php" class="sb-nav-item <?=$current_page==='cashier'?'active':''?>">
        <span>💳</span> Disbursement
      </a>
    <?php endif; ?>
    <?php endif; ?>

    <?php if($is_admin): ?>
    <div class="sb-nav-label" style="margin-top:8px">System administration</div>
    <?php foreach($nav_admin as [$id,$icon,$label]): ?>
    <a href="/jvvnl/<?=$id?>.php" class="sb-nav-item <?=$current_page===basename($id)?'active':''?>">
      <span><?=$icon?></span> <?=$label?>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>
  </nav>
  <div class="sb-footer">
    <a href="/jvvnl/logout.php" class="sb-logout">⏻ Sign Out</a>
  </div>
</aside>
<main class="main-content">
<?php if ($is_nonom): ?>
<div style="background:linear-gradient(90deg,#fdf4ff,#f5f3ff);border-bottom:2px solid #e9d5ff;padding:7px 24px;display:flex;align-items:center;justify-content:space-between;font-size:12px;color:#7e22ce">
  <span>&#127981; <strong>Non-O&amp;M View</strong> — All data here is separate from the O&amp;M circle budget</span>
  <a href="/jvvnl/switch_context.php?ctx=om" style="color:#7e22ce;font-weight:700;text-decoration:none">&#8644; Switch to O&amp;M</a>
</div>
<?php endif; ?>

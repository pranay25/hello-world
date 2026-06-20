<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$pdo = get_db();

// Ensure settings table exists
try { $pdo->query("SELECT 1 FROM app_settings LIMIT 1"); }
catch (PDOException $e) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(60) PRIMARY KEY,
        setting_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        updated_by INT NULL
    ) ENGINE=InnoDB");
    $pdo->exec("INSERT IGNORE INTO app_settings (setting_key,setting_value) VALUES
        ('mail_enabled','0'),('mail_ao_email','ao.jhalawar@jvvnl.in'),
        ('mail_from','jvvnl-portal@jhalawar.gov.in'),('mail_smtp_host','localhost'),('mail_smtp_port','25'),
        ('tab_visibility_json','')");
}

function get_setting($pdo, $key) {
    $s=$pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key=?");
    $s->execute([$key]); return $s->fetchColumn();
}
function save_setting($pdo, $key, $val, $uid) {
    $pdo->prepare("INSERT INTO app_settings (setting_key,setting_value,updated_by) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)")
        ->execute([$key,$val,$uid]);
}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_mail') {
        save_setting($pdo,'mail_enabled',isset($_POST['mail_enabled'])?'1':'0',$_SESSION['user_id']);
        save_setting($pdo,'mail_ao_email',trim($_POST['mail_ao_email']??''),$_SESSION['user_id']);
        save_setting($pdo,'mail_from',trim($_POST['mail_from']??''),$_SESSION['user_id']);
        save_setting($pdo,'mail_smtp_host',trim($_POST['mail_smtp_host']??''),$_SESSION['user_id']);
        save_setting($pdo,'mail_smtp_port',trim($_POST['mail_smtp_port']??'25'),$_SESSION['user_id']);
        audit($pdo,'settings_changed','settings','mail_config');
        set_flash('success','Mail settings saved.');
        header('Location: /jvvnl/admin/settings.php'); exit;
    }

    if ($action === 'save_tabs') {
        $defaults = get_default_tab_visibility();
        $posted = [];
        foreach ($defaults as $tabId => $defVal) {
            $posted[$tabId] = isset($_POST['tab_' . $tabId]) ? 1 : 0;
        }
        // Budget Control must stay hidden for non-admin by default unless admin explicitly enables.
        if (!isset($_POST['tab_budget'])) {
            $posted['budget'] = 0;
        }
        if (save_tab_visibility($pdo, $posted, intval($_SESSION['user_id'] ?? 0))) {
            audit($pdo,'settings_changed','settings','tab_visibility');
            set_flash('success','Tab visibility settings saved.');
        } else {
            set_flash('error','Unable to save tab visibility settings.');
        }
        header('Location: /jvvnl/admin/settings.php'); exit;
    }

    if ($action === 'test_mail') {
        $to = get_setting($pdo,'mail_ao_email');
        $enabled = get_setting($pdo,'mail_enabled');
        if (!$enabled || $enabled === '0') {
            set_flash('error','Email notifications are disabled. Enable them first.');
        } else {
            $body = "<div style='font-family:Arial,sans-serif;padding:20px'>
                <h2 style='color:#0f2344'>Test Email — JVVNL Cash Portal</h2>
                <p>This is a test email from the JVVNL Cash Memo Portal.</p>
                <p>AO Office, Jhalawar — Jaipur Vidyut Vitran Nigam Limited</p>
                <p style='color:#5a6482;font-size:12px'>Sent: ".date('d M Y, h:i A')."</p></div>";
            $headers  = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
            $headers .= "From: JVVNL Cash Portal <".get_setting($pdo,'mail_from').">\r\n";
            $result = mail($to, 'Test Email — JVVNL Cash Portal', $body, $headers);
            set_flash($result?'success':'error', $result?"Test email sent to $to":'Mail sending failed. Check SMTP settings.');
        }
        header('Location: /jvvnl/admin/settings.php'); exit;
    }
}

$settings = [];
$rows = $pdo->query("SELECT * FROM app_settings")->fetchAll();
foreach ($rows as $r) $settings[$r['setting_key']] = $r;
$tab_visibility = get_tab_visibility($pdo);
$tab_labels = [
  'dashboard' => 'Dashboard',
  'new_memo' => 'New Memo for Payment',
  'new_wim' => 'New WIM',
  'wim_list' => 'WIM Register',
  'subdivision_dashboard' => 'Subdivision Budget',
  'contractor_memo_new' => 'Contractor payment',
  'contractor_memo_list' => 'Contractor memos',
  'memo_list' => 'All Memos',
  'reports' => 'Reports',
  'my_preferences' => 'My Form Preferences',
  'se_dashboard' => 'SE Dashboard',
  'cashier' => 'Cashier Disbursement',
];

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<div class="topbar">
  <div><h1>⚙️ Application Settings</h1><p>Configure portal behaviour and notifications</p></div>
</div>

<!-- Email Settings -->
<div class="card" style="max-width:700px">
  <div class="card-header"><span class="card-title">📧 Email Notification Settings</span></div>
  <div class="card-body">
    <form method="POST" action="">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_mail">

      <div class="form-group">
        <label style="display:flex;align-items:center;gap:10px;cursor:pointer;text-transform:none;letter-spacing:0;font-size:14px;font-weight:600">
          <input type="checkbox" name="mail_enabled" <?=($settings['mail_enabled']['setting_value']??'0')==='1'?'checked':''?> style="width:18px;height:18px">
          Enable Email Notifications
        </label>
        <p class="text-sm mt-4">When enabled, AO receives email on new memo creation and disbursement.</p>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>AO Email Address</label>
          <input type="email" name="mail_ao_email" value="<?=e($settings['mail_ao_email']['setting_value']??'')?>">
          <p class="text-sm mt-4">All alerts are sent to this address</p>
        </div>
        <div class="form-group">
          <label>Sender Email (From)</label>
          <input type="email" name="mail_from" value="<?=e($settings['mail_from']['setting_value']??'')?>">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>SMTP Host (Mail Server)</label>
          <input type="text" name="mail_smtp_host" value="<?=e($settings['mail_smtp_host']['setting_value']??'localhost')?>">
          <p class="text-sm mt-4">Office mail server IP or hostname</p>
        </div>
        <div class="form-group">
          <label>SMTP Port</label>
          <input type="number" name="mail_smtp_port" value="<?=e($settings['mail_smtp_port']['setting_value']??'25')?>">
          <p class="text-sm mt-4">Usually 25 (internal) or 587 (TLS)</p>
        </div>
      </div>

      <div class="btn-group">
        <button type="submit" class="btn btn-primary">💾 Save Settings</button>
      </div>
    </form>

    <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--border)">
      <form method="POST" action="" style="display:inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_mail">
        <button type="submit" class="btn btn-secondary">📤 Send Test Email</button>
      </form>
      <span class="text-sm" style="margin-left:12px">Sends a test email to the AO address above</span>
    </div>
  </div>
</div>

<!-- Sidebar Tab Visibility -->
<div class="card" style="max-width:900px;margin-top:16px">
  <div class="card-header"><span class="card-title">🧭 Sidebar Tab Visibility (Non-admin Views)</span></div>
  <div class="card-body">
    <form method="POST" action="">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_tabs">

      <p class="text-sm mb-16">These toggles control which tabs are visible to non-admin roles (AO/SE/Cashier). Admin navigation remains available for system control.</p>

      <div class="grid-3">
        <?php foreach($tab_labels as $tabId => $label): ?>
        <label class="form-group" style="margin-bottom:8px;display:flex;align-items:flex-start;gap:10px;text-transform:none;letter-spacing:0;font-size:13px;font-weight:600;cursor:pointer">
          <input type="checkbox" name="tab_<?= e($tabId) ?>" <?= intval($tab_visibility[$tabId] ?? 0) === 1 ? 'checked' : '' ?> style="width:18px;height:18px;margin-top:1px">
          <span><?= e($label) ?></span>
        </label>
        <?php endforeach; ?>
      </div>

      <p class="text-sm mt-12">Note: Budget Control is admin-only and is intentionally excluded from non-admin tab controls.</p>

      <div class="btn-group">
        <button type="submit" class="btn btn-primary">💾 Save Tab Visibility</button>
      </div>
    </form>
  </div>
</div>

<!-- Settings history -->
<?php if(!empty($settings)): ?>
<div class="card" style="max-width:700px;margin-top:16px">
  <div class="card-header"><span class="card-title">Settings Last Updated</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Setting</th><th>Value</th><th>Last Updated</th></tr></thead>
      <tbody>
      <?php foreach($settings as $k=>$s): ?>
      <tr>
        <td class="text-sm" style="font-family:'Courier New',monospace"><?=e($k)?></td>
        <td class="text-sm"><?=$k==='mail_enabled'?($s['setting_value']==='1'?'<span style="color:var(--ok)">Enabled</span>':'<span style="color:var(--err)">Disabled</span>'):e($s['setting_value']??'')?></td>
        <td class="text-sm"><?=fmt_datetime($s['updated_at']??'')?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
/**
 * VidyutMitra Line Estimator — System administrator only.
 */
define('JM_LINE_ESTIMATOR', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

require_once __DIR__ . '/../includes/header.php';
show_flash();
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="/jvvnl/assets/css/vm_estimator.css">

<div class="topbar">
  <div>
    <h1>⚡ Line Estimator</h1>
    <p>VidyutMitra reverse BOQ — Admin tool (does not affect cash memos)</p>
  </div>
</div>

<div class="vm-est">
<?php include __DIR__ . '/estimator_tab.php'; ?>
</div>

<script src="/jvvnl/assets/js/vm_rates.js"></script>
<script src="/jvvnl/assets/js/vm_calc.js"></script>
<script src="/jvvnl/assets/js/vm_modal.js"></script>
<script src="/jvvnl/assets/js/vm_ui.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

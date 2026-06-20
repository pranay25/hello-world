<?php
/**
 * JVVNL — Non-O&M Office Migration
 * Adds is_om flag to subdivisions and office_category to budget_heads.
 * Run once: http://[server]/jvvnl/migrate_nonom.php
 * DELETE after running.
 */
require_once __DIR__.'/config/db.php';
$steps=[]; $errors=[];
function run($pdo,$sql,$label,&$steps,&$errors){
    try{ $pdo->exec($sql); $steps[]="✅ $label"; }
    catch(PDOException $e){ $errors[]="⚠️ $label — ".$e->getMessage(); }
}
try {
    $conn = db_connect_with_fallback(true, $attempts);
    $pdo  = $conn[0];

    // 1. Add is_om to subdivisions (1 = O&M, 0 = Non-O&M)
    run($pdo, "ALTER TABLE subdivisions ADD COLUMN IF NOT EXISTS is_om TINYINT NOT NULL DEFAULT 1",
        "subdivisions: added is_om column", $steps, $errors);

    // 2. Add office_category to budget_heads
    run($pdo, "ALTER TABLE budget_heads ADD COLUMN IF NOT EXISTS office_category ENUM('om','non_om') NOT NULL DEFAULT 'om'",
        "budget_heads: added office_category column", $steps, $errors);

    // 3. All existing subdivisions are O&M
    run($pdo, "UPDATE subdivisions SET is_om = 1 WHERE is_om IS NULL OR is_om = 1",
        "subdivisions: existing rows marked as O&M", $steps, $errors);

    // 4. All existing budget heads are O&M
    run($pdo, "UPDATE budget_heads SET office_category = 'om' WHERE office_category IS NULL OR office_category = 'om'",
        "budget_heads: existing rows marked as O&M", $steps, $errors);

    $steps[] = "✅ Migration complete";
} catch(PDOException $e){ $errors[] = "❌ DB connection failed: ".$e->getMessage(); }
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Non-O&M Migration</title>
<style>body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
.box{background:#fff;border-radius:12px;padding:36px 40px;max-width:580px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.12)}
h1{color:#0f2344;font-size:20px;margin-bottom:6px}p.sub{color:#5a6482;font-size:13px;margin-bottom:20px}
.item{padding:9px 13px;border-radius:7px;margin-bottom:8px;font-size:13px}
.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.err{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
a.go{display:block;margin-top:20px;padding:12px;background:linear-gradient(135deg,#0f2344,#1a3560);color:#fff;border-radius:8px;text-align:center;font-weight:600;text-decoration:none}
</style></head><body><div class="box">
<h1>⚡ Non-O&M Office Migration</h1>
<p class="sub">Adds is_om and office_category columns</p>
<?php foreach($steps as $s) echo "<div class='item ok'>$s</div>"; ?>
<?php foreach($errors as $e) echo "<div class='item err'>$e</div>"; ?>
<?php if(empty($errors)): ?>
<div class="item ok" style="margin-top:12px;font-weight:600">🎉 Done! Delete migrate_nonom.php now.</div>
<a href="/jvvnl/admin/subdivisions.php" class="go">→ Go to Subdivision Management</a>
<?php else: ?>
<p style="color:#dc2626;font-size:13px;margin-top:12px">Some warnings above (columns may already exist — usually OK).</p>
<a href="/jvvnl/admin/subdivisions.php" class="go">→ Go Anyway</a>
<?php endif; ?>
</div></body></html>

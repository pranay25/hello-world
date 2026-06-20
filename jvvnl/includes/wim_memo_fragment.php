<?php
/** @var PDO $pdo */
/** @var array $w */
/** @var float|string $balance_after */
/** @var string $approver_name */
if (!isset($w)) {
    return;
}
$stamp_class = ['pending'=>'stamp-pending','approved'=>'stamp-approved','issued'=>'stamp-issued','rejected'=>'stamp-rejected'];
$stamp_label = ['pending'=>'PENDING APPROVAL','approved'=>'APPROVED','issued'=>'ISSUED TO STORE','rejected'=>'REJECTED'];
$st = $w['wim_status'] ?? 'pending';
$is_deposit_work = strtoupper(trim((string)($w['budget_head_code'] ?? ''))) === 'DW';
$has_secondary_head = !empty($w['secondary_budget_head_code'] ?? null) && floatval($w['secondary_head_amount'] ?? 0) > 0;

$material_cell = nl2br(e($w['material_details'] ?: '—'));
if (!empty($w['material_estimate_pdf'] ?? null)) {
    $material_cell .= '<div style="margin-top:8px;padding:8px;background:#fefce8;border:1px solid #fde047;border-radius:6px;font-size:9pt"><strong>📎 Estimate / materials schedule:</strong> full PDF is embedded below this memo on the print page.</div>';
}
?>
  <div class="memo-letterhead">
    <div style="font-size:18pt;font-weight:bold">⚡ Jaipur Vidyut Vitran Nigam Limited (JVVNL)</div>
    <div style="font-size:11pt">AO Office, Jhalawar — Jhalawar Circle, Rajasthan</div>
    <div style="font-size:10pt;color:#555">Government of Rajasthan | Electricity Distribution</div>
  </div>

  <div class="memo-title">Work Identification Memo</div>

  <div class="memo-ref">
    <div><strong>WIM No.:</strong> <span class="mono"><?= e($w['wim_number']) ?></span></div>
    <div><strong>Date:</strong> <?= fmt_date($w['wim_date']) ?></div>
    <div>
      <span class="status-stamp <?= isset($stamp_class[$st]) ? $stamp_class[$st] : 'stamp-pending' ?>">
        <?= isset($stamp_label[$st]) ? $stamp_label[$st] : strtoupper(e((string)$st)) ?>
      </span>
    </div>
  </div>

  <table class="memo-table">
    <tr><td class="label">1. WIM Number</td><td><strong class="mono"><?= e($w['wim_number']) ?></strong></td></tr>
    <tr><td class="label">2. Office / Sub-Division</td><td><?= e($w['office_name']) ?> (<?= e($w['office_type']) ?>)</td></tr>
    <tr><td class="label">3. Name of Work</td><td><strong><?= e($w['work_name']) ?></strong></td></tr>
    <tr><td class="label">4. Sanction / Estimate No.</td><td><span class="mono"><?= e($w['sanction_number'] !== '' && $w['sanction_number'] !== null ? $w['sanction_number'] : '—') ?></span></td></tr>
    <tr><td class="label">5. Scope of Work</td><td><?= nl2br(e($w['work_description'] ?: '—')) ?></td></tr>
    <tr><td class="label">6. Materials to be Issued</td><td><?= $material_cell ?></td></tr>
    <?php if (!empty($w['remarks'])): ?>
    <tr><td class="label">7. Remarks</td><td><?= e($w['remarks']) ?></td></tr>
    <?php endif; ?>
  </table>

  <div class="amount-box">
    <div style="font-size:10pt;color:#555;margin-bottom:4px">ESTIMATED WORK VALUE (₹)</div>
    <div class="amount-main">₹ <?= number_format((float)$w['amount'], 2, '.', ',') ?> /–</div>
    <div class="amount-words-print">(<?= e($w['amount_words']) ?>)</div>
  </div>

  <table class="memo-table">
    <tr><td colspan="2" class="label" style="background:#e8edf8;font-size:11pt">8. Budget Details</td></tr>
    <?php if ($is_deposit_work): ?>
    <tr><td class="label">Work Type</td><td><strong>Deposit Work</strong></td></tr>
    <tr><td class="label">Code in WIM Number</td><td><span class="mono">DW</span></td></tr>
    <tr><td class="label">Budget Head</td><td>Not applicable for deposit work</td></tr>
    <tr><td class="label">Sanctioned Amount</td><td><strong><?= fmt($w['amount']) ?></strong></td></tr>
    <?php else: ?>
    <tr><td class="label">Budget Head Name</td><td><?= e($w['budget_head_name']) ?></td></tr>
    <tr><td class="label">Budget Head Code</td><td><span class="mono"><?= e($w['budget_head_code']) ?></span></td></tr>
    <tr><td class="label">WIM Budget Allotted</td><td><?= fmt($w['budget_allotted']) ?></td></tr>
    <tr><td class="label">WIM Budget Available at time of WIM</td><td><?= fmt($w['budget_available']) ?></td></tr>
    <tr><td class="label">Primary head amount booked</td><td><strong><?= fmt($w['primary_head_amount'] ?? $w['amount']) ?></strong></td></tr>
    <tr><td class="label">Balance after primary booking</td><td><strong><?= fmt(floatval($w['budget_available']) - floatval($w['primary_head_amount'] ?? $w['amount'])) ?></strong></td></tr>
    <?php if ($has_secondary_head): ?>
    <tr><td class="label">Additional Budget Head</td><td><?= e($w['secondary_budget_head_name'] ?? '') ?></td></tr>
    <tr><td class="label">Additional Head Code</td><td><span class="mono"><?= e($w['secondary_budget_head_code'] ?? '') ?></span></td></tr>
    <tr><td class="label">Additional head available at time of WIM</td><td><?= fmt($w['secondary_budget_available'] ?? 0) ?></td></tr>
    <tr><td class="label">Amount booked from additional head</td><td><strong><?= fmt($w['secondary_head_amount'] ?? 0) ?></strong></td></tr>
    <tr><td class="label">Additional head balance after booking</td><td><strong><?= fmt(floatval($w['secondary_budget_available'] ?? 0) - floatval($w['secondary_head_amount'] ?? 0)) ?></strong></td></tr>
    <?php endif; ?>
    <?php endif; ?>
  </table>

  <?php if ($w['wim_status'] === 'approved' || $w['wim_status'] === 'issued'): ?>
  <div style="margin:12px 0;padding:10px 14px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;font-size:10pt">
    <strong style="color:#1d4ed8">✅ APPROVED</strong> — <?= fmt_datetime($w['approved_at']) ?>
    <?php if ($approver_name !== ''): ?> by <strong><?= e_person($approver_name) ?></strong><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($w['wim_status'] === 'issued'): ?>
  <div style="margin:12px 0;padding:10px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;font-size:10pt">
    <strong style="color:#166534">🏪 ISSUED TO STORE</strong> — <?= fmt_datetime($w['issued_at']) ?>
    | Store Ref: <strong class="mono"><?= e($w['store_ref']) ?></strong>
  </div>
  <?php endif; ?>
  <?php if ($w['wim_status'] === 'rejected'): ?>
  <div style="margin:12px 0;padding:10px 14px;background:#fef2f2;border:1px solid #fecaca;border-radius:6px;font-size:10pt">
    <strong style="color:#dc2626">❌ REJECTED</strong> — <?= fmt_datetime($w['rejected_at']) ?>
    | Reason: <?= e($w['rejection_reason']) ?>
  </div>
  <?php endif; ?>

  <?php if (!empty($w['edited_at'])): ?>
  <div style="margin:8px 0;padding:6px 12px;background:#fffbeb;border:1px solid #fde68a;border-radius:4px;font-size:9.5pt;color:#92400e">
    ✏️ <strong>Edited:</strong> <?= fmt_datetime($w['edited_at']) ?>
    <?php
    if (!empty($w['edited_by'])) {
        $eq = $pdo->prepare('SELECT name FROM users WHERE id=?');
        $eq->execute([$w['edited_by']]);
        $en = $eq->fetchColumn();
        if ($en) {
            echo ' by ' . e_person((string)$en);
        }
    }
    ?>
  </div>
  <?php endif; ?>

  <table width="100%" cellpadding="8" cellspacing="0" style="margin-top:36px;border-collapse:collapse;font-size:10pt">
    <tr>
      <td width="48%" valign="bottom" style="border-top:1px solid #333;padding-top:8px">
        <div style="min-height:48px"></div>
        <div><strong><?= e_person($w['prepared_by']) ?></strong></div>
        <div><?= e($w['creator_desig'] ?? 'Prepared by') ?></div>
        <div>AO Office, Jhalawar</div>
      </td>
      <td width="4%">&nbsp;</td>
      <td width="48%" valign="bottom" align="right" style="border-top:1px solid #333;padding-top:8px">
        <div style="min-height:48px"></div>
        <div><strong>Accounts Officer</strong></div>
        <div>AO Office, Jhalawar</div>
        <div>JVVNL, Rajasthan</div>
      </td>
    </tr>
  </table>

  <table width="100%" cellpadding="6" cellspacing="0" style="margin-top:16px;border-top:1px solid #ccc;font-size:9pt;color:#888">
    <tr>
      <td>Generated: <?= fmt_datetime(date('Y-m-d H:i:s')) ?></td>
      <td align="center">By: <?= e_person($w['creator_name'] ?? '') ?></td>
      <td align="right">JVVNL WIM System | AO Office Jhalawar</td>
    </tr>
  </table>

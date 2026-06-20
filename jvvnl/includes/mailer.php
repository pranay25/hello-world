<?php
require_once __DIR__ . '/../config/mail_config.php';

// ── Core send function ────────────────────────────────────────────────────────
function send_mail($to, $subject, $body_html) {
    if (!MAIL_ENABLED) return true;
    try {
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
        $headers .= "X-Mailer: JVVNL-Portal/3.0\r\n";
        return mail($to, $subject, $body_html, $headers);
    } catch (Exception $e) {
        error_log("JVVNL Mailer error: " . $e->getMessage());
        return false;
    }
}

// ── HTML email wrapper ────────────────────────────────────────────────────────
function mail_wrap($title, $body_rows, $footer_note='') {
    $rows = '';
    foreach ($body_rows as $label => $value) {
        $rows .= "<tr><td style='padding:8px 12px;background:#f5f8ff;font-weight:600;
            color:#0f2344;border:1px solid #dde3ef;width:35%'>" . htmlspecialchars($label) . "</td>
            <td style='padding:8px 12px;border:1px solid #dde3ef'>" . htmlspecialchars($value) . "</td></tr>";
    }
    return "
    <div style='font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#f0f4f8;padding:20px'>
      <div style='background:#0f2344;padding:16px 20px;border-radius:8px 8px 0 0;text-align:center'>
        <span style='font-size:24px'>⚡</span>
        <h2 style='color:#fff;margin:6px 0 2px;font-size:16px'>JVVNL Cash Memo Portal</h2>
        <p style='color:rgba(255,255,255,.6);font-size:12px;margin:0'>AO Office, Jhalawar — Jaipur Vidyut Vitran Nigam Limited</p>
      </div>
      <div style='background:#fff;padding:20px;border:1px solid #dde3ef;border-top:none'>
        <h3 style='color:#0f2344;margin:0 0 16px'>" . htmlspecialchars($title) . "</h3>
        <table style='width:100%;border-collapse:collapse;font-size:13px'>$rows</table>
        " . ($footer_note ? "<p style='margin:14px 0 0;font-size:12px;color:#5a6482'>$footer_note</p>" : "") . "
      </div>
      <div style='background:#f5f8ff;padding:10px;border-radius:0 0 8px 8px;text-align:center'>
        <p style='font-size:11px;color:#8e96af;margin:0'>This is an automated message from JVVNL Cash Memo Portal</p>
      </div>
    </div>";
}

// ── Notify AO: new memo created ───────────────────────────────────────────────
function notify_memo_created($pdo, $memo_id) {
    if (!MAIL_ENABLED) return;
    try {
        $stmt = $pdo->prepare("SELECT cm.*, u.name as creator_name FROM cash_memos cm LEFT JOIN users u ON cm.created_by=u.id WHERE cm.id=?");
        $stmt->execute([$memo_id]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) return;
        $subject = "New Cash Memo: {$m['ao_number']} — {$m['office_name']}";
        $rows = [
            'AO Number'    => $m['ao_number'],
            'Date'         => $m['memo_date'],
            'Office'       => $m['office_name'],
            'Purpose'      => substr($m['purpose'], 0, 100) . (strlen($m['purpose']) > 100 ? '...' : ''),
            'Amount'       => '₹' . number_format($m['amount'], 2),
            'Payment Mode' => $m['payment_mode'],
            'Budget Head'  => $m['budget_head_name'],
            'Prepared By'  => clean_person_name($m['prepared_by']),
            'Created By'   => clean_person_name($m['creator_name']),
        ];
        $note = "View memo: http://cashportal/jvvnl/print_memo.php?id={$memo_id}";
        send_mail(MAIL_AO_EMAIL, $subject, mail_wrap("New Cash Memo Created", $rows, $note));
    } catch (Exception $e) { error_log("notify_memo_created: " . $e->getMessage()); }
}

// ── Notify AO: memo disbursed ─────────────────────────────────────────────────
function notify_memo_disbursed($pdo, $memo_id) {
    if (!MAIL_ENABLED) return;
    try {
        $stmt = $pdo->prepare("SELECT cm.*, u.name as cashier_name FROM cash_memos cm LEFT JOIN users u ON cm.disbursed_by=u.id WHERE cm.id=?");
        $stmt->execute([$memo_id]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) return;
        $subject = "Disbursed: {$m['ao_number']} — ₹" . number_format($m['amount'], 2);
        $rows = [
            'AO Number'   => $m['ao_number'],
            'Office'      => $m['office_name'],
            'Amount'      => '₹' . number_format($m['amount'], 2),
            'Mode'        => $m['payment_mode'],
            'Reference'   => $m['disbursement_ref'] ?? '—',
            'Disbursed By'=> clean_person_name($m['cashier_name'] ?? 'Cashier'),
            'Disbursed At'=> $m['disbursed_at'],
        ];
        send_mail(MAIL_AO_EMAIL, $subject, mail_wrap("Payment Disbursed", $rows));
    } catch (Exception $e) { error_log("notify_memo_disbursed: " . $e->getMessage()); }
}

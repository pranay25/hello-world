<?php
/**
 * Stream store/estimate PDF for a WIM (auth required). Used by iframe embed on print view.
 * Direct files under uploads/ are not web-accessible (.htaccess).
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/wim_material_estimate.php';

$pdo = get_db();
$id = intval($_GET['id'] ?? 0);
if (!$id) {
    http_response_code(404);
    exit('Not found');
}

$st = $pdo->prepare('SELECT id, material_estimate_pdf, wim_number FROM wim_memos WHERE id=?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row || empty($row['material_estimate_pdf'])) {
    http_response_code(404);
    exit('Attachment not found');
}

$abs = wim_material_absolute_path($row['material_estimate_pdf']);
if ($abs === null || !is_readable($abs)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Estimate PDF file missing on server. Please re-upload from Edit WIM.');
}

$safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $row['wim_number'] ?? 'estimate') . '_estimate.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $safe . '"');
header('Cache-Control: private, max-age=0');
readfile($abs);
exit;

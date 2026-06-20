<?php
/**
 * Run ONCE: adds material_estimate_pdf column for WIM store-estimate attachments.
 */
require_once __DIR__ . '/config/db.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = get_db();
    $pdo->exec('ALTER TABLE wim_memos ADD COLUMN material_estimate_pdf VARCHAR(512) NULL DEFAULT NULL AFTER material_details');
    echo "OK: Column material_estimate_pdf added.\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate column') !== false) {
        echo "Already applied: material_estimate_pdf exists.\n";
    } else {
        echo 'Error: ' . $e->getMessage() . "\n";
        exit(1);
    }
}

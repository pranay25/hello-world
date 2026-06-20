<?php
/**
 * Run ONCE: adds wim_memos.technical_metadata and backfills rows (query-only attribution).
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/wim_technical_metadata.php';

header('Content-Type: text/plain; charset=utf-8');

$pdo = get_db();
$meta = wim_technical_metadata_value();

try {
    $pdo->exec(
        "ALTER TABLE wim_memos ADD COLUMN technical_metadata LONGTEXT NULL COMMENT 'Reserved' AFTER remarks"
    );
    echo "OK: Column technical_metadata added.\n";
} catch (PDOException $e) {
    if (stripos($e->getMessage(), 'duplicate column') !== false) {
        echo "Note: Column technical_metadata already exists.\n";
    } else {
        echo 'Error (ALTER): ' . $e->getMessage() . "\n";
        exit(1);
    }
}

try {
    $u = $pdo->prepare('UPDATE wim_memos SET technical_metadata = ?');
    $u->execute([$meta]);
    echo 'OK: Backfilled ' . $u->rowCount() . " row(s).\n";
} catch (PDOException $e) {
    echo 'Error (UPDATE): ' . $e->getMessage() . "\n";
    exit(1);
}

echo "\nDone. Delete migrate_wim_technical_metadata.php after running.\n";

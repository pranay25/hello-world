<?php
/**
 * Run ONCE: adds split-budget support columns to wim_memos.
 * Safe to re-run.
 */
require_once __DIR__ . '/config/db.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = get_db();
    $steps = [
        "ALTER TABLE wim_memos MODIFY COLUMN wim_number VARCHAR(80) NOT NULL",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_head_code VARCHAR(60) NULL AFTER budget_available",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_head_name VARCHAR(250) NULL AFTER secondary_budget_head_code",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_allotted DECIMAL(15,2) NULL AFTER secondary_budget_head_name",
        "ALTER TABLE wim_memos ADD COLUMN secondary_budget_available DECIMAL(15,2) NULL AFTER secondary_budget_allotted",
        "ALTER TABLE wim_memos ADD COLUMN primary_head_amount DECIMAL(15,2) NULL AFTER secondary_budget_available",
        "ALTER TABLE wim_memos ADD COLUMN secondary_head_amount DECIMAL(15,2) NULL AFTER primary_head_amount",
        "ALTER TABLE wim_memos ADD INDEX idx_bh2 (secondary_budget_head_code)",
    ];
    foreach ($steps as $sql) {
        try {
            $pdo->exec($sql);
            echo "OK: $sql\n";
        } catch (PDOException $e) {
            $msg = strtolower($e->getMessage());
            if (strpos($msg, 'duplicate column') !== false || strpos($msg, 'duplicate key name') !== false) {
                echo "SKIP: already applied for SQL: $sql\n";
            } else {
                echo "WARN: {$e->getMessage()}\n";
            }
        }
    }
    echo "\nDone. You can now use split-budget WIM creation.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo "ERROR: " . $e->getMessage() . "\n";
}

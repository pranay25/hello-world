<?php
/**
 * Run ONCE: creates vm_estimates table for VidyutMitra Line Estimator (admin).
 */
require_once __DIR__ . '/config/db.php';

header('Content-Type: text/plain; charset=utf-8');

$sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS `vm_estimates` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `voltage_kv`         TINYINT       NOT NULL COMMENT '11 or 33',
  `pole_type`          VARCHAR(40)   NOT NULL,
  `pole_count`         INT           NOT NULL,
  `line_length`        INT           NOT NULL COMMENT 'metres',
  `conductor_type`     VARCHAR(40)   NOT NULL,
  `dt_count`           INT           NOT NULL DEFAULT 0,
  `budget_amount`      DECIMAL(14,2) NOT NULL COMMENT 'Amount entered by user',
  `baseline_cost`      DECIMAL(14,2) NOT NULL COMMENT 'Standard qty cost',
  `extrapolated_total` DECIMAL(14,2) NOT NULL COMMENT 'Adjusted total',
  `budget_gap`         DECIMAL(14,2) NOT NULL COMMENT 'budget - extrapolated_total',
  `sections_json`      LONGTEXT      COMMENT 'Full BOQ sections as JSON',
  `transformers_json`  TEXT          COMMENT 'DT list as JSON',
  `created_by`         INT           DEFAULT NULL COMMENT 'FK users.id',
  `created_at`         DATETIME      NOT NULL,
  INDEX (`created_at`),
  INDEX (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

try {
    $pdo = get_db();
    $pdo->exec($sql);
    echo "OK: Table vm_estimates ready.\n";
} catch (PDOException $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
    exit(1);
}

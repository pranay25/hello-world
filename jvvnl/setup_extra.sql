-- Run this after setup.php if you want fresh install with all features
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS memo_status ENUM('pending','provisional','disbursed') DEFAULT 'pending';
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS provisional_at TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS provisional_by INT NULL DEFAULT NULL;
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS disbursed_at TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS disbursed_by INT NULL DEFAULT NULL;
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS disbursement_ref VARCHAR(150) NULL DEFAULT NULL;
ALTER TABLE cash_memos ADD COLUMN IF NOT EXISTS payment_ref VARCHAR(150) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS budget_allotments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subdiv_code VARCHAR(10) NOT NULL,
    budget_head_code VARCHAR(60) NOT NULL,
    financial_year VARCHAR(10) NOT NULL,
    allotted DECIMAL(15,2) DEFAULT 0.00,
    allotted_by INT NULL,
    allotted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_allot (subdiv_code, budget_head_code, financial_year)
) ENGINE=InnoDB;

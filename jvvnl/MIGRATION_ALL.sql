-- ============================================================
--  JVVNL AO Portal — Master Migration SQL
--  Run this ONCE in phpMyAdmin → select your DB → SQL tab
--  All changes from the complete development session
-- ============================================================

-- ── 1. JOA → JRA role rename ─────────────────────────────────────────────────
UPDATE users SET role = 'JRA' WHERE role = 'JOA';

-- ── 2. JE → IA role rename + add AAO-I, AAO-II ───────────────────────────────
UPDATE users SET role = 'IA' WHERE role = 'JE';

ALTER TABLE users
  MODIFY role ENUM('AO','ADMIN','CLERK','JRA','IA','CASHIER','SE','AAO-I','AAO-II')
  DEFAULT 'CLERK';

-- ── 3. Pass Order fields on cash_memos ───────────────────────────────────────
ALTER TABLE cash_memos
  ADD COLUMN IF NOT EXISTS pass_order_no   VARCHAR(100) NULL DEFAULT NULL AFTER remarks,
  ADD COLUMN IF NOT EXISTS pass_order_date DATE         NULL DEFAULT NULL AFTER pass_order_no;

-- ── 4. Contractor memo — bill_type and dedup_hash ────────────────────────────
ALTER TABLE contractor_payment_memos
  ADD COLUMN IF NOT EXISTS bill_type   ENUM('1st Running','2nd Running','3rd Running','4th Running','Final Bill','Other') NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS dedup_hash  VARCHAR(64) NULL DEFAULT NULL;

ALTER TABLE contractor_payment_memos
  ADD INDEX IF NOT EXISTS idx_cpm_dedup (dedup_hash);

-- ── 5. SD/MD Payment Memo tables ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS sd_memos (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  ao_number            VARCHAR(30)   NOT NULL UNIQUE,
  financial_year       VARCHAR(10)   NOT NULL,
  subdiv_code          VARCHAR(10)   NOT NULL,
  office_name          VARCHAR(150)  NOT NULL,
  office_type          VARCHAR(50)   DEFAULT '',
  memo_date            DATE          NOT NULL,
  contractor_name      VARCHAR(200)  NOT NULL,
  contract_value       DECIMAL(15,2) DEFAULT NULL,
  work_order_no        VARCHAR(100)  NOT NULL DEFAULT '',
  work_order_date      DATE          DEFAULT NULL,
  period_of_completion VARCHAR(100)  DEFAULT '',
  pass_order_no        VARCHAR(100)  DEFAULT NULL,
  pass_order_date      DATE          DEFAULT NULL,
  total_amount         DECIMAL(15,2) NOT NULL DEFAULT 0,
  amount_words         TEXT,
  payment_mode         VARCHAR(20)   DEFAULT 'Cash',
  prepared_by          VARCHAR(150)  DEFAULT '',
  remarks              TEXT,
  memo_status          ENUM('pending','provisional','disbursed') DEFAULT 'pending',
  approved_by          INT           DEFAULT NULL,
  approved_at          DATETIME      DEFAULT NULL,
  provisional_at       DATETIME      DEFAULT NULL,
  provisional_by       INT           DEFAULT NULL,
  disbursed_at         DATETIME      DEFAULT NULL,
  disbursed_by         INT           DEFAULT NULL,
  disbursement_ref     VARCHAR(100)  DEFAULT NULL,
  cheque_number        VARCHAR(50)   DEFAULT NULL,
  cheque_date          DATE          DEFAULT NULL,
  bank_name            VARCHAR(100)  DEFAULT NULL,
  branch_name          VARCHAR(100)  DEFAULT NULL,
  utr_number           VARCHAR(50)   DEFAULT NULL,
  account_number       VARCHAR(50)   DEFAULT NULL,
  ifsc_code            VARCHAR(20)   DEFAULT NULL,
  created_by           INT           DEFAULT NULL,
  created_at           TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sd_memo_lines (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  sd_memo_id           INT           NOT NULL,
  line_no              INT           NOT NULL DEFAULT 1,
  sd_type              VARCHAR(20)   NOT NULL DEFAULT 'SD',
  description          VARCHAR(500)  DEFAULT '',
  amount               DECIMAL(15,2) NOT NULL DEFAULT 0,
  amount_words         TEXT,
  FOREIGN KEY (sd_memo_id) REFERENCES sd_memos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Add extended columns to sd_memo_lines (safe if already exist)
ALTER TABLE sd_memo_lines
  ADD COLUMN IF NOT EXISTS work_order_no        VARCHAR(100)  DEFAULT '' AFTER description,
  ADD COLUMN IF NOT EXISTS work_order_date      DATE          DEFAULT NULL AFTER work_order_no,
  ADD COLUMN IF NOT EXISTS pass_order_no        VARCHAR(100)  DEFAULT '' AFTER work_order_date,
  ADD COLUMN IF NOT EXISTS pass_order_date      DATE          DEFAULT NULL AFTER pass_order_no,
  ADD COLUMN IF NOT EXISTS period_of_completion VARCHAR(100)  DEFAULT '' AFTER pass_order_date,
  ADD COLUMN IF NOT EXISTS sd_percentage        DECIMAL(6,3)  DEFAULT NULL AFTER period_of_completion,
  ADD COLUMN IF NOT EXISTS contract_value_ref   DECIMAL(15,2) DEFAULT NULL AFTER sd_percentage,
  ADD COLUMN IF NOT EXISTS calculated_amount    DECIMAL(15,2) DEFAULT NULL AFTER contract_value_ref,
  ADD COLUMN IF NOT EXISTS actually_collected   DECIMAL(15,2) DEFAULT NULL AFTER calculated_amount;

-- ── 6. Per-user form access preferences ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS user_form_prefs (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  user_id  INT         NOT NULL,
  form_id  VARCHAR(50) NOT NULL,
  UNIQUE KEY uq_user_form (user_id, form_id),
  INDEX idx_user_id (user_id)
) ENGINE=InnoDB;

-- ============================================================
--  VERIFICATION QUERIES (optional, run after above)
-- ============================================================
-- SELECT role, COUNT(*) FROM users GROUP BY role;
-- SHOW COLUMNS FROM cash_memos LIKE 'pass_order%';
-- SHOW COLUMNS FROM contractor_payment_memos LIKE 'bill_type';
-- SHOW TABLES LIKE 'sd_%';
-- SHOW TABLES LIKE 'user_form_prefs';
-- ============================================================

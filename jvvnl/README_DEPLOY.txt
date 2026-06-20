================================================================
 JVVNL AO Portal — Final Deployment Package
 Complete with all features developed in this session
================================================================

DEPLOYMENT STEPS
----------------
Step 1: Run MIGRATION_ALL.sql in phpMyAdmin
  - Open http://localhost/phpmyadmin
  - Click your database (e.g. jvvnl)
  - Click SQL tab
  - Paste contents of MIGRATION_ALL.sql and click Go
  - Should complete with no errors

Step 2: Replace project folder
  - Stop Apache in XAMPP (optional but safe)
  - Delete existing htdocs/jvvnl/ folder
  - Copy this jvvnl/ folder into htdocs/
  - Start Apache

Step 3: Verify
  - Open http://localhost/jvvnl/
  - Log in as ADMIN
  - Check sidebar shows all menu items
  - Go to Admin → User Form Preferences → check Form Access tab


FOLDER STRUCTURE
----------------
htdocs/
└── jvvnl/
    ├── MIGRATION_ALL.sql          ← Run this FIRST in phpMyAdmin
    ├── README_DEPLOY.txt          ← This file
    ├── includes/
    │   ├── functions.php          ← Modified
    │   └── header.php             ← Modified
    ├── admin/
    │   ├── user_bh_prefs.php      ← Modified (Form Access tab added)
    │   └── revert_memo.php        ← NEW
    ├── new_sd_memo.php            ← NEW
    ├── print_sd_memo.php          ← NEW
    ├── sd_memo_list.php           ← NEW
    ├── ajax_sd_dedup.php          ← NEW
    ├── ajax_sd_calc.php           ← NEW
    ├── ajax_contractor_dedup.php  ← NEW
    └── ... (all other files)


COMPLETE CHANGE LOG
-------------------

1. BUDGET — Pending memos lock budget immediately
   File: includes/functions.php
   Pending memos now count as "used" in get_budget_available().
   Budget is reserved the moment AO creates memo, not just when cashier
   makes it provisional. Deleting a pending memo releases it back.

2. BUDGET — Circle-level pool display fixed
   Files: ajax_budget.php, new_memo.php, new_memo_nonom.php,
          admin/budget_allot.php, subdivision_dashboard.php
   When budget is at circle level (not allotted to specific subdivision),
   the form panel now shows the shared pool correctly — one balance
   shared across all subdivisions, not each subdivision seeing full amount.

3. PRINT MEMO — Live budget calculation
   File: print_memo.php
   Printed memo now shows live current balance instead of frozen
   snapshot from creation time. Balance updates after cashier makes
   memo provisional.

4. REVERT PROVISIONAL MEMO — Admin panel page
   File: admin/revert_memo.php (NEW)
   Admin can revert a provisional memo back to pending (e.g. if
   cashier made it provisional by mistake). Requires a reason which
   is logged in audit trail. Budget is immediately released.

5. CASHIER — WIM approve/delete modal fix
   File: wim_list.php
   WIM Approve and Delete buttons no longer use browser confirm()
   dialog (which showed "don't show again" and could be blocked).
   Now use proper HTML modals.

6. PASS ORDER NO & DATE — Cash memo form and print
   Files: new_memo.php, new_memo_nonom.php, print_memo.php
   Pass Order No. and Pass Order Date fields added to cash memo form.
   Appear on printed memo between Purpose and Payment Mode.
   DB: ALTER TABLE cash_memos ADD pass_order_no, pass_order_date

7. ROLE CHANGES
   Files: admin/users.php, setup.php, migrate.php, migrate_v3.php
   JOA → JRA (Junior Office Assistant → Junior Revenue Assistant)
   JE  → IA  (Junior Engineer → Inspector/Assistant)
   New roles added: AAO-I, AAO-II
   DB: UPDATE users SET role, ALTER TABLE users MODIFY role ENUM

8. CONTRACTOR MEMO — Bill Type field
   File: contractor_memo_new.php, contractor_memo_print.php,
         contractor_memo_list.php, ajax_contractor_dedup.php (NEW)
   New mandatory field: Bill Type (1st Running / 2nd Running /
   3rd Running / 4th Running / Final Bill / Other)
   DB: ALTER TABLE contractor_payment_memos ADD bill_type, dedup_hash

9. CONTRACTOR MEMO — Contract value ceiling validation
   Files: contractor_memo_new.php, ajax_contractor_dedup.php
   Three-layer protection against double-spending:
   a) Same bill type can only be passed once per work order
   b) Final Bill blocks all further bills on that work order
   c) Sum of G-Schedule amounts across ALL financial years must not
      exceed work order sanctioned amount (contract value)
   Live display shows running bill history as AO types work order.
   Work Order No. is now MANDATORY on all contractor memos.

10. SD/MD PAYMENT MEMO — Complete new feature
    Files: new_sd_memo.php, print_sd_memo.php, sd_memo_list.php,
           ajax_sd_dedup.php, ajax_sd_calc.php (all NEW)
    New memo type for Security Deposit and Mobilisation Deposit payments.
    - Form matches cash memo interface style exactly
    - Per-line fields: Work Order No, Pass Order No, SD % rate,
      Contract Value, Calculated Amount, Actually Collected from bills
    - "Fetch from Running Bills" auto-calculates payable from
      contractor_payment_memos.security_deposit_amount
    - Three-layer validation (same as contractor memo) across ALL FYs
    - Printed memo shows % rate, calculated, collected, payable columns
    - Register with tabs (All/Pending/Provisional/Disbursed), search,
      CSV export, SD Lines register (each line searchable), smart SQL
    - Full cashier workflow: Pending → Provisional → Disbursed
    - Revert button for admin in cashier SD queue
    DB: CREATE TABLE sd_memos, sd_memo_lines

11. FORM PREFERENCES — Per-user form access control
    Files: includes/functions.php, includes/header.php,
           admin/user_bh_prefs.php
    Admin can now control which forms each user sees in their sidebar.
    New "Form Access" tab in Admin → User Form Preferences.
    SD/MD Memo forms added to global tab visibility settings.
    DB: CREATE TABLE user_form_prefs

================================================================

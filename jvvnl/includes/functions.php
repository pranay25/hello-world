<?php
// ── Number to Words (Indian System) ──────────────────────────────────────────
function _n2w($n){
    $ones=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten',
           'Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    if(!$n)return'';
    if($n<20)return$ones[$n].' ';
    if($n<100)return$tens[intval($n/10)].($n%10?' '.$ones[$n%10]:'').' ';
    if($n<1000)return$ones[intval($n/100)].' Hundred '._n2w($n%100);
    if($n<100000)return _n2w(intval($n/1000)).'Thousand '._n2w($n%1000);
    if($n<10000000)return _n2w(intval($n/100000)).'Lakh '._n2w($n%100000);
    return _n2w(intval($n/10000000)).'Crore '._n2w($n%10000000);
}
function number_to_words($amount){
    $amount=floatval($amount);
    $rupees=intval($amount);
    $paise=round(($amount-$rupees)*100);
    $w='Rupees '.trim(_n2w($rupees));
    if($paise>0)$w.=' and '.trim(_n2w($paise)).' Paise';
    return $w.' Only';
}

// ── Financial Year ────────────────────────────────────────────────────────────
function get_financial_year(){
    // Fallback FY from system date
    $m=intval(date('n'));$y=intval(date('Y'));
    $fallback=$m>=4?substr($y,2).'-'.substr($y+1,2):substr($y-1,2).'-'.substr($y,2);

    static $cached_fy = null;
    if($cached_fy !== null) return $cached_fy;

    // Prefer app-configured FY (set during FY rollover)
    try{
        if(function_exists('get_db')){
            $pdo=get_db();
            $s=$pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key='current_fy' LIMIT 1");
            $s->execute();
            $v=trim((string)$s->fetchColumn());
            if(preg_match('/^\d{2}-\d{2}$/',$v)){
                $cached_fy=$v;
                return $cached_fy;
            }
        }
    }catch(Throwable $e){
        // Ignore and keep fallback FY when settings table/key is unavailable.
    }

    $cached_fy = $fallback;
    return $cached_fy;
}

// ── App Settings Helpers ─────────────────────────────────────────────────────
function app_setting_get(PDO $pdo, string $key, $default = null) {
    try {
        $s = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key=? LIMIT 1");
        $s->execute([$key]);
        $v = $s->fetchColumn();
        return ($v === false || $v === null) ? $default : $v;
    } catch (Throwable $e) {
        return $default;
    }
}

function app_setting_set(PDO $pdo, string $key, string $value, ?int $updated_by = null): bool {
    try {
        $pdo->prepare("INSERT INTO app_settings (setting_key,setting_value,updated_by) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)")
            ->execute([$key, $value, $updated_by]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function get_default_tab_visibility(): array {
    return [
        // Main (non-admin) tabs
        'dashboard'            => 1,
        'new_memo'             => 1,
        'new_wim'              => 1,
        'wim_list'             => 1,
        'subdivision_dashboard'=> 1,
        'contractor_memo_new'  => 1,
        'contractor_memo_list' => 1,
        'memo_list'            => 1,
        'budget'               => 0, // Hidden by default for non-admin roles.
        'reports'              => 1,
        'my_preferences'       => 1,
        // SD/MD Payment Memos
        'new_sd_memo'          => 1,
        'sd_memo_list'         => 1,
        // SE panel tabs
        'se_dashboard'         => 1,
        // Cashier tab
        'cashier'              => 1,
    ];
}

// ── Per-user form visibility ────────────────────────────────────────────────
// Returns array of form_ids the user is allowed to see.
// Empty = all forms visible (default). Populated = only those forms visible.
function get_user_form_prefs(PDO $pdo, int $user_id): array {
    try {
        $s = $pdo->prepare('SELECT form_id FROM user_form_prefs WHERE user_id=?');
        $s->execute([$user_id]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
}

function user_can_see_form(PDO $pdo, int $user_id, string $form_id): bool {
    $prefs = get_user_form_prefs($pdo, $user_id);
    if (empty($prefs)) return true; // no restriction = all visible
    return in_array($form_id, $prefs, true);
}

// All known forms with labels for the preference UI
function get_all_forms(): array {
    return [
        // group => [ [id, label, description], ... ]
        'Memo for Payment' => [
            ['new_memo',           'New Memo for Payment',    'Create O&M payment / advance requisition memos'],
            ['memo_list',          'All Memos',               'View and manage all memos for payment'],
        ],
        'WIM' => [
            ['new_wim',            'New WIM',                 'Create Work Issue Memos'],
            ['wim_list',           'WIM Register',            'View and manage WIM register'],
        ],
        'Contractor Memos' => [
            ['contractor_memo_new', 'New Contractor Memo',   'Create contractor payment memos'],
            ['contractor_memo_list','Contractor Memo List',  'View contractor payment register'],
        ],
        'SD/MD Payment' => [
            ['new_sd_memo',        'New SD/MD Memo',          'Create Security/Mobilisation Deposit payment memos'],
            ['sd_memo_list',       'SD/MD Memo List',         'View SD/MD payment register'],
        ],
        'Reports & Dashboard' => [
            ['subdivision_dashboard','Subdivision Dashboard', 'View subdivision budget dashboard'],
            ['reports',            'Reports',                 'Access reports section'],
            ['budget',             'Budget Control',          'View budget control (admin-only by default)'],
        ],
    ];
}

function get_tab_visibility(PDO $pdo): array {
    $defaults = get_default_tab_visibility();
    $raw = app_setting_get($pdo, 'tab_visibility_json', '');
    if (!is_string($raw) || trim($raw) === '') {
        return $defaults;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return $defaults;
    }
    $out = $defaults;
    foreach ($decoded as $k => $v) {
        if (array_key_exists($k, $out)) {
            $out[$k] = intval($v) ? 1 : 0;
        }
    }
    // Budget tab must remain hidden for non-admin access unless explicitly enabled.
    if (!isset($out['budget'])) {
        $out['budget'] = 0;
    }
    return $out;
}

function save_tab_visibility(PDO $pdo, array $visibility, int $updated_by): bool {
    $defaults = get_default_tab_visibility();
    $clean = [];
    foreach ($defaults as $k => $def) {
        $clean[$k] = intval($visibility[$k] ?? 0) ? 1 : 0;
    }
    return app_setting_set($pdo, 'tab_visibility_json', json_encode($clean), $updated_by);
}

function is_tab_visible(array $visibility, string $tab_id, bool $fallback = true): bool {
    if (!array_key_exists($tab_id, $visibility)) {
        return $fallback;
    }
    return intval($visibility[$tab_id]) === 1;
}

// ── AO Number ────────────────────────────────────────────────────────────────
function get_next_ao_number($pdo,$subdiv_code){
    $fy=get_financial_year();
    $stmt=$pdo->prepare("SELECT COUNT(*) FROM cash_memos WHERE subdiv_code=? AND financial_year=?");
    $stmt->execute([$subdiv_code,$fy]);
    return $subdiv_code.'/'.str_pad($stmt->fetchColumn()+1,3,'0',STR_PAD_LEFT).'/'.$fy;
}

/** Next system AO for contractor/vendor payment memos (CNT/SUB/###/YY-YY). */
function get_next_contractor_ao_number($pdo, $subdiv_code) {
    $fy = get_financial_year();
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM contractor_payment_memos WHERE subdiv_code=? AND financial_year=?");
        $stmt->execute([$subdiv_code, $fy]);
        $n = intval($stmt->fetchColumn()) + 1;
    } catch (Throwable $e) {
        $n = 1;
    }
    return 'CNT/' . $subdiv_code . '/' . str_pad((string)$n, 3, '0', STR_PAD_LEFT) . '/' . $fy;
}

/**
 * Contractor memo financials.
 *
 * @param string $mode 'standard' — ESIC/EDLI/PF/others in base; GST % of gross; net = gross − GST TDS − SD − other TDS (17–18 on gross).
 *                    'simplified' — gross = claimed + GST% of claimed; net = gross − IT − SD − PF − GST TDS (all % of claimed; lines 13–15,18–19 informational).
 */
function contractor_compute_financials($claimed, array $pcts, $mode = 'standard') {
    $claimed = floatval($claimed);
    $r = function ($k) use ($pcts) { return floatval($pcts[$k] ?? 0); };
    $from_claimed = function ($rate) use ($claimed) {
        return round($claimed * $rate / 100.0, 2);
    };

    if ($mode === 'simplified') {
        $gst_amount = $from_claimed($r('gst_pct'));
        $gross_amount = round($claimed + $gst_amount, 2);
        $income_tax_amount = $from_claimed($r('income_tax_pct'));
        $security_deposit_amount = $from_claimed($r('security_deposit_pct'));
        $pf_amount = $from_claimed($r('pf_pct'));
        $gst_tds_amount = $from_claimed($r('gst_tds_pct'));
        $esic_amount = $from_claimed($r('esic_pct'));
        $edli_amount = $from_claimed($r('edli_pct'));
        $others_amount = $from_claimed($r('others_pct'));
        $other_tds_amount = $from_claimed($r('other_tds_pct'));
        $net_amount = round(
            $gross_amount - $income_tax_amount - $security_deposit_amount - $pf_amount - $gst_tds_amount,
            2
        );

        return [
            'income_tax_amount' => $income_tax_amount,
            'security_deposit_amount' => $security_deposit_amount,
            'esic_amount' => $esic_amount,
            'edli_amount' => $edli_amount,
            'pf_amount' => $pf_amount,
            'gst_amount' => $gst_amount,
            'others_amount' => $others_amount,
            'gross_amount' => $gross_amount,
            'gst_tds_amount' => $gst_tds_amount,
            'other_tds_amount' => $other_tds_amount,
            'net_amount' => $net_amount,
        ];
    }

    $income_tax_amount = $from_claimed($r('income_tax_pct'));
    $security_deposit_amount = $from_claimed($r('security_deposit_pct'));
    $esic_amount = $from_claimed($r('esic_pct'));
    $edli_amount = $from_claimed($r('edli_pct'));
    $pf_amount = $from_claimed($r('pf_pct'));
    $others_amount = $from_claimed($r('others_pct'));

    $base_before_gst = round($claimed + $esic_amount + $edli_amount + $pf_amount + $others_amount, 2);
    $gst_rate = $r('gst_pct');
    if ($gst_rate >= 99.999999 || $gst_rate < 0) {
        $gst_amount = 0.0;
        $gross_amount = $base_before_gst;
    } else {
        $den = 1.0 - ($gst_rate / 100.0);
        $gross_amount = $den > 0 ? round($base_before_gst / $den, 2) : $base_before_gst;
        $gst_amount = round($gross_amount * $gst_rate / 100.0, 2);
        $gross_amount = round($base_before_gst + $gst_amount, 2);
    }

    $gst_tds_amount = round($gross_amount * $r('gst_tds_pct') / 100.0, 2);
    $other_tds_amount = round($gross_amount * $r('other_tds_pct') / 100.0, 2);
    $net_amount = round($gross_amount - $gst_tds_amount - $security_deposit_amount - $other_tds_amount, 2);

    return [
        'income_tax_amount' => $income_tax_amount,
        'security_deposit_amount' => $security_deposit_amount,
        'esic_amount' => $esic_amount,
        'edli_amount' => $edli_amount,
        'pf_amount' => $pf_amount,
        'gst_amount' => $gst_amount,
        'others_amount' => $others_amount,
        'gross_amount' => $gross_amount,
        'gst_tds_amount' => $gst_tds_amount,
        'other_tds_amount' => $other_tds_amount,
        'net_amount' => $net_amount,
    ];
}

// ── Budget Helpers ────────────────────────────────────────────────────────────
function get_budget_available($pdo,$budget_head_code,$subdiv_code=null,$exclude_id=null,$exclude_contractor_id=null){
    // Check if subdivision-level allotment exists
    if($subdiv_code){
        $fy=get_financial_year();
        $s=$pdo->prepare("SELECT allotted FROM budget_allotments WHERE subdiv_code=? AND budget_head_code=? AND financial_year=?");
        $s->execute([$subdiv_code,$budget_head_code,$fy]);
        $sub_allot=$s->fetchColumn();
        if($sub_allot!==false){
            // Use subdivision allotment
            $allotted=floatval($sub_allot);
            $used = get_budget_used($pdo, $budget_head_code, $subdiv_code, ['pending','provisional','disbursed'], $exclude_id, $exclude_contractor_id);
            return $allotted - $used;
        }
    }
    // Fall back to total budget head
    $s=$pdo->prepare("SELECT allotted FROM budget_heads WHERE code=?");
    $s->execute([$budget_head_code]);
    $allotted=floatval($s->fetchColumn()??0);
    $used = get_budget_used($pdo, $budget_head_code, null, ['pending','provisional','disbursed'], $exclude_id, $exclude_contractor_id);
    return $allotted - $used;
}

function get_budget_used($pdo,$budget_head_code,$subdiv_code=null,$status_filter=null,$exclude_memo_id=null,$exclude_contractor_id=null){
    // Fallback for installations where memo_budget_lines is not migrated yet.
    $legacy_q="SELECT COALESCE(SUM(amount),0) FROM cash_memos WHERE budget_head_code=?";
    $legacy_p=[$budget_head_code];
    if($subdiv_code){$legacy_q.=" AND subdiv_code=?";$legacy_p[]=$subdiv_code;}
    if($status_filter){
        $placeholders=implode(',',array_fill(0,count($status_filter),'?'));
        $legacy_q.=" AND memo_status IN ($placeholders)";
        $legacy_p=array_merge($legacy_p,$status_filter);
    }
    if($exclude_memo_id){$legacy_q.=" AND id!=?";$legacy_p[]=$exclude_memo_id;}

    try{
    $where_single = ["cm.budget_head_code=?"];
    $params_single = [$budget_head_code];

    $where_lines = ["mbl.budget_head_code=?"];
    $params_lines = [$budget_head_code];

    if($subdiv_code){
        $where_single[]="cm.subdiv_code=?";
        $where_lines[]="cm.subdiv_code=?";
        $params_single[]=$subdiv_code;
        $params_lines[]=$subdiv_code;
    }
    if($status_filter){
        $placeholders=implode(',',array_fill(0,count($status_filter),'?'));
        $where_single[]="cm.memo_status IN ($placeholders)";
        $where_lines[]="cm.memo_status IN ($placeholders)";
        $params_single=array_merge($params_single,$status_filter);
        $params_lines=array_merge($params_lines,$status_filter);
    }
    if($exclude_memo_id){
        $where_single[]="cm.id!=?";
        $where_lines[]="cm.id!=?";
        $params_single[]=$exclude_memo_id;
        $params_lines[]=$exclude_memo_id;
    }

    // Single-head memos only (no split lines present)
    $q_single="SELECT COALESCE(SUM(cm.amount),0)
        FROM cash_memos cm
        WHERE ".implode(' AND ',$where_single)."
          AND NOT EXISTS (SELECT 1 FROM memo_budget_lines x WHERE x.memo_id=cm.id)";
    $s1=$pdo->prepare($q_single); $s1->execute($params_single);
    $single_used=floatval($s1->fetchColumn());

    // Split-head memos from detail lines
    $q_lines="SELECT COALESCE(SUM(mbl.amount),0)
        FROM memo_budget_lines mbl
        INNER JOIN cash_memos cm ON cm.id=mbl.memo_id
        WHERE ".implode(' AND ',$where_lines);
    $s2=$pdo->prepare($q_lines); $s2->execute($params_lines);
    $line_used=floatval($s2->fetchColumn());

    $contractor_used = 0.0;
    try {
        $wc = ["cpm.work_type='departmental'", "cpm.budget_head_code IS NOT NULL", "cpm.budget_head_code=?"];
        $pc = [$budget_head_code];
        if ($subdiv_code) {
            $wc[] = "cpm.subdiv_code=?";
            $pc[] = $subdiv_code;
        }
        if ($status_filter) {
            $ph = implode(',', array_fill(0, count($status_filter), '?'));
            $wc[] = "cpm.memo_status IN ($ph)";
            $pc = array_merge($pc, $status_filter);
        }
        if ($exclude_contractor_id) {
            $wc[] = "cpm.id!=?";
            $pc[] = $exclude_contractor_id;
        }
        $qco = "SELECT COALESCE(SUM(cpm.net_amount),0) FROM contractor_payment_memos cpm WHERE " . implode(' AND ', $wc);
        $sco = $pdo->prepare($qco);
        $sco->execute($pc);
        $contractor_used = floatval($sco->fetchColumn());
    } catch (Throwable $e) {
        $contractor_used = 0.0;
    }

    return $single_used + $line_used + $contractor_used;
    }catch(PDOException $e){
        $s=$pdo->prepare($legacy_q);$s->execute($legacy_p);
        return floatval($s->fetchColumn());
    }
}

function get_subdiv_allotment($pdo,$subdiv_code,$budget_head_code){
    $fy=get_financial_year();
    $s=$pdo->prepare("SELECT allotted FROM budget_allotments WHERE subdiv_code=? AND budget_head_code=? AND financial_year=?");
    $s->execute([$subdiv_code,$budget_head_code,$fy]);
    return floatval($s->fetchColumn()??0);
}

// ── Formatting ────────────────────────────────────────────────────────────────
function fmt($n){return'₹'.number_format(floatval($n),2,'.',',');}
function fmt_lakh($n){
    $n=floatval($n);
    if($n>=10000000)return number_format($n/10000000,2).'Cr';
    if($n>=100000)return number_format($n/100000,2).'L';
    return number_format($n,0,'.',',');
}
function fmt_date($d){return $d?date('d M Y',strtotime($d)):'—';}
function fmt_datetime($d){return $d?date('d M Y, h:i A',strtotime($d)):'—';}
function e($s){return htmlspecialchars($s??'',ENT_QUOTES,'UTF-8');}
function clean_person_name($name){
    $n = trim((string)($name ?? ''));
    if ($n === '') return '';
    // Remove leading salutations (repeat-safe), e.g. Sh., Shri, Smt., Km., Mr., Mrs., Ms.
    $n = preg_replace('/^((shri|sh|smt|km|kumari|mr|mrs|ms)\.?\s+)+/i', '', $n);
    return trim((string)$n);
}
function e_person($name){
    return e(clean_person_name($name));
}

// ── Flash Messages ────────────────────────────────────────────────────────────
function set_flash($type,$msg){$_SESSION['flash']=['type'=>$type,'msg'=>$msg];}
function get_flash(){if(!empty($_SESSION['flash'])){$f=$_SESSION['flash'];unset($_SESSION['flash']);return $f;}return null;}
function show_flash(){
    $f=get_flash();if(!$f)return;
    $map=['success'=>'#f0fdf4:#166534:#bbf7d0','error'=>'#fef2f2:#991b1b:#fecaca','warn'=>'#fffbeb:#92400e:#fde68a'];
    [$bg,$col,$border]=explode(':',$map[$f['type']]??$map['success']);
    echo "<div style='background:$bg;color:$col;border:1px solid $border;padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:13px;font-weight:500'>".e($f['msg'])."</div>";
}

// ── Role Checks ───────────────────────────────────────────────────────────────
/** System administrator — User Management, backup, SQL editor, FY rollover, etc. Not the same as AO (Accounts Officer). */
function is_admin(){return ($_SESSION['user_role']??'')==='ADMIN';}

/** Accounts Officer — operational approvals; does not receive system admin panel. */
function is_ao(){return ($_SESSION['user_role']??'')==='AO';}

/** Edit pending cash memos — allowed for AO and ADMIN (ADMIN may also use Edit Memo during support). */
function can_edit_pending_memo(){return in_array($_SESSION['user_role']??'', ['AO','ADMIN']);}

function is_cashier(){return ($_SESSION['user_role']??'')==='CASHIER';}

function require_admin(){if(!is_admin()){set_flash('error','Access denied. Administrator only.');header('Location: /jvvnl/dashboard.php');exit;}}

function require_pending_memo_editor(){if(!can_edit_pending_memo()){set_flash('error','Access denied.');header('Location: /jvvnl/memo_list.php');exit;}}
function require_not_cashier(){if(is_cashier()){header('Location: /jvvnl/cashier.php');exit;}}

// ── Status Badge ──────────────────────────────────────────────────────────────
function status_badge($s){
    $map=['pending'=>'#fffbeb:#92400e','provisional'=>'#eff6ff:#1d4ed8','disbursed'=>'#f0fdf4:#166534'];
    $labels=['pending'=>'Pending','provisional'=>'Provisional','disbursed'=>'Disbursed'];
    [$bg,$col]=explode(':',$map[$s]??'#f1f5f9:#475569');
    $label=$labels[$s]??$s;
    return "<span style='background:$bg;color:$col;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600'>$label</span>";
}
function payment_badge($mode){
    $map=['Cash'=>'#f0fdf4:#166534','Cheque'=>'#eff6ff:#1d4ed8','RTGS/NEFT'=>'#fdf4ff:#7c3aed'];
    [$bg,$col]=explode(':',$map[$mode]??'#f1f5f9:#475569');
    return "<span style='background:$bg;color:$col;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600'>$mode</span>";
}

// ── CSRF Protection (Enhancement 5) ──────────────────────────────────────────
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function verify_csrf_token() {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || $token !== ($_SESSION['csrf_token'] ?? '')) {
        set_flash('error', 'Security check failed. Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $safe = '/jvvnl/dashboard.php';
        $path = $ref !== '' ? (parse_url($ref, PHP_URL_PATH) ?? '') : '';
        if ($path !== '' && str_starts_with($path, '/jvvnl')) {
            $safe = $ref;
        }
        header('Location: ' . $safe); exit;
    }
    unset($_SESSION['csrf_token']); // Regenerate on next call
}
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

// ── Audit Log (Enhancement 6) ─────────────────────────────────────────────────
function audit($pdo, $action, $entity_type, $entity_id, $old=null, $new=null) {
    try {
        $pdo->prepare("INSERT INTO audit_log (user_id,user_name,user_role,action,entity_type,entity_id,old_values,new_values,ip_address)
            VALUES (?,?,?,?,?,?,?,?,?)")->execute([
            $_SESSION['user_id']   ?? 0,
            $_SESSION['user_name'] ?? 'System',
            $_SESSION['user_role'] ?? '',
            $action, $entity_type, $entity_id,
            $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
            $new  ? json_encode($new,  JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? ''
        ]);
    } catch (PDOException $e) {
        error_log("audit() failed: " . $e->getMessage());
    }
}

// ── SE role helpers ───────────────────────────────────────────────────────────
function is_se() { return ($_SESSION['user_role'] ?? '') === 'SE'; }

// ── Per-user budget head preferences ─────────────────────────────────────────
/**
 * Returns the budget heads to show in dropdown for the given user.
 * If the user has saved preferences, only those heads are returned.
 * If no preferences are saved, ALL heads are returned (safe fallback).
 * Also safe if the prefs table does not yet exist (migration not run).
 */
function get_user_budget_heads(PDO $pdo, int $user_id): array {
    try {
        $s = $pdo->prepare('SELECT budget_head_code FROM user_budget_head_prefs WHERE user_id = ?');
        $s->execute([$user_id]);
        $codes = $s->fetchAll(PDO::FETCH_COLUMN);
        if (empty($codes)) {
            return $pdo->query('SELECT * FROM budget_heads ORDER BY name')->fetchAll();
        }
        $ph = implode(',', array_fill(0, count($codes), '?'));
        $st = $pdo->prepare("SELECT * FROM budget_heads WHERE code IN ($ph) ORDER BY name");
        $st->execute($codes);
        return $st->fetchAll();
    } catch (PDOException $e) {
        // Prefs table missing (migration not run yet) — return all heads
        return $pdo->query('SELECT * FROM budget_heads ORDER BY name')->fetchAll();
    }
}

/**
 * Returns the subdivisions to show in dropdown for the given user.
 * If the user has saved preferences, only those subdivisions are returned.
 * If no preferences are saved, ALL subdivisions are returned (safe fallback).
 * Also safe if the prefs table does not yet exist (migration not run).
 */
function get_user_subdivisions(PDO $pdo, int $user_id): array {
    try {
        $s = $pdo->prepare('SELECT subdiv_code FROM user_subdiv_prefs WHERE user_id = ?');
        $s->execute([$user_id]);
        $codes = $s->fetchAll(PDO::FETCH_COLUMN);
        if (empty($codes)) {
            return $pdo->query('SELECT * FROM subdivisions ORDER BY name')->fetchAll();
        }
        $ph = implode(',', array_fill(0, count($codes), '?'));
        $st = $pdo->prepare("SELECT * FROM subdivisions WHERE code IN ($ph) ORDER BY name");
        $st->execute($codes);
        return $st->fetchAll();
    } catch (PDOException $e) {
        // Prefs table missing (migration not run yet) — return all subdivisions
        return $pdo->query('SELECT * FROM subdivisions ORDER BY name')->fetchAll();
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// WIM MODULE — Work Identification Memo
// ═══════════════════════════════════════════════════════════════════════════

/** AO approves WIM operationally; ADMIN may also act for support. */
function can_manage_wim_workflow() {
    $r = $_SESSION['user_role'] ?? '';
    return ($r === 'AO' || $r === 'ADMIN');
}

function get_next_wim_number($pdo, $subdiv_code, $budget_head_code = '', $is_deposit_work = false) {
    $fy = get_financial_year();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM wim_memos WHERE subdiv_code=? AND financial_year=?');
    $stmt->execute([$subdiv_code, $fy]);
    $n = intval($stmt->fetchColumn()) + 1;
    $suffix = $is_deposit_work ? 'DW' : trim((string)$budget_head_code);
    if ($suffix === '') {
        $suffix = 'NA';
    }
    return 'WIM/' . $subdiv_code . '/' . str_pad((string) $n, 3, '0', STR_PAD_LEFT) . '/' . $fy . '/' . $suffix;
}

/** Sum WIM amounts consuming budget (pending/approved/issued), optional subdiv; exclude one row when editing. */
function get_wim_budget_used($pdo, $budget_head_code, $subdiv_code = null, $exclude_wim_id = null) {
    try {
        $q = "SELECT COALESCE(SUM(
                CASE WHEN budget_head_code=?
                     THEN COALESCE(primary_head_amount, amount, 0)
                     ELSE 0 END
                +
                CASE WHEN secondary_budget_head_code=?
                     THEN COALESCE(secondary_head_amount, 0)
                     ELSE 0 END
            ),0)
            FROM wim_memos
            WHERE wim_status IN ('pending','approved','issued')";
        $p = [$budget_head_code, $budget_head_code];
        if ($subdiv_code !== null && $subdiv_code !== '') {
            $q .= ' AND subdiv_code=?';
            $p[] = $subdiv_code;
        }
        if ($exclude_wim_id) {
            $q .= ' AND id!=?';
            $p[] = $exclude_wim_id;
        }
        $stmt = $pdo->prepare($q);
        $stmt->execute($p);
        return floatval($stmt->fetchColumn());
    } catch (PDOException $e) {
        // Backward compatibility before split-budget migration.
        $q = "SELECT COALESCE(SUM(amount),0) FROM wim_memos WHERE budget_head_code=? AND wim_status IN ('pending','approved','issued')";
        $p = [$budget_head_code];
        if ($subdiv_code !== null && $subdiv_code !== '') {
            $q .= ' AND subdiv_code=?';
            $p[] = $subdiv_code;
        }
        if ($exclude_wim_id) {
            $q .= ' AND id!=?';
            $p[] = $exclude_wim_id;
        }
        $stmt = $pdo->prepare($q);
        $stmt->execute($p);
        return floatval($stmt->fetchColumn());
    }
}

function wim_status_badge($s) {
    $map = [
        'pending'  => '#fffbeb:#92400e',
        'approved' => '#eff6ff:#1d4ed8',
        'issued'   => '#f0fdf4:#166534',
        'rejected' => '#fef2f2:#dc2626',
    ];
    $labels = ['pending'=>'Pending','approved'=>'Approved','issued'=>'Issued to Store','rejected'=>'Rejected'];
    $pair = isset($map[$s]) ? $map[$s] : '#f1f5f9:#475569';
    $parts = explode(':', $pair);
    $bg = $parts[0];
    $col = $parts[1];
    $label = isset($labels[$s]) ? $labels[$s] : ucfirst($s);
    return "<span style='background:$bg;color:$col;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600'>$label</span>";
}

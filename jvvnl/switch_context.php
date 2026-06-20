<?php
/**
 * switch_context.php
 * Toggles the active database context between O&M and Non-O&M.
 * Called via: /jvvnl/switch_context.php?ctx=non_om  (or ctx=om)
 * Redirects back to dashboard after switching.
 */
require_once __DIR__ . '/includes/auth.php';

$ctx = $_GET['ctx'] ?? 'om';
if (!in_array($ctx, ['om', 'non_om'], true)) $ctx = 'om';

$_SESSION['app_context'] = $ctx;

// Redirect to dashboard (or referrer if safe)
$back = $_SERVER['HTTP_REFERER'] ?? '';
$allowed_prefix = '/jvvnl/';
if ($back && parse_url($back, PHP_URL_PATH) !== null) {
    $path = parse_url($back, PHP_URL_PATH);
    if (str_starts_with($path, $allowed_prefix) && !str_contains($path, '..')) {
        header("Location: $back"); exit;
    }
}
header('Location: /jvvnl/dashboard.php'); exit;

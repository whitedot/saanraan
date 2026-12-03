#!/usr/bin/env php
<?php

declare(strict_types=1);

// Run the real request branches with deterministic boundary doubles; ledger
// transactions and idempotency are covered by check-asset-idempotency.php.
define('SR_ROOT', dirname(__DIR__, 2));
$errors = [];
function check_access(bool $ok, string $message): void { global $errors; if (!$ok) { $errors[] = $message; } }
function sr_request_method(): string { return $GLOBALS['case']['method'] ?? 'GET'; }
function sr_require_csrf(): void { if (!($GLOBALS['case']['csrf'] ?? true)) { throw new RuntimeException('http:400'); } }
function sr_get_string(string $key, int $limit): string { return (string) ($_GET[$key] ?? ''); }
function sr_post_string(string $key, int $limit): string { return (string) ($_POST[$key] ?? ''); }
function sr_post_string_without_truncation(string $key, int $limit): ?string { $value = (string) ($_POST[$key] ?? ''); return strlen($value) <= $limit ? $value : null; }
function sr_content_by_id(PDO $pdo, int $id): ?array { return $id === 7 ? ['id' => 7, 'slug' => 'paid-fixture', 'status' => $GLOBALS['case']['status'] ?? 'published', 'asset_charge_policy' => 'every_view'] : null; }
function sr_content_with_effective_settings(PDO $pdo, array $page): array { return $page; }
function sr_content_settings(PDO $pdo): array { return []; }
function sr_member_require_login(PDO $pdo): array { if (!($GLOBALS['case']['logged_in'] ?? true)) { throw new RuntimeException('login'); } return ['id' => 9]; }
function sr_content_require_view_identity(PDO $pdo, array $page, array $settings, ?array $account): ?array { if ($GLOBALS['case']['identity_denied'] ?? false) { throw new RuntimeException('http:403'); } return $account; }
function sr_content_asset_access_required(array $page): bool { return !($GLOBALS['case']['free'] ?? false); }
function sr_content_path(string $slug): string { return '/content/' . $slug; }
function sr_redirect(string $url): void { throw new RuntimeException('redirect:' . $url); }
function sr_render_error(int $code, string $message): void { throw new RuntimeException('http:' . $code); }
function sr_t(string $key): string { return $key; }
function sr_content_charge_view_access(PDO $pdo, array $page, int $id, bool $process, string $token = '', int $coupon = 0, bool $consume = true, bool $confirmed = false, bool $exchange = false): array {
    $GLOBALS['calls'][] = compact('process', 'token', 'coupon', 'consume', 'confirmed', 'exchange');
    if (($GLOBALS['case']['outcome'] ?? '') === 'paid' || (($GLOBALS['case']['outcome'] ?? '') === 'success' && $process)) { return ['allowed' => true, 'charged' => $process, 'confirmation_fingerprint' => 'server-fingerprint']; }
    if ($process && ($GLOBALS['case']['outcome'] ?? '') === 'shortage') { return ['allowed' => false, 'message' => '잔액 부족']; }
    return ['allowed' => false, 'error_key' => 'asset_confirmation_required', 'message' => sr_content_asset_confirmation_required_message()];
}
function sr_content_asset_confirmation_required_message(): string { return 'confirm'; }
function sr_content_member_group_evaluate_after_activity(PDO $pdo, int $id): void { $GLOBALS['evaluated'] = true; }
function sr_content_asset_policy_requires_confirmation(string $policy): bool { return true; }
function sr_content_mark_asset_confirmation_session(string $kind, int $account, int $id, string $fingerprint): void { $GLOBALS['pass'] = $fingerprint; }
function sr_public_layout_normalize_key(string $key): string { return $key; }
function sr_content_layout_disabled(string $key): bool { return false; }
function sr_public_layout_options(PDO $pdo): array { return []; }

$source = (string) file_get_contents(SR_ROOT . '/modules/content/actions/access-confirm.php');
$action = preg_replace('/^require_once .*;\R/m', '', $source);
$action = str_replace("include SR_ROOT . '/modules/content/views/access-confirm.php';", '$GLOBALS["rendered"] = true;', (string) $action);
$action = preg_replace('/^<\?php\s*/', '', (string) $action);
$run = static function (array $case, array $post = [], string $id = '7') use ($action): array {
    $GLOBALS['case'] = $case; $GLOBALS['calls'] = []; $GLOBALS['pass'] = ''; $GLOBALS['rendered'] = false; $GLOBALS['evaluated'] = false;
    $_GET = ['id' => $id]; $_POST = $post;
    $pdo = new PDO('sqlite::memory:');
    $exit = '';
    try { eval($action); } catch (RuntimeException $e) { $exit = $e->getMessage(); }
    return ['exit' => $exit, 'calls' => $GLOBALS['calls'], 'pass' => $GLOBALS['pass'], 'rendered' => $GLOBALS['rendered'], 'errors' => $accessErrors ?? []];
};
$r = $run([]); check_access($r['rendered'] && !$r['calls'][0]['process'] && !$r['calls'][0]['consume'], 'GET must only display a quote, without charging or consuming a reading pass.');
$r = $run(['method' => 'POST']); check_access($r['rendered'] && !$r['calls'][0]['process'], 'POST without explicit confirmation must not charge.');
$r = $run(['method' => 'POST', 'outcome' => 'success'], ['asset_confirm' => '1', 'asset_request_token' => str_repeat('a', 32), 'coupon_issue_id' => '2', 'asset_exchange_confirm' => '1']);
check_access($r['exit'] === 'redirect:/content/paid-fixture' && $r['pass'] === 'server-fingerprint' && $r['calls'][0]['coupon'] === 2 && $r['calls'][0]['exchange'], 'Confirmed payment must preserve coupon/exchange input and redirect with a reading pass.');
$r = $run(['outcome' => 'paid']); check_access($r['exit'] === 'redirect:/content/paid-fixture' && !$r['calls'][0]['process'], 'Existing entitlement must bypass payment.');
$r = $run(['method' => 'POST', 'outcome' => 'shortage'], ['asset_confirm' => '1']); check_access($r['rendered'] && $r['errors'] === ['잔액 부족'] && count($r['calls']) === 2 && !$r['calls'][1]['process'], 'Payment failure must remain on the confirmation page with an error and a fresh quote.');
foreach ([['method' => 'POST', 'csrf' => false], ['identity_denied' => true], ['logged_in' => false], ['status' => 'draft']] as $case) { $r = $run($case); check_access($r['exit'] !== '' && $r['calls'] === [], 'CSRF, identity, login and unpublished-content guards must run before payment.'); }
$r = $run([], [], 'invalid'); check_access($r['exit'] === 'http:404' && $r['calls'] === [], 'Invalid content ID must fail before payment.');
$r = $run(['free' => true]); check_access($r['exit'] === 'redirect:/content/paid-fixture' && $r['calls'] === [], 'Free content must bypass payment.');
$detail = (string) file_get_contents(SR_ROOT . '/modules/content/actions/view.php');
check_access(str_contains($detail, "sr_content_charge_view_access(\$pdo, \$page, (int) \$account['id'], false)") && !str_contains($detail, 'assetConfirmedPost'), 'Detail requests must not execute a charge.');
check_access(strpos($detail, 'sr_redirect(sr_content_access_confirmation_path(') < strpos($detail, "include SR_ROOT . '/modules/content/views/content-no-layout.php'"), 'Denied detail requests must redirect before any body renderer.');
$view = (string) file_get_contents(SR_ROOT . '/modules/content/views/access-confirm.php');
check_access(!str_contains($view, 'body_text') && !str_contains($view, 'contentComments') && !str_contains($view, 'role="dialog"'), 'Confirmation page must not render protected content, comments or a modal.');
if ($errors !== []) { fwrite(STDERR, implode("\n", $errors) . "\n"); exit(1); }
echo "Content access flow checks passed.\n";

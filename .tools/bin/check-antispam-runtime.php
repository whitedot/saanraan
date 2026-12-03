#!/usr/bin/env php
<?php

declare(strict_types=1);

define('SR_ROOT', dirname(__DIR__, 2));
chdir(SR_ROOT);

require_once SR_ROOT . '/core/helpers.php';
require_once SR_ROOT . '/modules/antispam/helpers.php';

$errors = [];

function sr_antispam_check_error(string $message): void
{
    global $errors;
    $errors[] = $message;
}

function sr_antispam_check_assert(bool $condition, string $message): void
{
    if (!$condition) {
        sr_antispam_check_error($message);
    }
}

function sr_antispam_check_read(string $path): string
{
    $content = file_get_contents(SR_ROOT . '/' . $path);
    if (!is_string($content)) {
        sr_antispam_check_error('Antispam check cannot read file: ' . $path);
        return '';
    }

    return $content;
}

function sr_antispam_check_session_answer(string $surface, string $formKey): string
{
    $stored = $_SESSION[sr_antispam_session_key($surface, $formKey)] ?? null;
    if (!is_array($stored)) {
        sr_antispam_check_error('Antispam math fixture session challenge is missing: ' . $formKey);
        return '';
    }

    $token = (string) ($stored['token'] ?? '');
    $expected = (string) ($stored['answer_hash'] ?? '');
    if ($token === '' || $expected === '') {
        sr_antispam_check_error('Antispam math fixture session challenge must store token and answer hash only.');
        return '';
    }

    for ($answer = 0; $answer <= 160; $answer++) {
        if (hash_equals($expected, hash_hmac('sha256', (string) $answer, $token))) {
            return (string) $answer;
        }
    }

    sr_antispam_check_error('Antispam math fixture could not derive bounded answer for: ' . $formKey);
    return '';
}

function sr_antispam_check_provider_result(array $codes): array
{
    return ['ok' => false, 'codes' => $codes];
}

function sr_antispam_check_pdo(array $settings, bool $providersEnabled = false): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec(
        'CREATE TABLE sr_modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_key TEXT NOT NULL,
            name TEXT NOT NULL,
            version TEXT NOT NULL,
            status TEXT NOT NULL,
            is_bundled INTEGER NOT NULL,
            installed_at TEXT NULL,
            updated_at TEXT NOT NULL
        )'
    );
    $pdo->exec(
        'CREATE TABLE sr_module_settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_id INTEGER NOT NULL,
            setting_key TEXT NOT NULL,
            setting_value TEXT NULL,
            value_type TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )'
    );
    $insertModule = $pdo->prepare('INSERT INTO sr_modules (module_key, name, version, status, is_bundled, installed_at, updated_at) VALUES (:module_key, :name, :version, :status, 1, :installed_at, :updated_at)');
    $insertModule->execute([
        'module_key' => 'antispam',
        'name' => 'Antispam',
        'version' => '2026.06.001',
        'status' => 'enabled',
        'installed_at' => '',
        'updated_at' => '',
    ]);
    $moduleId = (int) $pdo->lastInsertId();
    $insertModule->execute([
        'module_key' => 'member',
        'name' => 'Member',
        'version' => '2026.07.005',
        'status' => 'enabled',
        'installed_at' => '',
        'updated_at' => '',
    ]);
    if ($providersEnabled) {
        $insertModule->execute([
            'module_key' => 'antispam_captcha_providers',
            'name' => 'Antispam CAPTCHA Providers',
            'version' => '2026.06.001',
            'status' => 'enabled',
            'installed_at' => '',
            'updated_at' => '',
        ]);
    }

    $insertSetting = $pdo->prepare('INSERT INTO sr_module_settings (module_id, setting_key, setting_value, value_type, created_at, updated_at) VALUES (:module_id, :setting_key, :setting_value, :value_type, :created_at, :updated_at)');
    foreach ($settings as $key => $value) {
        $valueType = is_bool($value) ? 'bool' : (is_int($value) ? 'int' : 'string');
        $insertSetting->execute([
            'module_id' => $moduleId,
            'setting_key' => (string) $key,
            'setting_value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
            'value_type' => $valueType,
            'created_at' => '',
            'updated_at' => '',
        ]);
    }
    sr_clear_module_settings_cache('antispam');

    return $pdo;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$module = include SR_ROOT . '/modules/antispam/module.php';
sr_antispam_check_assert(is_array($module), 'Antispam module metadata must return an array.');
sr_antispam_check_assert(($module['admin']['settings_path'] ?? '') === '/admin/antispam/settings', 'Antispam module must expose admin settings path.');
sr_antispam_check_assert(in_array('paths.php', (array) ($module['contracts']['provides'] ?? []), true), 'Antispam module must declare paths.php contract.');
sr_antispam_check_assert(in_array('admin-menu.php', (array) ($module['contracts']['provides'] ?? []), true), 'Antispam module must declare admin-menu.php contract.');
sr_antispam_check_assert(in_array('public-antispam.php', (array) ($module['contracts']['provides'] ?? []), true), 'Antispam module must declare public antispam contract.');
sr_antispam_check_assert(in_array('antispam-providers.php', (array) ($module['contracts']['consumes'] ?? []), true), 'Antispam module must consume provider contract.');

$providerPlugin = include SR_ROOT . '/modules/antispam_captcha_providers/module.php';
sr_antispam_check_assert(is_array($providerPlugin), 'Antispam provider plugin metadata must return an array.');
sr_antispam_check_assert(($providerPlugin['type'] ?? '') === 'plugin', 'Antispam CAPTCHA providers must be packaged as a plugin.');
sr_antispam_check_assert(in_array('antispam', (array) ($providerPlugin['requires']['modules'] ?? []), true), 'Antispam provider plugin must require antispam module.');
sr_antispam_check_assert(in_array('antispam-providers.php', (array) ($providerPlugin['contracts']['provides'] ?? []), true), 'Antispam provider plugin must provide antispam-providers.php contract.');

$providerContract = include SR_ROOT . '/modules/antispam_captcha_providers/antispam-providers.php';
sr_antispam_check_assert(is_array($providerContract), 'Antispam provider contract must return an array.');
foreach (['turnstile', 'hcaptcha', 'recaptcha'] as $providerKey) {
    sr_antispam_check_assert(isset($providerContract[$providerKey]), 'Antispam provider plugin contract marker missing: ' . $providerKey);
}

$install = sr_antispam_check_read('core/actions/install.php');
sr_antispam_check_assert(str_contains($install, "'antispam' => ["), 'Installer optional module list must include antispam.');
sr_antispam_check_assert(str_contains($install, "'antispam_captcha_providers' => ["), 'Installer optional module list must include antispam provider plugin.');
sr_antispam_check_assert(str_contains($install, 'Turnstile, hCaptcha, reCAPTCHA provider 계약'), 'Installer optional module description must mention external CAPTCHA provider plugin.');

$adminAction = sr_antispam_check_read('modules/antispam/actions/admin-settings.php');
sr_antispam_check_assert(str_contains($adminAction, 'sr_admin_require_permission'), 'Antispam admin settings must require admin permissions.');
sr_antispam_check_assert(str_contains($adminAction, 'sr_require_csrf'), 'Antispam admin settings POST must require CSRF.');
sr_antispam_check_assert(str_contains($adminAction, 'sr_post_string_without_truncation'), 'Antispam secret key input must reject overlong values without truncation.');
sr_antispam_check_assert(!str_contains($adminAction, "'turnstile_secret_key' =>"), 'Antispam audit metadata must not include provider secrets.');
sr_antispam_check_assert(!str_contains($adminAction, "'hcaptcha_secret_key' =>"), 'Antispam audit metadata must not include provider secrets.');
sr_antispam_check_assert(!str_contains($adminAction, "'recaptcha_secret_key' =>"), 'Antispam audit metadata must not include provider secrets.');
sr_antispam_check_assert(!str_contains($adminAction, 'default_mode'), 'Antispam admin action must not own target application modes.');
sr_antispam_check_assert(!str_contains($adminAction, 'surface_'), 'Antispam admin action must not own target surface modes.');

$adminView = sr_antispam_check_read('modules/antispam/views/admin-settings.php');
sr_antispam_check_assert(str_contains($adminView, 'type="password"'), 'Antispam admin view must mask provider secret fields.');
sr_antispam_check_assert(str_contains($adminView, 'sr_antispam_secret_display'), 'Antispam admin view must display stored secrets as masked placeholders.');
sr_antispam_check_assert(str_contains($adminView, 'provider_failure_policy'), 'Antispam admin view must expose provider failure policy.');
sr_antispam_check_assert(str_contains($adminView, 'provider_action_check_enabled'), 'Antispam admin view must expose provider action check setting.');
sr_antispam_check_assert(str_contains($adminView, 'provider_hostname_check_enabled'), 'Antispam admin view must expose provider hostname check setting.');
sr_antispam_check_assert(str_contains($adminView, '$providerOptions'), 'Antispam admin view must render provider settings from provider contracts.');
sr_antispam_check_assert(str_contains($adminView, 'data-antispam-challenge-type-select'), 'Antispam admin view must select challenge type with a select control.');
sr_antispam_check_assert(str_contains($adminView, 'data-antispam-challenge-panel'), 'Antispam admin view must show only the selected challenge panel.');
sr_antispam_check_assert(str_contains($adminView, 'class="form-grid" data-antispam-challenge-panel'), 'Antispam challenge panels must preserve admin form row styling.');
sr_antispam_check_assert(!str_contains($adminView, 'data-antispam-challenge-switch'), 'Antispam admin view must not use switch controls for exclusive challenge type selection.');
sr_antispam_check_assert(str_contains($adminView, "'antispam-section-challenge' => '검증 방식'"), 'Antispam sticky tabs must include a challenge type section.');
sr_antispam_check_assert(str_contains($adminView, "'antispam-section-provider-common' => '외부 검사 공통'"), 'Antispam sticky tabs must include a provider common section.');
sr_antispam_check_assert(!str_contains($adminView, "str_replace('_', '-', (string) \$providerKey)"), 'Antispam sticky tabs must not expose provider-specific sections.');
sr_antispam_check_assert(!str_contains($adminView, '적용 대상'), 'Antispam admin view must not expose consumer target settings.');
sr_antispam_check_assert(!str_contains($adminView, 'default_mode'), 'Antispam admin view must not expose a default consumer mode.');

$helpers = sr_antispam_check_read('modules/antispam/helpers.php');
$publicContract = sr_antispam_check_read('modules/antispam/public-antispam.php');
sr_antispam_check_assert(str_contains($publicContract, "'policy_function' => 'sr_antispam_policy'"), 'Public antispam contract must expose policy function metadata.');
sr_antispam_check_assert(str_contains($publicContract, "'render_function' => 'sr_antispam_challenge_render'"), 'Public antispam contract must expose render function metadata.');
sr_antispam_check_assert(str_contains($publicContract, "'verify_function' => 'sr_antispam_verify'"), 'Public antispam contract must expose verify function metadata.');
sr_antispam_check_assert(str_contains($helpers, "sr_enabled_module_contract_files(\$pdo, 'antispam-providers.php'"), 'Antispam helper must read provider plugin contracts.');
sr_antispam_check_assert(str_contains($helpers, "sr_enabled_module_contract_files(\$pdo, 'antispam-targets.php'"), 'Antispam helper must read target module contracts.');
sr_antispam_check_assert(str_contains($helpers, 'function sr_antispam_target_options'), 'Antispam helper must expose target options from module contracts.');
sr_antispam_check_assert(!str_contains($helpers, 'https://challenges.cloudflare.com/turnstile/v0/siteverify'), 'Antispam helper must not inline Turnstile provider endpoint.');
sr_antispam_check_assert(!str_contains($helpers, 'https://hcaptcha.com/siteverify'), 'Antispam helper must not inline hCaptcha provider endpoint.');
sr_antispam_check_assert(!str_contains($helpers, 'https://www.google.com/recaptcha/api/siteverify'), 'Antispam helper must not inline reCAPTCHA provider endpoint.');
foreach (['sr_antispam_hp', 'min_submit_seconds', 'fallback_math', 'provider_timeout_seconds', 'verify_remote_ip_enabled'] as $marker) {
    sr_antispam_check_assert(str_contains($helpers, $marker), 'Antispam helper marker missing: ' . $marker);
}

$memberRegisterAction = sr_antispam_check_read('modules/member/actions/register.php');
$memberRegisterView = sr_antispam_check_read('modules/member/views/register.php');
$memberMetadata = sr_antispam_check_read('modules/member/module.php');
$memberTargets = sr_antispam_check_read('modules/member/antispam-targets.php');
$memberAdminAction = sr_antispam_check_read('modules/member/actions/admin-settings.php');
$memberAdminView = sr_antispam_check_read('modules/member/views/admin-settings.php');
sr_antispam_check_assert(str_contains($memberMetadata, "'antispam-targets.php'"), 'Member module must declare antispam target contract.');
sr_antispam_check_assert(str_contains($memberMetadata, "'public-antispam.php'"), 'Member module must consume the public antispam contract.');
sr_antispam_check_assert(str_contains($memberMetadata, "'registration_antispam_mode' => 'always'"), 'Member module must own the registration antispam setting.');
sr_antispam_check_assert(str_contains($memberTargets, "'member.register'"), 'Member module must own member registration antispam target.');
sr_antispam_check_assert(!str_contains($memberTargets, 'default_mode'), 'Member antispam target contract must not own the registration mode.');
sr_antispam_check_assert(str_contains($memberAdminAction, "sr_post_string('registration_antispam_mode'"), 'Member settings action must save registration antispam mode.');
sr_antispam_check_assert(str_contains($memberAdminView, 'registration_antispam_mode'), 'Member settings view must expose registration antispam mode.');
sr_antispam_check_assert(str_contains($memberRegisterAction, "require_once SR_ROOT . '/modules/antispam/public-antispam.php'"), 'Member registration must load the public antispam contract explicitly.');
sr_antispam_check_assert(str_contains($memberRegisterAction, "'mode' => (string) \$memberSettings['registration_antispam_mode']"), 'Member registration must pass its explicit module setting to antispam policy.');
sr_antispam_check_assert(str_contains($memberRegisterAction, "sr_antispam_verify(\$pdo, 'member.register'"), 'Member registration must verify antispam challenge server-side.');
sr_antispam_check_assert(str_contains($memberRegisterView, "sr_antispam_challenge_render(\$pdo, 'member.register'"), 'Member registration view must render antispam challenge.');

$communityWriteAction = sr_antispam_check_read('modules/community/actions/write.php');
$communityWriteView = sr_antispam_check_read('modules/community/skins/basic/form.php');
$communityCommentAction = sr_antispam_check_read('modules/community/actions/comment.php');
$communityCommentView = sr_antispam_check_read('modules/community/skins/basic/view.php');
$communityMetadata = sr_antispam_check_read('modules/community/module.php');
$communityTargets = sr_antispam_check_read('modules/community/antispam-targets.php');
$communityAdminAction = sr_antispam_check_read('modules/community/actions/admin-settings.php');
$communityAdminView = sr_antispam_check_read('modules/community/views/admin-settings.php');
$communityBoardHelper = sr_antispam_check_read('modules/community/helpers/admin-boards.php');
$communityBoardView = sr_antispam_check_read('modules/community/views/admin-boards.php');
sr_antispam_check_assert(str_contains($communityMetadata, "'antispam-targets.php'"), 'Community module must declare antispam target contract.');
sr_antispam_check_assert(str_contains($communityMetadata, "'public-antispam.php'"), 'Community module must consume the public antispam contract.');
sr_antispam_check_assert(str_contains($communityMetadata, "'antispam_post_mode' => 'guest'"), 'Community module must own its global post antispam setting.');
sr_antispam_check_assert(str_contains($communityMetadata, "'antispam_comment_mode' => 'guest'"), 'Community module must own its global comment antispam setting.');
sr_antispam_check_assert(str_contains($communityTargets, "'community.post.guest'"), 'Community module must own guest post antispam target.');
sr_antispam_check_assert(str_contains($communityTargets, "'community.comment.guest'"), 'Community module must own guest comment antispam target.');
sr_antispam_check_assert(!str_contains($communityTargets, 'default_mode'), 'Community antispam target contract must not own post or comment modes.');
sr_antispam_check_assert(str_contains($communityAdminAction, "sr_post_string('antispam_post_mode'"), 'Community settings action must save global post antispam mode.');
sr_antispam_check_assert(str_contains($communityAdminAction, "sr_post_string('antispam_comment_mode'"), 'Community settings action must save global comment antispam mode.');
sr_antispam_check_assert(str_contains($communityAdminView, 'antispam_post_mode') && str_contains($communityAdminView, 'antispam_comment_mode'), 'Community settings view must expose global post and comment antispam modes.');
sr_antispam_check_assert(str_contains($communityBoardHelper, "sr_post_string('antispam_post_mode'") && str_contains($communityBoardHelper, "sr_post_string('antispam_comment_mode'"), 'Community board settings must save individual post and comment antispam modes.');
sr_antispam_check_assert(str_contains($communityBoardView, 'source_antispam_post_mode') && str_contains($communityBoardView, 'source_antispam_comment_mode'), 'Community board settings must expose inheritance controls for antispam modes.');
sr_antispam_check_assert(str_contains($communityWriteAction, "'mode' => sr_community_antispam_mode(sr_community_effective_board_setting"), 'Community write flow must pass the effective board post mode explicitly.');
sr_antispam_check_assert(str_contains($communityCommentAction, "'mode' =>"), 'Community comment flow must pass the effective board comment mode explicitly.');
sr_antispam_check_assert(str_contains($communityWriteAction, "sr_antispam_verify(\$pdo, 'community.post.guest'"), 'Community guest post action must verify antispam challenge server-side.');
sr_antispam_check_assert(str_contains($communityWriteAction, '$errors = array_merge($errors, sr_community_validate_post_input($values, $pdo));'), 'Community guest post action must preserve antispam errors when post validation runs.');
sr_antispam_check_assert(str_contains($communityWriteView, "sr_antispam_challenge_render(\$pdo, 'community.post.guest'"), 'Community guest post form must render antispam challenge.');
sr_antispam_check_assert(str_contains($communityWriteView, '!isset($postIdField) && function_exists(\'sr_antispam_challenge_render\')'), 'Community guest post form must not render antispam challenge on post edit forms.');
sr_antispam_check_assert(str_contains($communityCommentAction, "sr_antispam_verify(\$pdo, 'community.comment.guest'"), 'Community guest comment action must verify antispam challenge server-side.');
sr_antispam_check_assert(str_contains($communityCommentView, "sr_antispam_challenge_render(\$pdo, 'community.comment.guest'"), 'Community guest comment form must render antispam challenge.');

$contentMetadata = sr_antispam_check_read('modules/content/module.php');
$contentTargets = sr_antispam_check_read('modules/content/antispam-targets.php');
$contentAdminAction = sr_antispam_check_read('modules/content/actions/admin-settings.php');
$contentAdminView = sr_antispam_check_read('modules/content/views/admin-settings.php');
$contentRecords = sr_antispam_check_read('modules/content/helpers/records.php');
$contentAdminViewItems = sr_antispam_check_read('modules/content/views/admin-contents.php');
$contentCommentAction = sr_antispam_check_read('modules/content/actions/comment.php');
$contentSubmissionAction = sr_antispam_check_read('modules/content/actions/account-content.php');
$contentSubmissionView = sr_antispam_check_read('modules/content/views/account-content.php');
$contentInstall = sr_antispam_check_read('modules/content/install.sql');
$contentUpdate = sr_antispam_check_read('modules/content/updates/2026.07.011.sql');
sr_antispam_check_assert(str_contains($contentMetadata, "'antispam-targets.php'"), 'Content module must declare antispam target contract.');
sr_antispam_check_assert(str_contains($contentMetadata, "'public-antispam.php'"), 'Content module must consume the public antispam contract.');
sr_antispam_check_assert(str_contains($contentMetadata, "'antispam_comment_mode' => 'always'"), 'Content module must own its global comment antispam setting.');
sr_antispam_check_assert(str_contains($contentMetadata, "'antispam_submission_mode' => 'always'"), 'Content module must own its member submission antispam setting.');
sr_antispam_check_assert(str_contains($contentTargets, "'content.comment'") && str_contains($contentTargets, "'content.member_submission'"), 'Content module must own comment and member submission antispam targets.');
sr_antispam_check_assert(!str_contains($contentTargets, 'default_mode'), 'Content antispam target contract must not own comment or submission modes.');
sr_antispam_check_assert(str_contains($contentAdminAction, "sr_post_string('antispam_comment_mode'") && str_contains($contentAdminAction, "sr_post_string('antispam_submission_mode'"), 'Content settings action must save comment and submission antispam modes.');
sr_antispam_check_assert(str_contains($contentAdminView, 'antispam_comment_mode') && str_contains($contentAdminView, 'antispam_submission_mode'), 'Content settings view must expose comment and member submission antispam modes.');
sr_antispam_check_assert(str_contains($contentRecords, "sr_post_string('antispam_comment_mode'"), 'Content item settings must save individual comment antispam mode.');
sr_antispam_check_assert(str_contains($contentAdminViewItems, 'source_antispam_comment_mode'), 'Content item settings must expose inheritance control for comment antispam mode.');
sr_antispam_check_assert(str_contains($contentCommentAction, "sr_antispam_verify(\$pdo, 'content.comment'"), 'Content comment action must verify antispam server-side.');
sr_antispam_check_assert(str_contains($contentCommentAction, "'mode' => sr_content_antispam_mode(\$page['antispam_comment_mode'])"), 'Content comment flow must pass its individual content mode explicitly.');
sr_antispam_check_assert(str_contains($contentSubmissionAction, "\$intent === 'submit' && function_exists('sr_antispam_verify')"), 'Content member submission must verify only final submissions.');
sr_antispam_check_assert(str_contains($contentSubmissionAction, "'mode' => (string) \$contentSettings['antispam_submission_mode']"), 'Content member submission must pass its module setting explicitly.');
sr_antispam_check_assert(str_contains($contentSubmissionView, 'value="draft" class="btn btn-solid-light" formnovalidate'), 'Content member draft submit must bypass final-submit challenge browser validation.');
sr_antispam_check_assert(str_contains($contentInstall, 'antispam_comment_mode VARCHAR(20) NOT NULL'), 'Content install schema must include individual comment antispam mode.');
sr_antispam_check_assert(str_contains($contentUpdate, 'ADD COLUMN antispam_comment_mode'), 'Content update must add individual comment antispam mode.');

$settings = sr_antispam_normalize_settings([
    'enabled' => '1',
    'challenge_type' => 'math',
    'ttl_seconds' => '60',
    'min_submit_seconds' => '0',
    'provider_timeout_seconds' => '2',
    'provider_failure_policy' => 'fallback_math',
    'verify_remote_ip_enabled' => 'on',
    'provider_action_check_enabled' => 'on',
    'provider_hostname_check_enabled' => 'on',
    'recaptcha_min_score' => '0.7',
]);
sr_antispam_check_assert($settings['enabled'] === true, 'Antispam settings must normalize enabled boolean.');
sr_antispam_check_assert($settings['min_submit_seconds'] === 0, 'Antispam settings must allow zero minimum submit seconds for fixtures.');
sr_antispam_check_assert($settings['recaptcha_min_score'] === 0.7, 'Antispam settings must normalize reCAPTCHA score.');
sr_antispam_check_assert($settings['provider_action_check_enabled'] === true, 'Antispam settings must normalize provider action check boolean.');
sr_antispam_check_assert($settings['provider_hostname_check_enabled'] === true, 'Antispam settings must normalize provider hostname check boolean.');
sr_antispam_check_assert(!array_key_exists('default_mode', $settings), 'Antispam settings must not normalize a target default mode.');
sr_antispam_check_assert(!array_key_exists('surface_member_register', $settings), 'Antispam settings must not normalize target surface modes.');
sr_antispam_check_assert(str_contains($helpers, "if (\$errors !== []) {\n        unset(\$_SESSION[sr_antispam_session_key(\$surface, \$formKey)]);"), 'Antispam verification must stop before provider calls and discard challenge when local request checks fail.');
sr_antispam_check_assert(str_contains($helpers, 'sr_antispam_provider_result_allows_math_fallback'), 'Antispam provider fallback must use a shared strict fallback policy.');

$policyPdo = sr_antispam_check_pdo(['enabled' => true, 'challenge_type' => 'math']);
$missingModeRejected = false;
try {
    sr_antispam_policy($policyPdo, 'member.register', ['account' => null]);
} catch (InvalidArgumentException) {
    $missingModeRejected = true;
}
sr_antispam_check_assert($missingModeRejected, 'Antispam policy must reject consumer calls without an explicit mode.');
$undeclaredSurfaceRejected = false;
try {
    sr_antispam_policy($policyPdo, 'unknown.submit', ['account' => null, 'mode' => 'always']);
} catch (InvalidArgumentException) {
    $undeclaredSurfaceRejected = true;
}
sr_antispam_check_assert($undeclaredSurfaceRejected, 'Antispam policy must reject surfaces not declared by an enabled consumer module.');
sr_antispam_check_assert(!empty(sr_antispam_policy($policyPdo, 'member.register', ['account' => null, 'mode' => 'always'])['required']), 'Always mode must require antispam for guests.');
sr_antispam_check_assert(!empty(sr_antispam_policy($policyPdo, 'member.register', ['account' => ['id' => 1], 'mode' => 'always'])['required']), 'Always mode must require antispam for members.');
sr_antispam_check_assert(!empty(sr_antispam_policy($policyPdo, 'member.register', ['account' => null, 'mode' => 'guest'])['required']), 'Guest mode must require antispam for guests.');
sr_antispam_check_assert(empty(sr_antispam_policy($policyPdo, 'member.register', ['account' => ['id' => 1], 'mode' => 'guest'])['required']), 'Guest mode must not require antispam for members.');
sr_antispam_check_assert(empty(sr_antispam_policy($policyPdo, 'member.register', ['account' => null, 'mode' => 'off'])['required']), 'Off mode must not require antispam.');

$providerOptions = sr_antispam_provider_options();
foreach (['turnstile', 'hcaptcha', 'recaptcha'] as $providerKey) {
    sr_antispam_check_assert(isset($providerOptions[$providerKey]), 'Antispam provider options must load bundled plugin contract without PDO: ' . $providerKey);
}
sr_antispam_check_assert((string) ($providerOptions['turnstile']['widget_class'] ?? '') === 'cf-turnstile', 'Antispam provider options must keep widget class from plugin contract.');
sr_antispam_check_assert((string) ($providerOptions['turnstile']['module_key'] ?? '') === 'antispam_captcha_providers', 'Antispam provider options must keep the provider module key for admin references.');
$validProvider = sr_antispam_normalize_provider_definition([
    'label' => 'Fixture CAPTCHA',
    'site_key_setting' => 'fixture_site_key',
    'secret_key_setting' => 'fixture_secret_key',
    'response_field' => 'fixture-response',
    'endpoint' => 'https://93.184.216.34/siteverify',
    'script_url' => 'https://captcha.example/widget.js',
    'widget_class' => 'fixture-captcha',
]);
sr_antispam_check_assert($validProvider !== [], 'Antispam provider contract must allow HTTPS public provider URLs.');
foreach ([
    'file:///tmp/provider.json',
    'https://localhost/siteverify',
    'https://127.0.0.1/siteverify',
    'https://10.0.0.2/siteverify',
] as $badEndpoint) {
    $invalidProvider = sr_antispam_normalize_provider_definition([
        'label' => 'Invalid CAPTCHA',
        'site_key_setting' => 'invalid_site_key',
        'secret_key_setting' => 'invalid_secret_key',
        'response_field' => 'invalid-response',
        'endpoint' => $badEndpoint,
        'script_url' => 'https://captcha.example/widget.js',
        'widget_class' => 'invalid-captcha',
    ]);
    sr_antispam_check_assert($invalidProvider === [], 'Antispam provider contract must reject unsafe endpoint URL: ' . $badEndpoint);
}
$httpScriptProvider = sr_antispam_normalize_provider_definition([
    'label' => 'Invalid CAPTCHA',
    'site_key_setting' => 'invalid_site_key',
    'secret_key_setting' => 'invalid_secret_key',
    'response_field' => 'invalid-response',
    'endpoint' => 'https://93.184.216.34/siteverify',
    'script_url' => 'http://captcha.example/widget.js',
    'widget_class' => 'invalid-captcha',
]);
sr_antispam_check_assert($httpScriptProvider === [], 'Antispam provider contract must reject non-HTTPS script URLs.');
sr_antispam_check_assert(!sr_antispam_provider_endpoint_is_allowed('file:///tmp/provider.json'), 'Antispam provider endpoint gate must reject file URLs before HTTP calls.');
sr_antispam_check_assert(!sr_antispam_provider_endpoint_is_allowed('https://127.0.0.1/siteverify'), 'Antispam provider endpoint gate must reject loopback endpoints before HTTP calls.');
sr_antispam_check_assert(sr_antispam_http_post('file:///tmp/provider.json', [], 1) === null, 'Antispam provider HTTP helper must not read non-HTTP URLs.');

$variants = [];
for ($i = 1; $i <= 6; $i++) {
    $generated = sr_antispam_math_challenge_generate($i);
    $question = (string) ($generated['question'] ?? '');
    $answer = (int) ($generated['answer'] ?? -1);
    $variant = (string) ($generated['variant'] ?? '');
    $variants[$variant] = true;
    sr_antispam_check_assert($question !== '', 'Antispam strengthened math challenge must include a question.');
    sr_antispam_check_assert($answer >= 0 && $answer <= 160, 'Antispam strengthened math challenge answer must stay mobile-friendly and non-negative.');
    sr_antispam_check_assert(preg_match('/\A[2-9] [+-] [1-9]\z/', $question) !== 1, 'Antispam strengthened math challenge must not use legacy one-digit add/subtract only.');
}
foreach (['two_digit_add', 'two_digit_subtract', 'three_term_mixed', 'multiply_plus_sentence', 'add_sentence', 'subtract_sentence'] as $variant) {
    sr_antispam_check_assert(isset($variants[$variant]), 'Antispam strengthened math challenge variant missing from fixture run: ' . $variant);
}

$challenge = sr_antispam_challenge_create('member.register', 'fixture', ['ttl_seconds' => 60]);
$answer = sr_antispam_check_session_answer('member.register', 'fixture');
$challengeKey = sr_antispam_session_key((string) $challenge['surface'], (string) $challenge['form_key']);
sr_antispam_check_assert(!isset($_SESSION[$challengeKey]['answer']), 'Antispam challenge must not store the raw answer in the session.');
$mathErrors = sr_antispam_verify_math('member.register', 'fixture', [
    'sr_antispam_form_key' => 'fixture',
    'sr_antispam_answer' => $answer,
], $settings);
sr_antispam_check_assert($mathErrors === [], 'Antispam math challenge must accept the correct answer.');
sr_antispam_check_assert(!isset($_SESSION[$challengeKey]), 'Antispam math challenge must be discarded after success.');
$reuseErrors = sr_antispam_verify_math('member.register', 'fixture', [
    'sr_antispam_form_key' => 'fixture',
    'sr_antispam_answer' => $answer,
], $settings);
sr_antispam_check_assert($reuseErrors !== [], 'Antispam math challenge must reject reuse after success.');

$wrong = sr_antispam_challenge_create('member.register', 'fixture_wrong', ['ttl_seconds' => 60]);
$wrongKey = sr_antispam_session_key((string) $wrong['surface'], (string) $wrong['form_key']);
$wrongErrors = sr_antispam_verify_math('member.register', 'fixture_wrong', [
    'sr_antispam_form_key' => 'fixture_wrong',
    'sr_antispam_answer' => '999',
], $settings);
sr_antispam_check_assert($wrongErrors !== [], 'Antispam math challenge must reject wrong answers.');
sr_antispam_check_assert(!isset($_SESSION[$wrongKey]), 'Antispam math challenge must be discarded after failure.');

$expired = sr_antispam_challenge_create('member.register', 'fixture_expired', ['ttl_seconds' => 60]);
$expiredKey = sr_antispam_session_key((string) $expired['surface'], (string) $expired['form_key']);
$_SESSION[$expiredKey]['expires_at'] = time() - 1;
$expiredErrors = sr_antispam_verify_math('member.register', 'fixture_expired', [
    'sr_antispam_form_key' => 'fixture_expired',
    'sr_antispam_answer' => sr_antispam_check_session_answer('member.register', 'fixture_expired'),
], $settings);
sr_antispam_check_assert($expiredErrors !== [], 'Antispam math challenge must reject expired answers.');
sr_antispam_check_assert(!isset($_SESSION[$expiredKey]), 'Antispam math challenge must be discarded after expiry failure.');

$localFailurePdo = sr_antispam_check_pdo([
    'enabled' => true,
    'challenge_type' => 'math',
    'min_submit_seconds' => 0,
]);
$localFailure = sr_antispam_challenge_create('member.register', 'fixture_local_failure', ['ttl_seconds' => 60]);
$localFailureKey = sr_antispam_session_key((string) $localFailure['surface'], (string) $localFailure['form_key']);
$localFailureResult = sr_antispam_verify($localFailurePdo, 'member.register', 'fixture_local_failure', [
    'sr_antispam_hp' => 'filled',
    'sr_antispam_form_key' => 'fixture_local_failure',
    'sr_antispam_answer' => sr_antispam_check_session_answer('member.register', 'fixture_local_failure'),
], ['account' => null, 'mode' => 'always']);
sr_antispam_check_assert(empty($localFailureResult['ok']), 'Antispam full verify must reject local request failures.');
sr_antispam_check_assert(!isset($_SESSION[$localFailureKey]), 'Antispam full verify must discard challenge after local request failure.');

$providerTimingPdo = sr_antispam_check_pdo([
    'enabled' => true,
    'challenge_type' => 'turnstile',
    'min_submit_seconds' => 5,
    'provider_failure_policy' => 'fallback_math',
    'turnstile_site_key' => 'site-key',
    'turnstile_secret_key' => 'secret-key',
], true);
$providerTiming = sr_antispam_challenge_create('member.register', 'fixture_provider_timing', ['ttl_seconds' => 60]);
$providerTimingKey = sr_antispam_session_key((string) $providerTiming['surface'], (string) $providerTiming['form_key']);
$_SESSION[$providerTimingKey]['issued_at'] = time();
$providerTimingResult = sr_antispam_verify($providerTimingPdo, 'member.register', 'fixture_provider_timing', [
    'sr_antispam_form_key' => 'fixture_provider_timing',
    'sr_antispam_answer' => sr_antispam_check_session_answer('member.register', 'fixture_provider_timing'),
    'cf-turnstile-response' => 'dummy-token',
], ['account' => null, 'mode' => 'always']);
sr_antispam_check_assert(empty($providerTimingResult['ok']), 'Antispam provider full verify must reject too-fast submissions before provider calls.');
sr_antispam_check_assert(!isset($_SESSION[$providerTimingKey]), 'Antispam provider full verify must discard challenge after local timing failure.');

$timing = sr_antispam_challenge_create('member.register', 'fixture_timing', ['ttl_seconds' => 60]);
$timingKey = sr_antispam_session_key((string) $timing['surface'], (string) $timing['form_key']);
$_SESSION[$timingKey]['issued_at'] = time();
$timingErrors = sr_antispam_verify_local_timing('member.register', 'fixture_timing', ['min_submit_seconds' => 5]);
sr_antispam_check_assert($timingErrors !== [], 'Antispam provider path must enforce local minimum submit seconds.');
$_SESSION[$timingKey]['issued_at'] = time() - 10;
$timingErrors = sr_antispam_verify_local_timing('member.register', 'fixture_timing', ['min_submit_seconds' => 5]);
sr_antispam_check_assert($timingErrors === [], 'Antispam provider path must allow submissions after local minimum submit seconds.');

sr_antispam_check_assert(sr_antispam_secret_display('secret') === '********', 'Antispam secret display must mask stored values.');
sr_antispam_check_assert(sr_antispam_secret_display('') === '', 'Antispam secret display must keep empty values empty.');

$providerSuccess = sr_antispam_provider_response_result('turnstile', ['success' => true], []);
sr_antispam_check_assert(!empty($providerSuccess['ok']), 'Antispam provider fixture must accept a successful response.');
$providerFailure = sr_antispam_provider_response_result('hcaptcha', ['success' => false, 'error-codes' => ['bad/input', 'bad input']], []);
sr_antispam_check_assert(empty($providerFailure['ok']), 'Antispam provider fixture must reject failed responses.');
sr_antispam_check_assert(($providerFailure['codes'] ?? []) === ['badinput'], 'Antispam provider fixture must sanitize error codes.');
$recaptchaLow = sr_antispam_provider_response_result('recaptcha', ['success' => true, 'score' => 0.3], ['settings' => ['recaptcha_min_score' => 0.7]]);
sr_antispam_check_assert(empty($recaptchaLow['ok']) && in_array('score_low', (array) ($recaptchaLow['codes'] ?? []), true), 'Antispam reCAPTCHA fixture must enforce minimum score.');
$providerActionMismatch = sr_antispam_provider_response_result('recaptcha', ['success' => true, 'score' => 0.9, 'action' => 'wrong'], ['settings' => ['recaptcha_min_score' => 0.7, 'provider_action_check_enabled' => true], 'form_key' => 'member_register']);
sr_antispam_check_assert(empty($providerActionMismatch['ok']) && in_array('action_mismatch', (array) ($providerActionMismatch['codes'] ?? []), true), 'Antispam provider fixture must reject action mismatch.');
$providerActionIgnored = sr_antispam_provider_response_result('recaptcha', ['success' => true, 'score' => 0.9, 'action' => 'wrong'], ['settings' => ['recaptcha_min_score' => 0.7, 'provider_action_check_enabled' => false], 'form_key' => 'member_register']);
sr_antispam_check_assert(!empty($providerActionIgnored['ok']), 'Antispam provider fixture must allow disabling action mismatch checks.');
$providerHostnameMismatch = sr_antispam_provider_response_result('turnstile', ['success' => true, 'hostname' => 'bad.example'], ['settings' => ['provider_hostname_check_enabled' => true], 'expected_hostname' => 'good.example']);
sr_antispam_check_assert(empty($providerHostnameMismatch['ok']) && in_array('hostname_mismatch', (array) ($providerHostnameMismatch['codes'] ?? []), true), 'Antispam provider fixture must reject hostname mismatch.');
$providerHostnameIgnored = sr_antispam_provider_response_result('turnstile', ['success' => true, 'hostname' => 'bad.example'], ['settings' => ['provider_hostname_check_enabled' => false], 'expected_hostname' => 'good.example']);
sr_antispam_check_assert(!empty($providerHostnameIgnored['ok']), 'Antispam provider fixture must allow disabling hostname mismatch checks.');
sr_antispam_check_assert(sr_antispam_provider_result_allows_math_fallback(sr_antispam_check_provider_result(['provider_unavailable'])), 'Antispam provider fallback must allow provider_unavailable.');
sr_antispam_check_assert(!sr_antispam_provider_result_allows_math_fallback(sr_antispam_check_provider_result(['missing_input'])), 'Antispam provider fallback must not allow missing input.');
sr_antispam_check_assert(!sr_antispam_provider_result_allows_math_fallback(sr_antispam_check_provider_result(['score_low'])), 'Antispam provider fallback must not allow score_low.');
sr_antispam_check_assert(!sr_antispam_provider_result_allows_math_fallback(sr_antispam_check_provider_result(['badinput'])), 'Antispam provider fallback must not allow bad token failures.');

// Comment POST must use the same effective content settings as the read form.
require_once SR_ROOT . '/modules/content/helpers.php';
$contentCommentSettingsOffset = strpos($contentCommentAction, '$page = sr_content_with_effective_settings($pdo, $page);');
$contentCommentAccessOffset = strpos($contentCommentAction, 'if (sr_content_asset_access_required($page))');
sr_antispam_check_assert($contentCommentSettingsOffset !== false && $contentCommentAccessOffset !== false && $contentCommentSettingsOffset < $contentCommentAccessOffset, 'Content comment POST must normalize the fetched content before access and comment policy checks.');
$contentCommentFixturePdo = new PDO('sqlite::memory:');
foreach ([[] , ['antispam_comment_mode' => 'always'], ['antispam_comment_mode' => 'off']] as $storedContentSettings) {
    $effectiveContent = sr_content_with_effective_settings($contentCommentFixturePdo, array_merge(['id' => 1, 'status' => 'published'], $storedContentSettings));
    sr_antispam_check_assert(array_key_exists('antispam_comment_mode', $effectiveContent), 'Content without a stored antispam key must expose the effective setting to comment POST.');
    sr_antispam_check_assert(sr_content_antispam_mode($effectiveContent['antispam_comment_mode']) === ($storedContentSettings['antispam_comment_mode'] ?? 'always'), 'Comment normalization must preserve explicit modes and require antispam when unset.');
}

if ($errors !== []) {
    fwrite(STDERR, "antispam checks failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, '- ' . $error . "\n");
    }
    exit(1);
}

echo "antispam runtime checks completed.\n";

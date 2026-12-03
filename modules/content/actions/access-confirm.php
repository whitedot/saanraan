<?php

declare(strict_types=1);

require_once SR_ROOT . '/modules/content/helpers.php';
require_once SR_ROOT . '/modules/content/helpers/member-groups.php';

if (sr_request_method() === 'POST') {
    sr_require_csrf();
}
$contentIdValue = sr_get_string('id', 20);
$contentId = preg_match('/\A[1-9][0-9]*\z/', $contentIdValue) === 1 ? (int) $contentIdValue : 0;
$page = sr_content_by_id($pdo, $contentId);
if (!is_array($page) || (string) ($page['status'] ?? '') !== 'published') {
    sr_render_error(404, sr_t('content::action.error.content_not_found'));
}
$page = sr_content_with_effective_settings($pdo, $page);
$contentLayoutSettings = sr_content_settings($pdo);
$account = sr_member_require_login($pdo);
$account = sr_content_require_view_identity($pdo, $page, $contentLayoutSettings, $account);
if (!sr_content_asset_access_required($page)) {
    sr_redirect(sr_content_path((string) $page['slug']));
}
$isPost = sr_request_method() === 'POST';
$assetConfirmedPost = $isPost && sr_post_string('asset_confirm', 1) === '1';
$assetExchangeConfirmed = $assetConfirmedPost && sr_post_string('asset_exchange_confirm', 1) === '1';
$assetRequestToken = $isPost ? (sr_post_string_without_truncation('asset_request_token', 64) ?? '') : '';
$couponIssueIdValue = $assetConfirmedPost ? sr_post_string('coupon_issue_id', 20) : '';
$couponIssueId = preg_match('/\A[1-9][0-9]*\z/', $couponIssueIdValue) === 1 ? (int) $couponIssueIdValue : 0;
$pageAccess = sr_content_charge_view_access($pdo, $page, (int) $account['id'], $assetConfirmedPost, $assetRequestToken, $couponIssueId, false, $assetConfirmedPost, $assetExchangeConfirmed);
if (!empty($pageAccess['allowed'])) {
    if (!empty($pageAccess['charged'])) {
        sr_content_member_group_evaluate_after_activity($pdo, (int) $account['id']);
    }
    if ($assetConfirmedPost && sr_content_asset_policy_requires_confirmation((string) ($page['asset_charge_policy'] ?? 'once'))) {
        sr_content_mark_asset_confirmation_session('view', (int) $account['id'], (int) $page['id'], (string) ($pageAccess['confirmation_fingerprint'] ?? ''));
    }
    sr_redirect(sr_content_path((string) $page['slug']));
}
$accessErrors = $isPost && (string) ($pageAccess['message'] ?? '') !== sr_content_asset_confirmation_required_message()
    && empty($pageAccess['asset_exchange_confirmation_required'])
    ? [(string) ($pageAccess['message'] ?? '차감을 완료하지 못했습니다.')]
    : [];
if ($accessErrors !== []) {
    $pageAccess = sr_content_charge_view_access($pdo, $page, (int) $account['id'], false, '', 0, false);
}
$contentPageLayoutKey = sr_public_layout_normalize_key((string) ($page['layout_key'] ?? ''));
if (!sr_content_layout_disabled($contentPageLayoutKey) && $contentPageLayoutKey !== '' && isset(sr_public_layout_options($pdo)[$contentPageLayoutKey])) {
    $contentLayoutSettings['layout_key'] = $contentPageLayoutKey;
}
include SR_ROOT . '/modules/content/views/access-confirm.php';

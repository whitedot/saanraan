<?php

$layoutSite = is_array($site ?? null) ? $site : null;
$layoutSeo = is_array($seo ?? null) ? $seo : [];
$layoutContent = is_string($contentHtml ?? null) ? $contentHtml : '';
$layoutPdo = $pdo instanceof PDO ? $pdo : null;
$layoutContext = is_array($layoutContext ?? null) ? $layoutContext : [];
$layoutContextStylesheets = is_array($layoutContext['stylesheets'] ?? null) ? $layoutContext['stylesheets'] : [];
$layoutContextScripts = is_array($layoutContext['scripts'] ?? null) ? $layoutContext['scripts'] : [];
$layoutStylesheets = [];
$layoutScripts = ['/assets/common-ui.js', '/modules/community/assets/layout.js'];
$layoutStyleProfile = is_string($layoutContext['style_profile'] ?? null) ? (string) $layoutContext['style_profile'] : 'minimal';
$layoutBodyClass = sr_ui_icon_class_attr((string) ($layoutContext['body_class'] ?? ''));
foreach ($layoutContextStylesheets as $layoutContextStylesheet) {
    $layoutStylesheets[] = $layoutContextStylesheet;
}
foreach ($layoutContextScripts as $layoutContextScript) {
    $layoutScripts[] = $layoutContextScript;
}
$layoutSiteMenus = is_array($layoutContext['site_menus'] ?? null) ? $layoutContext['site_menus'] : [];
$layoutCleanMenuKey = static function (string $value): string {
    $value = strtolower(trim($value));
    return preg_match('/\A[a-z][a-z0-9_]{1,59}\z/', $value) === 1 ? $value : '';
};
$layoutCurrentRequestPath = '/' . trim(sr_request_path(), '/');
$layoutCurrentRequestPath = $layoutCurrentRequestPath === '/' ? '/' : rtrim($layoutCurrentRequestPath, '/');
$layoutUsesCommunityRoute = $layoutCurrentRequestPath === '/community' || str_starts_with($layoutCurrentRequestPath, '/community/');
$layoutPrimaryMenuKey = array_key_exists('primary', $layoutSiteMenus) ? $layoutCleanMenuKey((string) $layoutSiteMenus['primary']) : ($layoutUsesCommunityRoute ? '' : 'header');
$layoutSiteName = sr_site_display_name($layoutSite, $layoutPdo);
$layoutColorScheme = sr_color_scheme($layoutSite);
$layoutColorSchemeOptions = sr_color_scheme_options();
$layoutColorSchemeIcons = ['light' => 'light_mode', 'dark' => 'dark_mode', 'system' => 'settings_suggest'];
$layoutBrandLogoHtml = '';
$layoutMobileBrandLogoHtml = '';
$layoutFooterBrandLogoHtml = '';
$layoutFooterMobileBrandLogoHtml = '';
$layoutBrandUsesPublicSymbol = false;
$layoutBrandLinkUrl = sr_url('/');
$layoutModuleHomeUrl = (string) ($layoutContext['module_home_url'] ?? sr_url('/community'));
$layoutModuleLabel = trim((string) ($layoutContext['module_label'] ?? '커뮤니티'));
$layoutModuleLabel = $layoutModuleLabel !== '' ? $layoutModuleLabel : '커뮤니티';
$layoutModuleMenuLabel = trim((string) ($layoutContext['module_menu_label'] ?? ($layoutModuleLabel . ' 메뉴')));
$layoutModuleMenuLabel = $layoutModuleMenuLabel !== '' ? $layoutModuleMenuLabel : ($layoutModuleLabel . ' 메뉴');
$layoutSearchKeywordValue = sr_get_string_without_truncation('q', 100);
$layoutSearchKeyword = is_string($layoutSearchKeywordValue) ? trim(preg_replace('/\s+/', ' ', $layoutSearchKeywordValue) ?? '') : '';
$layoutFaviconHtml = '';
$layoutPrimaryNavigationHtml = '';
$layoutModuleNavigationHtml = (string) ($layoutContext['module_navigation_html'] ?? '');
$layoutSearchPath = rtrim($layoutModuleHomeUrl, '/') . '/search';
$layoutBeforeLayoutHtml = '';
$layoutModuleBeforeLayoutHtml = '';
$layoutModuleBeforeFooterHtml = '';
$layoutAfterLayoutHtml = '';
$layoutBusinessInfoVisible = !array_key_exists('business_info_visible', $layoutContext) || !empty($layoutContext['business_info_visible']);
$layoutBusinessInfoHtml = $layoutBusinessInfoVisible ? sr_site_business_info_html($layoutPdo, 'community-layout') : '';
if ($layoutPdo instanceof PDO && sr_module_enabled($layoutPdo, 'logo_manager') && is_file(SR_ROOT . '/modules/logo_manager/public-branding.php')) {
    require_once SR_ROOT . '/modules/logo_manager/public-branding.php';
    $layoutBrandLogoHtml = sr_logo_manager_render_logo($layoutPdo, 'public.header.desktop', $layoutSite, [
        'class' => 'community-layout-brand-logo community-layout-brand-logo-desktop',
        'fallback_position_key' => 'public.header.mobile',
        'layout_provider_key' => 'community',
        'usage_slot_key' => 'top',
    ]);
    $layoutMobileBrandLogoHtml = sr_logo_manager_render_logo($layoutPdo, 'public.header.mobile', $layoutSite, [
        'class' => $layoutBrandLogoHtml !== ''
            ? 'community-layout-brand-logo community-layout-brand-logo-mobile'
            : 'community-layout-brand-logo',
        'fallback_position_key' => 'public.header.desktop',
        'layout_provider_key' => 'community',
        'usage_slot_key' => 'top',
    ]);
    $layoutFooterBrandLogoHtml = sr_logo_manager_render_logo($layoutPdo, 'public.header.desktop', $layoutSite, [
        'class' => 'community-layout-brand-logo community-layout-footer-logo community-layout-brand-logo-desktop',
        'fallback_position_key' => 'public.header.mobile',
        'layout_provider_key' => 'community',
        'usage_slot_key' => 'bottom',
        'allow_untargeted_fallback' => false,
    ]);
    $layoutFooterMobileBrandLogoHtml = sr_logo_manager_render_logo($layoutPdo, 'public.header.mobile', $layoutSite, [
        'class' => $layoutFooterBrandLogoHtml !== ''
            ? 'community-layout-brand-logo community-layout-footer-logo community-layout-brand-logo-mobile'
            : 'community-layout-brand-logo community-layout-footer-logo',
        'fallback_position_key' => 'public.header.desktop',
        'layout_provider_key' => 'community',
        'usage_slot_key' => 'bottom',
        'allow_untargeted_fallback' => false,
    ]);
    if ($layoutBrandLogoHtml === '' && $layoutMobileBrandLogoHtml === '') {
        $layoutBrandLogoHtml = sr_logo_manager_render_public_symbol_logo($layoutPdo, $layoutSite, [
            'class' => 'community-layout-brand-logo community-layout-brand-symbol',
        ]);
        if ($layoutBrandLogoHtml !== '') {
            $layoutBrandUsesPublicSymbol = true;
        }
    }
    $layoutFaviconHtml = sr_logo_manager_favicon_link_tag($layoutPdo);
}
if ($layoutPdo instanceof PDO && $layoutPrimaryMenuKey === 'sr_community_board_groups' && function_exists('sr_community_layout_menu_html')) {
    $layoutPrimaryNavigationHtml = sr_community_layout_menu_html($layoutPdo, $layoutPrimaryMenuKey, 'primary');
} elseif ($layoutPdo instanceof PDO && $layoutPrimaryMenuKey !== '') {
    $layoutPrimaryNavigationHtml = sr_render_output_slot($layoutPdo, ['module_key' => 'core', 'point_key' => 'site.header', 'slot_key' => 'primary_navigation', 'menu_key' => $layoutPrimaryMenuKey]);
}
$layoutPrivacyCookieConsentHtml = '';
if ($layoutPdo instanceof PDO && sr_module_enabled($layoutPdo, 'privacy') && is_file(SR_ROOT . '/modules/privacy/public-cookie-consent.php')) {
    require_once SR_ROOT . '/modules/privacy/public-cookie-consent.php';
    $layoutPrivacyCookieConsentHtml = sr_privacy_cookie_consent_public_html($layoutPdo);
    if ($layoutPrivacyCookieConsentHtml !== '') {
        $layoutPrivacyAssets = sr_privacy_cookie_consent_public_assets();
        $layoutStylesheets = array_merge($layoutStylesheets, (array) ($layoutPrivacyAssets['stylesheets'] ?? []));
        $layoutScripts = array_merge($layoutScripts, (array) ($layoutPrivacyAssets['scripts'] ?? []));
    }
}
if ($layoutPdo instanceof PDO) {
    $layoutBeforeLayoutHtml = sr_render_output_slot($layoutPdo, ['module_key' => 'core', 'point_key' => 'site.layout', 'slot_key' => 'before_layout']);
    $layoutModuleBeforeLayoutHtml = sr_render_output_slot($layoutPdo, ['module_key' => 'community', 'point_key' => 'community.layout', 'slot_key' => 'before_layout']);
    $layoutModuleBeforeFooterHtml = sr_render_output_slot($layoutPdo, ['module_key' => 'community', 'point_key' => 'community.layout', 'slot_key' => 'before_footer']);
    $layoutAfterLayoutHtml = sr_render_output_slot($layoutPdo, ['module_key' => 'core', 'point_key' => 'site.layout', 'slot_key' => 'after_layout']);
}
$layoutNotificationEnabled = false;
$layoutNotificationHasAccount = false;
$layoutNotificationSummary = ['unread' => 0, 'items' => []];
$layoutMemberEnabled = false;
$layoutCurrentAccount = null;
$layoutMemberDisplayName = '내 계정';
$layoutMemberDisplayLabel = '내 계정';
$layoutMemberEmail = '';
$layoutMemberInitial = 'M';
$layoutMemberAvatarColorClass = 'member-avatar-color-8';
$layoutMemberBadgeLabel = '회원';
$layoutMemberBadgeClass = 'badge-soft-secondary';
$layoutMemberLevelLabel = '';
$layoutCommunityMemberMenuEnabled = false;
$layoutCommunityMessagesEnabled = false;
$layoutUnreadCommunityMessageCount = 0;
$layoutMemberAssetRows = [];
$layoutMemberActionRows = [];
$layoutAdminEnabled = false;
$layoutAdminUrl = sr_url('/admin');
if (
    $layoutPdo instanceof PDO
    && sr_module_enabled($layoutPdo, 'member')
    && is_file(SR_ROOT . '/modules/member/public-identity.php')
) {
    require_once SR_ROOT . '/modules/member/public-identity.php';
    $layoutRuntimeConfig = isset($config) && is_array($config) ? $config : sr_runtime_config();
    $layoutMemberContext = function_exists('sr_member_public_layout_account_context')
        ? sr_member_public_layout_account_context($layoutPdo, $layoutRuntimeConfig)
        : [];
    $layoutMemberEnabled = $layoutMemberContext !== [];
    $layoutCurrentAccount = is_array($layoutMemberContext['account'] ?? null) ? $layoutMemberContext['account'] : null;
    $layoutMemberDisplayName = (string) ($layoutMemberContext['display_name'] ?? $layoutMemberDisplayName);
    $layoutMemberDisplayLabel = (string) ($layoutMemberContext['display_label'] ?? $layoutMemberDisplayLabel);
    $layoutMemberEmail = (string) ($layoutMemberContext['email'] ?? '');
    $layoutMemberInitial = (string) ($layoutMemberContext['initial'] ?? $layoutMemberInitial);
    $layoutMemberAvatarColorClass = (string) ($layoutMemberContext['avatar_color_class'] ?? $layoutMemberAvatarColorClass);
    if (is_array($layoutCurrentAccount)) {
        $layoutCurrentAccountId = (int) ($layoutCurrentAccount['id'] ?? 0);
        if (sr_module_enabled($layoutPdo, 'message') && is_file(SR_ROOT . '/modules/message/public-message-summary.php')) {
            require_once SR_ROOT . '/modules/message/public-message-summary.php';
            try {
                $layoutMessageSummaryContext = function_exists('sr_message_public_summary_context')
                    ? sr_message_public_summary_context($layoutPdo, $layoutCurrentAccountId)
                    : [];
                $layoutCommunityMessagesEnabled = !empty($layoutMessageSummaryContext['enabled']);
                $layoutCommunityMemberMenuEnabled = $layoutCommunityMessagesEnabled;
                $layoutUnreadCommunityMessageCount = (int) ($layoutMessageSummaryContext['unread_count'] ?? 0);
            } catch (Throwable) {
                $layoutCommunityMessagesEnabled = false;
                $layoutCommunityMemberMenuEnabled = false;
                $layoutUnreadCommunityMessageCount = 0;
            }
        }
        $layoutMemberAssetRows = sr_public_layout_member_asset_rows($layoutPdo, $layoutCurrentAccountId);
        $layoutMemberActionRows = sr_public_layout_member_action_rows($layoutPdo, $layoutCurrentAccountId);
    }
}
if (
    $layoutPdo instanceof PDO
    && is_array($layoutCurrentAccount)
    && sr_module_enabled($layoutPdo, 'admin')
    && is_file(SR_ROOT . '/modules/admin/public-account-access.php')
) {
    require_once SR_ROOT . '/modules/admin/public-account-access.php';
    $layoutAccountId = (int) ($layoutCurrentAccount['id'] ?? 0);
    $layoutAdminContext = function_exists('sr_admin_public_account_access_context')
        ? sr_admin_public_account_access_context($layoutPdo, $layoutAccountId)
        : [];
    $layoutAdminEnabled = !empty($layoutAdminContext['enabled']);
    $layoutMemberBadgeLabel = (string) ($layoutAdminContext['badge_label'] ?? $layoutMemberBadgeLabel);
    $layoutMemberBadgeClass = (string) ($layoutAdminContext['badge_class'] ?? $layoutMemberBadgeClass);
    $layoutAdminUrl = (string) ($layoutAdminContext['admin_url'] ?? $layoutAdminUrl);
}
if (
    $layoutPdo instanceof PDO
    && is_array($layoutCurrentAccount)
    && !$layoutAdminEnabled
    && function_exists('sr_community_settings')
    && function_exists('sr_community_level_label')
) {
    try {
        $layoutCommunitySettings = sr_community_settings($layoutPdo);
        if (!empty($layoutCommunitySettings['level_enabled'])) {
            $layoutCommunityLevelSnapshot = function_exists('sr_community_maybe_recalculate_account_level')
                ? sr_community_maybe_recalculate_account_level($layoutPdo, (int) ($layoutCurrentAccount['id'] ?? 0), $layoutCommunitySettings, 'layout_member_dropdown')
                : sr_community_account_level_snapshot($layoutPdo, (int) ($layoutCurrentAccount['id'] ?? 0));
            $layoutMemberLevelLabel = sr_community_level_label_for_value($layoutPdo, (int) ($layoutCommunityLevelSnapshot['level_value'] ?? 0), $layoutCommunitySettings, true);
            if ($layoutMemberLevelLabel !== '') {
                $layoutMemberBadgeLabel = $layoutMemberLevelLabel;
            }
        }
    } catch (Throwable) {
        $layoutMemberLevelLabel = '';
    }
}
if (
    $layoutPdo instanceof PDO
    && sr_module_enabled($layoutPdo, 'notification')
    && $layoutMemberEnabled
    && is_file(SR_ROOT . '/modules/notification/public-notification-summary.php')
) {
    $layoutNotificationEnabled = true;
    require_once SR_ROOT . '/modules/notification/public-notification-summary.php';
    if (is_array($layoutCurrentAccount)) {
        $layoutNotificationSummary = sr_notification_public_header_summary($layoutPdo, (int) $layoutCurrentAccount['id'], 5);
        $layoutNotificationHasAccount = true;
    }
}
$layoutRenderedAssetMarkup = implode('', [
    $layoutContent,
    $layoutBeforeLayoutHtml,
    $layoutModuleBeforeLayoutHtml,
    $layoutModuleBeforeFooterHtml,
    $layoutAfterLayoutHtml,
]);
if ($layoutPdo instanceof PDO && str_contains($layoutRenderedAssetMarkup, 'class="sr-banner')) {
    $layoutBannerAssetsFunction = sr_module_contract_function($layoutPdo, 'banner', 'public-banner.php', 'assets_function');
    $layoutBannerAssets = $layoutBannerAssetsFunction !== '' ? $layoutBannerAssetsFunction() : [];
    $layoutStylesheets = array_merge($layoutStylesheets, (array) ($layoutBannerAssets['stylesheets'] ?? []));
}
if ($layoutPdo instanceof PDO && str_contains($layoutRenderedAssetMarkup, 'data-sr-popup-layer')) {
    $layoutPopupLayerAssetsFunction = sr_module_contract_function($layoutPdo, 'popup_layer', 'public-popup-layer.php', 'assets_function');
    $layoutPopupLayerAssets = $layoutPopupLayerAssetsFunction !== '' ? $layoutPopupLayerAssetsFunction() : [];
    $layoutStylesheets = array_merge($layoutStylesheets, (array) ($layoutPopupLayerAssets['stylesheets'] ?? []));
}
?>
<!doctype html>
<html lang="<?php echo sr_e(sr_locale()); ?>" data-color-scheme="<?php echo sr_e($layoutColorScheme); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php echo sr_seo_tags($layoutPdo instanceof PDO ? sr_site_apply_public_meta_defaults($layoutPdo, $layoutSeo) : $layoutSeo, $layoutSite); ?>
    <?php echo $layoutFaviconHtml; ?>
    <?php echo sr_pwa_head_tags($layoutPdo, $layoutSite); ?>
    <script<?php echo sr_csp_nonce_attribute(); ?>>(function(){try{var s=localStorage.getItem("sr_public_color_scheme");if(s==="light"||s==="dark"||s==="system"){document.documentElement.setAttribute("data-color-scheme",s);}}catch(e){}})();</script>
    <?php echo sr_stylesheet_tag($layoutStylesheets, $layoutPdo, ['style_profile' => $layoutStyleProfile]); ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css" crossorigin>
    <?php echo sr_icon_bootstrap_script(); ?>
</head>
<body class="<?php echo sr_e(trim('community-layout-body ' . $layoutBodyClass)); ?>">
    <?php echo $layoutBeforeLayoutHtml; ?>
    <?php echo $layoutModuleBeforeLayoutHtml; ?>
    <header class="community-layout-header">
        <div class="community-layout-topbar">
            <div class="community-layout-brand-link">
                <a class="community-layout-site-link" href="<?php echo sr_e($layoutBrandLinkUrl); ?>">
                    <?php if ($layoutBrandLogoHtml !== '' || $layoutMobileBrandLogoHtml !== '') { ?>
                        <?php echo $layoutMobileBrandLogoHtml; ?>
                        <?php echo $layoutBrandLogoHtml; ?>
                        <?php if ($layoutBrandUsesPublicSymbol) { ?>
                            <span class="community-layout-brand-text"><?php echo sr_e($layoutSiteName); ?></span>
                        <?php } ?>
                    <?php } else { ?>
                        <span class="community-layout-brand-text"><?php echo sr_e($layoutSiteName); ?></span>
                    <?php } ?>
                </a>
                <nav class="community-layout-services" aria-label="서비스 이동">
                    <?php foreach (['content' => '콘텐츠', 'community' => '커뮤니티'] as $serviceKey => $serviceLabel) { ?>
                        <?php if ($layoutPdo instanceof PDO && sr_module_enabled($layoutPdo, $serviceKey)) { ?>
                            <a href="<?php echo sr_e(sr_url('/' . $serviceKey)); ?>"<?php echo (string) ($layoutContext['consumer_domain'] ?? '') === $serviceKey ? ' aria-current="page"' : ''; ?>><?php echo sr_e($serviceLabel); ?></a>
                        <?php } ?>
                    <?php } ?>
                </nav>
            </div>
            <form class="community-layout-search" method="get" action="<?php echo sr_e($layoutSearchPath); ?>" role="search" data-community-layout-search-form data-community-layout-search-min-length="2" data-community-layout-search-alert="<?php echo sr_e('검색어는 2글자 이상 입력해 주세요.'); ?>">
                <label for="community_layout_search_q"><?php echo sr_e($layoutModuleLabel . ' 검색'); ?></label>
                <input id="community_layout_search_q" type="search" name="q" maxlength="100" value="<?php echo sr_e($layoutSearchKeyword); ?>" placeholder="<?php echo sr_e($layoutModuleLabel . '에서 검색'); ?>" autocomplete="off" data-community-layout-search-input>
                <button type="submit" aria-label="<?php echo sr_e('검색'); ?>">
                    <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>search</span>
                </button>
            </form>
            <div class="community-layout-actions">
            <?php if ($layoutNotificationEnabled) { ?>
                <details class="community-layout-notification-menu">
                    <summary class="community-layout-icon-button community-layout-notification-button" aria-label="<?php echo sr_e('알림'); ?>">
                        <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>notifications</span>
                        <?php if ((int) $layoutNotificationSummary['unread'] > 0) { ?>
                            <span class="community-layout-notification-badge"><?php echo sr_e((int) $layoutNotificationSummary['unread'] > 99 ? '99+' : (string) (int) $layoutNotificationSummary['unread']); ?></span>
                        <?php } ?>
                    </summary>
                    <div class="community-layout-notification-dropdown community-layout-notification-box">
                        <div class="community-layout-notification-header">
                            <strong><?php echo sr_e('알림'); ?></strong>
                            <?php if ($layoutNotificationHasAccount) { ?>
                                <a href="<?php echo sr_e(sr_url('/account/notifications')); ?>"><?php echo sr_e('전체'); ?></a>
                            <?php } else { ?>
                                <a href="<?php echo sr_e(sr_member_login_url_for_current_request()); ?>"><?php echo sr_e('로그인'); ?></a>
                            <?php } ?>
                        </div>
                        <?php if (!$layoutNotificationHasAccount) { ?>
                            <p class="community-layout-notification-empty"><?php echo sr_e('로그인 후 알림을 확인할 수 있습니다.'); ?></p>
                        <?php } elseif ($layoutNotificationSummary['items'] === []) { ?>
                            <p class="community-layout-notification-empty"><?php echo sr_e('새 알림이 없습니다.'); ?></p>
                        <?php } else { ?>
                            <div class="community-layout-notification-list">
                                <?php foreach ($layoutNotificationSummary['items'] as $layoutNotification) { ?>
                                    <?php
                                    $layoutNotificationLinkAttributes = sr_notification_item_link_attributes($layoutNotification, (int) ($layoutCurrentAccount['id'] ?? 0), true);
                                    $layoutNotificationBody = trim(strip_tags((string) ($layoutNotification['body_text'] ?? '')));
                                    $layoutNotificationClass = (string) ($layoutNotification['status'] ?? '') === 'unread'
                                        ? 'community-layout-notification-item is-unread'
                                        : 'community-layout-notification-item';
                                    ?>
                                    <?php if ($layoutNotificationLinkAttributes !== '') { ?>
                                        <a class="<?php echo sr_e($layoutNotificationClass); ?>"<?php echo $layoutNotificationLinkAttributes; ?>>
                                    <?php } else { ?>
                                        <div class="<?php echo sr_e($layoutNotificationClass); ?>">
                                    <?php } ?>
                                        <?php if ($layoutNotificationBody !== '') { ?>
                                            <span class="community-layout-notification-text"><?php echo sr_e(sr_notification_clean_single_line($layoutNotificationBody, 80)); ?></span>
                                        <?php } ?>
                                        <span class="community-layout-notification-date"><?php echo sr_notification_time_html((string) ($layoutNotification['created_at'] ?? '')); ?></span>
                                    <?php if ($layoutNotificationLinkAttributes !== '') { ?>
                                        </a>
                                    <?php } else { ?>
                                        </div>
                                    <?php } ?>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </details>
            <?php } ?>
            <?php if ($layoutMemberEnabled) { ?>
                <?php if (is_array($layoutCurrentAccount)) { ?>
                    <?php if ($layoutAdminEnabled) { ?>
                        <a class="community-layout-icon-button community-layout-admin-link" href="<?php echo sr_e($layoutAdminUrl); ?>" aria-label="<?php echo sr_e('관리자 모드'); ?>" title="<?php echo sr_e('관리자 모드'); ?>">
                            <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>settings</span>
                        </a>
                    <?php } ?>
                    <details class="community-layout-member-menu">
                        <summary class="community-layout-icon-button community-layout-member-link community-layout-member-link-account" aria-label="<?php echo sr_e($layoutMemberDisplayLabel . ' 회원 메뉴'); ?>">
                            <span class="community-layout-member-avatar dropdown-profile-avatar <?php echo sr_e($layoutMemberAvatarColorClass); ?>" aria-hidden="true"><?php echo sr_e($layoutMemberInitial); ?></span>
                        </summary>
                        <div class="community-layout-member-dropdown dropdown-menu-profile" role="menu" aria-orientation="vertical">
                            <div class="community-layout-member-dropdown-header dropdown-profile-header">
                                <span class="community-layout-member-avatar dropdown-profile-avatar <?php echo sr_e($layoutMemberAvatarColorClass); ?>" aria-hidden="true"><?php echo sr_e($layoutMemberInitial); ?></span>
                                <span class="community-layout-member-identity dropdown-profile-identity">
                                    <strong class="dropdown-profile-name"><?php echo sr_e($layoutMemberDisplayName); ?></strong>
                                    <?php if ($layoutMemberEmail !== '') { ?>
                                        <span class="dropdown-profile-email"><?php echo sr_e($layoutMemberEmail); ?></span>
                                    <?php } ?>
                                </span>
                                <span class="community-layout-member-badge badge badge-pill <?php echo sr_e($layoutMemberBadgeClass); ?>"><?php echo sr_e($layoutMemberBadgeLabel); ?></span>
                            </div>
                            <a class="community-layout-member-dropdown-link dropdown-profile-item" href="<?php echo sr_e(sr_url('/mypage')); ?>" role="menuitem">
                                <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>manage_accounts</span>
                                <span><?php echo sr_e('마이페이지'); ?></span>
                                <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>chevron_right</span>
                            </a>
                            <?php if ($layoutCommunityMemberMenuEnabled) { ?>
                                <hr class="community-layout-member-divider dropdown-profile-divider">
                                <?php if ($layoutCommunityMessagesEnabled) { ?>
                                    <a class="community-layout-member-dropdown-link dropdown-profile-item" href="<?php echo sr_e(sr_url('/messages')); ?>" role="menuitem">
                                        <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>mail</span>
                                        <span><?php echo sr_e('쪽지'); ?></span>
                                        <strong><?php echo sr_e(number_format($layoutUnreadCommunityMessageCount) . '개'); ?></strong>
                                    </a>
                                <?php } ?>
                                <a class="community-layout-member-dropdown-link dropdown-profile-item" href="<?php echo sr_e(sr_url('/community/scraps')); ?>" role="menuitem">
                                    <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>bookmark</span>
                                    <span><?php echo sr_e('스크랩'); ?></span>
                                    <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>chevron_right</span>
                                </a>
                                <hr class="community-layout-member-divider dropdown-profile-divider">
                            <?php } ?>
                            <?php foreach ($layoutMemberAssetRows as $layoutMemberAssetRow) { ?>
                                <?php
                                $layoutMemberAssetIcon = trim((string) ($layoutMemberAssetRow['icon'] ?? 'account_balance_wallet'));
                                $layoutMemberAssetIcon = function_exists('sr_material_icon_name') ? sr_material_icon_name($layoutMemberAssetIcon) : $layoutMemberAssetIcon;
                                ?>
                                <a class="community-layout-member-asset-row dropdown-profile-item" href="<?php echo sr_e((string) ($layoutMemberAssetRow['url'] ?? '#')); ?>" role="menuitem">
                                    <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon><?php echo sr_e($layoutMemberAssetIcon); ?></span>
                                    <span><?php echo sr_e((string) ($layoutMemberAssetRow['label'] ?? '')); ?></span>
                                    <strong><?php echo sr_e((string) ($layoutMemberAssetRow['value'] ?? '0')); ?></strong>
                                </a>
                            <?php } ?>
                            <?php foreach ($layoutMemberActionRows as $layoutMemberActionRow) { ?>
                                <a class="community-layout-member-action-row dropdown-profile-item" href="<?php echo sr_e((string) ($layoutMemberActionRow['url'] ?? '#')); ?>" role="menuitem">
                                    <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>bolt</span>
                                    <span><?php echo sr_e((string) ($layoutMemberActionRow['label'] ?? '')); ?></span>
                                    <strong><?php echo sr_e((string) ($layoutMemberActionRow['value'] ?? '')); ?></strong>
                                </a>
                            <?php } ?>
                            <hr class="community-layout-member-divider dropdown-profile-divider">
                            <form class="community-layout-member-logout-form" method="post" action="<?php echo sr_e(sr_url('/logout')); ?>">
                                <?php echo sr_csrf_field(); ?>
                                <button class="community-layout-member-logout-button dropdown-profile-item" type="submit" role="menuitem">
                                    <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>logout</span>
                                    <span><?php echo sr_e('로그아웃'); ?></span>
                                    <span></span>
                                </button>
                            </form>
                        </div>
                    </details>
                <?php } else { ?>
                    <a class="community-layout-icon-button community-layout-member-link community-layout-member-link-login" href="<?php echo sr_e(sr_member_login_url_for_current_request()); ?>" aria-label="<?php echo sr_e('로그인'); ?>">
                        <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>login</span>
                    </a>
                <?php } ?>
            <?php } ?>
            </div>
        </div>
    </header>
    <nav class="community-layout-nav" aria-label="<?php echo sr_e($layoutModuleMenuLabel); ?>" data-community-scroll-nav>
        <div class="community-layout-primary"><?php echo $layoutModuleNavigationHtml !== '' ? $layoutModuleNavigationHtml : $layoutPrimaryNavigationHtml; ?></div>
        <button class="community-layout-directory-button" type="button" aria-label="전체 메뉴" popovertarget="community_layout_directory"><span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>menu</span><span>전체 메뉴</span></button>
    </nav>
    <div class="community-layout-directory" id="community_layout_directory" popover="auto">
        <header><h2>전체 메뉴</h2><button class="btn btn-sm" type="button" popovertarget="community_layout_directory" popovertargetaction="hide" aria-label="전체 메뉴 닫기">닫기</button></header>
        <?php if ($layoutModuleNavigationHtml !== '') { ?>
            <section aria-label="<?php echo sr_e($layoutModuleMenuLabel); ?>"><?php echo $layoutModuleNavigationHtml; ?></section>
        <?php } ?>
        <?php if ($layoutPrimaryNavigationHtml !== '' && $layoutPrimaryNavigationHtml !== $layoutModuleNavigationHtml) { ?>
        <section class="community-layout-site-directory" aria-label="사이트 메뉴"><?php echo $layoutPrimaryNavigationHtml; ?></section>
        <?php } ?>
    </div>
    <div class="community-layout-main">
        <?php echo $layoutContent; ?>
    </div>
    <?php echo $layoutModuleBeforeFooterHtml; ?>
    <footer class="community-layout-footer">
        <div class="community-layout-footer-row">
            <div class="community-layout-footer-identity">
                <?php if ($layoutFooterBrandLogoHtml !== '' || $layoutFooterMobileBrandLogoHtml !== '') { ?>
                    <a class="community-layout-footer-brand-link" href="<?php echo sr_e($layoutBrandLinkUrl); ?>">
                        <?php echo $layoutFooterMobileBrandLogoHtml; ?>
                        <?php echo $layoutFooterBrandLogoHtml; ?>
                    </a>
                <?php } else { ?>
                    <a class="community-layout-footer-wordmark" href="<?php echo sr_e($layoutBrandLinkUrl); ?>"><?php echo sr_e($layoutSiteName); ?></a>
                <?php } ?>
                <p>&copy; <?php echo sr_e($layoutSiteName); ?></p>
            </div>
            <div class="community-layout-footer-tools">
                <a class="community-layout-kit-link" href="<?php echo sr_e(rtrim($layoutModuleHomeUrl, '/') . '/ui-kit'); ?>">UI kit</a>
                <div class="community-theme-dropdown dropdown" data-dropdown-placement="top-end">
                    <button class="community-theme-toggle dropdown-toggle" type="button" aria-label="<?php echo sr_e('화면 모드 설정'); ?>" data-sr-color-scheme-toggle>
                        <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon data-sr-color-scheme-current-icon><?php echo sr_e((string) ($layoutColorSchemeIcons[$layoutColorScheme] ?? 'light_mode')); ?></span>
                        <span data-sr-color-scheme-current><?php echo sr_e($layoutColorSchemeOptions[$layoutColorScheme] ?? '라이트'); ?></span>
                        <span class="material-symbols-outlined" aria-hidden="true" data-sr-material-icon>expand_less</span>
                    </button>
                    <div class="community-theme-menu dropdown-menu" role="menu" aria-label="<?php echo sr_e('화면 모드'); ?>">
                        <?php foreach ($layoutColorSchemeOptions as $layoutColorSchemeKey => $layoutColorSchemeLabel) { ?>
                            <button class="community-theme-option dropdown-item" type="button" role="menuitemradio" aria-checked="<?php echo $layoutColorSchemeKey === $layoutColorScheme ? 'true' : 'false'; ?>" data-sr-color-scheme-option="<?php echo sr_e($layoutColorSchemeKey); ?>">
                                <span class="material-symbols-outlined community-theme-option-check" aria-hidden="true" data-sr-material-icon>check</span>
                                <span class="material-symbols-outlined community-theme-option-icon" aria-hidden="true" data-sr-material-icon><?php echo sr_e((string) ($layoutColorSchemeIcons[$layoutColorSchemeKey] ?? 'light_mode')); ?></span>
                                <span><?php echo sr_e($layoutColorSchemeLabel); ?></span>
                            </button>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
        <?php echo $layoutBusinessInfoHtml; ?>
    </footer>
    <?php echo $layoutAfterLayoutHtml; ?>
    <?php echo sr_script_tags($layoutScripts); ?>
    <?php echo $layoutPrivacyCookieConsentHtml; ?>
    <?php echo sr_pwa_registration_script(); ?>
</body>
</html>

<?php

$seo = ['title' => '콘텐츠 열람 확인', 'robots' => 'noindex, nofollow'];
$assetConfirmationAction = sr_content_access_confirmation_path((int) $page['id']);
$assetConfirmationId = 0;
$assetConfirmationContentId = 0;
$assetConfirmationRequestToken = (string) ($pageAccess['confirmation_request_token'] ?? '');
$assetConfirmationExchangeSuggestion = (array) ($pageAccess['asset_exchange_suggestion'] ?? []);
$assetConfirmationCouponIssues = (array) ($pageAccess['coupon_issues'] ?? []);
$assetConfirmationModalId = 'content_access_confirmation';
$canConfirmAccess = (string) ($pageAccess['error_key'] ?? '') === 'asset_confirmation_required';
sr_public_layout_begin($pdo, $site ?? null, $seo, sr_content_public_layout_context($contentLayoutSettings, ['consumer_target' => 'content.access.confirm'], $pdo));
?>
<main class="content-access-confirmation-page">
    <?php echo sr_public_feedback_toasts('content', '', $accessErrors); ?>
    <section class="card" aria-labelledby="content_access_confirmation_title">
        <header class="card-header">
            <h1 id="content_access_confirmation_title" class="card-title">콘텐츠 열람 확인</h1>
        </header>
        <div class="card-body">
            <h2 class="content-access-confirmation-content-title"><?php echo sr_e((string) $page['title']); ?></h2>
            <p><?php echo sr_e($canConfirmAccess ? '아래 차감 내용을 확인한 뒤 열람해 주세요.' : (string) ($pageAccess['message'] ?? '콘텐츠를 열람할 수 없습니다.')); ?></p>
            <?php if ($canConfirmAccess) { ?>
                <p class="content-asset-confirmation-price">
                    <span><?php echo sr_e((string) ($pageAccess['asset_label'] ?? '')); ?></span>
                    <strong><?php echo sr_e(number_format((int) ($pageAccess['amount'] ?? 0))); ?></strong>
                </p>
                <p class="content-access-confirmation-policy"><?php echo (string) ($page['asset_charge_policy'] ?? 'once') === 'every_view' ? '열람할 때마다 차감됩니다.' : '최초 1회 차감 후 다시 열람할 수 있습니다.'; ?></p>
                <?php if ($assetConfirmationExchangeSuggestion !== []) { ?>
                    <p>환전 후 차감을 진행합니다.</p>
                <?php } ?>
                <?php if ($assetConfirmationCouponIssues !== []) { ?>
                    <form method="post" action="<?php echo sr_e(sr_url($assetConfirmationAction)); ?>" class="content-asset-confirmation-coupons">
                        <?php echo sr_csrf_field(); ?>
                        <?php include SR_ROOT . '/modules/content/views/asset-confirmation-hidden-fields.php'; ?>
                        <?php include SR_ROOT . '/modules/content/views/asset-confirmation-coupon-options.php'; ?>
                        <button type="submit" class="btn btn-solid-primary">쿠폰 적용 후 열람</button>
                    </form>
                <?php } ?>
            <?php } ?>
        </div>
        <footer class="card-footer">
            <a class="btn btn-solid-light" href="<?php echo sr_e(sr_url('/content')); ?>">취소</a>
            <?php if ($canConfirmAccess) { ?>
                <form method="post" action="<?php echo sr_e(sr_url($assetConfirmationAction)); ?>">
                    <?php echo sr_csrf_field(); ?>
                    <?php include SR_ROOT . '/modules/content/views/asset-confirmation-hidden-fields.php'; ?>
                    <button type="submit" class="btn btn-solid-warning">차감 후 열람</button>
                </form>
            <?php } ?>
        </footer>
    </section>
</main>
<?php sr_public_layout_end(); ?>

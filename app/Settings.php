<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function default_settings(): array {
    return [
        'config_revision' => 1,
        'brand_name' => 'Sangita Collection',
        'tagline' => 'Fashion for Everyone',
        'hero_eyebrow' => 'Nawalgarh, Rajasthan',
        'hero_headline' => 'Spin & Win a Special In-Store Reward',
        'hero_subtitle' => 'Try your luck for a discount coupon on your next visit. Rewards are valid on eligible in-store purchases only.',
        'cta_label' => 'Spin to Win',
        'store_address' => 'Sangita Collection, Nawalgarh, Rajasthan',
        'store_phone' => '',
        'campaign_id' => 'default-2026',
        'campaign_name' => 'Launch Campaign',
        'is_active' => true,
        'min_spend_paise' => 150000,
        'coupon_validity_days' => 7,
        'coupon_validity_value' => 24,
        'coupon_validity_unit' => 'hours',
        'show_coupon_countdown' => true,
        'default_browser_spin_limit' => 1,
        'auto_spin_after_expiry' => true,
        'auto_spin_after_redemption' => true,
        'max_active_coupons' => 1,
        'allow_admin_extra_spins' => true,
        'extra_spins_bypass_active_limit' => true,
        'call_button_enabled' => false,
        'call_phone_number' => '',
        'call_button_label' => 'Call Us',
        'call_button_description' => 'Talk to us',
        'winner_notifications_enabled' => true,
        'winner_notifications_source' => 'both',
        'winner_notifications_first_delay_seconds' => 8,
        'winner_notifications_interval_seconds' => 15,
        'winner_notifications_duration_seconds' => 5,
        'winner_notifications_position' => 'bottom-center',
        'winner_notifications_real_max_age_hours' => 24,
        'winner_notifications_poll_seconds' => 30,
        'winner_notifications_batch_size' => 20,
        'winner_notifications_session_cap' => 0,
        'end_at_utc' => null,
        'show_countdown' => true,
        'countdown_label' => 'Offer ends in',
        'show_banner' => true,
        'banner_text' => 'Coupon eligible on shopping of {minimum} and above.',
        'banner_mode' => 'static',
        'show_terms' => true,
        'terms_text' => "Participation is free; no purchase is necessary to spin.\nCoupon eligible on shopping of ₹{minimum} and above.\nCoupon is valid at Sangita Collection on eligible in-store purchases only until the displayed expiry.\nCoupon is single-use; show the coupon code and verify the eligible bill before redemption.\nNot exchangeable for cash; offers cannot be combined unless explicitly stated by the store.\nPrize availability and effective chances are disclosed before participation.\nName and mobile number are optional. Providing details, following pages, or leaving a review is not required to participate.\nCampaign deadline controls new spins, not the validity of an already issued coupon.\nFor assistance, contact the store.",
        'privacy_text' => "We collect only the information you choose to provide (name and/or mobile number) and a browser identifier cookie for campaign administration. This information is used for coupon verification and campaign administration. Contact the store to request correction or deletion where applicable.",
        'footer_note' => 'In-store rewards only. Terms apply.',
        'sound_enabled' => true,
        'social' => [
            'instagram' => 'https://www.instagram.com/sangitacollection_/',
            'facebook' => '',
            'whatsapp' => '',
            'review' => '',
            'map' => '',
        ],
        'social_enabled' => [
            'instagram' => true,
            'facebook' => true,
            'whatsapp' => true,
            'review' => true,
            'map' => true,
        ],
        'theme' => [
            'bg' => '#100E0C',
            'surface' => '#171411',
            'surface2' => '#28221C',
            'gold' => '#E5BD75',
            'ivory' => '#F8EDDA',
            'antique' => '#96703E',
            'bronze' => '#815C30',
            'muted' => '#D8C5AA',
        ],
        'seo_title' => 'Sangita Collection | Spin & Win',
        'seo_description' => 'Spin the wheel at Sangita Collection and win an in-store reward coupon. Fashion for everyone.',
    ];
}

function load_settings(PDO $pdo): array {
    $stmt = $pdo->query('SELECT data_json FROM settings WHERE id = 1 LIMIT 1');
    $row = $stmt->fetch();
    $defaults = default_settings();
    if (!$row) return $defaults;
    $data = json_decode((string)$row['data_json'], true);
    if (!is_array($data)) return $defaults;
    $merged = array_replace_recursive($defaults, $data);
    // normalize critical types
    $merged['config_revision'] = max(1, (int)($merged['config_revision'] ?? 1));
    $merged['min_spend_paise'] = max(0, (int)($merged['min_spend_paise'] ?? 150000));
    $merged['coupon_validity_days'] = min(365, max(1, (int)($merged['coupon_validity_days'] ?? 7)));
    $merged['coupon_validity_value'] = min(10000, max(1, (int)($merged['coupon_validity_value'] ?? 24)));
    $unit = (string)($merged['coupon_validity_unit'] ?? 'hours');
    $merged['coupon_validity_unit'] = in_array($unit, ['minutes','hours','days'], true) ? $unit : 'hours';
    $merged['show_coupon_countdown'] = (bool)($merged['show_coupon_countdown'] ?? true);
    $merged['default_browser_spin_limit'] = min(100, max(0, (int)($merged['default_browser_spin_limit'] ?? 1)));
    $merged['auto_spin_after_expiry'] = (bool)($merged['auto_spin_after_expiry'] ?? true);
    $merged['auto_spin_after_redemption'] = (bool)($merged['auto_spin_after_redemption'] ?? true);
    $merged['max_active_coupons'] = min(100, max(1, (int)($merged['max_active_coupons'] ?? 1)));
    $merged['allow_admin_extra_spins'] = (bool)($merged['allow_admin_extra_spins'] ?? true);
    $merged['extra_spins_bypass_active_limit'] = (bool)($merged['extra_spins_bypass_active_limit'] ?? true);
    $merged['call_button_enabled'] = (bool)($merged['call_button_enabled'] ?? false);
    $merged['call_phone_number'] = clean_text((string)($merged['call_phone_number'] ?? ''), 30);
    $merged['call_button_label'] = clean_text((string)($merged['call_button_label'] ?? 'Call Us'), 40) ?: 'Call Us';
    $merged['call_button_description'] = clean_text((string)($merged['call_button_description'] ?? 'Talk to us'), 80) ?: 'Talk to us';
    $merged['winner_notifications_enabled'] = (bool)($merged['winner_notifications_enabled'] ?? true);
    $wnSrc = (string)($merged['winner_notifications_source'] ?? 'both');
    $merged['winner_notifications_source'] = in_array($wnSrc, ['real','preview','both'], true) ? $wnSrc : 'both';
    $merged['winner_notifications_first_delay_seconds'] = min(60, max(3, (int)($merged['winner_notifications_first_delay_seconds'] ?? 8)));
    $merged['winner_notifications_interval_seconds'] = min(120, max(8, (int)($merged['winner_notifications_interval_seconds'] ?? 15)));
    $merged['winner_notifications_duration_seconds'] = min(10, max(3, (int)($merged['winner_notifications_duration_seconds'] ?? 5)));
    $wnPos = (string)($merged['winner_notifications_position'] ?? 'bottom-center');
    $merged['winner_notifications_position'] = in_array($wnPos, ['bottom-center','bottom-left','bottom-right'], true) ? $wnPos : 'bottom-center';
    $merged['winner_notifications_real_max_age_hours'] = min(168, max(1, (int)($merged['winner_notifications_real_max_age_hours'] ?? 24)));
    $merged['winner_notifications_poll_seconds'] = min(120, max(15, (int)($merged['winner_notifications_poll_seconds'] ?? 30)));
    $merged['winner_notifications_batch_size'] = min(50, max(1, (int)($merged['winner_notifications_batch_size'] ?? 20)));
    $merged['winner_notifications_session_cap'] = min(100, max(0, (int)($merged['winner_notifications_session_cap'] ?? 0)));
    $merged['is_active'] = (bool)($merged['is_active'] ?? true);
    $merged['show_countdown'] = (bool)($merged['show_countdown'] ?? true);
    $merged['show_banner'] = (bool)($merged['show_banner'] ?? true);
    $merged['show_terms'] = (bool)($merged['show_terms'] ?? true);
    $merged['sound_enabled'] = (bool)($merged['sound_enabled'] ?? true);
    $merged['campaign_id'] = clean_text((string)($merged['campaign_id'] ?? 'default-2026'), 80) ?: 'default-2026';
    $merged['banner_mode'] = ($merged['banner_mode'] ?? 'static') === 'scroll' ? 'scroll' : 'static';
    return $merged;
}

function save_settings(PDO $pdo, array $settings): void {
    $settings['config_revision'] = max(1, (int)($settings['config_revision'] ?? 1));
    $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) throw new RuntimeException('Unable to encode settings');
    $stmt = $pdo->prepare('INSERT INTO settings (id, data_json) VALUES (1, :json)
        ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)');
    $stmt->execute([':json' => $json]);
}

function bump_revision(array &$settings): void {
    $settings['config_revision'] = max(1, (int)($settings['config_revision'] ?? 1)) + 1;
}

function get_prizes(PDO $pdo, bool $activeOnly = false): array {
    $sql = 'SELECT id, label, details, weight, color, stock, enabled, position FROM prizes';
    if ($activeOnly) {
        $sql .= ' WHERE enabled = 1 AND weight > 0 AND (stock IS NULL OR stock > 0)';
    }
    $sql .= ' ORDER BY position ASC, id ASC';
    return $pdo->query($sql)->fetchAll();
}

function total_eligible_weight(array $prizes): int {
    $sum = 0;
    foreach ($prizes as $p) {
        if ((int)$p['enabled'] === 1 && (int)$p['weight'] > 0 && ($p['stock'] === null || (int)$p['stock'] > 0)) $sum += (int)$p['weight'];
    }
    return $sum;
}

function campaign_is_open(array $settings, ?DateTimeImmutable $now = null): bool {
    if (empty($settings['is_active'])) return false;
    $end = $settings['end_at_utc'] ?? null;
    if (!$end) return true;
    $now = $now ?? now_utc();
    $endDt = new DateTimeImmutable((string)$end, new DateTimeZone('UTC'));
    return $now < $endDt;
}

function campaign_status(array $settings, ?DateTimeImmutable $now = null): string {
    $now = $now ?? now_utc();
    if (empty($settings['is_active'])) return 'paused';
    $end = $settings['end_at_utc'] ?? null;
    if ($end) {
        $endDt = new DateTimeImmutable((string)$end, new DateTimeZone('UTC'));
        if ($now >= $endDt) return 'ended';
    }
    return 'active';
}

function format_min_spend(array $settings): string {
    return inr_format_paise((int)($settings['min_spend_paise'] ?? 150000));
}

function minimum_label(array $settings): string {
    return '₹' . format_min_spend($settings);
}

function coupon_validity_seconds(array $settings): int {
    $value = max(1, (int)($settings['coupon_validity_value'] ?? 24));
    $unit = (string)($settings['coupon_validity_unit'] ?? 'hours');
    $mult = match($unit) { 'minutes' => 60, 'days' => 86400, default => 3600 };
    $seconds = $value * $mult;
    return min(31536000, max(60, $seconds));
}

function coupon_validity_label(array $settings): string {
    $v = max(1, (int)($settings['coupon_validity_value'] ?? 24));
    $u = (string)($settings['coupon_validity_unit'] ?? 'hours');
    $u = in_array($u, ['minutes','hours','days'], true) ? $u : 'hours';
    $label = $u;
    if ($v === 1) $label = rtrim($u, 's');
    return $v . ' ' . $label;
}


function banner_text(array $settings): string {
    $tpl = (string)($settings['banner_text'] ?? 'Coupon eligible on shopping of {minimum} and above.');
    $min = minimum_label($settings);
    $tpl = str_replace('₹{minimum}', $min, $tpl);
    return str_replace('{minimum}', $min, $tpl);
}

function settings_public_payload(array $settings, array $eligiblePrizes): array {
    $prizes = [];
    foreach (array_values($eligiblePrizes) as $i => $p) {
        $prizes[] = [
            'key' => (string)$i,
            'label' => (string)$p['label'],
            'details' => (string)$p['details'],
            'color' => (string)$p['color'],
        ];
    }
    $phone = clean_text((string)($settings['store_phone'] ?? ''), 30);
    $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
    $callEnabled = !empty($settings['call_button_enabled']) && $phoneDigits !== '';
    return [
        'brandName' => (string)$settings['brand_name'],
        'tagline' => (string)$settings['tagline'],
        'campaignId' => (string)$settings['campaign_id'],
        'configRevision' => (int)$settings['config_revision'],
        'isActive' => (bool)$settings['is_active'],
        'status' => campaign_status($settings),
        'endAtUtc' => $settings['end_at_utc'],
        'endAtIst' => $settings['end_at_utc'] ? ist_display((string)$settings['end_at_utc'], 'd M Y, h:i A') : null,
        'showCountdown' => (bool)$settings['show_countdown'],
        'countdownLabel' => (string)$settings['countdown_label'],
        'minSpendPaise' => (int)$settings['min_spend_paise'],
        'minSpendLabel' => minimum_label($settings),
        'couponValidityDays' => (int)$settings['coupon_validity_days'],
        'couponValidityValue' => (int)($settings['coupon_validity_value'] ?? 24),
        'couponValidityUnit' => (string)($settings['coupon_validity_unit'] ?? 'hours'),
        'showCouponCountdown' => !empty($settings['show_coupon_countdown']),
        'soundEnabled' => (bool)$settings['sound_enabled'],
        'prizes' => $prizes,
        'callEnabled' => $callEnabled,
        'callPhone' => $callEnabled ? $phoneDigits : '',
        'serverNowUtc' => now_utc()->format(DATE_ATOM),
    ];
}

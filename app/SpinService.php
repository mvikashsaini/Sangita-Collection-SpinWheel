<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Settings.php';

const SPIN_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

function public_browser_cookie_name(): string { return 'sangita_bid'; }

function get_or_create_browser_key(): string {
    $cookie = $_COOKIE[public_browser_cookie_name()] ?? '';
    if (is_string($cookie) && preg_match('/^[a-f0-9]{64}$/', $cookie)) {
        return $cookie;
    }
    $raw = random_bytes(32);
    $key = bin2hex($raw);
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (APP_CONFIG['app']['secure_cookies'] ?? false);
    setcookie(public_browser_cookie_name(), $key, [
        'expires' => time() + (86400 * 365),
        'path' => '/',
        'domain' => '',
        'secure' => (bool)$secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[public_browser_cookie_name()] = $key;
    return $key;
}

function browser_key_hash(string $key): string {
    return hash('sha256', $key);
}

function generate_coupon_code(PDO $pdo): string {
    $alphabet = SPIN_CODE_ALPHABET;
    $max = strlen($alphabet) - 1;
    for ($i = 0; $i < 20; $i++) {
        $code = 'SC-';
        for ($j = 0; $j < 4; $j++) {
            $code .= $alphabet[random_int(0, $max)];
        }
        $stmt = $pdo->prepare('SELECT id FROM spins WHERE code = ? LIMIT 1');
        $stmt->execute([$code]);
        if (!$stmt->fetch()) return $code;
    }
    throw new RuntimeException('Unable to generate unique coupon code');
}

function find_existing_spin(PDO $pdo, string $campaign, string $browserHash, ?string $phone): ?array {
    $stmt = $pdo->prepare('SELECT * FROM spins WHERE campaign = ? AND browser_key_hash = ? LIMIT 1');
    $stmt->execute([$campaign, $browserHash]);
    $row = $stmt->fetch();
    if ($row) return $row;
    if ($phone) {
        $stmt = $pdo->prepare('SELECT * FROM spins WHERE campaign = ? AND phone = ? LIMIT 1');
        $stmt->execute([$campaign, $phone]);
        $row = $stmt->fetch();
        if ($row) return $row;
    }
    return null;
}

function spin_status(array $row): string {
    if (!empty($row['redeemed_at'])) return 'redeemed';
    $exp = new DateTimeImmutable((string)$row['expires_at'], new DateTimeZone('UTC'));
    if (now_utc() >= $exp) return 'expired';
    return 'valid';
}

function participant_spin_counts(PDO $pdo, string $campaign, string $browserHash): array {
    $stmt = $pdo->prepare('SELECT redeemed_at, expires_at FROM spins WHERE campaign = ? AND browser_key_hash = ?');
    $stmt->execute([$campaign, $browserHash]);
    $rows = $stmt->fetchAll();
    $now = now_utc();
    $total = count($rows); $active = 0; $redeemed = 0; $expired = 0;
    foreach ($rows as $r) {
        if (!empty($r['redeemed_at'])) { $redeemed++; continue; }
        $exp = new DateTimeImmutable((string)$r['expires_at'], new DateTimeZone('UTC'));
        if ($now >= $exp) { $expired++; } else { $active++; }
    }
    return ['total'=>$total,'active'=>$active,'redeemed'=>$redeemed,'expired'=>$expired];
}

function spin_eligibility(array $settings, array $counts): array {
    $limit = (int)($settings['default_browser_spin_limit'] ?? 1); // 0 = unlimited
    $maxActive = max(1, (int)($settings['max_active_coupons'] ?? 1));
    $autoExpiry = !empty($settings['auto_spin_after_expiry']);
    $autoRedeem = !empty($settings['auto_spin_after_redemption']);

    if ($counts['active'] >= $maxActive) {
        return ['ok'=>false,'reason'=>'active_coupon','message'=>'You already have an active coupon. Use it or wait for it to expire.'];
    }
    $used = $counts['total'];
    if ($limit > 0) {
        // allowance: base limit plus renewals earned from completed coupons (if enabled)
        $renewals = 0;
        if ($autoExpiry) $renewals += $counts['expired'];
        if ($autoRedeem) $renewals += $counts['redeemed'];
        // don't double-count: a coupon is either expired or redeemed
        $allowance = $limit + $renewals;
        // but never allow more than one pending "extra" beyond completed cycles; cap at total+1 safety
        if ($used >= $allowance) {
            return ['ok'=>false,'reason'=>'limit_reached','message'=>'You have used your available spin for now. Please redeem or wait for your coupon to expire.'];
        }
    }
    return ['ok'=>true,'reason'=>'ok','message'=>''];
}

function public_spin_payload(array $row, bool $existing = false): array {
    return [
        'ok' => true,
        'existing' => $existing,
        'code' => (string)$row['code'],
        'label' => (string)$row['prize_label'],
        'details' => (string)$row['prize_details'],
        'minSpendLabel' => '₹' . inr_format_paise((int)$row['min_spend_paise']),
        'createdAtUtc' => (string)$row['created_at'],
        'expiresAtUtc' => (string)$row['expires_at'],
        'expiresAtIst' => ist_display((string)$row['expires_at'], 'd M Y, h:i A'),
        'status' => spin_status($row),
    ];
}

function pick_weighted_prize(array $prizes): array {
    $total = 0;
    foreach ($prizes as $p) $total += (int)$p['weight'];
    if ($total <= 0) throw new RuntimeException('No eligible prizes');
    $roll = random_int(1, $total);
    $running = 0;
    foreach ($prizes as $p) {
        $running += (int)$p['weight'];
        if ($roll <= $running) return $p;
    }
    return $prizes[count($prizes) - 1];
}

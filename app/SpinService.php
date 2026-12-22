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

function public_spin_payload(array $row, bool $existing = false): array {
    return [
        'ok' => true,
        'existing' => $existing,
        'id' => (int)$row['id'],
        'winnerId' => isset($row['prize_id']) ? (int)$row['prize_id'] : null,
        'prizeId' => isset($row['prize_id']) ? (int)$row['prize_id'] : null,
        'code' => (string)$row['code'],
        'label' => (string)$row['prize_label'],
        'details' => (string)$row['prize_details'],
        'minSpend' => (int)$row['min_spend_paise'],
        'minSpendLabel' => '₹' . inr_format_paise((int)$row['min_spend_paise']),
        'createdAtUtc' => (string)$row['created_at'],
        'expiresAtUtc' => (string)$row['expires_at'],
        'expiresAtIst' => ist_display((string)$row['expires_at'], 'd M Y, h:i A'),
        'redeemedAtUtc' => $row['redeemed_at'] ?? null,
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

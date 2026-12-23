<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
$ip = client_ip();
rate_limit_or_fail('spin:' . $ip, 12, 600);
require_json_csrf('public');
if (origin_is_invalid()) json_response(['ok' => false, 'error' => 'Invalid request origin.'], 403);

$settings = load_settings($pdo);
$campaign = (string)$settings['campaign_id'];

$name = clean_text($_POST['name'] ?? '', 100);
$phone = normalize_phone($_POST['phone'] ?? '');
$consent = !empty($_POST['consent']);
$skip = !empty($_POST['skip']);
if ($skip) { $name = ''; $phone = ''; }
if (($name !== '' || $phone !== '') && !$consent) {
    json_response(['ok' => false, 'error' => 'Please agree to the use of your details, or skip and spin without them.'], 422);
}
if ($phone !== '' && !is_valid_phone($phone)) {
    json_response(['ok' => false, 'error' => 'Enter a valid 10-digit Indian mobile number beginning with 6, 7, 8, or 9.'], 422);
}

$browserKey = (string)($_POST['browser_key'] ?? '');
$browserHash = hash_browser_key($browserKey);

try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id FROM settings WHERE id = 1 FOR UPDATE');
    $lock->execute();
    $pLock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $pLock->execute(['spin_' . $campaign . '_' . $browserHash]);
    $locked = (int)$pLock->fetchColumn() === 1;
    if (!$locked) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Please try again.'], 503); }

    $counts = participant_spin_counts($pdo, $campaign, $browserHash);
    $elig = spin_eligibility($settings, $counts);
    if (empty($elig['can_spin'])) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok'=>false,'error'=>(string)$elig['reason'], 'eligibility'=>$elig], 409);
    }

    $settings = load_settings($pdo);
    $campaign = (string)$settings['campaign_id'];

    if (!campaign_is_open($settings)) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'This campaign is not active right now.'], 403);
    }

    $prizes = active_prizes($pdo);
    if (count($prizes) < 2) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'Campaign is not ready yet. Please try again later.'], 503);
    }

    $totalWeight = 0;
    foreach ($prizes as $p) $totalWeight += (int)$p['weight'];
    if ($totalWeight <= 0) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'No prizes are currently available.'], 409);
    }

    $winner = pick_weighted_prize($prizes);
    $winnerIndex = 0;
    foreach ($prizes as $i => $p) { if ((int)$p['id'] === (int)$winner['id']) { $winnerIndex = (int)$i; break; } }
    $code = generate_coupon_code($pdo);
    $created = now_utc();
    $validitySeconds = coupon_validity_seconds($settings);
    $expires = $created->modify('+' . $validitySeconds . ' seconds');
    $createdSql = $created->format('Y-m-d H:i:s');
    $expiresSql = $expires->format('Y-m-d H:i:s');

    $termsSnapshot = json_encode([
        'terms' => str_replace('{minimum}', minimum_label($settings), (string)$settings['terms_text']),
        'config_revision' => (int)$settings['config_revision'],
        'campaign' => $campaign,
        'min_spend_paise' => (int)$settings['min_spend_paise'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $insert = $pdo->prepare('INSERT INTO spins
        (campaign, phone, browser_key_hash, customer_name, prize_id, prize_label, prize_details, code, created_at, expires_at, redeemed_at, min_spend_paise, terms_snapshot, config_revision)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)');
    $insert->execute([
        $campaign,
        $phone !== '' ? $phone : null,
        $browserHash,
        $name !== '' ? $name : null,
        (int)$winner['id'],
        clean_text((string)$winner['label'], 100),
        clean_text((string)$winner['details'], 255),
        $code,
        $createdSql,
        $expiresSql,
        (int)$settings['min_spend_paise'],
        $termsSnapshot ?: null,
        (int)$settings['config_revision'],
    ]);
    $spinId = (int)$pdo->lastInsertId();

    if ($winner['stock'] !== null) {
        $dec = $pdo->prepare('UPDATE prizes SET stock = stock - 1 WHERE id = ? AND stock > 0');
        $dec->execute([(int)$winner['id']]);
        if ($dec->rowCount() !== 1) {
            $pdo->rollBack();
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
            json_response(['ok' => false, 'error' => 'Selected prize just went out of stock. Please spin again.'], 409);
        }
    }

    $fetch = $pdo->prepare('SELECT * FROM spins WHERE id = ? LIMIT 1');
    $fetch->execute([$spinId]);
    $row = $fetch->fetch();
    if (!$row) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'Unable to save coupon. Please try again.'], 503);
    }
    $pdo->commit();
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
    $payload = public_spin_payload($row, false);
    $payload['segmentIndex'] = $winnerIndex;
    json_response($payload, 200);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]); } catch(Throwable $e2) {}
    $sqlState = $e->getCode();
    if ($sqlState === '23000' || str_contains($e->getMessage(), 'Duplicate')) {
        json_response(['ok' => false, 'error' => 'Please try again.'], 409);
    }
    json_response(['ok' => false, 'error' => 'Campaign is temporarily unavailable. Please try again.'], 503);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]); } catch(Throwable $e2) {}
    json_response(['ok' => false, 'error' => 'Campaign is temporarily unavailable. Please try again.'], 503);
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Settings.php';
require_once __DIR__ . '/app/SpinService.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

rate_limit('spin', 12, 300);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$token = $_POST['_csrf'] ?? null;
if (!csrf_verify('public_spin', is_string($token) ? $token : null)) {
    json_response(['ok' => false, 'error' => 'Invalid session. Please refresh and try again.'], 403);
}

$pdo = db();
$settings = load_settings($pdo);
$clientRevision = (int)($_POST['config_revision'] ?? 0);
$browserKey = get_or_create_browser_key();
$browserHash = browser_key_hash($browserKey);
$campaign = (string)$settings['campaign_id'];

$name = clean_text($_POST['name'] ?? '', 100);
$phone = normalize_phone($_POST['phone'] ?? '');
$consent = !empty($_POST['consent']);
$publicWinnerConsent = !empty($_POST['public_winner_consent']);
$skip = !empty($_POST['skip']);
if ($skip) {
    $name = '';
    $phone = '';
    $publicWinnerConsent = false;
}
if ($name !== '' || $phone !== '') {
    if (!$consent) json_response(['ok' => false, 'error' => 'Please agree to the use of your details, or skip and spin without them.'], 422);
}
$publicWinnerName = '';
if ($publicWinnerConsent && $name !== '') {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $first = preg_replace('/[^\p{L}\p{N}\' -]/u', '', $first) ?? '';
    $first = clean_text($first, 40);
    if ($first !== '') $publicWinnerName = $first;
} else {
    $publicWinnerConsent = false;
}
if ($phone !== '' && !is_valid_phone($phone)) {
    json_response(['ok' => false, 'error' => 'Enter a valid 10-digit Indian mobile number beginning with 6, 7, 8, or 9.'], 422);
}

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
    if (!$elig['ok']) {
        $pdo->commit();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok'=>false,'error'=>$elig['message'],'reason'=>$elig['reason']], 409);
    }

    if (!campaign_is_open($settings)) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'This campaign is closed. Existing coupons remain valid until expiry.'], 409);
    }

    if ($clientRevision > 0 && $clientRevision !== (int)$settings['config_revision']) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'Offer details changed. Refresh the page and try again.', 'configRevision' => (int)$settings['config_revision']], 409);
    }

    $prizes = get_prizes($pdo, true);
    if (count($prizes) === 0) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['spin_' . $campaign . '_' . $browserHash]);
        json_response(['ok' => false, 'error' => 'No prizes are currently available.'], 409);
    }
    $totalWeight = total_eligible_weight($prizes);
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

    try {
        $insert = $pdo->prepare('INSERT INTO spins
            (campaign, phone, browser_key_hash, customer_name, prize_id, prize_label, prize_details, code, created_at, expires_at, redeemed_at, min_spend_paise, terms_snapshot, config_revision, public_winner_consent, public_winner_name, public_winner_consent_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)');
        $insert->execute([
            $campaign,
            $phone !== '' ? $phone : null,
            $browserHash,
            $name,
            (int)$winner['id'],
            clean_text((string)$winner['label'], 100),
            clean_text((string)$winner['details'], 255),
            $code,
            $createdSql,
            $expiresSql,
            (int)$settings['min_spend_paise'],
            $termsSnapshot ?: null,
            (int)$settings['config_revision'],
            $publicWinnerConsent ? 1 : 0,
            $publicWinnerConsent ? $publicWinnerName : null,
            $publicWinnerConsent ? $createdSql : null,
        ]);
    } catch (PDOException $e) {
        // fallback for DBs not yet migrated with winner-notification columns
        $insert = $pdo->prepare('INSERT INTO spins
            (campaign, phone, browser_key_hash, customer_name, prize_id, prize_label, prize_details, code, created_at, expires_at, redeemed_at, min_spend_paise, terms_snapshot, config_revision)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)');
        $insert->execute([
            $campaign,
            $phone !== '' ? $phone : null,
            $browserHash,
            $name,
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
    }
    $spinId = (int)$pdo->lastInsertId();

    if ($winner['stock'] !== null) {
        $dec = $pdo->prepare('UPDATE prizes SET stock = stock - 1 WHERE id = ? AND stock > 0');
        $dec->execute([(int)$winner['id']]);
        if ($dec->rowCount() !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That reward just sold out. Please try again.'], 409);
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

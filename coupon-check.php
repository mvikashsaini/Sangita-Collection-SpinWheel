<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Settings.php';
require_once __DIR__ . '/app/SpinService.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (!admin_logged_in()) json_response(['ok'=>false,'error'=>'Unauthorized'], 403);
rate_limit('admin_lookup', 60, 300);
$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if (!preg_match('/^SC-[A-Z0-9-]{4,24}$/', $code)) json_response(['ok'=>false,'error'=>'Enter a valid coupon code.'], 422);
$stmt = db()->prepare('SELECT * FROM spins WHERE code = ? LIMIT 1');
$stmt->execute([$code]);
$row = $stmt->fetch();
if (!$row) json_response(['ok'=>false,'error'=>'Coupon not found.'], 404);
json_response([
  'ok'=>true,
  'code'=>(string)$row['code'],
  'label'=>(string)$row['prize_label'],
  'details'=>(string)$row['prize_details'],
  'status'=>spin_status($row),
  'minSpendLabel'=>'₹' . inr_format_paise((int)$row['min_spend_paise']),
  'createdAtIst'=>ist_display((string)$row['created_at']),
  'expiresAtIst'=>ist_display((string)$row['expires_at']),
]);

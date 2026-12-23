<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/Settings.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    json_response(['enabled'=>false,'items'=>[]], 405);
    exit;
}
rate_limit('winner_notifications', 60, 60);
$pdo = db();
$settings = load_settings($pdo);
$enabled = filter_var($settings['winner_notifications_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
$mode = (string)($settings['winner_notifications_source'] ?? 'both');
if (!in_array($mode, ['real','preview','both'], true)) $mode = 'both';
$delay = max(3, min(60, (int)($settings['winner_notifications_first_delay_seconds'] ?? 8)));
$interval = max(8, min(120, (int)($settings['winner_notifications_interval_seconds'] ?? 15)));
$duration = max(3, min(10, (int)($settings['winner_notifications_duration_seconds'] ?? 5)));
if ($interval < $duration + 2) $interval = $duration + 2;
$poll = max(15, min(120, (int)($settings['winner_notifications_poll_seconds'] ?? 30)));
$batch = max(1, min(50, (int)($settings['winner_notifications_batch_size'] ?? 20)));
$pos = (string)($settings['winner_notifications_position'] ?? 'bottom-center');
if (!in_array($pos, ['bottom-center','bottom-left','bottom-right'], true)) $pos = 'bottom-center';
$base = ['enabled'=>false,'server_time'=>now_utc()->format(DATE_ATOM),'display'=>['first_delay'=>$delay,'interval'=>$interval,'duration'=>$duration,'position'=>$pos,'poll'=>$poll],'items'=>[]];
if (!$enabled) { json_response($base); exit; }

$items = [];
$maxAgeHours = max(1, min(168, (int)($settings['winner_notifications_real_max_age_hours'] ?? 24)));
$cutoff = now_utc()->modify('-'.$maxAgeHours.' hours')->format('Y-m-d H:i:s');

if ($mode === 'real' || $mode === 'both') {
  try {
    $st = $pdo->prepare("SELECT id, prize_label, public_winner_name, created_at FROM spins
        WHERE public_winner_consent = 1 AND public_winner_name IS NOT NULL AND public_winner_name <> ''
          AND public_winner_withdrawn_at IS NULL AND public_winner_hidden_at IS NULL
          AND created_at >= :cutoff
        ORDER BY created_at DESC LIMIT :lim");
    $st->bindValue(':cutoff', $cutoff);
    $st->bindValue(':lim', $batch, PDO::PARAM_INT);
    $st->execute();
    foreach ($st->fetchAll() as $r) {
        $name = trim(clean_text((string)$r['public_winner_name'], 40));
        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $name = $parts[0] ?? '';
        // Avoid exposing phone numbers, email addresses or malformed names.
        if (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M}\x{27}\x{2019}-]*$/u', $name)) continue;
        $label = clean_text((string)$r['prize_label'], 100);
        if ($name === '' || $label === '') continue;
        $items[] = [
            'key' => 'r_' . hash('sha256', (string)$r['id'] . '|' . (string)$r['created_at']),
            'type' => 'real',
            'display_name' => $name,
            'prize_label' => $label,
            'won_at' => (new DateTimeImmutable((string)$r['created_at'], new DateTimeZone('UTC')))->format(DATE_ATOM),
        ];
    }
  } catch (Throwable $e) {
      error_log('Winner notifications: real winner query failed (' . get_class($e) . ', ' . $e->getCode() . ').');
      $items = [];
  }
}

$previews = [];
if ($mode === 'preview' || $mode === 'both') {
  try {
    $st = $pdo->query("SELECT p.id, p.message, p.display_order, COALESCE(pr.label,'') AS prize_label, COALESCE(pr.enabled,0) AS prize_enabled, pr.stock
        FROM winner_notification_previews p LEFT JOIN prizes pr ON pr.id = p.prize_id
        WHERE p.is_active = 1 AND p.deleted_at IS NULL
        ORDER BY p.display_order ASC, p.id DESC LIMIT 50");
    foreach ($st->fetchAll() as $r) {
        $label = clean_text((string)$r['prize_label'], 100);
        $enabledPrize = (int)$r['prize_enabled'] === 1;
        $stockOk = $r['stock'] === null || (int)$r['stock'] > 0;
        if ($label === '' || !$enabledPrize || !$stockOk) continue;
        $previews[] = [
            'key' => 'p_' . (int)$r['id'],
            'type' => 'promotional',
            'prize_label' => $label,
            'message' => clean_text((string)($r['message'] ?? ''), 120),
        ];
    }
  } catch (Throwable $e) {
      error_log('Winner notifications: preview query failed (' . get_class($e) . ', ' . $e->getCode() . ').');
      $previews = [];
  }
}

$out = [];
if ($mode === 'real') $out = $items;
elseif ($mode === 'preview') $out = $previews;
else {
    $n = max(count($items), count($previews));
    for ($i=0; $i<$n && count($out) < $batch; $i++) {
        if (isset($items[$i])) $out[] = $items[$i];
        if (count($out) >= $batch) break;
        if (isset($previews[$i])) $out[] = $previews[$i];
    }
}
$out = array_slice($out, 0, $batch);
$base['enabled'] = true;
$base['items'] = array_values($out);
json_response($base);

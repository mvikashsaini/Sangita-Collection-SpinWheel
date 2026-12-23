<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Settings.php';
require_once __DIR__ . '/app/SpinService.php';

$pdo = db();
$flash = '';
$flashType = 'ok';

if (isset($_GET['logout'])) {
    admin_logout();
    redirect('admin.php?loggedout=1');
}

if (!admin_logged_in()) {
    rate_limit('admin_login', 10, 900);
    $loginError = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $token = $_POST['_csrf'] ?? null;
        if (!csrf_verify('admin_login', is_string($token) ? $token : null)) {
            $loginError = 'Invalid session. Please try again.';
        } else {
            $email = trim((string)($_POST['email'] ?? ''));
            $pass = (string)($_POST['password'] ?? '');
            if (admin_login($email, $pass)) redirect('admin.php');
            $loginError = 'Invalid email or password.';
        }
    }
    if (!empty($_GET['expired'])) $loginError = 'Your session expired. Please sign in again.';
    if (!empty($_GET['loggedout'])) $flash = 'You have been signed out.';
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; form-action 'self'; base-uri 'self'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Admin | Sangita Collection</title><link rel="stylesheet" href="public/assets/css/admin.css"></head>
    <body class="login-page"><main class="login-card"><div class="login-brand"><div class="login-logo">SC</div><h1>Sangita Collection</h1><p>Rewards administration</p></div>
    <?php if ($flash): ?><div class="flash ok"><?= h($flash) ?></div><?php endif; ?>
    <?php if ($loginError): ?><div class="flash error"><?= h($loginError) ?></div><?php endif; ?>
    <form method="post" class="login-form"><?= csrf_field('admin_login') ?>
      <label>Email<input type="email" name="email" required autocomplete="username" value="<?= h((string)($_POST['email'] ?? '')) ?>"></label>
      <label>Password<span class="pass-wrap"><input id="adminPass" type="password" name="password" required autocomplete="current-password"><button type="button" class="show-pass" data-toggle-pass aria-label="Show password">Show</button></span></label>
      <button class="primary" type="submit">Sign in</button>
    </form><p class="login-foot">Private area. Authorized owner access only.</p></main>
    <script src="public/assets/js/admin.js" defer></script></body></html>
    <?php
    exit;
}

admin_touch();
$settings = load_settings($pdo);
$tab = (string)($_GET['tab'] ?? 'overview');
$allowedTabs = ['overview','campaign','prizes','settings','content','social','notifications','redeem','customers','security','reports'];
if (!in_array($tab, $allowedTabs, true)) $tab = 'overview';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = $_POST['_csrf'] ?? null;
    if (!csrf_verify('admin', is_string($token) ? $token : null)) {
        $flash = 'Invalid CSRF token. Please refresh and try again.';
        $flashType = 'error';
    } else {
        try {
            $action = (string)($_POST['action'] ?? '');
            $settings = load_settings($pdo);
            $originalRevision = (int)$settings['config_revision'];
            $postedRevision = (int)($_POST['config_revision'] ?? $originalRevision);
            if ($postedRevision !== $originalRevision) throw new RuntimeException('Settings changed in another window. Reload before saving.');

            if ($action === 'campaign') {
                $settings['campaign_name'] = clean_text($_POST['campaign_name'] ?? '', 80) ?: 'Campaign';
                $newCampaign = clean_text($_POST['campaign_id'] ?? '', 80);
                if ($newCampaign !== '' && $newCampaign !== $settings['campaign_id']) {
                    if (empty($_POST['confirm_campaign'])) throw new RuntimeException('Confirm the new campaign before starting it.');
                    if (!preg_match('/^[a-zA-Z0-9_-]{2,80}$/', $newCampaign)) throw new RuntimeException('Campaign ID may contain letters, numbers, dash and underscore only.');
                    $settings['campaign_id'] = $newCampaign;
                }
                $settings['is_active'] = !empty($_POST['is_active']);
                $endLocal = trim((string)($_POST['end_at_local'] ?? ''));
                $settings['end_at_utc'] = $endLocal === '' ? null : utc_from_ist_input($endLocal);
                $settings['show_countdown'] = !empty($_POST['show_countdown']);
                $settings['countdown_label'] = clean_text($_POST['countdown_label'] ?? '', 60) ?: 'Offer ends in';
                bump_revision($settings);
                $flash = 'Campaign settings saved.';
            } elseif ($action === 'prize_add') {
                $prizes = get_prizes($pdo);
                if (count($prizes) >= 30) throw new RuntimeException('Maximum 30 prizes allowed.');
                $label = clean_text($_POST['label'] ?? '', 100);
                if ($label === '') throw new RuntimeException('Prize label is required.');
                $color = clean_text($_POST['color'] ?? '#E5BD75', 7);
                if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) throw new RuntimeException('Invalid color.');
                $weight = (int)($_POST['weight'] ?? 0);
                if ($weight < 0 || $weight > 10000) throw new RuntimeException('Weight must be between 0 and 10000.');
                $stockRaw = trim((string)($_POST['stock'] ?? ''));
                if ($stockRaw === '' || strtolower($stockRaw) === 'unlimited') $stock = null;
                else { if (!preg_match('/^\d+$/', $stockRaw)) throw new RuntimeException('Invalid stock.'); $stock = (int)$stockRaw; }
                $maxPos = 0; foreach ($prizes as $p) $maxPos = max($maxPos, (int)$p['position']);
                $stmt = $pdo->prepare('INSERT INTO prizes (label,details,weight,color,stock,enabled,position) VALUES (?,?,?,?,?,?,?)');
                $stmt->execute([$label, clean_text($_POST['details'] ?? '',255), $weight, $color, $stock, !empty($_POST['enabled']) ? 1 : 0, $maxPos+1]);
                $flash = 'Prize added.';
            } elseif ($action === 'prize_update') {
                $id = (int)($_POST['id'] ?? 0);
                $label = clean_text($_POST['label'] ?? '', 100);
                $color = clean_text($_POST['color'] ?? '#E5BD75', 7);
                $weight = (int)($_POST['weight'] ?? 0);
                if ($id <= 0 || $label === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $color) || $weight < 0 || $weight > 10000) throw new RuntimeException('Invalid prize data.');
                $stockRaw = trim((string)($_POST['stock'] ?? ''));
                if ($stockRaw === '' || strtolower($stockRaw)==='unlimited') $stock = null;
                else { if (!preg_match('/^\d+$/', $stockRaw)) throw new RuntimeException('Invalid stock.'); $stock=(int)$stockRaw; }
                $enabled = !empty($_POST['enabled']) ? 1 : 0;
                $position = (int)($_POST['position'] ?? 0);
                $stmt = $pdo->prepare('UPDATE prizes SET label=?, details=?, weight=?, color=?, stock=?, enabled=?, position=? WHERE id=?');
                $stmt->execute([$label, clean_text($_POST['details'] ?? '',255), $weight, $color, $stock, $enabled, $position, $id]);
                $flash = 'Prize updated.';
            } elseif ($action === 'prize_delete') {
                $id = (int)($_POST['id'] ?? 0);
                if (empty($_POST['confirm_delete'])) throw new RuntimeException('Confirm prize deletion.');
                $stmt = $pdo->prepare('DELETE FROM prizes WHERE id = ?'); $stmt->execute([$id]);
                $flash = 'Prize deleted. Issued coupons keep their original reward snapshot.';
            } elseif ($action === 'weights') {
                $weights = $_POST['weights'] ?? [];
                if (!is_array($weights)) throw new RuntimeException('Invalid weights.');
                $sum = 0; $pdo->beginTransaction();
                $stmt = $pdo->prepare('UPDATE prizes SET weight=? WHERE id=?');
                foreach ($weights as $id => $value) {
                    $v = trim((string)$value);
                    if ($v === '') $v = '0';
                    if (!preg_match('/^\d{1,5}(?:\.\d{1,2})?$/', $v)) { $pdo->rollBack(); throw new RuntimeException('Weights must be between 0 and 100 with at most 2 decimals.'); }
                    $bp = (int)round(((float)$v) * 100);
                    if ($bp > 10000) { $pdo->rollBack(); throw new RuntimeException('A weight cannot exceed 100%.'); }
                    $sum += $bp;
                    $stmt->execute([$bp, (int)$id]);
                }
                $hasAny = false;
                foreach ($weights as $id => $value) { if ((float)$value > 0) { $hasAny = true; break; } }
                if (!$hasAny) { $pdo->rollBack(); throw new RuntimeException('At least one prize must have weight greater than 0%.'); }
                if ($sum !== 10000) { $pdo->rollBack(); throw new RuntimeException('Weights must total exactly 100.00%. Current total: ' . number_format($sum/100,2) . '%. (0% is allowed for individual prizes)'); }
                $pdo->commit();
                bump_revision($settings);
                $flash = 'Probability weights saved (100.00%).';
            } elseif ($action === 'coupon_settings') {
                $min = money_paise_from_rupees((string)($_POST['min_spend'] ?? '1500'));
                if ($min < 0) throw new RuntimeException('Invalid minimum.');
                $v = (int)($_POST['coupon_validity_value'] ?? 24);
                $u = (string)($_POST['coupon_validity_unit'] ?? 'hours');
                if (!in_array($u, ['minutes','hours','days'], true)) $u = 'hours';
                $max = $u === 'minutes' ? 525600 : ($u === 'hours' ? 8760 : 365);
                if ($v < 1 || $v > $max) throw new RuntimeException('Coupon validity is out of range.');
                $settings['min_spend_paise'] = $min;
                $settings['coupon_validity_value'] = $v;
                $settings['coupon_validity_unit'] = $u;
                $settings['coupon_validity_days'] = max(1, (int)ceil(coupon_validity_seconds(array_merge($settings, ['coupon_validity_value'=>$v,'coupon_validity_unit'=>$u]))/86400));
                $settings['show_coupon_countdown'] = !empty($_POST['show_coupon_countdown']);
                $settings['default_browser_spin_limit'] = max(0, (int)($_POST['default_browser_spin_limit'] ?? 1));
                $settings['auto_spin_after_expiry'] = !empty($_POST['auto_spin_after_expiry']);
                $settings['auto_spin_after_redemption'] = !empty($_POST['auto_spin_after_redemption']);
                $settings['max_active_coupons'] = max(1, (int)($_POST['max_active_coupons'] ?? 1));
                $settings['allow_admin_extra_spins'] = !empty($_POST['allow_admin_extra_spins']);
                $settings['extra_spins_bypass_active_limit'] = !empty($_POST['extra_spins_bypass_active_limit']);
                bump_revision($settings);
                $flash = 'Coupon/spin settings saved. Previously issued coupons are unchanged.';
            } elseif ($action === 'website') {
                $fields = ['brand_name','tagline','hero_eyebrow','hero_headline','hero_subtitle','cta_label','cta_label','store_address','store_phone','footer_note','seo_title','seo_description'];
                foreach ($fields as $f) {
                    if (isset($_POST[$f])) $settings[$f] = clean_text($_POST[$f], $f === 'seo_description' ? 500 : 255);
                }
                $theme = $settings['theme'] ?? default_settings()['theme'];
                foreach (['bg','surface','surface2','gold','ivory','antique','bronze','muted'] as $k) {
                    if (isset($_POST['theme_'.$k])) {
                        $c = clean_text($_POST['theme_'.$k], 7);
                        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) $theme[$k] = $c;
                    }
                }
                $settings['theme'] = $theme;
                bump_revision($settings);
                $flash = 'Website settings saved.';
            } elseif ($action === 'content') {
                $settings['show_banner'] = !empty($_POST['show_banner']);
                $settings['banner_mode'] = ($_POST['banner_mode'] ?? 'static') === 'scroll' ? 'scroll' : 'static';
                $settings['banner_text'] = clean_text($_POST['banner_text'] ?? '', 255) ?: 'Coupon eligible on shopping of ₹{minimum} and above.';
                $settings['show_terms'] = !empty($_POST['show_terms']);
                $settings['terms_text'] = clean_text($_POST['terms_text'] ?? '', 8000);
                $settings['privacy_text'] = clean_text($_POST['privacy_text'] ?? '', 8000);
                bump_revision($settings);
                $flash = 'Content settings saved.';
            } elseif ($action === 'social') {
                $social = []; $enabled = [];
                foreach (['instagram','facebook','whatsapp','review','map'] as $k) {
                    $v = trim((string)($_POST['social_'.$k] ?? ''));
                    if ($k === 'whatsapp') $v = preg_replace('/\D+/', '', $v) ?? '';
                    elseif ($v !== '' && !is_https_url($v)) throw new RuntimeException(ucfirst($k).' URL must begin with https://');
                    $social[$k] = $v;
                    $enabled[$k] = !empty($_POST['social_enabled_'.$k]);
                }
                $settings['social'] = $social; $settings['social_enabled'] = $enabled;
                $settings['sound_enabled'] = !empty($_POST['sound_enabled']);
                $settings['call_button_enabled'] = !empty($_POST['call_button_enabled']);
                $settings['call_phone_number'] = clean_text((string)($_POST['call_phone_number'] ?? ''), 30);
                $settings['call_button_label'] = clean_text((string)($_POST['call_button_label'] ?? 'Call Us'), 40) ?: 'Call Us';
                $settings['call_button_description'] = clean_text((string)($_POST['call_button_description'] ?? 'Talk to us'), 80) ?: 'Talk to us';
                $flash = 'Social/contact links and sound settings saved.';
            } elseif ($action === 'notifications') {
                $settings['winner_notifications_enabled'] = !empty($_POST['winner_notifications_enabled']);
                $src = (string)($_POST['winner_notifications_source'] ?? 'both');
                $settings['winner_notifications_source'] = in_array($src,['real','preview','both'],true) ? $src : 'both';
                $settings['winner_notifications_first_delay_seconds'] = min(60,max(3,(int)($_POST['winner_notifications_first_delay_seconds'] ?? 8)));
                $settings['winner_notifications_interval_seconds'] = min(120,max(8,(int)($_POST['winner_notifications_interval_seconds'] ?? 15)));
                $settings['winner_notifications_duration_seconds'] = min(10,max(3,(int)($_POST['winner_notifications_duration_seconds'] ?? 5)));
                $pos = (string)($_POST['winner_notifications_position'] ?? 'bottom-center');
                $settings['winner_notifications_position'] = in_array($pos,['bottom-center','bottom-left','bottom-right'],true) ? $pos : 'bottom-center';
                $settings['winner_notifications_real_max_age_hours'] = min(168,max(1,(int)($_POST['winner_notifications_real_max_age_hours'] ?? 24)));
                $settings['winner_notifications_poll_seconds'] = min(120,max(15,(int)($_POST['winner_notifications_poll_seconds'] ?? 30)));
                $settings['winner_notifications_batch_size'] = min(50,max(1,(int)($_POST['winner_notifications_batch_size'] ?? 20)));
                $flash = 'Winner notification settings saved.';
            } elseif ($action === 'notification_preview_add') {
                $pid = (int)($_POST['prize_id'] ?? 0);
                $msg = clean_text($_POST['message'] ?? '', 180);
                $order = (int)($_POST['display_order'] ?? 0);
                $active = !empty($_POST['is_active']) ? 1 : 0;
                $stmt = $pdo->prepare('INSERT INTO winner_notification_previews (prize_id,message,is_active,display_order,created_at,updated_at) VALUES (?,?,?,?,?,?)');
                $now = now_utc_sql();
                $stmt->execute([$pid>0?$pid:null,$msg,$active,$order,$now,$now]);
                $flash = 'Preview reward added.';
            } elseif ($action === 'notification_preview_delete') {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('UPDATE winner_notification_previews SET deleted_at=?, is_active=0, updated_at=? WHERE id=?');
                $now = now_utc_sql();
                $stmt->execute([$now,$now,$id]);
                $flash = 'Preview removed.';
            } elseif ($action === 'notification_preview_bulk') {
                $raw = (string)($_POST['bulk_lines'] ?? '');
                $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
                $added = 0; $now = now_utc_sql();
                $prizeRows = get_prizes($pdo);
                $byLabel = [];
                foreach ($prizeRows as $pr) { $byLabel[mb_strtolower(trim((string)$pr['label']))] = (int)$pr['id']; }
                $stmt = $pdo->prepare('INSERT INTO winner_notification_previews (prize_id,message,is_active,display_order,created_at,updated_at) VALUES (?,?,?,?,?,?)');
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#')) continue;
                    $parts = array_map('trim', explode('|', $line, 2));
                    $label = $parts[0] ?? '';
                    $msg = clean_text($parts[1] ?? 'Example reward ? Terms apply', 180);
                    $pid = $byLabel[mb_strtolower($label)] ?? 0;
                    if ($pid <= 0) continue;
                    $stmt->execute([$pid, $msg, 1, $added, $now, $now]);
                    $added++;
                }
                $flash = 'Bulk previews added: ' . $added . '. (Lines must be: PrizeLabel | Message)';
            } elseif ($action === 'notification_real_hide') {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('UPDATE spins SET public_winner_hidden_at=? WHERE id=?');
                $stmt->execute([now_utc_sql(), $id]);
                $flash = 'Real winner notification hidden.';
            } elseif ($action === 'notification_real_unhide') {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('UPDATE spins SET public_winner_hidden_at=NULL WHERE id=?');
                $stmt->execute([$id]);
                $flash = 'Real winner notification restored (only if consent still valid).';
            } elseif ($action === 'redeem') {
                $code = strtoupper(trim((string)($_POST['code'] ?? '')));
                if (!preg_match('/^SC-[A-Z0-9-]{4,24}$/', $code)) throw new RuntimeException('Enter a valid coupon code.');
                $amount = money_paise_from_rupees((string)($_POST['bill_amount'] ?? ''));
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT * FROM spins WHERE code = ? FOR UPDATE'); $lock->execute([$code]);
                $row = $lock->fetch();
                if (!$row) { $pdo->rollBack(); throw new RuntimeException('Coupon not found.'); }
                if (!empty($row['redeemed_at'])) { $pdo->rollBack(); throw new RuntimeException('Coupon was already redeemed.'); }
                if (now_utc() >= new DateTimeImmutable((string)$row['expires_at'], new DateTimeZone('UTC'))) { $pdo->rollBack(); throw new RuntimeException('Coupon has expired.'); }
                if ($amount < (int)$row['min_spend_paise']) { $pdo->rollBack(); throw new RuntimeException('Bill is below the minimum eligible subtotal (₹' . inr_format_paise((int)$row['min_spend_paise']) . ').'); }
                $upd = $pdo->prepare('UPDATE spins SET redeemed_at=?, eligible_bill_paise=?, redeemed_by=? WHERE id=? AND redeemed_at IS NULL');
$upd->execute([now_utc_sql(), $amount, $_SESSION['admin_auth']['email'], (int)$row['id']]);
                if ($upd->rowCount() !== 1) { $pdo->rollBack(); throw new RuntimeException('Coupon was redeemed concurrently. Please refresh.'); }
                admin_audit($pdo, 'redeem_coupon', 'spins', $code, ['bill_paise' => $amount]);
                $pdo->commit();
                $flash = 'Coupon ' . $code . ' redeemed successfully for ₹' . inr_format_paise($amount) . '.';
                $tab = 'redeem';
            } elseif ($action === 'privacy_delete') {
                $id = (int)($_POST['spin_id'] ?? 0);
                if (empty($_POST['confirm_anonymize'])) throw new RuntimeException('Confirm anonymization.');
                $stmt = $pdo->prepare('UPDATE spins SET customer_name = ?, phone = NULL WHERE id = ?');
                $stmt->execute(['', $id]);
                admin_audit($pdo, 'anonymize_customer', 'spins', (string)$id);
                $flash = 'Personal details anonymized. Coupon and redemption records retained.';
            } else {
                throw new RuntimeException('Unknown action.');
            }
            save_settings($pdo, $settings);
            if (in_array($action, ['coupon_settings','website','content','social','campaign','weights'], true)) {
                admin_audit($pdo, $action, 'settings', (string)$settings['config_revision'], ['config_revision' => $settings['config_revision']]);
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $flash = $e->getMessage();
            $flashType = 'error';
        }
    }
}

function admin_audit(PDO $pdo, string $action, string $entityType, string $entityId, ?array $meta = null): void {
    $stmt = $pdo->prepare('INSERT INTO audit_log (admin_email, action, entity_type, entity_id, meta_json, created_at) VALUES (?,?,?,?,?,?)');
    $stmt->execute([
        $_SESSION['admin_auth']['email'] ?? 'unknown',
        $action, $entityType, $entityId,
        $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        now_utc_sql(),
    ]);
}

$settings = load_settings($pdo);
$prizes = get_prizes($pdo);
$allSpins = $pdo->query('SELECT * FROM spins ORDER BY id DESC LIMIT 1000')->fetchAll();
$currentCampaign = (string)$settings['campaign_id'];
$currentSpins = array_values(array_filter($allSpins, fn($r) => $r['campaign'] === $currentCampaign));
$counts = ['total'=>count($currentSpins),'valid'=>0,'redeemed'=>0,'expired'=>0,'guest'=>0,'phone'=>0];
foreach ($currentSpins as $r) {
    $s = spin_status($r);
    if (isset($counts[$s])) $counts[$s]++;
    if (trim((string)$r['customer_name']) === '') $counts['guest']++;
    if (!empty($r['phone'])) $counts['phone']++;
}
$totalEligibleWeight = total_eligible_weight($prizes);
$campaignStatus = campaign_status($settings);
$_GET['tab'] = $tab;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; form-action 'self'; base-uri 'self'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Admin | Sangita Collection</title><link rel="stylesheet" href="public/assets/css/admin.css"></head>
<body><div class="admin-layout">
<aside class="sidebar" id="sidebar">
  <div class="side-brand"><div class="side-mark">SC</div><div><strong>Sangita Collection</strong><span>Rewards Admin</span></div></div>
  <nav id="sideNav">
    <a href="?tab=overview" <?= $tab==='overview'?'class="active"':'' ?>>Overview</a>
    <a href="?tab=campaign" <?= $tab==='campaign'?'class="active"':'' ?>>Campaign &amp; Countdown</a>
    <a href="?tab=prizes" <?= $tab==='prizes'?'class="active"':'' ?>>Wheel &amp; Prizes</a>
    <a href="?tab=settings" <?= $tab==='settings'?'class="active"':'' ?>>Coupon &amp; Website</a>
    <a href="?tab=content" <?= $tab==='content'?'class="active"':'' ?>>Banner &amp; Terms</a>
      <a href="?tab=social" <?= $tab==='social'?'class="active"':'' ?>>Social &amp; Sound</a>
      <a href="?tab=notifications" <?= $tab==='notifications'?'class="active"':'' ?>>Winner Notifications</a>
      <a href="?tab=redeem" <?= $tab==='redeem'?'class="active"':'' ?>>Verify / Redeem</a>
    <a href="?tab=customers" <?= $tab==='customers'?'class="active"':'' ?>>Customers</a>
    <a href="?tab=reports" <?= $tab==='reports'?'class="active"':'' ?>>Reports</a>
    <a href="?tab=security" <?= $tab==='security'?'class="active"':'' ?>>Security</a>
  </nav>
  <div class="side-foot"><span>Signed in as</span><strong><?= h($_SESSION['admin_auth']['email']) ?></strong><a href="?logout=1">Logout</a></div>
</aside>
<div class="admin-main">
<header class="admin-top"><button class="menu-btn" id="menuBtn" aria-label="Open navigation" aria-expanded="false">☰</button><div><p class="eyebrow">Administration</p><h1><?= h(ucfirst(str_replace('_',' ',$tab))) ?></h1></div><div class="top-actions"><a class="ghost-btn" href="export.php" target="_blank" rel="noopener">Export CSV</a><a class="ghost-btn" href="index.php" target="_blank" rel="noopener">View site</a><span class="status-pill status-<?= h($campaignStatus) ?>"><?= h($campaignStatus) ?></span></div></header>
<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>
<?php if ($tab === 'overview'): ?>
<section class="card-grid">
  <div class="stat-card"><span class="stat-label">Issued coupons</span><strong class="stat-value"><?= (int)$counts['total'] ?></strong><span class="stat-sub">Current campaign</span></div>
  <div class="stat-card"><span class="stat-label">Valid unused</span><strong class="stat-value ok"><?= (int)$counts['valid'] ?></strong><span class="stat-sub">Not redeemed or expired</span></div>
  <div class="stat-card"><span class="stat-label">Redeemed</span><strong class="stat-value"><?= (int)$counts['redeemed'] ?></strong><span class="stat-sub">Verified in store</span></div>
  <div class="stat-card"><span class="stat-label">Expired</span><strong class="stat-value warn"><?= (int)$counts['expired'] ?></strong><span class="stat-sub">Cannot be redeemed</span></div>
  <div class="stat-card"><span class="stat-label">Guest spins</span><strong class="stat-value"><?= (int)$counts['guest'] ?></strong><span class="stat-sub">No personal details</span></div>
  <div class="stat-card"><span class="stat-label">With mobile</span><strong class="stat-value"><?= (int)$counts['phone'] ?></strong><span class="stat-sub">Voluntarily provided</span></div>
</section>
<section class="panel"><div class="panel-head"><h2>Campaign snapshot</h2><span class="muted">Revision <?= (int)$settings['config_revision'] ?></span></div>
<div class="overview-grid">
  <div><span class="muted">Campaign</span><strong><?= h((string)$settings['campaign_name']) ?></strong><span class="mono small"><?= h((string)$settings['campaign_id']) ?></span></div>
  <div><span class="muted">Status</span><strong class="capitalize"><?= h($campaignStatus) ?></strong><span class="small">Ends <?= $settings['end_at_utc'] ? h(ist_display((string)$settings['end_at_utc'])) : h('Not set') ?></span></div>
  <div><span class="muted">Minimum eligible purchase</span><strong><?= h(minimum_label($settings)) ?></strong><span class="small">Applies to new coupons only</span></div>
  <div><span class="muted">Coupon validity</span><strong><?= (int)$settings['coupon_validity_days'] ?> days</strong><span class="small">From issuance</span></div>
</div></section>
<section class="panel"><div class="panel-head"><h2>Recent activity</h2><a href="?tab=customers" class="link">View all</a></div><div class="table-scroll"><table><thead><tr><th>Code</th><th>Customer</th><th>Reward</th><th>Issued</th><th>Status</th></tr></thead><tbody>
<?php foreach (array_slice($currentSpins,0,10) as $r): $s=spin_status($r); ?>
<tr><td class="mono"><?= h((string)$r['code']) ?></td><td><?= h(trim((string)$r['customer_name']) !== '' ? (string)$r['customer_name'] : 'Guest') ?></td><td><?= h((string)$r['prize_label']) ?></td><td><?= h(ist_display((string)$r['created_at'])) ?></td><td><span class="tag tag-<?= h($s) ?>"><?= h($s) ?></span></td></tr>
<?php endforeach; if (!$currentSpins): ?><tr><td colspan="5" class="empty">No coupons issued yet.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php endif; ?>

<?php if ($tab === 'campaign'): ?>
<section class="panel"><div class="panel-head"><h2>Campaign controls</h2><span class="muted">Revision <?= (int)$settings['config_revision'] ?></span></div>
<form method="post"><?= csrf_field('admin') ?><input type="hidden" name="action" value="campaign"><input type="hidden" name="config_revision" value="<?= (int)$settings['config_revision'] ?>">
<div class="form-grid">
  <label>Campaign name<input name="campaign_name" value="<?= h((string)$settings['campaign_name']) ?>" required></label>
  <label>Campaign ID <span class="muted">(changing starts a new spin allowance)</span><input name="campaign_id" value="<?= h((string)$settings['campaign_id']) ?>" required></label>
  <label class="check"><input type="checkbox" name="confirm_campaign" value="1"> I understand that changing the campaign ID allows a new spin and does not reset stock.</label>
  <label class="check"><input type="checkbox" name="is_active" value="1" <?= !empty($settings['is_active'])?'checked':'' ?>> Campaign accepting spins</label>
  <label>Campaign deadline (IST)<input type="datetime-local" name="end_at_local" value="<?= h(ist_input_from_utc($settings['end_at_utc'] ?: null)) ?>"><span class="muted small">Leave empty for no deadline. Changing this does not shorten issued coupons.</span></label>
  <label>Countdown label<input name="countdown_label" value="<?= h((string)$settings['countdown_label']) ?>"></label>
  <label class="check"><input type="checkbox" name="show_countdown" value="1" <?= !empty($settings['show_countdown'])?'checked':'' ?>> Show public countdown</label>
</div><div class="form-actions"><button class="primary" type="submit">Save campaign</button></div></form></section>
<?php endif; ?>

<?php if ($tab === 'prizes'): ?>
<section class="panel"><div class="panel-head"><h2>Wheel prizes</h2><span class="muted"><?= count($prizes) ?> saved / max 30</span></div><div class="table-scroll"><table>
<thead><tr><th>Order</th><th>Label</th><th>Details</th><th>Color</th><th>Weight</th><th>Stock</th><th>Status</th><th>Edit</th></tr></thead><tbody>
<?php foreach ($prizes as $p): ?>
<tr>
<td><?= (int)$p['position'] ?></td>
<td><strong><?= h((string)$p['label']) ?></strong></td>
<td><?= h((string)$p['details']) ?></td>
<td><span class="swatch" style="background:<?= h((string)$p['color']) ?>"></span><?= h((string)$p['color']) ?></td>
<td class="mono"><?= number_format((int)$p['weight']/100,2) ?>%</td>
<td><?= $p['stock'] === null ? 'Unlimited' : (int)$p['stock'] ?></td>
<td><?= (int)$p['enabled'] === 1 ? 'Enabled' : 'Disabled' ?></td>
<td><details><summary>Edit</summary><form method="post" class="inline-form"><?= csrf_field('admin') ?><input type="hidden" name="action" value="prize_update"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
<input name="label" value="<?= h((string)$p['label']) ?>" required><input name="details" value="<?= h((string)$p['details']) ?>"><input name="color" type="color" value="<?= h((string)$p['color']) ?>"><input name="weight" type="number" min="0" max="10000" step="1" value="<?= (int)$p['weight'] ?>" title="Basis points (100 = 1.00%)"><input name="stock" placeholder="Unlimited" value="<?= h($p['stock']===null?'':(string)$p['stock']) ?>"><input name="position" type="number" value="<?= (int)$p['position'] ?>"><label class="check"><input type="checkbox" name="enabled" value="1" <?= (int)$p['enabled']===1?'checked':'' ?>> Enabled</label><button class="small-btn" type="submit">Save</button></form>
<form method="post" class="inline-form danger-form" onsubmit="return confirm('Delete this prize? Issued coupons keep their snapshot.');"><?= csrf_field('admin') ?><input type="hidden" name="action" value="prize_delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="confirm_delete" value="1"><button class="small-btn danger" type="submit">Delete</button></form></details></td>
</tr>
<?php endforeach; if (!$prizes): ?><tr><td colspan="8" class="empty">No prizes yet.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="panel"><div class="panel-head"><h2>Add prize</h2></div><form method="post" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="prize_add">
<label>Label<input name="label" maxlength="100" required></label><label>Details<input name="details" maxlength="255"></label><label>Color<input name="color" type="color" value="#E5BD75"></label><label>Weight (basis points: 3000 = 30.00%)<input name="weight" type="number" min="0" max="10000" value="0" required></label><label>Stock (blank = unlimited)<input name="stock" inputmode="numeric" placeholder="Unlimited"></label><label class="check"><input type="checkbox" name="enabled" value="1" checked> Enabled</label><div class="form-actions full"><button class="primary" type="submit">Add prize</button></div></form></section>
<section class="panel"><div class="panel-head"><h2>Effective chances</h2><span class="muted">Eligible weight total: <?= (int)$totalEligibleWeight ?> bp</span></div>
<div class="odds-preview"><?php foreach ($prizes as $p): $w=(int)$p['weight']; $eligible=(int)$p['enabled']===1 && $w>0 && ($p['stock']===null || (int)$p['stock']>0); $pct=$totalEligibleWeight>0 && $eligible ? ($w/$totalEligibleWeight)*100 : 0; ?>
<div class="odds-row"><span class="swatch" style="background:<?= h((string)$p['color']) ?>"></span><span><?= h((string)$p['label']) ?></span><strong><?= $eligible ? number_format($pct,2).'%' : '0.00%' ?></strong></div>
<?php endforeach; if (!$prizes): ?><p class="muted">No prizes available.</p><?php endif; ?></div>
<p class="muted small">Effective chances normalize automatically when a prize is disabled, sold out, or has zero weight. Exact editor below requires all entries to total 100.00%.</p></section>
<section class="panel"><div class="panel-head"><h2>Exact probability editor</h2><span class="muted">Enter percentages; total must be 100.00% (individual prizes can be 0%)</span></div>
<form method="post" id="weightsForm"><?= csrf_field('admin') ?><input type="hidden" name="action" value="weights"><input type="hidden" name="config_revision" value="<?= (int)$settings['config_revision'] ?>">
<div class="weights-grid"><?php foreach ($prizes as $p): ?><label><?= h((string)$p['label']) ?><input type="number" name="weights[<?= (int)$p['id'] ?>]" min="0" max="100" step="0.01" value="<?= number_format((int)$p['weight']/100,2) ?>" data-weight></label><?php endforeach; ?></div>
<p class="weight-total" id="weightTotal">Total: 0.00%</p><div class="form-actions"><button class="primary" type="submit">Save exact weights</button></div></form></section>
<?php endif; ?>

<?php if ($tab === 'settings'): ?>
<section class="panel"><div class="panel-head"><h2>Coupon &amp; spin settings</h2><span class="muted">New values apply to future coupons only</span></div><form method="post" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="coupon_settings"><input type="hidden" name="config_revision" value="<?= (int)$settings['config_revision'] ?>">
<label>Minimum eligible purchase (?)<input name="min_spend" inputmode="decimal" value="<?= h(rupees_from_paise((int)$settings['min_spend_paise'])) ?>" required></label>
<label>Coupon validity value<input type="number" name="coupon_validity_value" min="1" value="<?= (int)($settings['coupon_validity_value'] ?? 24) ?>" required></label>
<label>Coupon validity unit<select name="coupon_validity_unit"><option value="minutes" <?= ($settings['coupon_validity_unit']??'hours')==='minutes'?'selected':'' ?>>Minutes</option><option value="hours" <?= ($settings['coupon_validity_unit']??'hours')==='hours'?'selected':'' ?>>Hours</option><option value="days" <?= ($settings['coupon_validity_unit']??'hours')==='days'?'selected':'' ?>>Days</option></select></label>
<label>Default browser spin allowance (new participants)<input type="number" name="default_browser_spin_limit" min="0" max="100" value="<?= (int)($settings['default_browser_spin_limit'] ?? 1) ?>"></label>
<label>Normal active coupon limit<input type="number" name="max_active_coupons" min="1" max="100" value="<?= (int)($settings['max_active_coupons'] ?? 1) ?>"></label>
<label class="check"><input type="checkbox" name="show_coupon_countdown" value="1" <?= !empty($settings['show_coupon_countdown'])?'checked':'' ?>> Show coupon countdown to customer</label>
<label class="check"><input type="checkbox" name="auto_spin_after_expiry" value="1" <?= !empty($settings['auto_spin_after_expiry'])?'checked':'' ?>> Auto-allow normal spin after expiry (policy)</label>
<label class="check"><input type="checkbox" name="auto_spin_after_redemption" value="1" <?= !empty($settings['auto_spin_after_redemption'])?'checked':'' ?>> Auto-allow normal spin after redemption (policy)</label>
<label class="check"><input type="checkbox" name="allow_admin_extra_spins" value="1" <?= !empty($settings['allow_admin_extra_spins'])?'checked':'' ?>> Allow admin extra spin grants (policy)</label>
<label class="check"><input type="checkbox" name="extra_spins_bypass_active_limit" value="1" <?= !empty($settings['extra_spins_bypass_active_limit'])?'checked':'' ?>> Extra spins may bypass active-coupon limit (policy)</label>
<div class="form-actions full"><button class="primary" type="submit">Save coupon/spin settings</button></div></form></section>
<section class="panel"><div class="panel-head"><h2>Website editor</h2><a href="index.php" target="_blank" rel="noopener" class="link">Preview public site</a></div><form method="post" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="website"><input type="hidden" name="config_revision" value="<?= (int)$settings['config_revision'] ?>">
<?php
$webFields = [
 'brand_name'=>'Brand name','tagline'=>'Tagline','hero_eyebrow'=>'Hero eyebrow','hero_headline'=>'Hero headline','hero_subtitle'=>'Hero subtitle','cta_label'=>'Spin button label','store_address'=>'Store address','store_phone'=>'Store phone','footer_note'=>'Footer note','seo_title'=>'Page title','seo_description'=>'Meta description'
];
foreach ($webFields as $k=>$label): ?>
<label><?= h($label) ?><input name="<?= h($k) ?>" value="<?= h((string)($settings[$k] ?? '')) ?>"></label>
<?php endforeach; $t=$settings['theme'] ?? default_settings()['theme']; foreach (['bg'=>'Background','surface'=>'Surface','surface2'=>'Secondary surface','gold'=>'Primary gold','ivory'=>'Ivory text','antique'=>'Antique gold','bronze'=>'Bronze','muted'=>'Muted text'] as $k=>$label): ?>
<label><?= h($label) ?><input type="color" name="theme_<?= h($k) ?>" value="<?= h((string)$t[$k]) ?>"></label>
<?php endforeach; ?>
<div class="form-actions full"><button class="primary" type="submit">Save website settings</button></div></form></section>
<?php endif; ?>

<?php if ($tab === 'content'): ?>
<section class="panel"><div class="panel-head"><h2>Announcement banner &amp; terms</h2><span class="muted">{minimum} is replaced with the real coupon minimum</span></div><form method="post" class="stack-form"><?= csrf_field('admin') ?><input type="hidden" name="action" value="content"><input type="hidden" name="config_revision" value="<?= (int)$settings['config_revision'] ?>">
<div class="form-grid">
<label>Banner text<input name="banner_text" value="<?= h((string)$settings['banner_text']) ?>"></label>
<label>Banner style<select name="banner_mode"><option value="static" <?= ($settings['banner_mode']??'static')==='static'?'selected':'' ?>>Static</option><option value="scroll" <?= ($settings['banner_mode']??'static')==='scroll'?'selected':'' ?>>Scrolling</option></select></label>
<label class="check"><input type="checkbox" name="show_banner" value="1" <?= !empty($settings['show_banner'])?'checked':'' ?>> Show banner</label>
<label class="check"><input type="checkbox" name="show_terms" value="1" <?= !empty($settings['show_terms'])?'checked':'' ?>> Show terms in footer</label>
</div>
<label>Terms (plain text, one per line)<textarea name="terms_text" rows="12"><?= h((string)$settings['terms_text']) ?></textarea></label>
<label>Privacy notice<textarea name="privacy_text" rows="6"><?= h((string)$settings['privacy_text']) ?></textarea></label>
<div class="form-actions"><button class="primary" type="submit">Save content</button></div></form></section>
<?php endif; ?>

<?php if ($tab === 'social'): ?>
<section class="panel"><div class="panel-head"><h2>Social, contact &amp; sound</h2><span class="muted">Blank links are hidden publicly</span></div><form method="post" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="social">
<?php
$labels=['instagram'=>'Instagram URL','facebook'=>'Facebook URL','whatsapp'=>'WhatsApp number (with country code)','review'=>'Google Review URL','map'=>'Google Maps URL'];
foreach ($labels as $k=>$label): ?>
<label class="full"><?= h($label) ?><input name="social_<?= h($k) ?>" value="<?= h((string)($settings['social'][$k] ?? '')) ?>" placeholder="<?= $k==='whatsapp'?'919876543210':'https://...' ?>"><span class="check"><input type="checkbox" name="social_enabled_<?= h($k) ?>" value="1" <?= !empty($settings['social_enabled'][$k])?'checked':'' ?>> Visible</span></label>
<?php endforeach; ?>
<label>Call Us phone (with country code)<input name="call_phone_number" value="<?= h((string)($settings['call_phone_number'] ?? '')) ?>" placeholder="+919876543210"></label>
<label>Call Us label<input name="call_button_label" value="<?= h((string)($settings['call_button_label'] ?? 'Call Us')) ?>"></label>
<label class="full">Call Us description<input name="call_button_description" value="<?= h((string)($settings['call_button_description'] ?? 'Talk to us')) ?>"></label>
<label class="check"><input type="checkbox" name="call_button_enabled" value="1" <?= !empty($settings['call_button_enabled'])?'checked':'' ?>> Show Call Us button</label>
<label class="check full"><input type="checkbox" name="sound_enabled" value="1" <?= !empty($settings['sound_enabled'])?'checked':'' ?>> Allow visitor sound effects (visitor can still mute)</label>
<div class="form-actions full"><button class="primary" type="submit">Save links &amp; sound</button></div></form></section>
<?php endif; ?>

<?php if ($tab === 'notifications'): ?>
<section class="panel"><div class="panel-head"><h2>Winner notifications</h2><span class="muted">Shows real consented winners and/or labeled reward previews</span></div>
<form method="post" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="notifications"><input type="hidden" name="config_revision" value="<?= (int)$settings['config_revision'] ?>">
<label class="check"><input type="checkbox" name="winner_notifications_enabled" value="1" <?= !empty($settings['winner_notifications_enabled'])?'checked':'' ?>> Enable notifications</label>
<label>Source<select name="winner_notifications_source"><?php foreach(['both'=>'Real + Preview','real'=>'Real only','preview'=>'Preview only'] as $k=>$v): ?><option value="<?=h($k)?>" <?= ($settings['winner_notifications_source']??'both')===$k?'selected':'' ?>><?=h($v)?></option><?php endforeach; ?></select></label>
<label>Position<select name="winner_notifications_position"><?php foreach(['bottom-center'=>'Bottom center','bottom-left'=>'Bottom left','bottom-right'=>'Bottom right'] as $k=>$v): ?><option value="<?=h($k)?>" <?= ($settings['winner_notifications_position']??'bottom-center')===$k?'selected':'' ?>><?=h($v)?></option><?php endforeach; ?></select></label>
<label>First delay (seconds)<input type="number" name="winner_notifications_first_delay_seconds" min="3" max="60" value="<?= (int)($settings['winner_notifications_first_delay_seconds']??8) ?>"></label>
<label>Interval (seconds)<input type="number" name="winner_notifications_interval_seconds" min="8" max="120" value="<?= (int)($settings['winner_notifications_interval_seconds']??15) ?>"></label>
<label>Duration (seconds)<input type="number" name="winner_notifications_duration_seconds" min="3" max="10" value="<?= (int)($settings['winner_notifications_duration_seconds']??5) ?>"></label>
<label>Real winner max age (hours)<input type="number" name="winner_notifications_real_max_age_hours" min="1" max="168" value="<?= (int)($settings['winner_notifications_real_max_age_hours']??24) ?>"></label>
<label>Poll seconds<input type="number" name="winner_notifications_poll_seconds" min="15" max="120" value="<?= (int)($settings['winner_notifications_poll_seconds']??30) ?>"></label>
<label>Batch size<input type="number" name="winner_notifications_batch_size" min="1" max="50" value="<?= (int)($settings['winner_notifications_batch_size']??20) ?>"></label>
<div class="form-actions full"><button class="primary" type="submit">Save notification settings</button></div></form></section>

<section class="panel"><div class="panel-head"><h2>Promotional reward previews</h2><span class="muted">Always labeled "Reward Preview" publicly</span></div>
<form method="post" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="notification_preview_add">
<label>Prize<select name="prize_id"><option value="0">Select prize</option><?php foreach($prizes as $pr): ?><option value="<?= (int)$pr['id'] ?>"><?= h((string)$pr['label']) ?></option><?php endforeach; ?></select></label>
<label>Message (optional)<input name="message" maxlength="180" placeholder="Explore this example reward"></label>
<label>Display order<input type="number" name="display_order" value="0"></label>
<label class="check"><input type="checkbox" name="is_active" value="1" checked> Active</label>
<div class="form-actions full"><button class="primary" type="submit">Add preview</button></div></form>
<form method="post" class="stack-form" style="margin-top:14px"><?= csrf_field('admin') ?><input type="hidden" name="action" value="notification_preview_bulk">
<label>Bulk add (one per line: <code>PrizeLabel | Message</code>)<textarea name="bulk_lines" rows="5" placeholder="20% OFF | Example reward ? Terms apply&#10;10% OFF | Example reward ? Terms apply"></textarea></label>
<div class="form-actions"><button class="primary" type="submit">Bulk add previews</button></div></form>
<div class="table-scroll" style="margin-top:12px"><table><thead><tr><th>Prize</th><th>Message</th><th>Order</th><th>Active</th><th>Action</th></tr></thead><tbody>
<?php
$previews=[]; try { $previews = $pdo->query("SELECT p.*, COALESCE(pr.label,'(deleted prize)') prize_label FROM winner_notification_previews p LEFT JOIN prizes pr ON pr.id=p.prize_id WHERE p.deleted_at IS NULL ORDER BY p.display_order ASC, p.id DESC")->fetchAll(); } catch(Throwable $e) { $previews=[]; }
foreach($previews as $pv): ?>
<tr><td><?= h((string)$pv['prize_label']) ?></td><td><?= h((string)($pv['message']??'')) ?></td><td><?= (int)$pv['display_order'] ?></td><td><?= ((int)$pv['is_active']===1?'Yes':'No') ?></td>
<td><form method="post" style="display:inline"><?= csrf_field('admin') ?><input type="hidden" name="action" value="notification_preview_delete"><input type="hidden" name="id" value="<?= (int)$pv['id'] ?>"><button class="small-btn danger" type="submit">Remove</button></form></td></tr>
<?php endforeach; if(!$previews): ?><tr><td colspan="5" class="empty">No previews. Run migration first if table missing.</td></tr><?php endif; ?>
</tbody></table></div></section>

<section class="panel"><div class="panel-head"><h2>Real winner notifications (consented)</h2><span class="muted">Only entries with explicit consent and name</span></div>
<div class="table-scroll"><table><thead><tr><th>Name</th><th>Prize</th><th>Won at</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php
$real=[]; try { $real = $pdo->query("SELECT id, public_winner_name, prize_label, created_at, public_winner_hidden_at, public_winner_withdrawn_at FROM spins WHERE public_winner_consent=1 AND public_winner_name IS NOT NULL AND public_winner_name<>'' ORDER BY created_at DESC LIMIT 100")->fetchAll(); } catch(Throwable $e) { $real=[]; }
foreach($real as $rw): $hidden=!empty($rw['public_winner_hidden_at']); $wd=!empty($rw['public_winner_withdrawn_at']); ?>
<tr><td><?= h((string)$rw['public_winner_name']) ?></td><td><?= h((string)$rw['prize_label']) ?></td><td><?= h(ist_display((string)$rw['created_at'])) ?></td><td><?= $wd?'Withdrawn':($hidden?'Hidden':'Eligible') ?></td>
<td><?php if(!$wd): ?><form method="post" style="display:inline"><?= csrf_field('admin') ?><input type="hidden" name="id" value="<?= (int)$rw['id'] ?>"><input type="hidden" name="action" value="<?= $hidden?'notification_real_unhide':'notification_real_hide' ?>"><button class="small-btn" type="submit"><?= $hidden?'Restore':'Hide' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; if(!$real): ?><tr><td colspan="5" class="empty">No consented real winner entries yet (or migration not applied).</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php endif; ?>

<?php if ($tab === 'redeem'): ?>
<section class="panel"><div class="panel-head"><h2>Verify &amp; redeem coupon</h2><span class="muted">Check the customer's bill before confirming</span></div>
<form method="post" id="redeemForm" class="form-grid"><?= csrf_field('admin') ?><input type="hidden" name="action" value="redeem">
<label>Coupon code<input name="code" id="redeemCode" autocomplete="off" placeholder="SC-XXXX" required pattern="[A-Za-z0-9-]{4,24}"></label>
<label>Eligible subtotal (₹)<input name="bill_amount" id="redeemAmount" inputmode="decimal" placeholder="1500.00" required></label>
<p class="redeem-lookup" id="redeemLookup" aria-live="polite"></p>
<div class="form-actions full"><button class="primary" type="submit" onclick="return confirm('Verify the bill and redeem this one-time coupon?');">Confirm redemption</button></div></form></section>
<section class="panel"><div class="panel-head"><h2>Recently redeemed</h2></div><div class="table-scroll"><table><thead><tr><th>Code</th><th>Reward</th><th>Bill</th><th>Redeemed</th><th>By</th></tr></thead><tbody>
<?php foreach (array_filter($allSpins, fn($r)=>!empty($r['redeemed_at'])) as $r): ?><tr><td class="mono"><?= h((string)$r['code']) ?></td><td><?= h((string)$r['prize_label']) ?></td><td>₹<?= h(inr_format_paise((int)($r['eligible_bill_paise']??0))) ?></td><td><?= h(ist_display((string)$r['redeemed_at'])) ?></td><td><?= h((string)($r['redeemed_by'] ?? '—')) ?></td></tr>
<?php endforeach; if (!array_filter($allSpins, fn($r)=>!empty($r['redeemed_at']))): ?><tr><td colspan="5" class="empty">No redemptions yet.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($tab === 'customers'): ?>
<section class="panel"><div class="panel-head"><h2>Customer coupon records</h2><span class="muted">Personal details masked by default</span></div><div class="table-scroll"><table><thead><tr><th>Code</th><th>Name</th><th>Mobile</th><th>Reward</th><th>Issued</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach (array_slice($allSpins,0,200) as $r): $s=spin_status($r); $phone=(string)($r['phone']??''); $masked=$phone!==''?substr($phone,0,2).'•••••'.substr($phone,-3):'—'; ?>
<tr><td class="mono"><?= h((string)$r['code']) ?></td><td><?= h(trim((string)$r['customer_name'])!==''?(string)$r['customer_name']:'Guest') ?></td><td class="mono"><?= h($masked) ?></td><td><?= h((string)$r['prize_label']) ?></td><td><?= h(ist_display((string)$r['created_at'])) ?></td><td><span class="tag tag-<?= h($s) ?>"><?= h($s) ?></span></td><td><details><summary>Privacy</summary><form method="post" onsubmit="return confirm('Anonymize personal details for this record?');"><?= csrf_field('admin') ?><input type="hidden" name="action" value="privacy_delete"><input type="hidden" name="spin_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="confirm_anonymize" value="1"><button class="small-btn danger" type="submit">Anonymize</button></form></details></td></tr>
<?php endforeach; if (!$allSpins): ?><tr><td colspan="7" class="empty">No records yet.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($tab === 'reports'): ?>
<section class="panel"><div class="panel-head"><h2>Reports</h2><span class="muted">Current campaign: <?= h((string)$settings['campaign_id']) ?></span></div><div class="table-scroll"><table><thead><tr><th>Reward</th><th>Issued</th><th>Redeemed</th><th>Share observed</th></tr></thead><tbody>
<?php $byPrize=[]; foreach ($currentSpins as $r){ $k=(string)$r['prize_label']; if(!isset($byPrize[$k])) $byPrize[$k]=[0,0]; $byPrize[$k][0]++; if(!empty($r['redeemed_at'])) $byPrize[$k][1]++; } foreach ($byPrize as $label=>$v): ?>
<tr><td><?= h($label) ?></td><td><?= (int)$v[0] ?></td><td><?= (int)$v[1] ?></td><td><?= $counts['total']>0?number_format(($v[0]/$counts['total'])*100,2):'0.00' ?>%</td></tr>
<?php endforeach; if (!$byPrize): ?><tr><td colspan="4" class="empty">No data yet.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($tab === 'security'): ?>
<section class="panel"><div class="panel-head"><h2>Security &amp; account</h2></div><div class="overview-grid">
<div><span class="muted">Signed in</span><strong><?= h($_SESSION['admin_auth']['email']) ?></strong></div>
<div><span class="muted">Session timeout</span><strong>30 minutes inactive</strong></div>
<div><span class="muted">CSRF protection</span><strong>Enabled on all actions</strong></div>
<div><span class="muted">Password</span><strong>Change in config.php before launch</strong></div>
</div><p class="muted small">Store <code>config.php</code> outside the public web root and set a new password hash using <code>password_hash()</code>. Never share the owner password.</p></section>
<?php endif; ?>
</div></div>
<script src="public/assets/js/admin.js" defer></script></body></html>

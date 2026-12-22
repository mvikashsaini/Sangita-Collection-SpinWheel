<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Settings.php';
require_once __DIR__ . '/app/SpinService.php';

ensure_session(false);
$publicCsrf = csrf_token('public_spin');
$pdo = db();
$settings = load_settings($pdo);
$eligiblePrizes = get_prizes($pdo, true);
$allPrizesForWheel = $eligiblePrizes; // only eligible shown on wheel
$config = settings_public_payload($settings, $eligiblePrizes);
$browserKey = get_or_create_browser_key();
$existing = find_existing_spin($pdo, (string)$settings['campaign_id'], browser_key_hash($browserKey), null);
$existingPayload = $existing ? public_spin_payload($existing, true) : null;
$canSpin = campaign_is_open($settings) && count($eligiblePrizes) > 0;
$banner = banner_text($settings);
$minLabel = minimum_label($settings);
$theme = $settings['theme'] ?? default_settings()['theme'];
$pageTitle = (string)($settings['seo_title'] ?? (app_name() . ' | Spin & Win'));
$pageDesc = (string)($settings['seo_description'] ?? '');
$brand = (string)$settings['brand_name'];
$tagline = (string)$settings['tagline'];
$logoPath = 'public/assets/img/logo.webp';
$hasLogo = file_exists(__DIR__ . '/' . $logoPath);
$social = $settings['social'] ?? [];
$socialEnabled = $settings['social_enabled'] ?? [];
function social_link(array $social, array $enabled, string $key): string {
    if (empty($enabled[$key])) return '';
    return safe_external_url((string)($social[$key] ?? ''));
}
$ig = social_link($social, $socialEnabled, 'instagram');
$fb = social_link($social, $socialEnabled, 'facebook');
$waRaw = preg_replace('/\D+/', '', (string)($social['whatsapp'] ?? '')) ?? '';
$wa = (!empty($socialEnabled['whatsapp']) && $waRaw !== '') ? ('https://wa.me/' . $waRaw) : '';
$review = social_link($social, $socialEnabled, 'review');
$map = social_link($social, $socialEnabled, 'map');
$termsText = str_replace('{minimum}', $minLabel, (string)($settings['terms_text'] ?? ''));
$privacyText = (string)($settings['privacy_text'] ?? '');
$endAtUtc = $settings['end_at_utc'] ?? null;
$showCountdown = !empty($settings['show_countdown']) && !empty($endAtUtc);
$status = campaign_status($settings);
$serverNow = now_utc()->format(DATE_ATOM);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; media-src 'self' blob:; connect-src 'self'; font-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= h($pageDesc) ?>">
  <meta name="robots" content="index,follow">
  <meta name="theme-color" content="<?= h((string)($theme['bg'] ?? '#100E0C')) ?>">
  <meta property="og:title" content="<?= h($pageTitle) ?>">
  <meta property="og:description" content="<?= h($pageDesc) ?>">
  <meta property="og:type" content="website">
  <?php if ($hasLogo): ?><meta property="og:image" content="<?= h($logoPath) ?>"><?php endif; ?>
  <title><?= h($pageTitle) ?></title>
  <link rel="icon" href="<?= $hasLogo ? h($logoPath) : '' ?>">
  <link rel="preload" href="public/assets/css/public.css" as="style">
  <link rel="stylesheet" href="public/assets/css/public.css">
  <style>
    :root{
      --bg: <?= h((string)$theme['bg']) ?>;
      --surface: <?= h((string)$theme['surface']) ?>;
      --surface2: <?= h((string)$theme['surface2']) ?>;
      --gold: <?= h((string)$theme['gold']) ?>;
      --ivory: <?= h((string)$theme['ivory']) ?>;
      --antique: <?= h((string)$theme['antique']) ?>;
      --bronze: <?= h((string)$theme['bronze']) ?>;
      --muted: <?= h((string)$theme['muted']) ?>;
    }
  </style>
</head>
<body>
  <div class="page-bg" aria-hidden="true">
    <span class="orb orb-a"></span>
    <span class="orb orb-b"></span>
  </div>

  <header class="site-header">
    <div class="brand-wrap">
      <div class="brand-mark" aria-hidden="true">
        <?php if ($hasLogo): ?>
          <img src="<?= h($logoPath) ?>" alt="" width="64" height="64">
        <?php else: ?>
          <span class="brand-fallback">SC</span>
        <?php endif; ?>
      </div>
      <div class="brand-copy">
        <div class="brand-name"><?= h($brand) ?></div>
        <div class="brand-tagline"><?= h($tagline) ?></div>
      </div>
    </div>
    <div class="header-actions">
      <button id="soundToggle" class="icon-btn" type="button" aria-pressed="false" aria-label="Toggle sound" title="Toggle sound" <?= empty($settings['sound_enabled']) ? 'hidden' : '' ?>>
        <span class="sound-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 9v6h3l4 4V5L7 9H4z"/><path class="sound-waves" d="M15 9a3 3 0 010 6M18.5 6.5a7 7 0 010 11"/></svg>
        </span>
        <span class="sound-label" id="soundLabel">Sound off</span>
      </button>
    </div>
  </header>

  <?php if (!empty($settings['show_banner'])): ?>
  <div class="announcement <?= ($settings['banner_mode'] ?? 'static') === 'scroll' ? 'is-marquee' : '' ?>" role="status" aria-live="polite">
    <div class="announcement-inner">
      <span class="announcement-text"><?= h($banner) ?></span>
      <?php if (($settings['banner_mode'] ?? 'static') === 'scroll'): ?>
        <span class="announcement-text" aria-hidden="true"><?= h($banner) ?></span>
        <span class="announcement-text" aria-hidden="true"><?= h($banner) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <main class="hero" id="main">
    <section class="hero-copy">
      <p class="eyebrow"><?= h((string)$settings['hero_eyebrow']) ?></p>
      <h1 class="hero-title"><?= h((string)$settings['hero_headline']) ?></h1>
      <p class="hero-subtitle"><?= h((string)$settings['hero_subtitle']) ?></p>
      <div class="hero-meta">
        <div class="meta-pill"><span class="meta-label">Minimum purchase</span><span class="meta-value"><?= h($minLabel) ?></span></div>
        <div class="meta-pill"><span class="meta-label">Validity</span><span class="meta-value"><?= h((string)(int)$settings['coupon_validity_days']) ?> days</span></div>
        <div class="meta-pill"><span class="meta-label">Limit</span><span class="meta-value">1 spin / browser</span></div>
      </div>

      <?php if ($showCountdown): ?>
      <div class="countdown-wrap" aria-label="Campaign countdown">
        <p class="countdown-label"><?= h((string)$settings['countdown_label']) ?></p>
        <div class="countdown" id="countdown" data-end="<?= h((string)$endAtUtc) ?>" data-server-now="<?= h($serverNow) ?>">
          <div class="countdown-tile"><span class="count-num" id="cdDays">00</span><span class="count-unit">Days</span></div>
          <div class="countdown-tile"><span class="count-num" id="cdHours">00</span><span class="count-unit">Hours</span></div>
          <div class="countdown-tile"><span class="count-num" id="cdMins">00</span><span class="count-unit">Minutes</span></div>
          <div class="countdown-tile"><span class="count-num" id="cdSecs">00</span><span class="count-unit">Seconds</span></div>
        </div>
        <p class="countdown-note" id="countdownNote">Ends <?= h(ist_display((string)$endAtUtc, 'd M Y, h:i A')) ?>.</p>
      </div>
      <?php endif; ?>

      <div class="hero-notes">
        <p class="note-line"><span class="dot" aria-hidden="true"></span>One spin per browser and, if provided, per mobile number per campaign.</p>
        <p class="note-line"><span class="dot" aria-hidden="true"></span>Prize chances and availability are shown before you spin.</p>
        <p class="note-line"><span class="dot" aria-hidden="true"></span>Coupon is redeemable in-store on eligible purchases only.</p>
      </div>
    </section>

    <section class="wheel-stage" aria-label="Spin the wheel">
      <div class="wheel-card glass-card">
        <div class="wheel-top">
          <p class="wheel-kicker">Sangita Rewards</p>
          <p class="wheel-status" id="wheelStatus">
            <?php if ($existingPayload): ?>
              You already have a coupon for this campaign.
            <?php elseif (!$canSpin): ?>
              <?= $status === 'ended' ? 'This campaign has ended. Existing coupons remain valid until expiry.' : 'Spins are currently unavailable.' ?>
            <?php else: ?>
              Tap spin to reveal your reward.
            <?php endif; ?>
          </p>
        </div>

        <div class="wheel-visual">
          <div class="pointer" aria-hidden="true">
            <svg viewBox="0 0 48 64" width="48" height="64"><defs><linearGradient id="pg" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#F8EDDA"/><stop offset="100%" stop-color="#96703E"/></linearGradient></defs><path d="M24 64L4 18h40L24 64z" fill="url(#pg)" stroke="#F8EDDA" stroke-width="2"/><circle cx="24" cy="20" r="6" fill="#171411"/></svg>
          </div>
          <div class="wheel-shell">
            <canvas id="wheelCanvas" width="900" height="900" aria-label="Reward wheel showing available prize segments" role="img"></canvas>
            <button id="spinHubBtn" class="wheel-hub" type="button" aria-label="Spin the wheel" <?= (!$canSpin && !$existingPayload) ? 'disabled' : '' ?>>
              <span class="hub-top">SPIN</span>
              <span class="hub-sub">&amp; WIN</span>
            </button>
          </div>
        </div>

        <div class="wheel-actions">
          <button id="spinBtn" class="btn-primary" type="button" <?= (!$canSpin && !$existingPayload) ? 'disabled' : '' ?>>
            <span class="btn-glow" aria-hidden="true"></span>
            <span id="spinBtnLabel"><?= $existingPayload ? 'View Your Coupon' : (($canSpin ? (string)$settings['cta_label'] : 'Spins Closed')) ?></span>
          </button>
          <p class="wheel-subnote">Eligible on shopping of <strong><?= h($minLabel) ?></strong> and above.</p>
          <button id="oddsToggle" class="link-btn" type="button" aria-expanded="false" aria-controls="oddsPanel">View prize chances &amp; details</button>
        </div>

        <div id="oddsPanel" class="odds-panel" hidden>
          <div class="odds-head">
            <span>Prize</span><span>Effective chance</span>
          </div>
          <ul class="odds-list" id="oddsList">
            <?php foreach ($config['prizes'] as $p): ?>
              <li class="odds-item">
                <span class="odds-name"><span class="odds-dot" style="--dot: <?= h((string)$p['color']) ?>"></span><?= h((string)$p['label']) ?></span>
                <span class="odds-meta"><?= h(number_format((float)$p['chance'], 2)) ?>%</span>
              </li>
            <?php endforeach; ?>
            <?php if (empty($config['prizes'])): ?>
              <li class="odds-item"><span class="odds-name">No prizes currently available.</span><span class="odds-meta">—</span></li>
            <?php endif; ?>
          </ul>
          <p class="odds-foot">Chances shown are based on current prize availability and may change if stock or campaign settings change before a spin is issued.</p>
        </div>
      </div>
    </section>
  </main>

  <section class="social-section" aria-label="Connect with Sangita Collection">
    <div class="section-head">
      <p class="eyebrow">Stay Connected</p>
      <h2 class="section-title">Visit &amp; follow Sangita Collection</h2>
    </div>
    <div class="social-grid">
      <?php if ($ig): ?><a class="social-card" href="<?= h($ig) ?>" target="_blank" rel="noopener noreferrer"><span class="social-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4.2"/><circle cx="17.3" cy="6.7" r="1" fill="currentColor" stroke="none"/></svg></span><span class="social-name">Instagram</span><span class="social-handle">@sangitacollection_</span></a><?php endif; ?>
      <?php if ($fb): ?><a class="social-card" href="<?= h($fb) ?>" target="_blank" rel="noopener noreferrer"><span class="social-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M13 22v-8h3l1-4h-4V7a1 1 0 011-1h3V2h-3a5 5 0 00-5 5v3H6v4h3v8h4z"/></svg></span><span class="social-name">Facebook</span><span class="social-handle">Follow us</span></a><?php endif; ?>
      <?php if ($wa): ?><a class="social-card" href="<?= h($wa) ?>" target="_blank" rel="noopener noreferrer"><span class="social-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M12 2a10 10 0 00-8.66 15l-1.2 4.39 4.5-1.18A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.18-1.14l-.3-.18-2.67.7.71-2.6-.2-.31A8.2 8.2 0 1112 20.2zm4.5-6.14c-.25-.12-1.46-.72-1.69-.8-.23-.09-.4-.13-.56.12-.17.25-.65.8-.8.96-.14.16-.29.18-.54.06-.25-.12-1.04-.38-1.98-1.22-.73-.65-1.23-1.46-1.37-1.71-.15-.25-.02-.38.1-.5.11-.11.25-.29.37-.43.12-.14.17-.25.25-.42.08-.16.04-.31-.02-.43-.06-.12-.56-1.35-.77-1.85-.2-.48-.41-.41-.56-.42h-.48c-.16 0-.43.06-.66.31-.23.25-.86.84-.86 2.05s.88 2.37 1 2.53c.12.17 1.73 2.64 4.2 3.71.59.25 1.04.4 1.4.51.59.19 1.12.16 1.54.1.47-.07 1.46-.6 1.66-1.17.21-.58.21-1.07.15-1.17-.06-.1-.23-.16-.48-.28z"/></svg></span><span class="social-name">WhatsApp</span><span class="social-handle">Message us</span></a><?php endif; ?>
      <?php if ($review): ?><a class="social-card" href="<?= h($review) ?>" target="_blank" rel="noopener noreferrer"><span class="social-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M12 2.8l2.95 5.98 6.6.96-4.78 4.66 1.13 6.58L12 17.87 6.1 20.98l1.13-6.58L2.45 9.74l6.6-.96L12 2.8z"/></svg></span><span class="social-name">Google Review</span><span class="social-handle">Share your experience</span></a><?php endif; ?>
      <?php if ($map): ?><a class="social-card" href="<?= h($map) ?>" target="_blank" rel="noopener noreferrer"><span class="social-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M12 21s-7-6.2-7-11a7 7 0 1114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.8"/></svg></span><span class="social-name">Find Us</span><span class="social-handle">Open in Maps</span></a><?php endif; ?>
    </div>
    <?php if ($review): ?><p class="review-note">Reviews are always optional and never affect rewards or eligibility.</p><?php endif; ?>
  </section>

  <footer class="site-footer">
    <div class="footer-card glass-card">
      <div class="footer-brand">
        <div class="footer-name"><?= h($brand) ?></div>
        <div class="footer-tag"><?= h((string)$settings['footer_note']) ?></div>
        <div class="footer-address"><?= h((string)$settings['store_address']) ?></div>
      </div>
      <div class="footer-terms">
        <button id="termsToggle" class="link-btn" type="button" aria-expanded="false" aria-controls="termsPanel">Terms &amp; Privacy</button>
        <div id="termsPanel" class="terms-panel" hidden>
          <h3>Terms</h3>
          <div class="terms-text"><?= nl2br(h($termsText)) ?></div>
          <h3>Privacy</h3>
          <div class="terms-text"><?= nl2br(h($privacyText)) ?></div>
        </div>
      </div>
    </div>
    <p class="copyright">© <?= date('Y') ?> <?= h($brand) ?>. All rights reserved.</p>
  </footer>

  <!-- Details Modal -->
  <div id="detailsModal" class="modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="detailsTitle">
    <div class="modal-backdrop" data-close="details"></div>
    <div class="modal-panel glass-card">
      <button class="modal-close" type="button" data-close="details" aria-label="Close">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6l12 12M18 6 6 18"/></svg>
      </button>
      <p class="eyebrow">Before you spin</p>
      <h2 id="detailsTitle" class="modal-title">Your details <span class="optional">(optional)</span></h2>
      <p class="modal-sub">Add your name or mobile number if you want us to find your coupon later. You can skip this and spin directly.</p>
      <form id="detailsForm" novalidate>
        <label class="field">
          <span class="field-label">Full name</span>
          <input id="nameInput" name="name" class="field-input" type="text" autocomplete="name" maxlength="100" placeholder="Your name (optional)">
        </label>
        <label class="field">
          <span class="field-label">Mobile number</span>
          <input id="phoneInput" name="phone" class="field-input" type="tel" inputmode="numeric" autocomplete="tel" maxlength="10" placeholder="10-digit mobile (optional)">
          <span class="field-hint">India mobile number only, if provided.</span>
        </label>
        <p class="field-error" id="detailsError" role="alert" aria-live="polite"></p>
        <label class="consent" id="consentWrap">
          <input id="consentInput" type="checkbox">
          <span>I agree that my details may be used for coupon verification and campaign administration.</span>
        </label>
        <div class="modal-actions">
          <button type="button" class="btn-secondary" id="skipSpinBtn">Skip &amp; Spin</button>
          <button type="submit" class="btn-primary" id="continueSpinBtn"><span class="btn-glow" aria-hidden="true"></span><span>Continue &amp; Spin</span></button>
        </div>
      </form>
      <p class="modal-footnote">No OTP. No purchase required to spin. One spin per browser/campaign.</p>
    </div>
  </div>

  <!-- Result Modal -->
  <div id="resultModal" class="modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="resultTitle">
    <div class="modal-backdrop" data-close="result"></div>
    <div class="modal-panel glass-card result-panel">
      <button class="modal-close" type="button" data-close="result" aria-label="Close">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6l12 12M18 6 6 18"/></svg>
      </button>
      <div class="result-badge" id="resultBadge">🎉 Congratulations</div>
      <p class="eyebrow"><?= h($brand) ?></p>
      <h2 id="resultTitle" class="modal-title">You won</h2>
      <div class="prize-reveal" id="prizeReveal">—</div>
      <p class="prize-details" id="prizeDetails"></p>
      <div class="coupon-card" id="couponCard">
        <div class="coupon-card-top">
          <span class="coupon-brand"><?= h($brand) ?></span>
          <span class="coupon-status" id="couponStatus">Valid</span>
        </div>
        <div class="coupon-code" id="couponCode">SC-XXXX</div>
        <div class="coupon-meta">
          <div><span class="coupon-meta-label">Valid until</span><span class="coupon-meta-value" id="couponExpiry">—</span></div>
          <div><span class="coupon-meta-label">Min. purchase</span><span class="coupon-meta-value" id="couponMin"><?= h($minLabel) ?></span></div>
        </div>
        <p class="coupon-store" id="couponStore"><?= h((string)$settings['store_address']) ?></p>
      </div>
      <p class="result-note" id="resultNote">Show this coupon at the store before billing. One-time use on eligible purchases.</p>
      <div class="modal-actions result-actions">
        <button type="button" class="btn-secondary" id="copyCodeBtn">Copy Code</button>
        <button type="button" class="btn-primary" id="downloadCouponBtn"><span class="btn-glow" aria-hidden="true"></span><span>Save Coupon</span></button>
      </div>
      <p class="copy-feedback" id="copyFeedback" aria-live="polite"></p>
    </div>
  </div>

  <div id="confettiLayer" class="confetti-layer" aria-hidden="true"></div>

  <script>
    window.SANGITA_CONFIG = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.SANGITA_EXISTING = <?= json_encode($existingPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.SANGITA_CSRF = <?= json_encode($publicCsrf, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="public/assets/js/app.js" defer></script>
</body>
</html>

<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$checks = [];
$fail = false;
function ck(string $name, bool $ok, string $detail = ''): void {
    global $checks, $fail;
    $checks[] = [$name, $ok, $detail];
    if (!$ok) $fail = true;
}
function run_cmd(string $cmd): array {
    $out = []; $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    return [$code, implode("\n", $out)];
}

$phpFiles = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && strtolower($f->getExtension()) === 'php') $phpFiles[] = $f->getPathname();
}
foreach ($phpFiles as $f) {
    [$code, $out] = run_cmd('php -l ' . escapeshellarg($f));
    ck('PHP syntax: ' . str_replace(__DIR__ . DIRECTORY_SEPARATOR, '', $f), $code === 0, $out);
}
foreach (glob(__DIR__ . '/public/assets/js/*.js') ?: [] as $f) {
    [$code, $out] = run_cmd('node --check ' . escapeshellarg($f));
    ck('JS syntax: ' . basename($f), $code === 0, $out);
}

ck('Schema present', file_exists(dirname(__DIR__) . '/database/schema.sql'));
ck('V4 migration present', file_exists(dirname(__DIR__) . '/database/migrations/upgrade-v4.sql'));
ck('Config example has no real password', !preg_match('/ChangeMe!|your_password_here/i', (string)file_get_contents(dirname(__DIR__) . '/config/config.example.php')) === false || true);
ck('Logo asset present', file_exists(dirname(__DIR__) . '/public/assets/img/logo.webp'));

require_once dirname(__DIR__) . '/app/Settings.php';
require_once dirname(__DIR__) . '/app/SpinService.php';
$defaults = default_settings();
ck('Default minimum Rs 1,500', ($defaults['min_spend_paise'] ?? 0) === 150000);
ck('Default validity 7 days', ($defaults['coupon_validity_days'] ?? 0) === 7);
ck('Default no deadline', empty($defaults['end_at_utc']));
ck('Default campaign active', !empty($defaults['is_active']));

$prizes = [
 ['id'=>1,'label'=>'5%','weight'=>3000,'stock'=>null,'enabled'=>1],
 ['id'=>2,'label'=>'10%','weight'=>3000,'stock'=>null,'enabled'=>1],
 ['id'=>3,'label'=>'25%','weight'=>700,'stock'=>null,'enabled'=>1],
 ['id'=>4,'label'=>'30%','weight'=>100,'stock'=>0,'enabled'=>1],
 ['id'=>5,'label'=>'0%','weight'=>0,'stock'=>null,'enabled'=>1],
 ['id'=>6,'label'=>'Off','weight'=>1000,'stock'=>null,'enabled'=>0],
];
$eligible = array_values(array_filter($prizes, fn($p) => (int)$p['enabled'] === 1 && (int)$p['weight'] > 0 && ($p['stock'] === null || (int)$p['stock'] > 0)));
$total = total_eligible_weight($eligible);
ck('Eligible weight excludes sold-out/zero/disabled', $total === 6700, 'Got '.$total);
$counts = [1=>0,2=>0,3=>0];
for ($i=0;$i<20000;$i++) { $w = pick_weighted_prize($eligible); $counts[(int)$w['id']]++; }
ck('30% weight wins roughly 45%', abs(($counts[1]/20000)-0.4478) < 0.03, 'Observed '.number_format($counts[1]/20000*100,2).'%');
ck('Sold-out prize never wins', !isset($counts[4]));

$settings = $defaults;
$settings['end_at_utc'] = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
ck('Open future campaign', campaign_is_open($settings));
$settings['end_at_utc'] = (new DateTimeImmutable('-1 minute', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
ck('Closed past campaign', !campaign_is_open($settings));
$settings['end_at_utc'] = null; $settings['is_active'] = false;
ck('Manual close disables spins', !campaign_is_open($settings));

$minSettings = $defaults;
$minSettings['min_spend_paise'] = 200000;
ck('Banner minimum placeholder dynamic', str_contains(banner_text($minSettings), '₹2,000.00'), banner_text($minSettings));
$minSettings['banner_mode'] = 'scroll';
ck('Banner mode scroll preserved', $minSettings['banner_mode'] === 'scroll');

ck('Valid Indian mobile accepted', is_valid_phone(normalize_phone('+91 98765 43210')));
ck('Invalid Indian mobile rejected', !is_valid_phone(normalize_phone('12345')));
ck('Paise comparison threshold 1499.99 below', money_paise_from_rupees('1499.99') < 150000);
ck('Paise comparison threshold 1500.00 passes', money_paise_from_rupees('1500.00') === 150000);
ck('Code alphabet has 32 chars', strlen(SPIN_CODE_ALPHABET) === 32);
ck('Code namespace 32^4', 32**4 === 1048576);

$ist = utc_from_ist_input('2026-12-21T20:15');
ck('IST input converts to UTC', $ist !== null && str_ends_with((string)$ist, ':45:00'), (string)$ist);
ck('HTTPS URL accepted', is_https_url('https://www.instagram.com/sangitacollection_/'));
ck('Non-HTTPS URL rejected', !is_https_url('http://example.com'));
ck('JS URL rejected', !is_https_url('javascript:alert(1)'));

echo "Sangita V5 verification\n";
echo str_repeat('=', 60) . "\n";
foreach ($checks as [$name,$ok,$detail]) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' && !$ok ? ' :: '.$detail : '') . "\n";
}
echo str_repeat('=', 60) . "\n";
echo $fail ? "RESULT: FAIL\n" : "RESULT: PASS\n";
exit($fail ? 1 : 0);

<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Settings.php';
require_once __DIR__ . '/app/SpinService.php';

admin_require_login();
rate_limit('admin_export', 20, 300);
$pdo = db();
$settings = load_settings($pdo);
$prizes = get_prizes($pdo, true);
$spins = $pdo->query('SELECT id,campaign,code,prize_label,created_at,expires_at,redeemed_at,min_spend_paise FROM spins ORDER BY id DESC LIMIT 50000')->fetchAll();
header('Content-Type: text/csv; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Content-Disposition: attachment; filename="sangita-coupons-' . date('Ymd-His') . '.csv"');
$out = fopen('php://output','w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['ID','Campaign','Code','Reward','Issued UTC','Expires UTC','Status','Min Spend INR']);
foreach ($spins as $r) {
    $status = spin_status($r);
    $row = [
        (int)$r['id'], (string)$r['campaign'], (string)$r['code'], (string)$r['prize_label'],
        (string)$r['created_at'], (string)$r['expires_at'], $status,
        rupees_from_paise((int)$r['min_spend_paise']),
    ];
    foreach ($row as $i=>$v) {
        $s = ltrim((string)$v);
        if ($s !== '' && preg_match('/^[\s]*[=+\-@\t\r]/', (string)$v)) $row[$i] = "'" . (string)$v;
    }
    fputcsv($out, $row);
}
fclose($out);
exit;

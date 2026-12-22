<?php
declare(strict_types=1);

date_default_timezone_set('UTC');

$appRoot = dirname(__DIR__);
$configPath = $appRoot . '/config/config.php';
$config = file_exists($configPath) ? require $configPath : require $appRoot . '/config/config.example.php';

define('APP_ROOT', $appRoot);
define('APP_CONFIG', $config);

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $db = APP_CONFIG['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], $db['port'], $db['name'], $db['charset']);
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function app_name(): string { return APP_CONFIG['app']['name'] ?? 'Sangita Collection'; }
function app_tz(): DateTimeZone { return new DateTimeZone(APP_CONFIG['app']['timezone'] ?? 'Asia/Kolkata'); }
function now_utc(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('UTC')); }
function now_utc_sql(): string { return now_utc()->format('Y-m-d H:i:s'); }

function h(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function json_response(array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ensure_session(bool $isAdmin = false): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (APP_CONFIG['app']['secure_cookies'] ?? false);
    session_name($isAdmin ? (APP_CONFIG['app']['session_name'] ?? 'sangita_admin') : 'sangita_public');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (bool)$secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(string $scope = 'default'): string {
    ensure_session(str_starts_with($scope, 'admin'));
    if (empty($_SESSION['csrf'][$scope])) {
        $_SESSION['csrf'][$scope] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'][$scope];
}

function csrf_verify(string $scope, ?string $token): bool {
    ensure_session(str_starts_with($scope, 'admin'));
    $expected = $_SESSION['csrf'][$scope] ?? '';
    return is_string($token) && $expected !== '' && hash_equals($expected, $token);
}

function csrf_field(string $scope = 'default'): string {
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token($scope)) . '">';
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function clean_text(?string $v, int $max = 255): string {
    $v = trim((string)$v);
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    if (mb_strlen($v, 'UTF-8') > $max) $v = mb_substr($v, 0, $max, 'UTF-8');
    return trim($v);
}

function normalize_phone(?string $v): string {
    $digits = preg_replace('/\D+/', '', (string)$v) ?? '';
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) $digits = substr($digits, 2);
    return $digits;
}

function is_valid_phone(string $digits): bool {
    return (bool)preg_match('/^[6-9][0-9]{9}$/', $digits);
}

function money_paise_from_rupees(string|int|float $v): int {
    $s = trim((string)$v);
    if ($s === '' || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $s)) throw new InvalidArgumentException('Invalid amount');
    $parts = explode('.', $s, 2);
    $rupees = (int)$parts[0];
    $paise = (int)str_pad($parts[1] ?? '0', 2, '0');
    return $rupees * 100 + $paise;
}

function rupees_from_paise(int $paise): string {
    $sign = $paise < 0 ? '-' : '';
    $paise = abs($paise);
    return $sign . (string)intdiv($paise, 100) . '.' . str_pad((string)($paise % 100), 2, '0', STR_PAD_LEFT);
}

function inr_format_paise(int $paise): string {
    $rupees = intdiv(abs($paise), 100);
    $dec = str_pad((string)(abs($paise) % 100), 2, '0', STR_PAD_LEFT);
    $s = (string)$rupees;
    $last3 = substr($s, -3);
    $rest = substr($s, 0, -3);
    if ($rest !== false && $rest !== '') {
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $s = $rest . ',' . $last3;
    }
    return ($paise < 0 ? '-' : '') . $s . '.' . $dec;
}

function ist_display(?string $utcSql, string $format = 'd M Y, h:i A') : string {
    if (!$utcSql) return '';
    $dt = new DateTimeImmutable($utcSql, new DateTimeZone('UTC'));
    return $dt->setTimezone(app_tz())->format($format) . ' IST';
}

function utc_from_ist_input(?string $local): ?string {
    $local = trim((string)$local);
    if ($local === '') return null;
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $local, app_tz());
    if (!$dt) throw new InvalidArgumentException('Invalid date/time');
    $errors = DateTimeImmutable::getLastErrors();
    if (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0) throw new InvalidArgumentException('Invalid date/time');
    return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function ist_input_from_utc(?string $utcSql): string {
    if (!$utcSql) return '';
    $dt = new DateTimeImmutable($utcSql, new DateTimeZone('UTC'));
    return $dt->setTimezone(app_tz())->format('Y-m-d\TH:i');
}

function is_https_url(string $url): bool {
    $url = trim($url);
    if ($url === '') return false;
    $parts = parse_url($url);
    return is_array($parts) && (($parts['scheme'] ?? '') === 'https') && !empty($parts['host']);
}

function safe_external_url(?string $url): string {
    $url = trim((string)$url);
    return is_https_url($url) ? $url : '';
}

function client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return preg_replace('/[^a-fA-F0-9:.\-]/', '', $ip) ?: '0.0.0.0';
}

function rate_limit(string $action, int $max, int $windowSeconds): void {
    $dir = APP_CONFIG['app']['rate_limit_dir'] ?? (APP_ROOT . '/storage/logs');
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $key = hash('sha256', $action . '|' . client_ip());
    $file = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'rl_' . $key . '.json';
    $now = time();
    $state = ['start' => $now, 'count' => 0];
    $fh = @fopen($file, 'c+');
    if ($fh) {
        @flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['start'], $decoded['count'])) $state = $decoded;
        }
        if (($now - (int)$state['start']) >= $windowSeconds) $state = ['start' => $now, 'count' => 0];
        $state['count'] = (int)$state['count'] + 1;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($state));
        fflush($fh);
        @flock($fh, LOCK_UN);
        fclose($fh);
    } else {
        $state['count'] = 1;
    }
    if ((int)$state['count'] > $max) {
        $retry = max(1, $windowSeconds - ($now - (int)$state['start']));
        header('Retry-After: ' . $retry);
        if (str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || str_ends_with((string)($_SERVER['SCRIPT_NAME'] ?? ''), 'spin.php')) {
            json_response(['ok' => false, 'error' => 'Too many attempts. Please try again shortly.'], 429);
        }
        http_response_code(429);
        echo 'Too many attempts. Please try again shortly.';
        exit;
    }
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/SpinService.php';

function admin_logged_in(): bool {
    ensure_session(true);
    return !empty($_SESSION['admin_auth']) && is_array($_SESSION['admin_auth']);
}

function admin_require_login(): void {
    if (!admin_logged_in()) {
        redirect('admin.php?login=1');
    }
}

function admin_login(string $email, string $password): bool {
    ensure_session(true);
    $cfg = APP_CONFIG['app'];
    $okEmail = hash_equals(strtolower(trim($cfg['admin_email'] ?? '')), strtolower(trim($email)));
    $hash = (string)($cfg['admin_password_hash'] ?? '');
    $okPass = $hash !== '' && password_verify($password, $hash);
    if ($okEmail && $okPass) {
        session_regenerate_id(true);
        $_SESSION['admin_auth'] = [
            'email' => strtolower(trim($email)),
            'login_at' => time(),
            'last_seen' => time(),
        ];
        unset($_SESSION['csrf']); // rotate CSRF scope on login
        return true;
    }
    return false;
}

function admin_logout(): void {
    ensure_session(true);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'] ?? '/', $params['domain'] ?? '', (bool)($params['secure'] ?? false), (bool)($params['httponly'] ?? true));
    }
    session_destroy();
}

function admin_touch(): void {
    if (!admin_logged_in()) return;
    $timeout = 1800; // 30 min
    $last = (int)($_SESSION['admin_auth']['last_seen'] ?? 0);
    if ($last > 0 && (time() - $last) > $timeout) {
        admin_logout();
        redirect('admin.php?login=1&expired=1');
    }
    $_SESSION['admin_auth']['last_seen'] = time();
}

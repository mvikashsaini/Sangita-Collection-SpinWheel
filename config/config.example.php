<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => 'sql.cc.cc',
        'port' => 3306,
        'name' => 'if0_sangitacollection',
        'user' => 'root',
        'pass' => 'eQNv',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'Sangita Collection',
        'base_url' => '',
        'timezone' => 'Asia/Kolkata',
        'session_name' => 'sangita_admin',
        'secure_cookies' => false,
        'admin_password_change_url' => '',
        'admin_email' => 'admin@gmail.com',
        // CHANGE BEFORE LAUNCH. This is a placeholder hash for a placeholder password.
        'admin_password_hash' => '$2y$12$mbPrVFhJiuCvltILrcbGOSoBVAZOUnQ3PTa',
        'rate_limit_dir' => __DIR__ . '/../storage/logs',
    ],
];

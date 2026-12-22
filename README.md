# Sangita Collection — Spin & Win V5 (implementation build)

PHP 8.1+, MySQL 8+/MariaDB ( InnoDB + utf8mb4 ), vanilla JS/CSS, no external runtime dependencies.

## Install

1. Copy `config/config.example.php` to `config/config.php` and fill DB credentials.
2. Generate a new password hash and set `admin_password_hash`: `php -r "echo password_hash('YOUR_NEW_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"`.
3. Import `database/schema.sql` into a fresh database.
4. Point your web root at this directory (or deploy the listed public files and keep `app/`, `config/`, `database/`, `storage/` private).
5. Ensure `storage/logs` is writable by PHP but not web-accessible.
6. Browse `/index.php`. Admin: `/admin.php`.

## Upgrade from V4

Take DB + file backups and test restore first. `database/migrations/upgrade-v4.sql` adds V5-compatible columns/tables non-destructively; apply only once after inspecting the actual V4 schema. Keep old coupons and settings.

## Public files

`index.php`, `spin.php`, `admin.php`, `coupon.php`, `coupon-check.php`, `export.php`, `public/assets/`.

Everything else should be denied direct web access (see `.htaccess` templates).

## Notes

- Winner is selected only on the server; JS animates to the returned prize.
- One coupon per browser/campaign and per voluntarily supplied mobile/campaign.
- Codes `SC-XXXX` use a 32-character alphabet; historical codes remain valid.
- Deadline stops new spins; issued coupon expiry is immutable.
- Admin changes affect new spins only; issued coupons keep a terms snapshot.
- Owner must configure real links, deadline, offers, stock, terms, retention and host settings before launch.

<?php
/**
 * Multi-Tenant Session Hardening, CSRF Protection, and RBAC Helpers (InfinityFree Compatible)
 */

declare(strict_types=1);

require_once __DIR__ . '/storage.php';

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (($_SERVER['SERVER_PORT'] ?? null) === '443') ||
        (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    );

    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

start_secure_session();

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || !is_string($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url_path(): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($scriptDir, '/');
}

function redirect_to(string $route): void
{
    $prefix = base_url_path();
    $clean = ltrim($route, '/');
    if (strpos($clean, 'login') === 0 && strpos($clean, 'login.php') !== 0) {
        $clean = str_replace('login', 'login.php', $clean);
    } elseif (strpos($clean, 'register') === 0 && strpos($clean, 'register.php') !== 0) {
        $clean = str_replace('register', 'register.php', $clean);
    } elseif ($clean === 'logout') {
        $clean = 'logout.php';
    } elseif (in_array($clean, ['pos', 'dashboard', 'products', 'users', 'transactions', 'settings'], true)) {
        $clean = 'index.php?page=' . $clean;
    }
    header('Location: ' . $prefix . '/' . $clean);
    exit;
}

function generate_shop_join_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'SHOP-' . $code;
}

function seed_starter_products(int $shopId): void
{
    $pdo = db();
    $sid = max(1, (int) $shopId);
    $tbl = "shop_{$sid}_products";
    $starter = json_starter_products_list();
    $stmt = $pdo->prepare(
        "INSERT INTO `{$tbl}` (sku, name, category, cost_price, selling_price, stock, low_stock_threshold)
         VALUES (:sku, :name, :cat, :cost, :sell, :stock, :thresh)"
    );
    foreach ($starter as $item) {
        $stmt->execute([
            ':sku'    => $item[0],
            ':name'   => $item[1],
            ':cat'    => $item[2],
            ':cost'   => $item[3],
            ':sell'   => $item[4],
            ':stock'  => $item[5],
            ':thresh' => $item[6],
        ]);
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['shop_id'])) {
        return null;
    }

    $user = store_find_user_with_shop_by_id((int) $_SESSION['user_id'], (int) $_SESSION['shop_id']);

    if (!$user || $user['status'] !== 'Active') {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        return null;
    }

    return $user;
}

function require_auth(): array
{
    $user = current_user();
    if ($user === null) {
        redirect_to('login.php');
    }
    return $user;
}

function login_as_guest(string $guestRole): array
{
    return store_login_guest($guestRole);
}

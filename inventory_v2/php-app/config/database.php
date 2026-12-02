<?php
/**
 * InfinityFree & Standard Apache PDO Connection Layer
 * Reads from config/config.php first, then falls back to .env or environment variables.
 * Uses shops_registry + auth_index routing tables and creates dedicated per-shop tables
 * (shop_<id>_users, shop_<id>_products, shop_<id>_transactions, shop_<id>_calendar_events)
 * so each registered owner's POS data is physically separated.
 */

declare(strict_types=1);

function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0) {
            continue;
        }
        $parts = explode('=', $trimmed, 2);
        if (count($parts) !== 2) {
            continue;
        }
        $key = trim($parts[0]);
        $val = trim($parts[1], " \t\n\r\0\x0B\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
        }
    }
}

load_env_file(__DIR__ . '/../.env');

function shop_table_prefix(int $shopId): string
{
    $sid = max(1, (int) $shopId);
    return "shop_{$sid}_";
}

function ensure_mysql_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $ddl = [
        "CREATE TABLE IF NOT EXISTS `shops_registry` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name` VARCHAR(140) NOT NULL,
          `join_code` VARCHAR(24) NOT NULL,
          `theme` VARCHAR(24) NOT NULL DEFAULT 'sage',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_shops_registry_join_code` (`join_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `auth_index` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `shop_id` INT UNSIGNED NOT NULL,
          `email` VARCHAR(190) NOT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_auth_index_email` (`email`),
          KEY `idx_auth_index_shop` (`shop_id`),
          CONSTRAINT `fk_auth_index_shop` FOREIGN KEY (`shop_id`) REFERENCES `shops_registry` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($ddl as $sql) {
        $pdo->exec($sql);
    }
}

/**
 * Auto-creates dedicated isolated MySQL tables for a specific registered shop.
 * Must be called outside an active PDO transaction because DDL triggers implicit commit in MySQL.
 */
function ensure_shop_tables(PDO $pdo, int $shopId): void
{
    $sid = max(1, (int) $shopId);
    $p = "shop_{$sid}_";

    $ddl = [
        "CREATE TABLE IF NOT EXISTS `{$p}users` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name` VARCHAR(120) NOT NULL,
          `email` VARCHAR(190) NOT NULL,
          `password_hash` VARCHAR(255) NOT NULL,
          `role` ENUM('Admin', 'Employee') NOT NULL DEFAULT 'Employee',
          `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_{$p}email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `{$p}products` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `sku` VARCHAR(64) NOT NULL,
          `name` VARCHAR(160) NOT NULL,
          `category` VARCHAR(80) NOT NULL,
          `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
          `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
          `stock` INT NOT NULL DEFAULT 0,
          `low_stock_threshold` INT NOT NULL DEFAULT 10,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_{$p}sku` (`sku`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `{$p}transactions` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `txn_code` VARCHAR(32) NOT NULL,
          `user_id` INT UNSIGNED NULL,
          `item_summary` VARCHAR(255) NOT NULL,
          `qty` INT NOT NULL DEFAULT 1,
          `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
          `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
          `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
          `created_at` DATE NOT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_{$p}txn_code` (`txn_code`),
          KEY `idx_{$p}txn_user` (`user_id`),
          CONSTRAINT `fk_{$p}txn_user` FOREIGN KEY (`user_id`) REFERENCES `{$p}users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `{$p}calendar_events` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `event_date` DATE NOT NULL,
          `description` VARCHAR(255) NOT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_{$p}calendar_date` (`event_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($ddl as $sql) {
        $pdo->exec($sql);
    }
}

/**
 * Permanently drops all dedicated isolated MySQL tables belonging to a shop.
 */
function drop_shop_tables(PDO $pdo, int $shopId): void
{
    $sid = max(1, (int) $shopId);
    $p = "shop_{$sid}_";
    $tables = [
        "{$p}calendar_events",
        "{$p}transactions",
        "{$p}products",
        "{$p}users",
    ];
    foreach ($tables as $tbl) {
        $pdo->exec("DROP TABLE IF EXISTS `{$tbl}`");
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configPath = __DIR__ . '/config.php';
    $cfg = is_file($configPath) ? require $configPath : [];

    $host    = $cfg['host'] ?? (getenv('DB_HOST') ?: '127.0.0.1');
    $port    = $cfg['port'] ?? (getenv('DB_PORT') ?: '3306');
    $dbname  = $cfg['name'] ?? (getenv('DB_NAME') ?: 'cloudspace_pos');
    $user    = $cfg['user'] ?? (getenv('DB_USER') ?: 'root');
    $pass    = $cfg['pass'] ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
    $charset = $cfg['charset'] ?? 'utf8mb4';

    $safeDb = preg_replace('/[^A-Za-z0-9_]/', '', (string) $dbname) ?: 'cloudspace_pos';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    // Step 1: Attempt to auto-create the database on local MySQL/Apache stacks (gracefully skipped on restricted hosts like InfinityFree)
    try {
        $serverPdo = new PDO("mysql:host={$host};port={$port};charset={$charset}", $user, (string) $pass, $options);
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $ignored) {
        // Shared hosts (e.g. InfinityFree) pre-create the DB and restrict server-level DSNs without dbname.
    }

    // Step 2: Connect directly to the target database and auto-initialize routing tables
    $dsn = "mysql:host={$host};port={$port};dbname={$safeDb};charset={$charset}";
    try {
        $pdo = new PDO($dsn, $user, (string) $pass, $options);
        ensure_mysql_schema($pdo);
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Database connection unavailable. Check config/config.php credentials.');
    }

    return $pdo;
}

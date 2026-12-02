<?php
/**
 * Isolated Per-Owner Storage Engine
 * - JSON Mode (Default for Apache / InfinityFree): data/registry.json routes auth, while each shop
 *   stores its own users, products, transactions, and calendar events in data/shops/shop_<id>.json.
 * - MySQL Mode (Optional when config/config.php sets 'driver' => 'mysql'): shops_registry + auth_index
 *   route auth, while each registered shop owns dedicated tables shop_<id>_users, shop_<id>_products,
 *   shop_<id>_transactions, and shop_<id>_calendar_events.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

function storage_driver(): string
{
    $configPath = __DIR__ . '/../config/config.php';
    if (is_file($configPath)) {
        $cfg = require $configPath;
        if (is_array($cfg) && ($cfg['driver'] ?? '') === 'mysql') {
            return 'mysql';
        }
    }
    return 'json';
}

function json_data_dir(): string
{
    return __DIR__ . '/../data';
}

function json_shops_dir(): string
{
    return json_data_dir() . '/shops';
}

function json_registry_path(): string
{
    return json_data_dir() . '/registry.json';
}

function json_legacy_store_path(): string
{
    return json_data_dir() . '/store.json';
}

function json_shop_path(int $shopId): string
{
    $sid = max(1, (int) $shopId);
    return json_shops_dir() . "/shop_{$sid}.json";
}

function json_ensure_dirs(): void
{
    $dataDir = json_data_dir();
    $shopsDir = json_shops_dir();
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0755, true);
    }
    if (!is_dir($shopsDir)) {
        @mkdir($shopsDir, 0755, true);
    }
    foreach ([$dataDir, $shopsDir] as $dir) {
        $htaccessPath = $dir . '/.htaccess';
        if (!is_file($htaccessPath)) {
            @file_put_contents($htaccessPath, "Order allow,deny\nDeny from all\n");
        }
    }
}

function json_default_registry(): array
{
    return [
        'meta' => [
            'next_shop_id' => 1,
            'next_user_id' => 1,
        ],
        'shops' => [],
        'email_routes' => [],
    ];
}

function json_default_shop_data(int $shopId): array
{
    return [
        'shop_id' => max(1, (int) $shopId),
        'meta' => [
            'next_product_id' => 1,
            'next_txn_id' => 1,
        ],
        'users' => [],
        'products' => [],
        'transactions' => [],
        'calendar_events' => [],
    ];
}

function json_migrate_legacy_store_if_needed(): void
{
    json_ensure_dirs();
    $regPath = json_registry_path();
    $legacyPath = json_legacy_store_path();
    if (is_file($regPath) || !is_file($legacyPath)) {
        return;
    }

    $raw = @file_get_contents($legacyPath);
    $legacy = json_decode((string) $raw, true);
    if (!is_array($legacy) || !isset($legacy['shops'])) {
        return;
    }

    $reg = [
        'meta' => [
            'next_shop_id' => (int) ($legacy['meta']['next_shop_id'] ?? 1),
            'next_user_id' => (int) ($legacy['meta']['next_user_id'] ?? 1),
        ],
        'shops' => $legacy['shops'] ?? [],
        'email_routes' => [],
    ];

    foreach ($reg['shops'] as $s) {
        $sid = (int) ($s['id'] ?? 0);
        if ($sid <= 0) {
            continue;
        }
        $shopData = json_default_shop_data($sid);
        $maxProdId = 0;
        $maxTxnId = 0;
        foreach (($legacy['users'] ?? []) as $u) {
            if ((int) ($u['shop_id'] ?? 0) === $sid) {
                $shopData['users'][] = $u;
                $emailKey = mb_strtolower(trim((string) ($u['email'] ?? '')));
                if ($emailKey !== '') {
                    $reg['email_routes'][$emailKey] = ['shop_id' => $sid, 'user_id' => (int) $u['id']];
                }
            }
        }
        foreach (($legacy['products'] ?? []) as $p) {
            if ((int) ($p['shop_id'] ?? 0) === $sid) {
                $shopData['products'][] = $p;
                $maxProdId = max($maxProdId, (int) ($p['id'] ?? 0));
            }
        }
        foreach (($legacy['transactions'] ?? []) as $t) {
            if ((int) ($t['shop_id'] ?? 0) === $sid) {
                $shopData['transactions'][] = $t;
                $maxTxnId = max($maxTxnId, (int) ($t['seq'] ?? 0));
            }
        }
        $shopData['meta']['next_product_id'] = $maxProdId + 1;
        $shopData['meta']['next_txn_id'] = $maxTxnId + 1;
        @file_put_contents(json_shop_path($sid), json_encode($shopData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    @file_put_contents($regPath, json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function json_read_registry(): array
{
    json_migrate_legacy_store_if_needed();
    json_ensure_dirs();
    $path = json_registry_path();
    if (!is_file($path)) {
        $initial = json_default_registry();
        @file_put_contents($path, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $initial;
    }

    $fp = fopen($path, 'rb');
    if ($fp === false) {
        return json_default_registry();
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded) || !isset($decoded['shops'], $decoded['email_routes'])) {
        return json_default_registry();
    }
    return $decoded;
}

function json_mutate_registry(callable $mutator)
{
    json_migrate_legacy_store_if_needed();
    json_ensure_dirs();
    $path = json_registry_path();
    $fp = fopen($path, 'c+b');
    if ($fp === false) {
        throw new RuntimeException('Unable to open shop registry file.');
    }

    try {
        if (!flock($fp, LOCK_EX)) {
            throw new RuntimeException('Unable to lock shop registry file.');
        }
        $raw = stream_get_contents($fp);
        $reg = json_decode((string) $raw, true);
        if (!is_array($reg) || !isset($reg['shops'], $reg['email_routes'])) {
            $reg = json_default_registry();
        }

        $result = $mutator($reg);

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, (string) json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        fflush($fp);
        return $result;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function json_read_shop(int $shopId): array
{
    json_ensure_dirs();
    $path = json_shop_path($shopId);
    if (!is_file($path)) {
        return json_default_shop_data($shopId);
    }

    $fp = fopen($path, 'rb');
    if ($fp === false) {
        return json_default_shop_data($shopId);
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded) || !isset($decoded['users'], $decoded['products'], $decoded['transactions'])) {
        return json_default_shop_data($shopId);
    }
    return $decoded;
}

function json_mutate_shop(int $shopId, callable $mutator)
{
    json_ensure_dirs();
    $path = json_shop_path($shopId);
    $fp = fopen($path, 'c+b');
    if ($fp === false) {
        throw new RuntimeException('Unable to open isolated shop storage file.');
    }

    try {
        if (!flock($fp, LOCK_EX)) {
            throw new RuntimeException('Unable to lock isolated shop storage file.');
        }
        $raw = stream_get_contents($fp);
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || !isset($data['users'], $data['products'], $data['transactions'])) {
            $data = json_default_shop_data($shopId);
        }

        $result = $mutator($data);

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        fflush($fp);
        return $result;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function json_starter_products_list(): array
{
    return [
        ['PROD-1001', 'Wireless Mechanical Keyboard', 'Electronics', 50.00, 89.99, 42, 10],
        ['PROD-1002', 'Ergonomic Wireless Mouse', 'Electronics', 20.00, 45.00, 5, 10],
        ['PROD-1003', 'USB-C Charging Cable (2m)', 'Accessories', 5.00, 12.50, 15, 5],
        ['PROD-1004', 'Sage Cold Brew Tumbler', 'Beverages', 12.00, 24.00, 28, 8],
    ];
}

function json_seed_products_into_shop(array &$shopData, int $shopId): void
{
    foreach (json_starter_products_list() as $item) {
        $id = (int) ($shopData['meta']['next_product_id'] ?? 1);
        $shopData['meta']['next_product_id'] = $id + 1;
        $shopData['products'][] = [
            'id' => $id,
            'shop_id' => $shopId,
            'sku' => $item[0],
            'name' => $item[1],
            'category' => $item[2],
            'cost_price' => $item[3],
            'selling_price' => $item[4],
            'stock' => $item[5],
            'low_stock_threshold' => $item[6],
        ];
    }
}

function store_valid_theme(string $theme): string
{
    $clean = strtolower(trim($theme));
    return in_array($clean, ['sage', 'emerald', 'olive', 'slate'], true) ? $clean : 'sage';
}

function store_find_user_with_shop_by_id(int $userId, int $shopId = 0): ?array
{
    if ($shopId <= 0) {
        return null;
    }

    if (storage_driver() === 'mysql') {
        $pdo = db();
        $shopStmt = $pdo->prepare('SELECT id, name, join_code, theme FROM shops_registry WHERE id = :sid LIMIT 1');
        $shopStmt->execute([':sid' => $shopId]);
        $shop = $shopStmt->fetch();
        if (!$shop) {
            return null;
        }
        $sid = max(1, (int) $shop['id']);
        ensure_shop_tables($pdo, $sid);
        $p = shop_table_prefix($sid);

        $userStmt = $pdo->prepare("SELECT id, name, email, role, status, created_at, updated_at FROM `{$p}users` WHERE id = :id LIMIT 1");
        $userStmt->execute([':id' => $userId]);
        $row = $userStmt->fetch();
        if (!$row) {
            return null;
        }
        $row['shop_id'] = $sid;
        $row['shop_name'] = $shop['name'];
        $row['shop_join_code'] = $shop['join_code'];
        $row['shop_theme'] = store_valid_theme((string) ($shop['theme'] ?? 'sage'));
        $row['storage_key'] = "shop_{$sid}_*";
        return $row;
    }

    $reg = json_read_registry();
    $shop = null;
    foreach ($reg['shops'] as $s) {
        if ((int) $s['id'] === $shopId) {
            $shop = $s;
            break;
        }
    }
    if (!$shop) {
        return null;
    }

    $shopData = json_read_shop($shopId);
    foreach ($shopData['users'] as $u) {
        if ((int) $u['id'] === $userId) {
            $u['shop_id'] = $shopId;
            $u['shop_name'] = $shop['name'];
            $u['shop_join_code'] = $shop['join_code'];
            $u['shop_theme'] = store_valid_theme((string) ($shop['theme'] ?? 'sage'));
            $u['storage_key'] = "shop_{$shopId}.json";
            return $u;
        }
    }
    return null;
}

function store_find_user_by_email(string $email): ?array
{
    $normalized = mb_strtolower(trim($email));
    if ($normalized === '') {
        return null;
    }

    if (storage_driver() === 'mysql') {
        $pdo = db();
        $idxStmt = $pdo->prepare('SELECT shop_id FROM auth_index WHERE email = :email LIMIT 1');
        $idxStmt->execute([':email' => $normalized]);
        $idxRow = $idxStmt->fetch();
        if (!$idxRow) {
            return null;
        }
        $sid = max(1, (int) $idxRow['shop_id']);
        ensure_shop_tables($pdo, $sid);
        $p = shop_table_prefix($sid);

        $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role, status FROM `{$p}users` WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $normalized]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['shop_id'] = $sid;
        return $row;
    }

    $reg = json_read_registry();
    $route = $reg['email_routes'][$normalized] ?? null;
    if (!is_array($route) || empty($route['shop_id'])) {
        return null;
    }
    $sid = (int) $route['shop_id'];
    $shopData = json_read_shop($sid);
    foreach ($shopData['users'] as $u) {
        if (mb_strtolower((string) $u['email']) === $normalized) {
            $u['shop_id'] = $sid;
            return $u;
        }
    }
    return null;
}

function store_register_account(string $mode, string $shopName, string $joinCode, string $name, string $email, string $passwordHash, string $theme = 'sage'): void
{
    $normalizedEmail = mb_strtolower(trim($email));
    $cleanJoinCode = strtoupper(trim($joinCode));
    $chosenTheme = store_valid_theme($theme);

    if (storage_driver() === 'mysql') {
        $pdo = db();
        $check = $pdo->prepare('SELECT id FROM auth_index WHERE email = :email LIMIT 1');
        $check->execute([':email' => $normalizedEmail]);
        if ($check->fetch()) {
            throw new RuntimeException('Email already registered.');
        }

        $createdNewShop = false;
        $shopId = 0;

        if ($mode === 'owner') {
            $newCode = generate_shop_join_code();
            $shopStmt = $pdo->prepare('INSERT INTO shops_registry (name, join_code, theme) VALUES (:name, :code, :theme)');
            $shopStmt->execute([':name' => $shopName, ':code' => $newCode, ':theme' => $chosenTheme]);
            $shopId = (int) $pdo->lastInsertId();
            $createdNewShop = true;
            ensure_shop_tables($pdo, $shopId);
            $role = 'Admin';
        } else {
            $shopStmt = $pdo->prepare('SELECT id FROM shops_registry WHERE join_code = :code LIMIT 1');
            $shopStmt->execute([':code' => $cleanJoinCode]);
            $shopRow = $shopStmt->fetch();
            if (!$shopRow) {
                throw new RuntimeException('Invalid shop join code.');
            }
            $shopId = (int) $shopRow['id'];
            ensure_shop_tables($pdo, $shopId);
            $role = 'Employee';
        }

        $p = shop_table_prefix($shopId);
        $pdo->beginTransaction();
        try {
            $userStmt = $pdo->prepare(
                "INSERT INTO `{$p}users` (name, email, password_hash, role, status)
                 VALUES (:name, :email, :hash, :role, :status)"
            );
            $userStmt->execute([
                ':name'   => $name,
                ':email'  => $normalizedEmail,
                ':hash'   => $passwordHash,
                ':role'   => $role,
                ':status' => 'Active',
            ]);

            $idxStmt = $pdo->prepare('INSERT INTO auth_index (shop_id, email) VALUES (:sid, :email)');
            $idxStmt->execute([':sid' => $shopId, ':email' => $normalizedEmail]);

            if ($mode === 'owner') {
                seed_starter_products($shopId);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($createdNewShop && $shopId > 0) {
                $delStmt = $pdo->prepare('DELETE FROM shops_registry WHERE id = :sid');
                $delStmt->execute([':sid' => $shopId]);
                drop_shop_tables($pdo, $shopId);
            }
            throw $ex;
        }
        return;
    }

    json_mutate_registry(function (array &$reg) use ($mode, $shopName, $cleanJoinCode, $name, $normalizedEmail, $passwordHash, $chosenTheme) {
        if (isset($reg['email_routes'][$normalizedEmail])) {
            throw new RuntimeException('Email already registered.');
        }

        if ($mode === 'owner') {
            $shopId = (int) ($reg['meta']['next_shop_id'] ?? 1);
            $reg['meta']['next_shop_id'] = $shopId + 1;
            $newJoinCode = generate_shop_join_code();
            $reg['shops'][] = [
                'id' => $shopId,
                'name' => $shopName,
                'join_code' => $newJoinCode,
                'theme' => $chosenTheme,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            $role = 'Admin';
        } else {
            $shopId = null;
            foreach ($reg['shops'] as $s) {
                if (strtoupper((string) $s['join_code']) === $cleanJoinCode) {
                    $shopId = (int) $s['id'];
                    break;
                }
            }
            if ($shopId === null) {
                throw new RuntimeException('Invalid shop join code.');
            }
            $role = 'Employee';
        }

        $userId = (int) ($reg['meta']['next_user_id'] ?? 1);
        $reg['meta']['next_user_id'] = $userId + 1;
        $now = date('Y-m-d H:i:s');

        json_mutate_shop($shopId, function (array &$shopData) use ($mode, $shopId, $userId, $name, $normalizedEmail, $passwordHash, $role, $now) {
            if ($mode === 'owner' && count($shopData['products']) === 0) {
                json_seed_products_into_shop($shopData, $shopId);
            }
            $shopData['users'][] = [
                'id' => $userId,
                'shop_id' => $shopId,
                'name' => $name,
                'email' => $normalizedEmail,
                'password_hash' => $passwordHash,
                'role' => $role,
                'status' => 'Active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        });

        $reg['email_routes'][$normalizedEmail] = [
            'shop_id' => $shopId,
            'user_id' => $userId,
        ];
    });
}

function store_login_guest(string $guestRole): array
{
    $isOwner = ($guestRole === 'owner');
    if (storage_driver() === 'mysql') {
        $pdo = db();
        $shopStmt = $pdo->prepare('SELECT id FROM shops_registry WHERE name = :name LIMIT 1');
        $shopStmt->execute([':name' => 'Demo Local Mart']);
        $shopRow = $shopStmt->fetch();

        $isNewDemoShop = false;
        if (!$shopRow) {
            $insShop = $pdo->prepare('INSERT INTO shops_registry (name, join_code, theme) VALUES (:name, :code, :theme)');
            $insShop->execute([':name' => 'Demo Local Mart', ':code' => generate_shop_join_code(), ':theme' => 'sage']);
            $shopId = (int) $pdo->lastInsertId();
            $isNewDemoShop = true;
        } else {
            $shopId = (int) $shopRow['id'];
        }

        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);

        $pdo->beginTransaction();
        try {
            if ($isNewDemoShop) {
                seed_starter_products($shopId);
            } else {
                $countStmt = $pdo->query("SELECT COUNT(*) FROM `{$p}products`");
                if ((int) $countStmt->fetchColumn() === 0) {
                    seed_starter_products($shopId);
                }
            }

            $guestSpecs = [
                ['email' => 'guest.owner@demo.local', 'role' => 'Admin', 'name' => 'Guest Owner'],
                ['email' => 'guest.staff@demo.local', 'role' => 'Employee', 'name' => 'Guest Employee'],
            ];
            $guestIds = [];

            foreach ($guestSpecs as $spec) {
                $userStmt = $pdo->prepare("SELECT id, role FROM `{$p}users` WHERE email = :email LIMIT 1");
                $userStmt->execute([':email' => $spec['email']]);
                $userRow = $userStmt->fetch();

                if (!$userRow) {
                    $insUser = $pdo->prepare(
                        "INSERT INTO `{$p}users` (name, email, password_hash, role, status)
                         VALUES (:name, :email, :hash, :role, :status)"
                    );
                    $insUser->execute([
                        ':name'   => $spec['name'],
                        ':email'  => $spec['email'],
                        ':hash'   => '!',
                        ':role'   => $spec['role'],
                        ':status' => 'Active',
                    ]);
                    $gId = (int) $pdo->lastInsertId();

                    $idxStmt = $pdo->prepare('INSERT IGNORE INTO auth_index (shop_id, email) VALUES (:sid, :email)');
                    $idxStmt->execute([':sid' => $shopId, ':email' => $spec['email']]);
                    $guestIds[$spec['email']] = ['id' => $gId, 'role' => $spec['role']];
                } else {
                    $guestIds[$spec['email']] = ['id' => (int) $userRow['id'], 'role' => (string) $userRow['role']];
                }
            }

            $txnCountStmt = $pdo->query("SELECT COUNT(*) FROM `{$p}transactions`");
            if ((int) $txnCountStmt->fetchColumn() === 0) {
                $today = date('Y-m-d');
                $ownerUid = $guestIds['guest.owner@demo.local']['id'];
                $staffUid = $guestIds['guest.staff@demo.local']['id'];
                $seedIns = $pdo->prepare(
                    "INSERT INTO `{$p}transactions` (txn_code, user_id, item_summary, qty, cost_price, selling_price, amount_paid, created_at)
                     VALUES (:code, :uid, :item, :qty, :cost, :sell, :paid, :dt)"
                );
                $seedIns->execute([
                    ':code' => 'TXN-DEMO01',
                    ':uid'  => $staffUid,
                    ':item' => 'Wireless Mechanical Keyboard',
                    ':qty'  => 2,
                    ':cost' => 50.00,
                    ':sell' => 89.99,
                    ':paid' => 179.98,
                    ':dt'   => $today,
                ]);
                $seedIns->execute([
                    ':code' => 'TXN-DEMO02',
                    ':uid'  => $staffUid,
                    ':item' => 'Sage Cold Brew Tumbler',
                    ':qty'  => 3,
                    ':cost' => 12.00,
                    ':sell' => 24.00,
                    ':paid' => 72.00,
                    ':dt'   => $today,
                ]);
                $seedIns->execute([
                    ':code' => 'TXN-DEMO03',
                    ':uid'  => $ownerUid,
                    ':item' => 'Ergonomic Wireless Mouse',
                    ':qty'  => 2,
                    ':cost' => 20.00,
                    ':sell' => 45.00,
                    ':paid' => 90.00,
                    ':dt'   => $today,
                ]);
            }

            $targetEmail = $isOwner ? 'guest.owner@demo.local' : 'guest.staff@demo.local';
            $userId = $guestIds[$targetEmail]['id'];
            $role = $guestIds[$targetEmail]['role'];

            $pdo->commit();
            return ['id' => $userId, 'shop_id' => $shopId, 'role' => $role];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    return json_mutate_registry(function (array &$reg) use ($isOwner): array {
        $shopId = null;
        foreach ($reg['shops'] as $s) {
            if ($s['name'] === 'Demo Local Mart') {
                $shopId = (int) $s['id'];
                break;
            }
        }
        if ($shopId === null) {
            $shopId = (int) ($reg['meta']['next_shop_id'] ?? 1);
            $reg['meta']['next_shop_id'] = $shopId + 1;
            $reg['shops'][] = [
                'id' => $shopId,
                'name' => 'Demo Local Mart',
                'join_code' => generate_shop_join_code(),
                'theme' => 'sage',
                'created_at' => date('Y-m-d H:i:s'),
            ];
        }

        $guestIds = json_mutate_shop($shopId, function (array &$shopData) use (&$reg, $shopId): array {
            if (count($shopData['products']) === 0) {
                json_seed_products_into_shop($shopData, $shopId);
            }
            $specs = [
                ['email' => 'guest.owner@demo.local', 'role' => 'Admin', 'name' => 'Guest Owner'],
                ['email' => 'guest.staff@demo.local', 'role' => 'Employee', 'name' => 'Guest Employee'],
            ];
            $resolved = [];
            foreach ($specs as $spec) {
                $foundId = null;
                $foundRole = $spec['role'];
                foreach ($shopData['users'] as $u) {
                    if (mb_strtolower((string) $u['email']) === $spec['email']) {
                        $foundId = (int) $u['id'];
                        $foundRole = (string) $u['role'];
                        break;
                    }
                }
                if ($foundId === null) {
                    $foundId = (int) ($reg['meta']['next_user_id'] ?? 1);
                    $reg['meta']['next_user_id'] = $foundId + 1;
                    $now = date('Y-m-d H:i:s');
                    $shopData['users'][] = [
                        'id' => $foundId,
                        'shop_id' => $shopId,
                        'name' => $spec['name'],
                        'email' => $spec['email'],
                        'password_hash' => '!',
                        'role' => $spec['role'],
                        'status' => 'Active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                $resolved[$spec['email']] = ['id' => $foundId, 'role' => $foundRole];
            }

            if (count($shopData['transactions']) === 0) {
                $today = date('Y-m-d');
                $nowTime = date('H:i:s');
                $ownerUid = $resolved['guest.owner@demo.local']['id'];
                $staffUid = $resolved['guest.staff@demo.local']['id'];
                $seedTxns = [
                    ['id' => 'TXN-DEMO01', 'user_id' => $staffUid, 'item' => 'Wireless Mechanical Keyboard', 'qty' => 2, 'cost_price' => 50.00, 'selling_price' => 89.99, 'amount_paid' => 179.98],
                    ['id' => 'TXN-DEMO02', 'user_id' => $staffUid, 'item' => 'Sage Cold Brew Tumbler', 'qty' => 3, 'cost_price' => 12.00, 'selling_price' => 24.00, 'amount_paid' => 72.00],
                    ['id' => 'TXN-DEMO03', 'user_id' => $ownerUid, 'item' => 'Ergonomic Wireless Mouse', 'qty' => 2, 'cost_price' => 20.00, 'selling_price' => 45.00, 'amount_paid' => 90.00],
                ];
                foreach ($seedTxns as $st) {
                    $seq = (int) ($shopData['meta']['next_txn_id'] ?? 1);
                    $shopData['meta']['next_txn_id'] = $seq + 1;
                    $shopData['transactions'][] = [
                        'seq' => $seq,
                        'shop_id' => $shopId,
                        'id' => $st['id'],
                        'user_id' => $st['user_id'],
                        'item' => $st['item'],
                        'qty' => $st['qty'],
                        'cost_price' => $st['cost_price'],
                        'selling_price' => $st['selling_price'],
                        'amount_paid' => $st['amount_paid'],
                        'created_at' => $today,
                        'created_time' => $nowTime,
                    ];
                }
            }

            return $resolved;
        });

        foreach ($guestIds as $gEmail => $gInfo) {
            $reg['email_routes'][$gEmail] = [
                'shop_id' => $shopId,
                'user_id' => $gInfo['id'],
            ];
        }

        $targetEmail = $isOwner ? 'guest.owner@demo.local' : 'guest.staff@demo.local';
        return ['id' => $guestIds[$targetEmail]['id'], 'shop_id' => $shopId, 'role' => $guestIds[$targetEmail]['role']];
    });
}

function store_get_workspace(int $shopId, bool $isAdmin): array
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);

        $products = $pdo->query("SELECT sku, name, category, cost_price, selling_price, stock, low_stock_threshold FROM `{$p}products` ORDER BY id ASC")->fetchAll();
        $transactions = $pdo->query(
            "SELECT t.txn_code AS id, t.user_id, COALESCE(u.name, 'Store Counter') AS cashier_name, t.item_summary AS item, t.qty, t.cost_price, t.selling_price, t.amount_paid, t.created_at
             FROM `{$p}transactions` t
             LEFT JOIN `{$p}users` u ON u.id = t.user_id
             ORDER BY t.id DESC"
        )->fetchAll();

        $users = [];
        if ($isAdmin) {
            $users = $pdo->query("SELECT id, name, email, role, status, DATE(created_at) AS created_at FROM `{$p}users` ORDER BY id ASC")->fetchAll();
        }
        return ['products' => $products, 'transactions' => $transactions, 'users' => $users];
    }

    $shopData = json_read_shop($shopId);
    $products = array_values($shopData['products']);
    $nameByUserId = [];
    foreach ($shopData['users'] as $u) {
        $nameByUserId[(int) $u['id']] = (string) $u['name'];
    }
    $transactions = [];
    foreach ($shopData['transactions'] as $t) {
        $uid = (int) ($t['user_id'] ?? 0);
        $t['user_id'] = $uid;
        $t['cashier_name'] = $nameByUserId[$uid] ?? 'Store Counter';
        $transactions[] = $t;
    }
    usort($transactions, static fn($a, $b) => ((int) ($b['seq'] ?? 0)) <=> ((int) ($a['seq'] ?? 0)));

    $users = [];
    if ($isAdmin) {
        foreach ($shopData['users'] as $u) {
            $users[] = [
                'id' => (int) $u['id'],
                'name' => $u['name'],
                'email' => $u['email'],
                'role' => $u['role'],
                'status' => $u['status'],
                'created_at' => substr((string) ($u['created_at'] ?? date('Y-m-d')), 0, 10),
            ];
        }
    }

    return ['products' => $products, 'transactions' => $transactions, 'users' => $users];
}

function store_checkout(int $shopId, int $userId, array $items, float $amountPaid): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $pdo->beginTransaction();
        try {
            $today = date('Y-m-d');
            $remainingPayment = max(0.0, $amountPaid);

            foreach ($items as $item) {
                $sku = (string) ($item['sku'] ?? '');
                $qty = max(1, (int) ($item['qty'] ?? 1));

                $stmt = $pdo->prepare("SELECT id, name, cost_price, selling_price, stock FROM `{$p}products` WHERE sku = :sku FOR UPDATE");
                $stmt->execute([':sku' => $sku]);
                $prod = $stmt->fetch();
                if (!$prod) {
                    throw new RuntimeException("Product {$sku} not found.");
                }
                if ((int) $prod['stock'] < $qty) {
                    throw new RuntimeException("Insufficient stock for {$prod['name']}.");
                }

                $upd = $pdo->prepare("UPDATE `{$p}products` SET stock = stock - :qty WHERE id = :id");
                $upd->execute([':qty' => $qty, ':id' => $prod['id']]);

                $lineTotal = $qty * (float) $prod['selling_price'];
                $linePaid = min($remainingPayment, $lineTotal);
                $remainingPayment -= $linePaid;

                $txnCode = 'TXN-' . strtoupper(bin2hex(random_bytes(3)));
                $ins = $pdo->prepare(
                    "INSERT INTO `{$p}transactions` (txn_code, user_id, item_summary, qty, cost_price, selling_price, amount_paid, created_at)
                     VALUES (:code, :uid, :item, :qty, :cost, :sell, :paid, :dt)"
                );
                $ins->execute([
                    ':code' => $txnCode,
                    ':uid'  => $userId,
                    ':item' => $prod['name'],
                    ':qty'  => $qty,
                    ':cost' => $prod['cost_price'],
                    ':sell' => $prod['selling_price'],
                    ':paid' => $linePaid,
                    ':dt'   => $today,
                ]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
        return;
    }

    json_mutate_shop($shopId, function (array &$shopData) use ($shopId, $userId, $items, $amountPaid) {
        $today = date('Y-m-d');
        $remainingPayment = max(0.0, $amountPaid);

        foreach ($items as $item) {
            $sku = (string) ($item['sku'] ?? '');
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $prodIdx = null;
            foreach ($shopData['products'] as $idx => $p) {
                if ($p['sku'] === $sku) {
                    $prodIdx = $idx;
                    break;
                }
            }
            if ($prodIdx === null) {
                throw new RuntimeException("Product {$sku} not found.");
            }
            if ((int) $shopData['products'][$prodIdx]['stock'] < $qty) {
                throw new RuntimeException("Insufficient stock for {$shopData['products'][$prodIdx]['name']}.");
            }

            $shopData['products'][$prodIdx]['stock'] = (int) $shopData['products'][$prodIdx]['stock'] - $qty;
            $prod = $shopData['products'][$prodIdx];

            $lineTotal = $qty * (float) $prod['selling_price'];
            $linePaid = min($remainingPayment, $lineTotal);
            $remainingPayment -= $linePaid;

            $seq = (int) ($shopData['meta']['next_txn_id'] ?? 1);
            $shopData['meta']['next_txn_id'] = $seq + 1;
            $txnCode = 'TXN-' . strtoupper(bin2hex(random_bytes(3)));

            $shopData['transactions'][] = [
                'seq' => $seq,
                'shop_id' => $shopId,
                'id' => $txnCode,
                'user_id' => $userId,
                'item' => $prod['name'],
                'qty' => $qty,
                'cost_price' => (float) $prod['cost_price'],
                'selling_price' => (float) $prod['selling_price'],
                'amount_paid' => $linePaid,
                'created_at' => $today,
                'created_time' => date('H:i:s'),
            ];
        }
    });
}

function store_mark_paid(int $shopId, string $txnCode): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $stmt = $pdo->prepare("UPDATE `{$p}transactions` SET amount_paid = qty * selling_price WHERE txn_code = :code");
        $stmt->execute([':code' => $txnCode]);
        return;
    }

    json_mutate_shop($shopId, function (array &$shopData) use ($txnCode) {
        foreach ($shopData['transactions'] as &$t) {
            if ($t['id'] === $txnCode) {
                $t['amount_paid'] = (int) $t['qty'] * (float) $t['selling_price'];
                break;
            }
        }
    });
}

function store_regenerate_join_code(int $shopId): string
{
    $newCode = generate_shop_join_code();
    if (storage_driver() === 'mysql') {
        $stmt = db()->prepare('UPDATE shops_registry SET join_code = :code WHERE id = :sid');
        $stmt->execute([':code' => $newCode, ':sid' => $shopId]);
        return $newCode;
    }

    json_mutate_registry(function (array &$reg) use ($shopId, $newCode) {
        foreach ($reg['shops'] as &$s) {
            if ((int) $s['id'] === $shopId) {
                $s['join_code'] = $newCode;
                break;
            }
        }
    });
    return $newCode;
}

function store_update_shop_theme(int $shopId, string $theme): string
{
    $chosen = store_valid_theme($theme);
    if (storage_driver() === 'mysql') {
        $stmt = db()->prepare('UPDATE shops_registry SET theme = :theme WHERE id = :sid');
        $stmt->execute([':theme' => $chosen, ':sid' => $shopId]);
        return $chosen;
    }

    json_mutate_registry(function (array &$reg) use ($shopId, $chosen) {
        foreach ($reg['shops'] as &$s) {
            if ((int) $s['id'] === $shopId) {
                $s['theme'] = $chosen;
                break;
            }
        }
    });
    return $chosen;
}

function store_add_product(int $shopId, array $input): void
{
    $sku = trim((string) ($input['sku'] ?? ''));
    $name = trim((string) ($input['name'] ?? ''));
    $category = trim((string) ($input['category'] ?? 'General'));
    $cost = (float) ($input['cost_price'] ?? 0);
    $sell = (float) ($input['selling_price'] ?? 0);
    $stock = max(0, (int) ($input['stock'] ?? 0));
    $thresh = max(0, (int) ($input['low_stock_threshold'] ?? 10));

    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $stmt = $pdo->prepare(
            "INSERT INTO `{$p}products` (sku, name, category, cost_price, selling_price, stock, low_stock_threshold)
             VALUES (:sku, :name, :cat, :cost, :sell, :stock, :thresh)"
        );
        $stmt->execute([
            ':sku'    => $sku,
            ':name'   => $name,
            ':cat'    => $category,
            ':cost'   => $cost,
            ':sell'   => $sell,
            ':stock'  => $stock,
            ':thresh' => $thresh,
        ]);
        return;
    }

    json_mutate_shop($shopId, function (array &$shopData) use ($shopId, $sku, $name, $category, $cost, $sell, $stock, $thresh) {
        foreach ($shopData['products'] as $p) {
            if (strcasecmp((string) $p['sku'], $sku) === 0) {
                throw new RuntimeException('SKU already exists.');
            }
        }
        $id = (int) ($shopData['meta']['next_product_id'] ?? 1);
        $shopData['meta']['next_product_id'] = $id + 1;
        $shopData['products'][] = [
            'id' => $id,
            'shop_id' => $shopId,
            'sku' => $sku,
            'name' => $name,
            'category' => $category,
            'cost_price' => $cost,
            'selling_price' => $sell,
            'stock' => $stock,
            'low_stock_threshold' => $thresh,
        ];
    });
}

function store_update_product(int $shopId, array $input): void
{
    $sku = trim((string) ($input['sku'] ?? ''));
    $name = trim((string) ($input['name'] ?? ''));
    $cost = (float) ($input['cost_price'] ?? 0);
    $sell = (float) ($input['selling_price'] ?? 0);

    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $stmt = $pdo->prepare("UPDATE `{$p}products` SET name = :name, cost_price = :cost, selling_price = :sell WHERE sku = :sku");
        $stmt->execute([':name' => $name, ':cost' => $cost, ':sell' => $sell, ':sku' => $sku]);
        return;
    }

    json_mutate_shop($shopId, function (array &$shopData) use ($sku, $name, $cost, $sell, $input) {
        foreach ($shopData['products'] as &$p) {
            if ($p['sku'] === $sku) {
                $p['name'] = $name;
                $p['cost_price'] = $cost;
                $p['selling_price'] = $sell;
                if (isset($input['stock'])) {
                    $p['stock'] = max(0, (int) $input['stock']);
                }
                if (isset($input['low_stock_threshold'])) {
                    $p['low_stock_threshold'] = max(0, (int) $input['low_stock_threshold']);
                }
                break;
            }
        }
    });
}

function store_delete_product(int $shopId, string $sku): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $stmt = $pdo->prepare("DELETE FROM `{$p}products` WHERE sku = :sku");
        $stmt->execute([':sku' => $sku]);
        return;
    }

    json_mutate_shop($shopId, function (array &$shopData) use ($sku) {
        $shopData['products'] = array_values(array_filter(
            $shopData['products'],
            static fn($p) => $p['sku'] !== $sku
        ));
    });
}

function store_update_user(int $shopId, int $targetId, string $name, string $role, string $status): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $stmt = $pdo->prepare("UPDATE `{$p}users` SET name = :name, role = :role, status = :status WHERE id = :id");
        $stmt->execute([':name' => $name, ':role' => $role, ':status' => $status, ':id' => $targetId]);
        return;
    }

    json_mutate_shop($shopId, function (array &$shopData) use ($targetId, $name, $role, $status) {
        foreach ($shopData['users'] as &$u) {
            if ((int) $u['id'] === $targetId) {
                $u['name'] = $name;
                $u['role'] = $role;
                $u['status'] = $status;
                $u['updated_at'] = date('Y-m-d H:i:s');
                break;
            }
        }
    });
}

function store_delete_user(int $shopId, int $targetId): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);
        $sel = $pdo->prepare("SELECT email FROM `{$p}users` WHERE id = :id LIMIT 1");
        $sel->execute([':id' => $targetId]);
        $row = $sel->fetch();
        if ($row) {
            $delIdx = $pdo->prepare('DELETE FROM auth_index WHERE email = :email');
            $delIdx->execute([':email' => mb_strtolower((string) $row['email'])]);
        }
        $stmt = $pdo->prepare("DELETE FROM `{$p}users` WHERE id = :id");
        $stmt->execute([':id' => $targetId]);
        return;
    }

    $removedEmail = json_mutate_shop($shopId, function (array &$shopData) use ($targetId): ?string {
        $email = null;
        $next = [];
        foreach ($shopData['users'] as $u) {
            if ((int) $u['id'] === $targetId) {
                $email = mb_strtolower((string) ($u['email'] ?? ''));
            } else {
                $next[] = $u;
            }
        }
        $shopData['users'] = $next;
        return $email;
    });

    if ($removedEmail) {
        json_mutate_registry(function (array &$reg) use ($removedEmail) {
            unset($reg['email_routes'][$removedEmail]);
        });
    }
}

/**
 * Permanently deletes an entire POS shop workspace, its routing metadata, and its isolated store/tables.
 */
function store_delete_pos(int $shopId): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        $stmt = $pdo->prepare('DELETE FROM shops_registry WHERE id = :sid');
        $stmt->execute([':sid' => $shopId]);
        drop_shop_tables($pdo, $shopId);
        return;
    }

    json_mutate_registry(function (array &$reg) use ($shopId) {
        $reg['shops'] = array_values(array_filter(
            $reg['shops'],
            static fn($s) => (int) $s['id'] !== $shopId
        ));
        foreach ($reg['email_routes'] as $email => $route) {
            if ((int) ($route['shop_id'] ?? 0) === $shopId) {
                unset($reg['email_routes'][$email]);
            }
        }
    });

    $shopPath = json_shop_path($shopId);
    if (is_file($shopPath)) {
        @unlink($shopPath);
    }
}

/**
 * Permanently deletes the current user account. If no active Admin remains in the shop,
 * the entire isolated shop store/tables are also deleted cleanly.
 */
function store_delete_account(int $shopId, int $userId): void
{
    if (storage_driver() === 'mysql') {
        $pdo = db();
        ensure_shop_tables($pdo, $shopId);
        $p = shop_table_prefix($shopId);

        $sel = $pdo->prepare("SELECT email FROM `{$p}users` WHERE id = :id LIMIT 1");
        $sel->execute([':id' => $userId]);
        $row = $sel->fetch();
        if ($row) {
            $delIdx = $pdo->prepare('DELETE FROM auth_index WHERE email = :email');
            $delIdx->execute([':email' => mb_strtolower((string) $row['email'])]);
        }

        $delUser = $pdo->prepare("DELETE FROM `{$p}users` WHERE id = :id");
        $delUser->execute([':id' => $userId]);

        $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM `{$p}users` WHERE role = 'Admin' AND status = 'Active'")->fetchColumn();
        $totalCount = (int) $pdo->query("SELECT COUNT(*) FROM `{$p}users`")->fetchColumn();
        if ($adminCount === 0 || $totalCount === 0) {
            store_delete_pos($shopId);
        }
        return;
    }

    $result = json_mutate_shop($shopId, function (array &$shopData) use ($userId): array {
        $removedEmail = null;
        $remaining = [];
        $hasAdmin = false;
        foreach ($shopData['users'] as $u) {
            if ((int) $u['id'] === $userId) {
                $removedEmail = mb_strtolower((string) ($u['email'] ?? ''));
            } else {
                $remaining[] = $u;
                if (($u['role'] ?? '') === 'Admin' && ($u['status'] ?? '') === 'Active') {
                    $hasAdmin = true;
                }
            }
        }
        $shopData['users'] = $remaining;
        return [
            'email' => $removedEmail,
            'delete_shop' => (!$hasAdmin || count($remaining) === 0),
        ];
    });

    if (!empty($result['email'])) {
        json_mutate_registry(function (array &$reg) use ($result) {
            unset($reg['email_routes'][$result['email']]);
        });
    }

    if (!empty($result['delete_shop'])) {
        store_delete_pos($shopId);
    }
}

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$authUser = require_auth();
$csrfToken = csrf_token();
$shopId = (int) $authUser['shop_id'];
$isAdmin = ($authUser['role'] === 'Admin');

// ---- JSON API MUTATION HANDLER (CSRF + Auth + Tenant + RBAC Protected) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verify_csrf($headerToken)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token.']);
        exit;
    }

    $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
    $action = (string) $_GET['action'];

    try {
        if ($action === 'checkout') {
            $items = $input['items'] ?? [];
            $amountPaid = (float) ($input['amount_paid'] ?? 0);
            if (!is_array($items) || count($items) === 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Cart is empty.']);
                exit;
            }
            store_checkout($shopId, (int) $authUser['id'], $items, $amountPaid);
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'mark_paid') {
            $txnCode = trim((string) ($input['id'] ?? ''));
            store_mark_paid($shopId, $txnCode);
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'delete_account') {
            if (strtoupper(trim((string) ($input['confirm'] ?? ''))) !== 'DELETE') {
                http_response_code(400);
                echo json_encode(['error' => 'Type DELETE to confirm deleting your account.']);
                exit;
            }
            store_delete_account($shopId, (int) $authUser['id']);
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            echo json_encode(['ok' => true]);
            exit;
        }

        // Admin-only routes (Employees strictly prohibited)
        if (!$isAdmin) {
            http_response_code(403);
            echo json_encode(['error' => 'Employees do not have permission for this action.']);
            exit;
        }

        if ($action === 'delete_pos') {
            if (strtoupper(trim((string) ($input['confirm'] ?? ''))) !== 'DELETE') {
                http_response_code(400);
                echo json_encode(['error' => 'Type DELETE to confirm deleting this POS workspace.']);
                exit;
            }
            store_delete_pos($shopId);
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'regenerate_join_code') {
            $newCode = store_regenerate_join_code($shopId);
            echo json_encode(['join_code' => $newCode]);
            exit;
        }

        if ($action === 'update_theme') {
            $updated = store_update_shop_theme($shopId, (string) ($input['theme'] ?? 'sage'));
            echo json_encode(['theme' => $updated]);
            exit;
        }

        if ($action === 'add_product') {
            store_add_product($shopId, $input);
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'update_product') {
            store_update_product($shopId, $input);
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'delete_product') {
            store_delete_product($shopId, trim((string) ($input['sku'] ?? '')));
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'update_user') {
            store_update_user(
                $shopId,
                (int) ($input['id'] ?? 0),
                trim((string) ($input['name'] ?? '')),
                ($input['role'] ?? 'Employee') === 'Admin' ? 'Admin' : 'Employee',
                ($input['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active'
            );
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'delete_user') {
            $targetId = (int) ($input['id'] ?? 0);
            if ($targetId === (int) $authUser['id']) {
                http_response_code(400);
                echo json_encode(['error' => 'Cannot delete your own active account.']);
                exit;
            }
            store_delete_user($shopId, $targetId);
            echo json_encode(['ok' => true]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Unsupported action.']);
    } catch (Throwable $ex) {
        http_response_code(400);
        echo json_encode(['error' => $ex->getMessage()]);
    }
    exit;
}

// ---- PAGE ROUTING & EMPLOYEE RBAC ENFORCEMENT ----
$allowedPages = $isAdmin ? ['pos', 'dashboard', 'products', 'users', 'transactions', 'settings'] : ['pos', 'dashboard', 'transactions'];
$requestedPage = (string) ($_GET['page'] ?? 'pos');
if (!in_array($requestedPage, $allowedPages, true)) {
    redirect_to('index.php?page=pos');
}
$page = $requestedPage;

// ---- TENANT-SCOPED WORKSPACE LOAD (JSON Default / Optional MySQL) ----
$workspace = store_get_workspace($shopId, $isAdmin);
$products = $workspace['products'];
$transactions = $workspace['transactions'];
$users = $workspace['users'];
$categories = array_values(array_unique(array_map(static fn($p) => (string) $p['category'], $products)));

$sales_total = 0.0;
$profit_total = 0.0;
$collectibles_total = 0.0;
$lowStockCount = 0;
foreach ($products as $prod) {
    if ((int) $prod['stock'] <= (int) $prod['low_stock_threshold']) {
        $lowStockCount++;
    }
}
foreach ($transactions as $txn) {
    $bill = (int) $txn['qty'] * (float) $txn['selling_price'];
    $cost = (int) $txn['qty'] * (float) $txn['cost_price'];
    $sales_total += $bill;
    $profit_total += ($bill - $cost);
    if ((float) $txn['amount_paid'] < $bill) {
        $collectibles_total += ($bill - (float) $txn['amount_paid']);
    }
}
$recentTxns = array_slice($transactions, 0, 5);

$phpThemes = [
    'sage' => [
        'id' => 'sage',
        'name' => 'Sage Forest',
        'tagline' => 'Balanced nature greens',
        'canvas' => 'from-[#CBE7D5] via-[#E5F3EA] to-[#F6FBF8]',
        'sidebar' => 'from-[#0B1D14] via-[#153324] to-[#23533B]',
        'mainBg' => 'from-[#F1F8F4] via-[#F9FCFA] to-[#E5F2EA]',
        'primaryBtn' => 'from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D]',
        'headerBg' => 'from-[#0B1D14] via-[#1B3B2B] to-[#2B6548]',
        'hexDark' => '#0B1D14',
        'hexPrimary' => '#2E6F4D',
        'hexLight' => '#A7D7B8',
    ],
    'emerald' => [
        'id' => 'emerald',
        'name' => 'Mint Emerald',
        'tagline' => 'Crisp teal & bright mint',
        'canvas' => 'from-[#C7ECE6] via-[#E4F7F4] to-[#F5FCFB]',
        'sidebar' => 'from-[#072220] via-[#0E423C] to-[#146B60]',
        'mainBg' => 'from-[#EDFBF8] via-[#F7FEFC] to-[#DEF4EF]',
        'primaryBtn' => 'from-[#0A2E2A] via-[#0F524A] to-[#167D70]',
        'headerBg' => 'from-[#072220] via-[#0F4A43] to-[#167D70]',
        'hexDark' => '#072220',
        'hexPrimary' => '#0F766E',
        'hexLight' => '#99E6DA',
    ],
    'olive' => [
        'id' => 'olive',
        'name' => 'Olive Grove',
        'tagline' => 'Warm botanical moss',
        'canvas' => 'from-[#DCE6CB] via-[#EEF3E4] to-[#F9FBF5]',
        'sidebar' => 'from-[#182111] via-[#2D3E1E] to-[#47602E]',
        'mainBg' => 'from-[#F4F8ED] via-[#FAFDF5] to-[#E9F0DC]',
        'primaryBtn' => 'from-[#1F2B16] via-[#344A23] to-[#4F6D35]',
        'headerBg' => 'from-[#182111] via-[#314521] to-[#4E6B34]',
        'hexDark' => '#182111',
        'hexPrimary' => '#4F6D35',
        'hexLight' => '#C9DF9F',
    ],
    'slate' => [
        'id' => 'slate',
        'name' => 'Nordic Slate',
        'tagline' => 'Executive pine & mist',
        'canvas' => 'from-[#CFE2EA] via-[#E8F2F6] to-[#F6FAFC]',
        'sidebar' => 'from-[#0F1D24] via-[#1C3540] to-[#2B5361]',
        'mainBg' => 'from-[#EFF6F8] via-[#F7FBFD] to-[#E1EEF2]',
        'primaryBtn' => 'from-[#13262E] via-[#1F3F4C] to-[#2E5E70]',
        'headerBg' => 'from-[#0F1D24] via-[#1F3B47] to-[#2E5B6B]',
        'hexDark' => '#0F1D24',
        'hexPrimary' => '#2E5E70',
        'hexLight' => '#A4D3E0',
    ],
];
$shopTheme = $phpThemes[$authUser['shop_theme'] ?? 'sage'] ?? $phpThemes['sage'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($authUser['shop_name']); ?> — CLOUDSPACEPH POS</title>
    <link rel="icon" type="image/svg+xml" href="icon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background: #E9F4ED; color: #132A1F; font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-header { font-family: 'Poppins', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .anim-fade-up { animation: fadeUp 0.28s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        .btn-anim {
            transition: transform 0.18s cubic-bezier(0.16, 1, 0.3, 1), background-color 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
        }
        .btn-anim:hover { transform: translateY(-1px) scale(1.02); }
        .btn-anim:active { transform: scale(0.95); }

        @media (prefers-reduced-motion: reduce) {
            .anim-fade-up, .btn-anim {
                animation: none !important;
                transition: none !important;
                transform: none !important;
            }
        }
    </style>
</head>
<body class="antialiased">
    <div class="flex h-screen overflow-hidden bg-gradient-to-br <?php echo $shopTheme['canvas']; ?>">
        <!-- macOS Theme-Synced Sidebar -->
        <aside class="w-64 bg-gradient-to-b <?php echo $shopTheme['sidebar']; ?> text-white flex flex-col justify-between hidden md:flex shrink-0 border-r border-white/10 shadow-xl">
            <div>
                <div class="px-5 pt-4 pb-3 bg-black/25 border-b border-white/15 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-[#FF5F56]"></span>
                            <span class="w-3 h-3 rounded-full bg-[#FFBD2E]"></span>
                            <span class="w-3 h-3 rounded-full bg-[#27C93F]"></span>
                        </div>
                        <span class="text-[11px] font-mono text-white/75">v2 · POS</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <img src="icon.png" onerror="this.onerror=null;this.src='icon.svg';" alt="Logo" class="h-8 w-8 rounded-xl shrink-0">
                        <span class="font-header font-bold text-sm tracking-wide truncate"><?php echo e($authUser['shop_name']); ?></span>
                    </div>
                </div>
                <nav class="mt-5 px-3.5 space-y-2">
                    <a href="index.php?page=pos" class="btn-anim flex items-center px-3.5 py-3 text-sm font-semibold rounded-2xl gap-3 whitespace-nowrap <?php echo $page === 'pos' ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md' : 'text-white/80 hover:bg-white/10 hover:text-white'; ?>">
                        <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 <?php echo $page === 'pos' ? 'bg-gradient-to-br ' . $shopTheme['primaryBtn'] . ' text-white' : 'bg-gradient-to-br from-[#A7D7B8] to-[#439A6A] text-[#0B1D14]'; ?>">
                            <i class="fa-solid fa-barcode text-xs"></i>
                        </span>
                        <span>POS Counter</span>
                    </a>
                    <a href="index.php?page=dashboard" class="btn-anim flex items-center px-3.5 py-3 text-sm font-semibold rounded-2xl gap-3 whitespace-nowrap <?php echo $page === 'dashboard' ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md' : 'text-white/80 hover:bg-white/10 hover:text-white'; ?>">
                        <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 <?php echo $page === 'dashboard' ? 'bg-gradient-to-br ' . $shopTheme['primaryBtn'] . ' text-white' : 'bg-gradient-to-br from-[#D7F0DF] to-[#6BBE8D] text-[#0B1D14]'; ?>">
                            <i class="fa-solid fa-gauge-high text-xs"></i>
                        </span>
                        <span>Dashboard</span>
                    </a>
                    <?php if ($isAdmin): ?>
                    <a href="index.php?page=products" class="btn-anim flex items-center px-3.5 py-3 text-sm font-semibold rounded-2xl gap-3 whitespace-nowrap <?php echo $page === 'products' ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md' : 'text-white/80 hover:bg-white/10 hover:text-white'; ?>">
                        <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 <?php echo $page === 'products' ? 'bg-gradient-to-br ' . $shopTheme['primaryBtn'] . ' text-white' : 'bg-gradient-to-br from-[#C4EAD2] to-[#3B8D60] text-[#0B1D14]'; ?>">
                            <i class="fa-solid fa-boxes-stacked text-xs"></i>
                        </span>
                        <span>Products</span>
                    </a>
                    <a href="index.php?page=users" class="btn-anim flex items-center px-3.5 py-3 text-sm font-semibold rounded-2xl gap-3 whitespace-nowrap <?php echo $page === 'users' ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md' : 'text-white/80 hover:bg-white/10 hover:text-white'; ?>">
                        <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 <?php echo $page === 'users' ? 'bg-gradient-to-br ' . $shopTheme['primaryBtn'] . ' text-white' : 'bg-gradient-to-br from-[#E2F5E9] to-[#7AC698] text-[#0B1D14]'; ?>">
                            <i class="fa-solid fa-user-gear text-xs"></i>
                        </span>
                        <span>Staff</span>
                    </a>
                    <?php endif; ?>
                    <a href="index.php?page=transactions" class="btn-anim flex items-center px-3.5 py-3 text-sm font-semibold rounded-2xl gap-3 whitespace-nowrap <?php echo $page === 'transactions' ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md' : 'text-white/80 hover:bg-white/10 hover:text-white'; ?>">
                        <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 <?php echo $page === 'transactions' ? 'bg-gradient-to-br ' . $shopTheme['primaryBtn'] . ' text-white' : 'bg-gradient-to-br from-[#B5E5C7] to-[#2E7D52] text-[#0B1D14]'; ?>">
                            <i class="fa-solid fa-scroll text-xs"></i>
                        </span>
                        <span>Ledger</span>
                    </a>
                    <?php if ($isAdmin): ?>
                    <a href="index.php?page=settings" class="btn-anim flex items-center px-3.5 py-3 text-sm font-semibold rounded-2xl gap-3 whitespace-nowrap <?php echo $page === 'settings' ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md' : 'text-white/80 hover:bg-white/10 hover:text-white'; ?>">
                        <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 <?php echo $page === 'settings' ? 'bg-gradient-to-br ' . $shopTheme['primaryBtn'] . ' text-white' : 'bg-gradient-to-br from-[#DDF2E5] to-[#52A879] text-[#0B1D14]'; ?>">
                            <i class="fa-solid fa-gear text-xs"></i>
                        </span>
                        <span>Settings</span>
                    </a>
                    <?php endif; ?>
                </nav>
            </div>
            <div class="p-4 border-t border-white/15">
                <a href="logout.php" class="btn-anim flex items-center justify-center w-full min-h-[46px] bg-gradient-to-r <?php echo $shopTheme['primaryBtn']; ?> hover:from-rose-700 hover:to-rose-600 text-white text-sm font-semibold py-3 px-4 rounded-2xl border border-white/20 gap-2.5 shadow-sm">
                    <i class="fa-solid fa-power-off"></i> <span>Sign Out</span>
                </a>
            </div>
        </aside>

        <div class="flex-1 flex flex-col overflow-hidden bg-gradient-to-br <?php echo $shopTheme['mainBg']; ?>">
            <header class="min-h-[70px] bg-white/85 backdrop-blur-xl border-b border-[#CFE2D6] flex items-center justify-between px-5 sm:px-8 shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0 md:hidden">
                        <i class="fa-solid fa-store text-xs"></i>
                    </div>
                    <div class="text-base font-header font-bold text-[#132A1F] truncate">
                        <?php echo e($authUser['shop_name']); ?>
                    </div>
                </div>
                <div class="flex items-center gap-3 sm:gap-4 shrink-0">
                    <span class="hidden sm:flex items-center gap-2 text-xs font-semibold text-[#132A1F] bg-[#F5FAF7] border border-[#CFE2D6] px-3.5 py-2 rounded-xl min-w-0">
                        <?php if ($isAdmin): ?>
                            <i class="fa-solid fa-shield-halved text-[#1B3B2B] shrink-0"></i>
                        <?php else: ?>
                            <i class="fa-regular fa-user text-[#2E6F4D] shrink-0"></i>
                        <?php endif; ?>
                        <span class="truncate max-w-[140px] md:max-w-none"><?php echo e($authUser['name']); ?> · <?php echo e($authUser['role']); ?></span>
                    </span>
                    <a href="logout.php" class="btn-anim md:hidden w-10 h-10 rounded-xl bg-[#E8F3EC] text-[#1B3B2B] hover:text-rose-700 flex items-center justify-center shrink-0" aria-label="Sign Out">
                        <i class="fa-solid fa-power-off"></i>
                    </a>
                </div>
            </header>

            <!-- macOS Dock Mobile Navigation -->
            <div class="md:hidden fixed bottom-3 left-3 right-3 backdrop-blur-xl border border-white/15 z-40 shadow-2xl rounded-3xl px-2 py-2 flex items-center justify-around gap-1" style="background-color: <?php echo e($shopTheme['hexDark']); ?>EB;">
                <a href="index.php?page=pos" class="btn-anim flex-1 py-2 rounded-2xl text-[11px] font-semibold flex flex-col items-center gap-1 <?php echo $page === 'pos' ? 'bg-[#E8F3EC] text-[#132A1F]' : 'text-white/80'; ?>">
                    <i class="fa-solid fa-barcode"></i> <span>POS</span>
                </a>
                <a href="index.php?page=dashboard" class="btn-anim flex-1 py-2 rounded-2xl text-[11px] font-semibold flex flex-col items-center gap-1 <?php echo $page === 'dashboard' ? 'bg-[#E8F3EC] text-[#132A1F]' : 'text-white/80'; ?>">
                    <i class="fa-solid fa-gauge-high"></i> <span>Dash</span>
                </a>
                <?php if ($isAdmin): ?>
                <a href="index.php?page=products" class="btn-anim flex-1 py-2 rounded-2xl text-[11px] font-semibold flex flex-col items-center gap-1 <?php echo $page === 'products' ? 'bg-[#E8F3EC] text-[#132A1F]' : 'text-white/80'; ?>">
                    <i class="fa-solid fa-boxes-stacked"></i> <span>Stock</span>
                </a>
                <a href="index.php?page=users" class="btn-anim flex-1 py-2 rounded-2xl text-[11px] font-semibold flex flex-col items-center gap-1 <?php echo $page === 'users' ? 'bg-[#E8F3EC] text-[#132A1F]' : 'text-white/80'; ?>">
                    <i class="fa-solid fa-user-gear"></i> <span>Staff</span>
                </a>
                <?php endif; ?>
                <a href="index.php?page=transactions" class="btn-anim flex-1 py-2 rounded-2xl text-[11px] font-semibold flex flex-col items-center gap-1 <?php echo $page === 'transactions' ? 'bg-[#E8F3EC] text-[#132A1F]' : 'text-white/80'; ?>">
                    <i class="fa-solid fa-scroll"></i> <span>Ledger</span>
                </a>
                <?php if ($isAdmin): ?>
                <a href="index.php?page=settings" class="btn-anim flex-1 py-2 rounded-2xl text-[11px] font-semibold flex flex-col items-center gap-1 <?php echo $page === 'settings' ? 'bg-[#E8F3EC] text-[#132A1F]' : 'text-white/80'; ?>">
                    <i class="fa-solid fa-gear"></i> <span>Settings</span>
                </a>
                <?php endif; ?>
            </div>

            <div class="flex-1 overflow-y-auto p-5 sm:p-8 lg:p-10 pb-28 md:pb-12">
                <div class="max-w-7xl mx-auto anim-fade-up">
                    <?php if ($page === 'dashboard'): ?>
                        <?php
                            $marginPct = $sales_total > 0 ? min(100, max(0, (int) round(($profit_total / $sales_total) * 100))) : 0;
                            $totalItemsCount = count($products);
                            $healthyItemsCount = max(0, $totalItemsCount - $lowStockCount);
                            $healthPct = $totalItemsCount > 0 ? (int) round(($healthyItemsCount / $totalItemsCount) * 100) : 100;
                            $ringCirc = 2 * pi() * 32;
                            $ringOffset = $ringCirc * (1 - ($marginPct / 100));
                        ?>
                        <div class="space-y-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex items-center gap-3.5">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0 shadow-sm">
                                        <i class="fa-solid fa-gauge-high text-lg"></i>
                                    </div>
                                    <div>
                                        <h1 class="font-header text-2xl font-bold text-[#132A1F]">Dashboard</h1>
                                        <p class="text-xs text-[#2E6F4D] font-medium">Centralized POS workspace for convenient daily retail—from small stalls to local shops.</p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <div class="bg-white/95 border border-[#CFE2D6] rounded-2xl px-4 py-2.5 inline-flex items-center gap-3 shadow-xs w-fit">
                                        <div class="w-8 h-8 rounded-xl bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                                            <i class="fa-regular fa-clock text-sm"></i>
                                        </div>
                                        <div class="leading-tight">
                                            <div id="dash-browser-time" class="text-sm font-mono font-bold text-[#132A1F] tabular-nums">--:--:--</div>
                                            <div id="dash-browser-date" class="text-[11px] font-medium text-[#4A8B66]">Local browser time</div>
                                        </div>
                                    </div>
                                    <?php if ($isAdmin): ?>
                                        <div class="bg-white/95 border border-[#CFE2D6] rounded-2xl px-4 py-2.5 inline-flex items-center gap-2.5 text-xs font-semibold text-[#132A1F] shadow-xs w-fit">
                                            <i class="fa-solid fa-database text-[#2E6F4D] shrink-0"></i>
                                            <span>Isolated Store: <?php echo e((string) ($authUser['storage_key'] ?? "shop_{$shopId}")); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- 4 Squircle Icon KPIs -->
                            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="bg-gradient-to-br from-white to-[#F4FAF6] p-6 rounded-3xl border border-[#CFE2D6] flex items-center gap-4 shadow-xs">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#DDF2E5] to-[#9CD4B2] text-[#0E2218] flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-boxes-stacked text-lg"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-[#4A8B66]">Items</p>
                                        <p class="text-2xl font-bold text-[#132A1F] tabular-nums"><?php echo $totalItemsCount; ?></p>
                                    </div>
                                </div>
                                <div class="bg-gradient-to-br from-white to-[#F4FAF6] p-6 rounded-3xl border border-[#CFE2D6] flex items-center gap-4 shadow-xs">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#E8F3EC] to-[#BEE2CB] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-money-bill-wave text-lg"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-[#4A8B66]">Sales</p>
                                        <p class="text-2xl font-bold text-[#132A1F] tabular-nums">₱<?php echo number_format($sales_total, 0); ?></p>
                                    </div>
                                </div>
                                <div class="bg-gradient-to-br from-white to-[#EBF6EF] p-6 rounded-3xl border border-[#CFE2D6] flex items-center gap-4 shadow-xs">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#132A1F] to-[#2E6F4D] text-[#A7D7B8] flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-arrow-trend-up text-lg"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-[#4A8B66]">Profit</p>
                                        <p class="text-2xl font-bold text-[#2E6F4D] tabular-nums">₱<?php echo number_format($profit_total, 0); ?></p>
                                    </div>
                                </div>
                                <div class="bg-gradient-to-br from-white to-[#F4FAF6] p-6 rounded-3xl border border-[#CFE2D6] flex items-center gap-4 shadow-xs">
                                    <div class="w-12 h-12 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-wallet text-lg"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-[#4A8B66]">Owed</p>
                                        <p class="text-2xl font-bold text-amber-700 tabular-nums">₱<?php echo number_format($collectibles_total, 0); ?></p>
                                    </div>
                                </div>
                            </div>

                            <!-- Visual Aids Strip: Margin Ring Gauge + Stock Health -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-stretch">
                                <div class="bg-white p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center justify-between gap-5">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center gap-2 text-xs font-bold text-[#2E6F4D]">
                                            <i class="fa-solid fa-sparkles"></i>
                                            <span>Profit Margin</span>
                                        </div>
                                        <div class="font-header text-2xl font-bold text-[#132A1F] tabular-nums"><?php echo $marginPct; ?>% Margin</div>
                                        <p class="text-xs text-[#4A8B66]">Net return across <?php echo count($transactions); ?> recorded sales</p>
                                    </div>
                                    <div class="relative w-20 h-20 shrink-0 flex items-center justify-center">
                                        <svg class="w-20 h-20 -rotate-90" viewBox="0 0 80 80">
                                            <circle cx="40" cy="40" r="32" fill="none" stroke="#E8F3EC" stroke-width="8"></circle>
                                            <circle cx="40" cy="40" r="32" fill="none" stroke="#2E6F4D" stroke-width="8" stroke-linecap="round"
                                                stroke-dasharray="<?php echo number_format($ringCirc, 2, '.', ''); ?>"
                                                stroke-dashoffset="<?php echo number_format($ringOffset, 2, '.', ''); ?>"></circle>
                                        </svg>
                                        <span class="absolute text-sm font-bold text-[#132A1F] tabular-nums"><?php echo $marginPct; ?>%</span>
                                    </div>
                                </div>

                                <div class="bg-white p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex flex-col justify-center gap-3">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2 text-xs font-bold text-[#2E6F4D]">
                                            <i class="fa-solid fa-box-open"></i>
                                            <span>Stock Health</span>
                                        </div>
                                        <span class="text-xs font-bold text-[#132A1F] tabular-nums"><?php echo $healthyItemsCount; ?>/<?php echo $totalItemsCount; ?> healthy</span>
                                    </div>
                                    <div class="w-full h-3 bg-[#E8F3EC] rounded-full overflow-hidden">
                                        <div class="h-full bg-gradient-to-r from-[#132A1F] via-[#2E6F4D] to-[#68BA8A] rounded-full" style="width: <?php echo $healthPct; ?>%"></div>
                                    </div>
                                    <div class="flex items-center justify-between text-xs text-[#4A8B66]">
                                        <span><?php echo $healthPct; ?>% above alert level</span>
                                        <span class="font-bold <?php echo $lowStockCount > 0 ? 'text-amber-700' : 'text-[#2E6F4D]'; ?>"><?php echo $lowStockCount; ?> low stock</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Recent Sales Ledger -->
                            <div class="bg-white rounded-3xl border border-[#CFE2D6] p-6 flex flex-col justify-between gap-4 shadow-xs">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2.5">
                                        <i class="fa-solid fa-scroll text-[#2E6F4D]"></i>
                                        <h2 class="font-header font-bold text-base text-[#132A1F]">Recent Sales</h2>
                                    </div>
                                    <a href="index.php?page=transactions" class="btn-anim text-xs font-semibold text-[#2E6F4D] hover:text-[#132A1F]">View All &rarr;</a>
                                </div>
                                <div class="space-y-2.5">
                                    <?php if (count($recentTxns) === 0): ?>
                                        <div class="text-xs text-[#4A8B66] py-6 text-center">No transactions yet.</div>
                                    <?php else: ?>
                                        <?php foreach ($recentTxns as $rt): ?>
                                            <div class="flex items-center justify-between bg-[#F5FAF7] border border-[#E8F3EC] rounded-2xl px-4 py-3 text-sm">
                                                <div class="min-w-0">
                                                    <div class="font-semibold text-[#132A1F] truncate"><?php echo e($rt['item']); ?></div>
                                                    <div class="font-mono text-xs text-[#4A8B66]"><?php echo e($rt['id']); ?> · x<?php echo (int) $rt['qty']; ?></div>
                                                </div>
                                                <div class="font-bold text-[#132A1F] tabular-nums ml-3">₱<?php echo number_format((int) $rt['qty'] * (float) $rt['selling_price'], 2); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php elseif ($page === 'pos'): ?>
                        <!-- Equal 50/50 POS Panels -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
                            <!-- Left Equal Panel: Catalog -->
                            <div class="bg-white/95 backdrop-blur-md border border-[#CFE2D6] rounded-3xl p-6 sm:p-7 flex flex-col gap-5 shadow-sm">
                                <div class="space-y-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0">
                                            <i class="fa-solid fa-store text-base"></i>
                                        </div>
                                        <div>
                                            <h1 class="font-header font-bold text-xl text-[#132A1F]">Catalog</h1>
                                            <p class="text-xs text-[#4A8B66] font-medium"><?php echo count($products); ?> available items</p>
                                        </div>
                                    </div>
                                    <!-- Non-overlapping Flexbox Search + Curved Category Combobox Row -->
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                        <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F5FAF7] border border-[#C5DFCE] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] transition">
                                            <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                                                <i class="fa-solid fa-magnifying-glass text-xs"></i>
                                            </div>
                                            <input type="text" id="catalog-search" oninput="applyCatalogFilters()" placeholder="Search item name or SKU..." aria-label="Search catalog"
                                                class="w-full min-w-0 bg-transparent text-sm text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2">
                                        </div>

                                        <div class="relative" id="php-cat-combo">
                                            <button type="button" onclick="toggleCategoryMenu()" aria-haspopup="listbox" aria-expanded="false" id="php-cat-trigger"
                                                class="btn-anim w-full min-h-[48px] px-4 py-2.5 rounded-2xl border border-[#C5DFCE] bg-[#F5FAF7] hover:bg-white text-sm font-semibold text-[#132A1F] flex items-center justify-between gap-2.5 cursor-pointer">
                                                <span class="flex items-center gap-2.5 min-w-0">
                                                    <span class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                                        <i class="fa-solid fa-layer-group text-xs"></i>
                                                    </span>
                                                    <span id="php-cat-label" class="truncate">All Categories</span>
                                                </span>
                                                <i id="php-cat-chevron" class="fa-solid fa-chevron-down text-xs text-[#4A8B66] transition-transform duration-200"></i>
                                            </button>
                                            <div id="php-cat-menu" role="listbox"
                                                class="hidden absolute left-0 right-0 mt-2 z-50 bg-white/95 backdrop-blur-xl border border-[#CFE2D6] rounded-3xl p-2 shadow-[0_18px_40px_-10px_rgba(14,34,24,0.22)] space-y-1">
                                                <button type="button" data-cat="all" onclick="selectCategoryFilter('all', 'All Categories')"
                                                    class="php-cat-opt w-full text-left px-3.5 py-2.5 rounded-2xl text-sm font-semibold bg-gradient-to-r from-[#132A1F] to-[#2E6F4D] text-white flex items-center justify-between cursor-pointer">
                                                    <span>All Categories</span>
                                                    <i class="fa-solid fa-check text-xs text-[#A7D7B8]"></i>
                                                </button>
                                                <?php foreach ($categories as $cat): ?>
                                                    <button type="button" data-cat="<?php echo e(strtolower($cat)); ?>" onclick="selectCategoryFilter(<?php echo e(json_encode(strtolower($cat))); ?>, <?php echo e(json_encode($cat)); ?>)"
                                                        class="php-cat-opt w-full text-left px-3.5 py-2.5 rounded-2xl text-sm font-medium text-[#132A1F] hover:bg-[#E8F3EC] flex items-center justify-between cursor-pointer">
                                                        <span><?php echo e($cat); ?></span>
                                                        <i class="fa-solid fa-check text-xs text-[#A7D7B8] hidden"></i>
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div id="catalog-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-4 content-start">
                                    <?php foreach ($products as $prod): ?>
                                        <?php
                                            $catLower = strtolower((string) $prod['category']);
                                            $catIcon = 'fa-box-open';
                                            $catBadge = 'from-[#E8F3EC] to-[#BEE2CB] text-[#1B3B2B]';
                                            if (strpos($catLower, 'elec') !== false || strpos($catLower, 'tech') !== false) {
                                                $catIcon = 'fa-laptop';
                                                $catBadge = 'from-[#132A1F] to-[#2E6F4D] text-[#A7D7B8]';
                                            } elseif (strpos($catLower, 'acc') !== false || strpos($catLower, 'cable') !== false) {
                                                $catIcon = 'fa-plug';
                                                $catBadge = 'from-[#2B6548] to-[#52A879] text-white';
                                            } elseif (strpos($catLower, 'drink') !== false || strpos($catLower, 'food') !== false || strpos($catLower, 'bev') !== false) {
                                                $catIcon = 'fa-mug-hot';
                                                $catBadge = 'from-[#D7F0DF] to-[#87CCA3] text-[#132A1F]';
                                            }
                                            $maxBar = max(((int) $prod['low_stock_threshold']) * 4, 40);
                                            $barPct = min(100, max(6, (int) round(((int) $prod['stock'] / $maxBar) * 100)));
                                            $isLow = ((int) $prod['stock'] <= (int) $prod['low_stock_threshold']);
                                        ?>
                                        <button type="button" data-category="<?php echo e($catLower); ?>" data-search="<?php echo e(strtolower($prod['name'] . ' ' . $prod['sku'] . ' ' . $prod['category'])); ?>"
                                            onclick="addToCart(<?php echo e(json_encode($prod)); ?>)"
                                            class="catalog-card btn-anim text-left bg-gradient-to-br from-[#F7FCF9] to-[#EAF5EE] hover:from-[#EAF5EE] hover:to-[#D5E9DC] p-5 rounded-2xl border border-[#CFE2D6] hover:border-[#2E6F4D] flex flex-col justify-between gap-3.5 cursor-pointer shadow-xs">
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="w-9 h-9 rounded-xl bg-gradient-to-br <?php echo $catBadge; ?> flex items-center justify-center shrink-0">
                                                    <i class="fa-solid <?php echo $catIcon; ?> text-xs"></i>
                                                </span>
                                                <span class="text-[11px] font-mono text-[#4A8B66] truncate"><?php echo e($prod['sku']); ?></span>
                                            </div>
                                            <div>
                                                <div class="text-[11px] font-semibold text-[#2E6F4D]"><?php echo e($prod['category']); ?></div>
                                                <div class="font-header font-bold text-sm text-[#132A1F] truncate"><?php echo e($prod['name']); ?></div>
                                            </div>
                                            <div class="space-y-1.5 w-full">
                                                <div class="w-full h-1.5 bg-white rounded-full overflow-hidden border border-[#DCECE2]">
                                                    <div class="h-full rounded-full <?php echo $isLow ? 'bg-amber-500' : 'bg-gradient-to-r from-[#1B3B2B] to-[#3B9466]'; ?>" style="width: <?php echo $barPct; ?>%"></div>
                                                </div>
                                                <div class="flex items-center justify-between pt-1">
                                                    <span class="text-base font-bold text-[#132A1F] tabular-nums">₱<?php echo number_format((float) $prod['selling_price'], 2); ?></span>
                                                    <span class="text-xs font-bold tabular-nums <?php echo $isLow ? 'text-amber-700' : 'text-[#1B3B2B]'; ?>"><?php echo (int) $prod['stock']; ?> left</span>
                                                </div>
                                            </div>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Right Equal Panel: Checkout -->
                            <div class="bg-white/95 backdrop-blur-md border border-[#CFE2D6] rounded-3xl flex flex-col justify-between shadow-sm overflow-hidden">
                                <div class="p-6 bg-gradient-to-r <?php echo $shopTheme['headerBg']; ?> text-white flex items-center justify-between">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                                            <i class="fa-solid fa-bag-shopping text-white text-base"></i>
                                        </div>
                                        <h2 class="font-header font-bold text-base">Checkout</h2>
                                    </div>
                                    <button type="button" onclick="clearCart()" class="btn-anim text-xs font-semibold bg-white/10 hover:bg-rose-600/80 text-white px-3.5 py-2 rounded-xl flex items-center gap-1.5 cursor-pointer">
                                        <i class="fa-regular fa-trash-can"></i> <span>Clear</span>
                                    </button>
                                </div>

                                <div id="cart-items" class="p-6 space-y-3 text-sm text-[#4A8B66] min-h-[200px] flex items-center justify-center flex-1">
                                    <span>Tap items to add</span>
                                </div>

                                <div class="p-6 bg-[#E8F3EC]/65 border-t border-[#CFE2D6] space-y-4">
                                    <div class="flex items-center justify-between text-lg font-bold text-[#132A1F]">
                                        <span>Total Due</span>
                                        <span id="summary-total" class="tabular-nums">₱0.00</span>
                                    </div>
                                    <!-- Non-overlapping Flexbox Currency Input -->
                                    <div class="flex items-center gap-3 px-4 min-h-[50px] bg-white border border-[#C5DFCE] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] transition">
                                        <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] text-sm font-bold flex items-center justify-center shrink-0">₱</div>
                                        <input type="number" step="0.01" id="customer-cash" placeholder="Cash Paid (defaults to exact)" aria-label="Amount Paid"
                                            class="w-full min-w-0 bg-transparent text-[15px] font-bold text-[#132A1F] placeholder:font-normal placeholder:text-[#5B8E71] focus:outline-none py-2.5 tabular-nums">
                                    </div>
                                    <button type="button" id="pay-btn" onclick="processReceipt()" class="btn-anim w-full min-h-[52px] bg-gradient-to-r <?php echo $shopTheme['primaryBtn']; ?> hover:opacity-95 text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] flex items-center justify-center gap-2.5 shadow-md cursor-pointer">
                                        <i class="fa-solid fa-check-double text-white/90"></i>
                                        <span>Complete Payment</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php elseif ($page === 'products' && $isAdmin): ?>
                        <div class="space-y-6">
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex items-center gap-3.5">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-boxes-stacked text-lg"></i>
                                    </div>
                                    <h1 class="font-header text-2xl font-bold text-[#132A1F]">Products</h1>
                                </div>
                                <span class="text-xs font-semibold bg-white text-[#132A1F] border border-[#CFE2D6] px-4 py-2 rounded-2xl tabular-nums">
                                    <?php echo count($products); ?> SKUs
                                </span>
                            </div>
                            <div class="bg-white rounded-3xl border border-[#CFE2D6] overflow-x-auto shadow-xs">
                                <table class="w-full text-left text-sm">
                                    <thead class="bg-[#F5FAF7] text-[11px] font-bold text-[#4A8B66] uppercase">
                                        <tr><th class="px-6 py-4 border-b border-[#E8F3EC]">SKU</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Item</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Category</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Price</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Stock</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#F0F6F2]">
                                        <?php foreach ($products as $prod): ?>
                                            <tr class="hover:bg-[#F5FAF7] transition">
                                                <td class="px-6 py-4 font-mono text-xs text-[#2E6F4D]"><?php echo e($prod['sku']); ?></td>
                                                <td class="px-6 py-4 font-semibold text-[#132A1F]"><?php echo e($prod['name']); ?></td>
                                                <td class="px-6 py-4 text-[#4A8B66]"><?php echo e($prod['category']); ?></td>
                                                <td class="px-6 py-4 font-bold tabular-nums">₱<?php echo number_format((float) $prod['selling_price'], 2); ?></td>
                                                <td class="px-6 py-4 font-bold tabular-nums"><?php echo (int) $prod['stock']; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php elseif ($page === 'users' && $isAdmin): ?>
                        <?php
                            $staffPerf = [];
                            foreach ($users as $u) {
                                $uid = (int) $u['id'];
                                $staffPerf[$uid] = [
                                    'id' => $uid,
                                    'name' => (string) $u['name'],
                                    'email' => (string) $u['email'],
                                    'role' => (string) $u['role'],
                                    'status' => (string) $u['status'],
                                    'sales' => 0.0,
                                    'profit' => 0.0,
                                    'collected' => 0.0,
                                    'owed' => 0.0,
                                    'txn_count' => 0,
                                    'items_sold' => 0,
                                    'txns' => [],
                                ];
                            }
                            foreach ($transactions as $t) {
                                $uid = (int) ($t['user_id'] ?? 0);
                                if (!isset($staffPerf[$uid])) {
                                    continue;
                                }
                                $qty = (int) $t['qty'];
                                $sell = (float) $t['selling_price'];
                                $cost = (float) $t['cost_price'];
                                $paid = (float) $t['amount_paid'];
                                $bill = $qty * $sell;
                                $profit = $qty * ($sell - $cost);
                                $staffPerf[$uid]['sales'] += $bill;
                                $staffPerf[$uid]['profit'] += $profit;
                                $staffPerf[$uid]['collected'] += $paid;
                                if ($paid < $bill) {
                                    $staffPerf[$uid]['owed'] += ($bill - $paid);
                                }
                                $staffPerf[$uid]['txn_count'] += 1;
                                $staffPerf[$uid]['items_sold'] += $qty;
                                $staffPerf[$uid]['txns'][] = [
                                    'id' => (string) $t['id'],
                                    'item' => (string) $t['item'],
                                    'qty' => $qty,
                                    'sales' => round($bill, 2),
                                    'profit' => round($profit, 2),
                                    'amount_paid' => round($paid, 2),
                                    'created_at' => (string) ($t['created_at'] ?? ''),
                                ];
                            }

                            $totalStaffSales = array_reduce($staffPerf, static fn($acc, $p) => $acc + $p['sales'], 0.0);
                            $totalStaffProfit = array_reduce($staffPerf, static fn($acc, $p) => $acc + $p['profit'], 0.0);
                            $totalStaffTxns = array_reduce($staffPerf, static fn($acc, $p) => $acc + $p['txn_count'], 0);

                            $maxStaffFin = 100.0;
                            $maxStaffTxns = 1;
                            foreach ($staffPerf as $p) {
                                $maxStaffFin = max($maxStaffFin, $p['sales'], $p['profit']);
                                $maxStaffTxns = max($maxStaffTxns, $p['txn_count']);
                            }

                            $defaultMonitoredId = null;
                            foreach ($staffPerf as $uid => $p) {
                                if ($p['role'] === 'Employee') {
                                    $defaultMonitoredId = $uid;
                                    break;
                                }
                            }
                            if ($defaultMonitoredId === null && count($staffPerf) > 0) {
                                $defaultMonitoredId = array_key_first($staffPerf);
                            }
                        ?>
                        <div class="space-y-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex items-center gap-3.5">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-user-gear text-lg"></i>
                                    </div>
                                    <div>
                                        <h1 class="font-header text-2xl font-bold text-[#132A1F]">Staff Monitoring</h1>
                                        <p class="text-xs font-medium text-[#2E6F4D]">Track each employee's sales, profits, and transactions in one place.</p>
                                    </div>
                                </div>
                                <span class="text-xs font-semibold bg-white text-[#132A1F] border border-[#CFE2D6] px-4 py-2 rounded-2xl tabular-nums w-fit">
                                    <?php echo count($users); ?> Members
                                </span>
                            </div>

                            <!-- 4-Column Staff Summary KPI Row -->
                            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 items-stretch">
                                <div class="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                                    <div class="w-11 h-11 rounded-2xl bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-users text-base"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs text-[#4A8B66] font-semibold">Team Members</p>
                                        <p class="text-2xl font-bold text-[#132A1F] tabular-nums"><?php echo count($users); ?></p>
                                    </div>
                                </div>
                                <div class="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                                    <div class="w-11 h-11 rounded-2xl bg-[#DDF2E5] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-money-bill-wave text-base"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs text-[#4A8B66] font-semibold">Total Sales</p>
                                        <p id="staff-kpi-sales" class="text-2xl font-bold text-[#132A1F] tabular-nums">₱<?php echo number_format($totalStaffSales, 0); ?></p>
                                    </div>
                                </div>
                                <div class="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-arrow-trend-up text-base"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs text-[#4A8B66] font-semibold">Total Profit</p>
                                        <p id="staff-kpi-profit" class="text-2xl font-bold text-[#2E6F4D] tabular-nums">₱<?php echo number_format($totalStaffProfit, 0); ?></p>
                                    </div>
                                </div>
                                <div class="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                                    <div class="w-11 h-11 rounded-2xl bg-[#1B3B2B] text-[#A7D7B8] flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-scroll text-base"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs text-[#4A8B66] font-semibold">Staff Txns</p>
                                        <p id="staff-kpi-txns" class="text-2xl font-bold text-[#132A1F] tabular-nums"><?php echo $totalStaffTxns; ?></p>
                                    </div>
                                </div>
                            </div>

                            <!-- Search & Role Filter -->
                            <div class="flex flex-col sm:flex-row gap-3.5 items-stretch sm:items-center justify-between">
                                <div class="flex items-center gap-3 px-4 min-h-[48px] w-full sm:w-80 bg-white border border-[#CFE2D6] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] transition">
                                    <i class="fa-solid fa-magnifying-glass text-[#4A8B66] text-sm shrink-0"></i>
                                    <input
                                        type="text"
                                        id="php-staff-search"
                                        oninput="filterPhpStaff()"
                                        placeholder="Search staff..."
                                        aria-label="Search staff"
                                        class="w-full min-w-0 bg-transparent text-sm text-[#132A1F] focus:outline-none py-2"
                                    >
                                </div>
                                <div class="flex gap-2">
                                    <button type="button" onclick="setStaffRoleFilter('all')" data-staff-role-btn="all" class="staff-role-btn px-4 py-2 text-xs font-semibold rounded-xl border border-[#1B3B2B] bg-[#1B3B2B] text-white transition cursor-pointer whitespace-nowrap shrink-0">All Staff</button>
                                    <button type="button" onclick="setStaffRoleFilter('Employee')" data-staff-role-btn="Employee" class="staff-role-btn px-4 py-2 text-xs font-semibold rounded-xl border border-[#CFE2D6] bg-white text-[#1B3B2B] transition cursor-pointer whitespace-nowrap shrink-0">Employee</button>
                                    <button type="button" onclick="setStaffRoleFilter('Admin')" data-staff-role-btn="Admin" class="staff-role-btn px-4 py-2 text-xs font-semibold rounded-xl border border-[#CFE2D6] bg-white text-[#1B3B2B] transition cursor-pointer whitespace-nowrap shrink-0">Admin</button>
                                </div>
                            </div>

                            <!-- Staff Performance Bar Graph Panel -->
                            <div class="bg-white rounded-3xl border border-[#CFE2D6] p-6 shadow-xs space-y-5">
                                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                                            <i class="fa-solid fa-chart-column text-base"></i>
                                        </div>
                                        <div>
                                            <h2 class="font-header text-base font-bold text-[#132A1F]">Staff Performance Bar Graph</h2>
                                            <p class="text-xs text-[#4A8B66]">Click any employee bar to inspect their transactions below</p>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <div id="staff-legend-financial" class="flex items-center gap-3 text-xs text-[#4A8B66]">
                                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-[#1B3B2B] inline-block"></span> Sales</span>
                                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-[#8AC4A1] inline-block"></span> Profit</span>
                                        </div>
                                        <div id="staff-legend-transactions" class="hidden flex items-center gap-3 text-xs text-[#4A8B66]">
                                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-[#2E6F4D] inline-block"></span> Transactions</span>
                                        </div>
                                        <div class="flex items-center gap-1 p-1 bg-[#F1F8F4] border border-[#CFE2D6] rounded-xl">
                                            <button type="button" id="staff-metric-btn-financial" onclick="setStaffChartMetric('financial')" class="px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer whitespace-nowrap shrink-0 bg-[#1B3B2B] text-white shadow-xs">Sales &amp; Profit</button>
                                            <button type="button" id="staff-metric-btn-transactions" onclick="setStaffChartMetric('transactions')" class="px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer whitespace-nowrap shrink-0 text-[#1B3B2B] hover:bg-white/70">Transactions</button>
                                        </div>
                                    </div>
                                </div>

                                <div class="overflow-x-auto no-scrollbar pb-1">
                                    <div class="flex items-end gap-4 min-w-max h-60 pt-6 border-b border-[#E8F3EC] pb-3 px-2">
                                        <?php foreach ($staffPerf as $uid => $p):
                                            $salesH = $maxStaffFin > 0 ? (int) round(($p['sales'] / $maxStaffFin) * 100) : 0;
                                            $profitH = $maxStaffFin > 0 ? (int) round((max(0, $p['profit']) / $maxStaffFin) * 100) : 0;
                                            $txnH = $maxStaffTxns > 0 ? (int) round(($p['txn_count'] / $maxStaffTxns) * 100) : 0;
                                            $salesBarPct = max($salesH, $p['sales'] > 0 ? 6 : 2);
                                            $profitBarPct = max($profitH, $p['profit'] > 0 ? 6 : 2);
                                            $txnBarPct = max($txnH, $p['txn_count'] > 0 ? 8 : 2);
                                            $isMon = ($uid === $defaultMonitoredId);
                                            $searchAttr = strtolower($p['name'] . ' ' . $p['email']);
                                        ?>
                                            <button
                                                type="button"
                                                onclick="selectMonitoredStaff(<?php echo $uid; ?>)"
                                                data-staff-bar="<?php echo $uid; ?>"
                                                data-staff-role="<?php echo e($p['role']); ?>"
                                                data-staff-search="<?php echo e($searchAttr); ?>"
                                                class="staff-bar-item flex flex-col items-center h-full justify-end gap-2 min-w-[104px] px-2.5 py-2 rounded-2xl transition cursor-pointer <?php echo $isMon ? 'bg-[#F2F9F5] ring-1 ring-[#2E6F4D]/35' : 'hover:bg-[#F8FCF9]'; ?>"
                                            >
                                                <div class="staff-bar-top-fin text-[11px] font-mono font-bold text-[#132A1F] tabular-nums whitespace-nowrap">₱<?php echo number_format($p['sales'], 0); ?></div>
                                                <div class="staff-bar-top-txn hidden text-[11px] font-mono font-bold text-[#132A1F] tabular-nums whitespace-nowrap"><?php echo $p['txn_count']; ?> txns</div>
                                                <div class="staff-bars-fin flex items-end gap-1.5 flex-1 w-full justify-center">
                                                    <div style="height: <?php echo $salesBarPct; ?>%" title="<?php echo e($p['name']); ?> Sales: ₱<?php echo number_format($p['sales'], 2); ?>" class="w-5 sm:w-6 bg-gradient-to-t from-[#132A1F] to-[#2E6F4D] rounded-t-lg transition-all"></div>
                                                    <div style="height: <?php echo $profitBarPct; ?>%" title="<?php echo e($p['name']); ?> Profit: ₱<?php echo number_format($p['profit'], 2); ?>" class="w-5 sm:w-6 bg-gradient-to-t from-[#4A8B66] to-[#9CD4B2] rounded-t-lg transition-all"></div>
                                                </div>
                                                <div class="staff-bars-txn hidden flex items-end gap-1.5 flex-1 w-full justify-center">
                                                    <div style="height: <?php echo $txnBarPct; ?>%" title="<?php echo e($p['name']); ?>: <?php echo $p['txn_count']; ?> transactions (<?php echo $p['items_sold']; ?> items)" class="w-9 bg-gradient-to-t from-[#132A1F] via-[#2E6F4D] to-[#68BA8A] rounded-t-lg transition-all"></div>
                                                </div>
                                                <div class="text-center max-w-[96px]">
                                                    <div class="text-xs font-bold text-[#132A1F] truncate"><?php echo e($p['name']); ?></div>
                                                    <div class="staff-bar-sub-fin text-[11px] text-[#4A8B66] tabular-nums">P: ₱<?php echo number_format($p['profit'], 0); ?></div>
                                                    <div class="staff-bar-sub-txn hidden text-[11px] text-[#4A8B66] tabular-nums"><?php echo $p['items_sold']; ?> items</div>
                                                </div>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- All-In-One Staff Table -->
                            <div class="bg-white rounded-3xl border border-[#CFE2D6] overflow-x-auto shadow-xs">
                                <table class="w-full text-left text-sm">
                                    <thead class="bg-[#F5FAF7] text-[11px] font-bold text-[#4A8B66] uppercase">
                                        <tr>
                                            <th class="px-6 py-4 border-b border-[#E8F3EC]">Staff Member</th>
                                            <th class="px-6 py-4 border-b border-[#E8F3EC]">Role / Status</th>
                                            <th class="px-6 py-4 border-b border-[#E8F3EC] text-right">Transactions</th>
                                            <th class="px-6 py-4 border-b border-[#E8F3EC] text-right">Sales</th>
                                            <th class="px-6 py-4 border-b border-[#E8F3EC] text-right">Profit</th>
                                            <th class="px-6 py-4 border-b border-[#E8F3EC] text-right">Monitor</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#F0F6F2]">
                                        <?php foreach ($staffPerf as $uid => $p):
                                            $isMon = ($uid === $defaultMonitoredId);
                                            $searchAttr = strtolower($p['name'] . ' ' . $p['email']);
                                        ?>
                                            <tr
                                                data-staff-row="<?php echo $uid; ?>"
                                                data-staff-role="<?php echo e($p['role']); ?>"
                                                data-staff-search="<?php echo e($searchAttr); ?>"
                                                class="staff-table-row transition <?php echo $isMon ? 'bg-[#F2F9F5]' : 'hover:bg-[#F5FAF7]'; ?>"
                                            >
                                                <td class="px-6 py-4">
                                                    <div class="font-semibold text-[#132A1F]"><?php echo e($p['name']); ?></div>
                                                    <div class="font-mono text-xs text-[#4A8B66]"><?php echo e($p['email']); ?></div>
                                                </td>
                                                <td class="px-6 py-4 text-xs font-semibold">
                                                    <span class="text-[#132A1F]"><?php echo e($p['role']); ?></span>
                                                    <span class="mx-1.5 text-[#9DC4AE]">·</span>
                                                    <span class="<?php echo $p['status'] === 'Active' ? 'text-[#2E6F4D]' : 'text-rose-600'; ?>"><?php echo e($p['status']); ?></span>
                                                </td>
                                                <td class="px-6 py-4 text-right font-mono tabular-nums text-xs">
                                                    <span class="font-bold text-[#132A1F]"><?php echo $p['txn_count']; ?></span>
                                                    <span class="text-[#4A8B66]"> · <?php echo $p['items_sold']; ?> items</span>
                                                </td>
                                                <td class="px-6 py-4 text-right font-bold tabular-nums text-[#132A1F]">₱<?php echo number_format($p['sales'], 2); ?></td>
                                                <td class="px-6 py-4 text-right font-bold tabular-nums text-[#2E6F4D]">₱<?php echo number_format($p['profit'], 2); ?></td>
                                                <td class="px-6 py-4 text-right">
                                                    <button
                                                        type="button"
                                                        onclick="selectMonitoredStaff(<?php echo $uid; ?>)"
                                                        data-staff-eye="<?php echo $uid; ?>"
                                                        aria-label="Monitor employee transactions"
                                                        class="p-2.5 rounded-xl cursor-pointer inline-flex transition <?php echo $isMon ? 'bg-[#1B3B2B] text-white' : 'bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F]'; ?>"
                                                    >
                                                        <i class="fa-regular fa-eye text-sm"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Selected Staff Member Transaction Breakdown -->
                            <div id="staff-inspector-card" class="bg-white rounded-3xl border border-[#CFE2D6] shadow-xs overflow-hidden">
                                <div class="px-6 py-4 border-b border-[#E8F3EC] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <h3 id="staff-inspector-title" class="font-header font-bold text-base text-[#132A1F]">Staff Transactions</h3>
                                        <p id="staff-inspector-meta" class="text-xs text-[#4A8B66] tabular-nums"></p>
                                    </div>
                                    <span id="staff-inspector-owed" class="hidden text-xs font-bold text-amber-700 tabular-nums"></span>
                                </div>
                                <div id="staff-inspector-body" class="overflow-x-auto no-scrollbar"></div>
                            </div>
                        </div>
                    <?php elseif ($page === 'transactions'): ?>
                        <div class="space-y-6">
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex items-center gap-3.5">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-scroll text-lg"></i>
                                    </div>
                                    <h1 class="font-header text-2xl font-bold text-[#132A1F]">Ledger</h1>
                                </div>
                                <span class="text-xs font-semibold bg-white text-[#132A1F] border border-[#CFE2D6] px-4 py-2 rounded-2xl tabular-nums">
                                    <?php echo count($transactions); ?> Records
                                </span>
                            </div>
                            <div class="bg-white rounded-3xl border border-[#CFE2D6] overflow-x-auto shadow-xs">
                                <table class="w-full text-left text-sm">
                                    <thead class="bg-[#F5FAF7] text-[11px] font-bold text-[#4A8B66] uppercase">
                                        <tr><th class="px-6 py-4 border-b border-[#E8F3EC]">ID</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Item</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Qty</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Total</th><th class="px-6 py-4 border-b border-[#E8F3EC]">Paid</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#F0F6F2]">
                                        <?php foreach ($transactions as $t): ?>
                                            <tr class="hover:bg-[#F5FAF7] transition">
                                                <td class="px-6 py-4 font-mono text-xs text-[#2E6F4D]"><?php echo e($t['id']); ?></td>
                                                <td class="px-6 py-4 font-semibold text-[#132A1F]"><?php echo e($t['item']); ?></td>
                                                <td class="px-6 py-4 tabular-nums"><?php echo (int) $t['qty']; ?></td>
                                                <td class="px-6 py-4 font-bold tabular-nums">₱<?php echo number_format((int) $t['qty'] * (float) $t['selling_price'], 2); ?></td>
                                                <td class="px-6 py-4 font-semibold text-[#2E6F4D] tabular-nums">₱<?php echo number_format((float) $t['amount_paid'], 2); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php elseif ($page === 'settings' && $isAdmin): ?>
                        <div class="space-y-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex items-center gap-3.5">
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?php echo $shopTheme['primaryBtn']; ?> text-white flex items-center justify-center shrink-0 shadow-sm">
                                        <i class="fa-solid fa-gear text-lg"></i>
                                    </div>
                                    <div>
                                        <h1 class="font-header text-2xl font-bold text-[#132A1F]">Settings</h1>
                                        <p class="text-xs text-[#2E6F4D] font-medium">Manage shop theme, employee access codes, and isolated workspace data.</p>
                                    </div>
                                </div>
                                <div class="bg-white border border-[#CFE2D6] rounded-2xl px-4 py-2.5 inline-flex items-center gap-2.5 text-xs font-semibold text-[#132A1F] shadow-xs w-fit">
                                    <i class="fa-solid fa-database text-[#2E6F4D] shrink-0"></i>
                                    <span>Isolated Store: <?php echo e((string) ($authUser['storage_key'] ?? "shop_{$shopId}")); ?></span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
                                <!-- Shop Theme Selector -->
                                <div class="bg-white rounded-3xl border border-[#CFE2D6] p-6 sm:p-7 shadow-xs flex flex-col justify-between gap-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                                            <i class="fa-solid fa-palette text-base"></i>
                                        </div>
                                        <div>
                                            <h2 class="font-header font-bold text-lg text-[#132A1F]">Shop Theme</h2>
                                            <p class="text-xs text-[#4A8B66]">Active style: <span class="font-bold text-[#132A1F]"><?php echo e($shopTheme['name']); ?></span></p>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <?php foreach ($phpThemes as $tid => $tcfg): ?>
                                            <?php $isSelTheme = ($tid === $shopTheme['id']); ?>
                                            <button type="button" onclick="switchShopTheme('<?php echo e($tid); ?>')"
                                                class="btn-anim text-left p-4 rounded-2xl border cursor-pointer flex flex-col gap-2.5 <?php echo $isSelTheme ? 'border-[#132A1F] bg-[#F2F9F5] ring-2 ring-[#2E6F4D]/30 shadow-xs' : 'border-[#D4E6DA] bg-white hover:bg-[#F8FCF9]'; ?>">
                                                <div class="flex items-center justify-between gap-2 w-full">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="w-4 h-4 rounded-full border border-black/10" style="background: <?php echo e($tcfg['hexDark']); ?>"></span>
                                                        <span class="w-4 h-4 rounded-full border border-black/10" style="background: <?php echo e($tcfg['hexPrimary']); ?>"></span>
                                                        <span class="w-4 h-4 rounded-full border border-black/10" style="background: <?php echo e($tcfg['hexLight']); ?>"></span>
                                                    </div>
                                                    <?php if ($isSelTheme): ?>
                                                        <span class="w-5 h-5 rounded-full bg-[#132A1F] text-white flex items-center justify-center">
                                                            <i class="fa-solid fa-check text-[10px]"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <div class="font-header font-bold text-sm text-[#132A1F]"><?php echo e($tcfg['name']); ?></div>
                                                    <div class="text-xs text-[#4A8B66]"><?php echo e($tcfg['tagline']); ?></div>
                                                </div>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Employee Join Code -->
                                <div class="bg-white rounded-3xl border border-[#CFE2D6] p-6 sm:p-7 shadow-xs flex flex-col justify-between gap-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                                            <i class="fa-solid fa-key text-base"></i>
                                        </div>
                                        <div>
                                            <h2 class="font-header font-bold text-lg text-[#132A1F]">Employee Join Code</h2>
                                            <p class="text-xs text-[#4A8B66]">Share with cashiers so they can join your store only</p>
                                        </div>
                                    </div>

                                    <div class="bg-gradient-to-br from-[#F4FAF6] to-[#E8F3EC] border border-[#CFE2D6] rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                        <div>
                                            <div class="text-[11px] font-semibold text-[#4A8B66] uppercase tracking-wide">Active Code</div>
                                            <div id="shop-join-code" class="font-mono font-extrabold text-2xl text-[#132A1F] tracking-wider tabular-nums mt-0.5"><?php echo e($authUser['shop_join_code']); ?></div>
                                        </div>
                                        <div class="flex items-center gap-2.5">
                                            <button type="button" id="copy-code-btn" onclick="copyJoinCode()" class="btn-anim min-h-[42px] bg-white hover:bg-[#F5FAF7] border border-[#CFE2D6] text-[#132A1F] text-xs font-semibold px-4 py-2 rounded-xl flex items-center gap-2 cursor-pointer">
                                                <i class="fa-regular fa-copy"></i> <span>Copy Code</span>
                                            </button>
                                            <button type="button" onclick="regenerateJoinCode()" class="btn-anim min-h-[42px] bg-gradient-to-r <?php echo $shopTheme['primaryBtn']; ?> text-white text-xs font-semibold px-4 py-2 rounded-xl flex items-center gap-2 cursor-pointer shadow-xs">
                                                <i class="fa-solid fa-rotate"></i> <span>Rotate</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="text-xs text-[#4A8B66] bg-[#F8FCF9] border border-[#E8F3EC] rounded-2xl p-4 leading-relaxed">
                                        Employees joining with this code access POS Counter, Dashboard, and Ledger only. Products, Staff, and Settings stay restricted to Admins.
                                    </div>
                                </div>
                            </div>

                            <!-- Danger Zone -->
                            <div class="bg-white rounded-3xl border border-rose-200 p-6 sm:p-7 shadow-xs space-y-5">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-triangle-exclamation text-base"></i>
                                    </div>
                                    <div>
                                        <h2 class="font-header font-bold text-lg text-[#132A1F]">Danger Zone</h2>
                                        <p class="text-xs text-rose-700">Permanent deletion removes isolated shop files or tables and cannot be undone.</p>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div class="border border-rose-200 bg-rose-50/40 rounded-2xl p-5 flex flex-col justify-between gap-4">
                                        <div class="space-y-1">
                                            <h3 class="font-header font-bold text-sm text-[#132A1F]">Delete This POS</h3>
                                            <p class="text-xs text-[#4A8B66] leading-relaxed">
                                                Permanently erases <span class="font-semibold text-[#132A1F]"><?php echo e($authUser['shop_name']); ?></span>, its isolated store/tables, products, ledger, and team access.
                                            </p>
                                        </div>
                                        <button type="button" onclick="openDangerModal('delete_pos')" class="btn-anim min-h-[44px] bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold px-4 py-2.5 rounded-xl flex items-center justify-center gap-2 cursor-pointer w-fit">
                                            <i class="fa-regular fa-trash-can"></i> <span>Delete This POS</span>
                                        </button>
                                    </div>

                                    <div class="border border-rose-200 bg-rose-50/40 rounded-2xl p-5 flex flex-col justify-between gap-4">
                                        <div class="space-y-1">
                                            <h3 class="font-header font-bold text-sm text-[#132A1F]">Delete Account</h3>
                                            <p class="text-xs text-[#4A8B66] leading-relaxed">
                                                Removes your user account (<span class="font-mono"><?php echo e($authUser['email']); ?></span>). If you are the sole Admin, your isolated shop store is deleted too.
                                            </p>
                                        </div>
                                        <button type="button" onclick="openDangerModal('delete_account')" class="btn-anim min-h-[44px] bg-white hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-300 text-xs font-bold px-4 py-2.5 rounded-xl flex items-center justify-center gap-2 cursor-pointer w-fit">
                                            <i class="fa-regular fa-trash-can"></i> <span>Delete Account</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Danger Zone macOS Confirmation Modal -->
    <div id="danger-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-5 backdrop-blur-md">
        <form id="danger-form" onsubmit="submitDangerModal(event)" class="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-rose-200">
            <div class="p-4 bg-rose-900 text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-[#FF5F56]"></span>
                    <span class="w-3 h-3 rounded-full bg-[#FFBD2E]"></span>
                    <span class="w-3 h-3 rounded-full bg-[#27C93F]"></span>
                    <h3 id="danger-modal-title" class="font-header font-bold text-sm ml-2">Confirm Delete</h3>
                </div>
                <button type="button" onclick="closeDangerModal()" class="text-rose-200 hover:text-white cursor-pointer" aria-label="Close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <p id="danger-modal-desc" class="text-sm text-[#132A1F] leading-relaxed"></p>
                <div id="danger-modal-error" class="hidden p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold"></div>
                <label class="block space-y-1.5">
                    <span class="text-xs font-semibold text-[#4A8B66]">Type DELETE to confirm</span>
                    <input type="text" id="danger-confirm-input" required placeholder="DELETE"
                        class="w-full min-h-[46px] border border-rose-200 rounded-2xl px-4 py-2.5 text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-rose-500">
                </label>
            </div>
            <div class="bg-rose-50 px-6 py-4 flex justify-end gap-2.5">
                <button type="button" onclick="closeDangerModal()" class="btn-anim bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">Cancel</button>
                <button type="submit" id="danger-submit-btn" class="btn-anim bg-rose-600 hover:bg-rose-700 text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer">Confirm Delete</button>
            </div>
        </form>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
        let cart = [];

        async function apiPost(action, payload) {
            const res = await fetch(`?action=${encodeURIComponent(action)}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || 'Request failed');
            return data;
        }

        let activeCategory = 'all';

        function toggleCategoryMenu(forceState) {
            const menu = document.getElementById('php-cat-menu');
            const chev = document.getElementById('php-cat-chevron');
            const trig = document.getElementById('php-cat-trigger');
            if (!menu) return;
            const shouldOpen = typeof forceState === 'boolean' ? forceState : menu.classList.contains('hidden');
            menu.classList.toggle('hidden', !shouldOpen);
            if (chev) chev.style.transform = shouldOpen ? 'rotate(180deg)' : 'rotate(0deg)';
            if (trig) trig.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
        }

        function selectCategoryFilter(catValue, label) {
            activeCategory = catValue;
            const labelEl = document.getElementById('php-cat-label');
            if (labelEl) labelEl.textContent = label;
            document.querySelectorAll('.php-cat-opt').forEach((btn) => {
                const isSel = btn.getAttribute('data-cat') === catValue;
                const check = btn.querySelector('.fa-check');
                if (isSel) {
                    btn.className = 'php-cat-opt w-full text-left px-3.5 py-2.5 rounded-2xl text-sm font-semibold bg-gradient-to-r from-[#132A1F] to-[#2E6F4D] text-white flex items-center justify-between cursor-pointer';
                    if (check) check.classList.remove('hidden');
                } else {
                    btn.className = 'php-cat-opt w-full text-left px-3.5 py-2.5 rounded-2xl text-sm font-medium text-[#132A1F] hover:bg-[#E8F3EC] flex items-center justify-between cursor-pointer';
                    if (check) check.classList.add('hidden');
                }
            });
            toggleCategoryMenu(false);
            applyCatalogFilters();
        }

        document.addEventListener('click', (e) => {
            const wrap = document.getElementById('php-cat-combo');
            if (wrap && !wrap.contains(e.target)) {
                toggleCategoryMenu(false);
            }
        });

        function applyCatalogFilters() {
            const searchEl = document.getElementById('catalog-search');
            const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
            document.querySelectorAll('.catalog-card').forEach((card) => {
                const hay = card.getAttribute('data-search') || '';
                const cat = card.getAttribute('data-category') || '';
                const matchesQuery = q === '' || hay.includes(q);
                const matchesCat = activeCategory === 'all' || cat === activeCategory;
                card.classList.toggle('hidden', !(matchesQuery && matchesCat));
            });
        }

        function addToCart(p) {
            const existing = cart.find(i => i.sku === p.sku);
            if (existing) existing.qty += 1;
            else cart.push({ sku: p.sku, name: p.name, selling_price: parseFloat(p.selling_price), qty: 1 });
            renderCart();
        }

        function clearCart() {
            cart = [];
            renderCart();
        }

        function escapeHtml(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function renderCart() {
            const el = document.getElementById('cart-items');
            if (!el) return;
            if (!cart.length) {
                el.className = 'p-6 space-y-3 text-sm text-[#4A8B66] min-h-[200px] flex items-center justify-center flex-1';
                el.innerHTML = '<span>Tap items to add</span>';
                document.getElementById('summary-total').textContent = '₱0.00';
                return;
            }
            el.className = 'p-6 space-y-3 text-sm text-[#132A1F] flex-1 overflow-y-auto';
            el.innerHTML = cart.map((i, idx) => `
                <div class="flex items-center justify-between bg-[#F5FAF7] border border-[#CFE2D6] rounded-2xl px-4 py-3">
                    <div class="min-w-0">
                        <div class="font-bold truncate">${escapeHtml(i.name)}</div>
                        <div class="text-xs text-[#4A8B66] font-mono">x${i.qty} · ₱${i.selling_price.toFixed(2)}</div>
                    </div>
                    <div class="flex items-center gap-3 ml-3">
                        <span class="font-bold tabular-nums">₱${(i.qty * i.selling_price).toFixed(2)}</span>
                        <button type="button" onclick="removeItem(${idx})" class="btn-anim text-rose-600 hover:bg-rose-50 w-8 h-8 rounded-xl flex items-center justify-center cursor-pointer" aria-label="Remove">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                </div>
            `).join('');
            const total = cart.reduce((s, i) => s + i.qty * i.selling_price, 0);
            document.getElementById('summary-total').textContent = `₱${total.toFixed(2)}`;
        }

        function removeItem(idx) {
            cart.splice(idx, 1);
            renderCart();
        }

        async function processReceipt() {
            if (!cart.length) return;
            const btn = document.getElementById('pay-btn');
            if (btn) btn.disabled = true;
            try {
                const total = cart.reduce((s, i) => s + i.qty * i.selling_price, 0);
                const rawPaid = document.getElementById('customer-cash').value;
                const paid = rawPaid === '' ? total : parseFloat(rawPaid || '0');
                await apiPost('checkout', { items: cart.map(i => ({ sku: i.sku, qty: i.qty })), amount_paid: paid });
                window.location.reload();
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        function copyJoinCode() {
            const code = document.getElementById('shop-join-code')?.textContent || '';
            navigator.clipboard?.writeText(code);
            const btn = document.getElementById('copy-code-btn');
            if (btn) {
                btn.innerHTML = '<i class="fa-solid fa-check text-[#2E6F4D]"></i> <span>Copied</span>';
                setTimeout(() => {
                    btn.innerHTML = '<i class="fa-regular fa-copy"></i> <span>Copy Code</span>';
                }, 1500);
            }
        }

        async function regenerateJoinCode() {
            const data = await apiPost('regenerate_join_code', {});
            const el = document.getElementById('shop-join-code');
            if (el && data.join_code) el.textContent = data.join_code;
        }

        async function switchShopTheme(themeId) {
            await apiPost('update_theme', { theme: themeId });
            window.location.reload();
        }

        let currentDangerAction = null;

        function openDangerModal(action) {
            currentDangerAction = action;
            const modal = document.getElementById('danger-modal');
            const title = document.getElementById('danger-modal-title');
            const desc = document.getElementById('danger-modal-desc');
            const err = document.getElementById('danger-modal-error');
            const input = document.getElementById('danger-confirm-input');
            if (err) {
                err.textContent = '';
                err.classList.add('hidden');
            }
            if (input) input.value = '';
            if (title) title.textContent = action === 'delete_pos' ? 'Delete This POS' : 'Delete Account';
            if (desc) {
                desc.textContent = action === 'delete_pos'
                    ? <?php echo json_encode('This will permanently delete ' . $authUser['shop_name'] . ' and its isolated shop store (' . ($authUser['storage_key'] ?? "shop_{$shopId}") . ').'); ?>
                    : <?php echo json_encode('This will permanently remove your account (' . $authUser['email'] . ') and sign you out.'); ?>;
            }
            modal?.classList.remove('hidden');
        }

        function closeDangerModal() {
            currentDangerAction = null;
            document.getElementById('danger-modal')?.classList.add('hidden');
        }

        async function submitDangerModal(e) {
            e.preventDefault();
            if (!currentDangerAction) return;
            const confirmVal = (document.getElementById('danger-confirm-input')?.value || '').trim().toUpperCase();
            const err = document.getElementById('danger-modal-error');
            const btn = document.getElementById('danger-submit-btn');
            if (confirmVal !== 'DELETE') {
                if (err) {
                    err.textContent = 'Type DELETE to confirm.';
                    err.classList.remove('hidden');
                }
                return;
            }
            if (btn) btn.disabled = true;
            try {
                await apiPost(currentDangerAction, { confirm: confirmVal });
                window.location.href = 'login.php';
            } catch (ex) {
                if (err) {
                    err.textContent = ex.message || 'Deletion failed.';
                    err.classList.remove('hidden');
                }
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        function updateDashboardClock() {
            const timeEl = document.getElementById('dash-browser-time');
            const dateEl = document.getElementById('dash-browser-date');
            if (!timeEl && !dateEl) return;
            const now = new Date();
            if (timeEl) {
                timeEl.textContent = now.toLocaleTimeString([], {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                });
            }
            if (dateEl) {
                dateEl.textContent = now.toLocaleDateString([], {
                    weekday: 'short',
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric',
                });
            }
        }
        updateDashboardClock();
        setInterval(updateDashboardClock, 1000);

        <?php if ($page === 'users' && $isAdmin): ?>
        const STAFF_MONITOR_DATA = <?php echo json_encode(array_values($staffPerf ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        let currentStaffMetric = 'financial';
        let currentStaffRoleFilter = 'all';
        let currentMonitoredId = <?php echo json_encode($defaultMonitoredId ?? null); ?>;

        function setStaffChartMetric(metric) {
            currentStaffMetric = metric === 'transactions' ? 'transactions' : 'financial';
            const finBtn = document.getElementById('staff-metric-btn-financial');
            const txnBtn = document.getElementById('staff-metric-btn-transactions');
            const legFin = document.getElementById('staff-legend-financial');
            const legTxn = document.getElementById('staff-legend-transactions');
            if (finBtn && txnBtn) {
                finBtn.className = `px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer whitespace-nowrap shrink-0 ${currentStaffMetric === 'financial' ? 'bg-[#1B3B2B] text-white shadow-xs' : 'text-[#1B3B2B] hover:bg-white/70'}`;
                txnBtn.className = `px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer whitespace-nowrap shrink-0 ${currentStaffMetric === 'transactions' ? 'bg-[#1B3B2B] text-white shadow-xs' : 'text-[#1B3B2B] hover:bg-white/70'}`;
            }
            if (legFin) legFin.classList.toggle('hidden', currentStaffMetric !== 'financial');
            if (legTxn) legTxn.classList.toggle('hidden', currentStaffMetric !== 'transactions');

            document.querySelectorAll('.staff-bar-top-fin, .staff-bars-fin, .staff-bar-sub-fin').forEach((el) => {
                el.classList.toggle('hidden', currentStaffMetric !== 'financial');
            });
            document.querySelectorAll('.staff-bar-top-txn, .staff-bars-txn, .staff-bar-sub-txn').forEach((el) => {
                el.classList.toggle('hidden', currentStaffMetric !== 'transactions');
            });
        }

        function setStaffRoleFilter(role) {
            currentStaffRoleFilter = role;
            document.querySelectorAll('.staff-role-btn').forEach((btn) => {
                const isSel = btn.getAttribute('data-staff-role-btn') === role;
                btn.className = `staff-role-btn px-4 py-2 text-xs font-semibold rounded-xl border transition cursor-pointer whitespace-nowrap shrink-0 ${isSel ? 'border-[#1B3B2B] bg-[#1B3B2B] text-white' : 'border-[#CFE2D6] bg-white text-[#1B3B2B]'}`;
            });
            filterPhpStaff();
        }

        function filterPhpStaff() {
            const q = (document.getElementById('php-staff-search')?.value || '').trim().toLowerCase();
            let filteredSales = 0;
            let filteredProfit = 0;
            let filteredTxns = 0;
            let firstVisibleId = null;
            let currentStillVisible = false;

            document.querySelectorAll('[data-staff-bar]').forEach((bar) => {
                const uid = parseInt(bar.getAttribute('data-staff-bar') || '0', 10);
                const role = bar.getAttribute('data-staff-role') || '';
                const hay = bar.getAttribute('data-staff-search') || '';
                const match = (currentStaffRoleFilter === 'all' || role === currentStaffRoleFilter) && (q === '' || hay.includes(q));
                bar.classList.toggle('hidden', !match);
                if (match) {
                    if (firstVisibleId === null) firstVisibleId = uid;
                    if (uid === currentMonitoredId) currentStillVisible = true;
                    const entry = STAFF_MONITOR_DATA.find((x) => x.id === uid);
                    if (entry) {
                        filteredSales += entry.sales;
                        filteredProfit += entry.profit;
                        filteredTxns += entry.txn_count;
                    }
                }
            });

            document.querySelectorAll('[data-staff-row]').forEach((row) => {
                const role = row.getAttribute('data-staff-role') || '';
                const hay = row.getAttribute('data-staff-search') || '';
                const match = (currentStaffRoleFilter === 'all' || role === currentStaffRoleFilter) && (q === '' || hay.includes(q));
                row.classList.toggle('hidden', !match);
            });

            const salesEl = document.getElementById('staff-kpi-sales');
            const profitEl = document.getElementById('staff-kpi-profit');
            const txnsEl = document.getElementById('staff-kpi-txns');
            if (salesEl) salesEl.textContent = `₱${Math.round(filteredSales).toLocaleString()}`;
            if (profitEl) profitEl.textContent = `₱${Math.round(filteredProfit).toLocaleString()}`;
            if (txnsEl) txnsEl.textContent = String(filteredTxns);

            if (!currentStillVisible && firstVisibleId !== null) {
                selectMonitoredStaff(firstVisibleId);
            }
        }

        function selectMonitoredStaff(userId) {
            currentMonitoredId = userId;
            document.querySelectorAll('[data-staff-bar]').forEach((bar) => {
                const uid = parseInt(bar.getAttribute('data-staff-bar') || '0', 10);
                bar.classList.toggle('bg-[#F2F9F5]', uid === userId);
                bar.classList.toggle('ring-1', uid === userId);
                bar.classList.toggle('ring-[#2E6F4D]/35', uid === userId);
                bar.classList.toggle('hover:bg-[#F8FCF9]', uid !== userId);
            });
            document.querySelectorAll('[data-staff-row]').forEach((row) => {
                const uid = parseInt(row.getAttribute('data-staff-row') || '0', 10);
                row.classList.toggle('bg-[#F2F9F5]', uid === userId);
                row.classList.toggle('hover:bg-[#F5FAF7]', uid !== userId);
            });
            document.querySelectorAll('[data-staff-eye]').forEach((btn) => {
                const uid = parseInt(btn.getAttribute('data-staff-eye') || '0', 10);
                btn.className = `p-2.5 rounded-xl cursor-pointer inline-flex transition ${uid === userId ? 'bg-[#1B3B2B] text-white' : 'bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F]'}`;
            });

            const entry = STAFF_MONITOR_DATA.find((x) => x.id === userId);
            const titleEl = document.getElementById('staff-inspector-title');
            const metaEl = document.getElementById('staff-inspector-meta');
            const owedEl = document.getElementById('staff-inspector-owed');
            const bodyEl = document.getElementById('staff-inspector-body');
            if (!entry || !bodyEl) return;

            if (titleEl) titleEl.textContent = `${entry.name} · Transactions & Performance`;
            if (metaEl) metaEl.textContent = `${entry.role} · ${entry.txn_count} transactions · Sales ₱${entry.sales.toFixed(2)} · Profit ₱${entry.profit.toFixed(2)}`;
            if (owedEl) {
                if (entry.owed > 0) {
                    owedEl.textContent = `Uncollected: ₱${entry.owed.toFixed(2)}`;
                    owedEl.classList.remove('hidden');
                } else {
                    owedEl.classList.add('hidden');
                }
            }

            if (!entry.txns.length) {
                bodyEl.innerHTML = `<div class="p-8 text-center text-xs text-[#4A8B66]">No POS transactions recorded for ${escapeHtml(entry.name)} yet.</div>`;
                return;
            }

            bodyEl.innerHTML = `
                <table class="w-full text-left border-collapse">
                    <thead class="bg-[#F5FAF7] text-[11px] font-semibold text-[#4A8B66] uppercase">
                        <tr>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC]">Receipt ID</th>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC]">Item</th>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC] text-right">Qty</th>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC] text-right">Sales</th>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC] text-right">Profit</th>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC]">Date</th>
                            <th class="px-6 py-3.5 border-b border-[#E8F3EC]">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F6F2] text-sm text-[#132A1F]">
                        ${entry.txns.map((t) => {
                            const owed = Math.max(0, t.sales - t.amount_paid);
                            return `
                                <tr class="hover:bg-[#F5FAF7]">
                                    <td class="px-6 py-3.5 font-mono text-xs text-[#4A8B66]">${escapeHtml(t.id)}</td>
                                    <td class="px-6 py-3.5 font-semibold">${escapeHtml(t.item)}</td>
                                    <td class="px-6 py-3.5 text-right tabular-nums">${t.qty}</td>
                                    <td class="px-6 py-3.5 text-right font-bold tabular-nums">₱${t.sales.toFixed(2)}</td>
                                    <td class="px-6 py-3.5 text-right font-bold text-[#2E6F4D] tabular-nums">₱${t.profit.toFixed(2)}</td>
                                    <td class="px-6 py-3.5 text-xs text-[#4A8B66] tabular-nums">${escapeHtml(t.created_at)}</td>
                                    <td class="px-6 py-3.5 text-xs font-bold ${owed > 0.01 ? 'text-amber-700' : 'text-[#2E6F4D]'}">${owed > 0.01 ? `Owed ₱${owed.toFixed(2)}` : 'Paid'}</td>
                                </tr>
                            `;
                        }).join('')}
                    </tbody>
                </table>
            `;
        }

        if (currentMonitoredId !== null) {
            selectMonitoredStaff(currentMonitoredId);
        }
        <?php endif; ?>
    </script>
</body>
</html>

<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (current_user() !== null) {
    redirect_to('pos');
}

$mode = ($_GET['mode'] ?? 'owner') === 'employee' ? 'employee' : 'owner';
$error = '';
$nameValue = '';
$emailValue = '';
$shopNameValue = '';
$joinCodeValue = '';
$themeValue = 'sage';
$initialOwnerStep = 1;

$shopThemes = [
    'sage' => [
        'id' => 'sage',
        'name' => 'Sage Forest',
        'tagline' => 'Balanced nature greens',
        'aside' => 'from-[#0B1D14] via-[#173626] to-[#296346]',
        'canvas' => 'from-[#CBE7D5] via-[#E5F3EA] to-[#F6FBF8]',
        'btn' => 'from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D]',
        'hexDark' => '#0B1D14',
        'hexPrimary' => '#2E6F4D',
        'hexLight' => '#A7D7B8',
    ],
    'emerald' => [
        'id' => 'emerald',
        'name' => 'Mint Emerald',
        'tagline' => 'Crisp teal & bright mint',
        'aside' => 'from-[#072220] via-[#0F4A43] to-[#167A6E]',
        'canvas' => 'from-[#C7ECE6] via-[#E4F7F4] to-[#F5FCFB]',
        'btn' => 'from-[#0A2E2A] via-[#0F524A] to-[#167D70]',
        'hexDark' => '#072220',
        'hexPrimary' => '#0F766E',
        'hexLight' => '#99E6DA',
    ],
    'olive' => [
        'id' => 'olive',
        'name' => 'Olive Grove',
        'tagline' => 'Warm botanical moss',
        'aside' => 'from-[#182111] via-[#314521] to-[#4E6B34]',
        'canvas' => 'from-[#DCE6CB] via-[#EEF3E4] to-[#F9FBF5]',
        'btn' => 'from-[#1F2B16] via-[#344A23] to-[#4F6D35]',
        'hexDark' => '#182111',
        'hexPrimary' => '#4F6D35',
        'hexLight' => '#C9DF9F',
    ],
    'slate' => [
        'id' => 'slate',
        'name' => 'Nordic Slate',
        'tagline' => 'Executive pine & mist',
        'aside' => 'from-[#0F1D24] via-[#1F3B47] to-[#2E5B6B]',
        'canvas' => 'from-[#CFE2EA] via-[#E8F2F6] to-[#F6FAFC]',
        'btn' => 'from-[#13262E] via-[#1F3F4C] to-[#2E5E70]',
        'hexDark' => '#0F1D24',
        'hexPrimary' => '#2E5E70',
        'hexLight' => '#A4D3E0',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $mode = ($_POST['account_type'] ?? 'owner') === 'employee' ? 'employee' : 'owner';
    $nameValue = trim((string) ($_POST['name'] ?? ''));
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $shopNameValue = trim((string) ($_POST['shop_name'] ?? ''));
    $joinCodeValue = strtoupper(trim((string) ($_POST['join_code'] ?? '')));
    $themeValue = store_valid_theme((string) ($_POST['shop_theme'] ?? 'sage'));

    if ($mode === 'owner' && mb_strlen($shopNameValue) >= 2) {
        $initialOwnerStep = 2;
    }

    if (!verify_csrf($csrf)) {
        $error = 'Session expired. Refresh and retry.';
    } elseif ($mode === 'owner' && mb_strlen($shopNameValue) < 2) {
        $error = 'Enter shop name (2+ chars).';
        $initialOwnerStep = 1;
    } elseif ($mode === 'employee' && $joinCodeValue === '') {
        $error = 'Enter shop join code.';
    } elseif (mb_strlen($nameValue) < 2) {
        $error = 'Enter full name.';
    } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter valid email.';
    } elseif (strlen($password) < 8) {
        $error = 'Password needs 8+ characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            store_register_account($mode, $shopNameValue, $joinCodeValue, $nameValue, $emailValue, $hash, $themeValue);
            redirect_to('login.php?registered=1');
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
}
$activeThemeCfg = $shopThemes[$themeValue] ?? $shopThemes['sage'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register — CLOUDSPACEPH POS</title>
    <link rel="icon" type="image/svg+xml" href="icon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #E5F3EA; color: #132A1F; }
        .font-header { font-family: 'Poppins', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }

        @keyframes fadeSlideUp {
            from { opacity: 0; transform: translateY(14px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes floatSlow {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-4px); }
        }
        @keyframes shakeError {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-5px); }
            40%, 80% { transform: translateX(5px); }
        }
        .anim-card { opacity: 0; animation: fadeSlideUp 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        .anim-float { animation: floatSlow 4.5s ease-in-out infinite; }
        .anim-shake { animation: shakeError 0.32s cubic-bezier(0.36, 0.07, 0.19, 0.97) both; }
        .btn-anim {
            transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), background-color 0.18s ease, box-shadow 0.18s ease;
        }
        .btn-anim:hover { transform: translateY(-2px) scale(1.02); }
        .btn-anim:active { transform: scale(0.96); }
        .btn-anim .arrow-shift { transition: transform 0.18s ease; }
        .btn-anim:hover .arrow-shift { transform: translateX(3px); }

        @media (prefers-reduced-motion: reduce) {
            .anim-card, .anim-float, .anim-shake, .btn-anim, .btn-anim .arrow-shift {
                animation: none !important;
                transition: none !important;
                transform: none !important;
                opacity: 1 !important;
            }
        }
    </style>
</head>
<body id="reg-body" class="min-h-screen bg-gradient-to-br <?php echo $mode === 'owner' ? $activeThemeCfg['canvas'] : 'from-[#CBE7D5] via-[#E5F3EA] to-[#F6FBF8]'; ?> flex items-center justify-center p-4 sm:p-8 lg:p-12 transition-colors duration-300">

    <div class="anim-card w-full max-w-6xl grid grid-cols-1 lg:grid-cols-2 rounded-[28px] overflow-hidden border border-white/80 shadow-[0_28px_70px_-15px_rgba(14,34,24,0.28)] bg-white/95 backdrop-blur-xl items-stretch">
        <!-- Left Equal Panel: macOS Gradient Preview + Visual Aids -->
        <aside id="reg-aside" class="order-2 lg:order-1 bg-gradient-to-br <?php echo $mode === 'owner' ? $activeThemeCfg['aside'] : 'from-[#0B1D14] via-[#173626] to-[#296346]'; ?> text-white p-8 sm:p-11 lg:p-12 flex flex-col justify-between gap-7 transition-colors duration-300">
            <div class="flex items-center justify-between gap-4">
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-[#FF5F56]"></span>
                    <span class="w-3 h-3 rounded-full bg-[#FFBD2E]"></span>
                    <span class="w-3 h-3 rounded-full bg-[#27C93F]"></span>
                </div>
                <div class="flex items-center gap-2.5">
                    <img src="icon.png" onerror="this.onerror=null;this.src='icon.svg';" alt="CLOUDSPACEPH POS" class="h-8 w-8 rounded-xl object-contain anim-float shrink-0">
                    <span class="font-header font-bold text-sm tracking-wider">CLOUDSPACEPH POS</span>
                </div>
            </div>

            <div class="space-y-6 my-auto">
                <div class="space-y-2.5">
                    <h1 id="aside-title" class="font-header text-3xl sm:text-4xl font-bold leading-tight text-white">
                        <?php echo $mode === 'owner' ? 'Launch Your Shop POS' : 'Join Your Store Team'; ?>
                    </h1>
                    <p id="aside-desc" class="text-sm sm:text-[15px] text-[#D1ECDC] leading-relaxed">
                        <?php echo $mode === 'owner' ? 'One centralized workspace for products, sales, staff permissions, and instant team codes.' : 'Connect straight to your shop counter with your owner’s join code—no setup required.'; ?>
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3.5">
                    <div class="bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4 flex items-center gap-4">
                        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#A7D7B8] to-[#52A879] text-[#0E2218] flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-bolt text-base"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="font-header font-semibold text-sm text-white">Built for Convenience</div>
                            <div class="text-xs text-[#C6E6D2]">Fast counter checkout, SKU scan, and instant receipts.</div>
                        </div>
                    </div>
                    <div class="bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4 flex items-center gap-4">
                        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#D9F2E2] to-[#7CC49A] text-[#0E2218] flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-layer-group text-base"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="font-header font-semibold text-sm text-white">Centralized Control</div>
                            <div class="text-xs text-[#C6E6D2]">Sales, inventory, profit analytics, and staff roles in one hub.</div>
                        </div>
                    </div>
                    <div class="bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4 flex items-center gap-4">
                        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#B8E6CA] to-[#3E9465] text-[#0E2218] flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-store text-base"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="font-header font-semibold text-sm text-white">Small to Local Shops</div>
                            <div class="text-xs text-[#C6E6D2]">Easy for anyone—from solo stalls to multi-staff local stores.</div>
                        </div>
                    </div>
                </div>

                <!-- Visual Aid: Mini POS Preview Strip -->
                <div class="bg-black/25 border border-white/15 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between text-xs text-[#B7DEC5]">
                        <span class="flex items-center gap-1.5 font-semibold text-white">
                            <i class="fa-solid fa-chart-column text-[#A7D7B8]"></i>
                            <span id="preview-strip-title"><?php echo $mode === 'owner' && $shopNameValue !== '' ? e($shopNameValue) . ' · ' . e($activeThemeCfg['name']) : 'Live Shop Preview'; ?></span>
                        </span>
                        <span class="flex items-center gap-1.5 font-mono text-[11px] text-[#A7D7B8]">
                            <i class="fa-solid fa-palette"></i>
                            <span id="preview-theme-name"><?php echo $mode === 'owner' ? e($activeThemeCfg['name']) : 'Ready'; ?></span>
                        </span>
                    </div>
                    <div class="grid grid-cols-3 gap-2.5">
                        <div class="bg-white/10 rounded-xl p-2.5 text-center space-y-1">
                            <i class="fa-solid fa-receipt text-[#A7D7B8] text-sm"></i>
                            <div class="text-[11px] font-semibold text-white">POS Pay</div>
                        </div>
                        <div class="bg-white/10 rounded-xl p-2.5 text-center space-y-1">
                            <i class="fa-solid fa-boxes-stacked text-[#A7D7B8] text-sm"></i>
                            <div class="text-[11px] font-semibold text-white">Live Stock</div>
                        </div>
                        <div class="bg-white/10 rounded-xl p-2.5 text-center space-y-1">
                            <i class="fa-solid fa-key text-[#A7D7B8] text-sm"></i>
                            <div class="text-[11px] font-semibold text-white">Join Code</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="text-xs text-[#A7D7B8]">
                &copy; <?php echo date('Y'); ?> CLOUDSPACEPH
            </div>
        </aside>

        <!-- Right Equal Panel: White macOS Sheet -->
        <main class="order-1 lg:order-2 bg-white p-8 sm:p-11 lg:p-12 flex flex-col justify-center">
            <div class="w-full max-w-md mx-auto space-y-5">
                <div class="lg:hidden flex items-center justify-between gap-4 pb-3 border-b border-[#E8F3EC]">
                    <div class="flex items-center gap-2">
                        <span class="w-3 h-3 rounded-full bg-[#FF5F56]"></span>
                        <span class="w-3 h-3 rounded-full bg-[#FFBD2E]"></span>
                        <span class="w-3 h-3 rounded-full bg-[#27C93F]"></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <img src="icon.png" onerror="this.onerror=null;this.src='icon.svg';" alt="CLOUDSPACEPH POS" class="h-6 w-6 rounded-lg object-contain shrink-0">
                        <span class="font-header font-bold text-xs tracking-wider text-[#132A1F]">CLOUDSPACEPH POS</span>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-header text-2xl sm:text-3xl font-bold text-[#132A1F]">Do you have a shop?</h2>
                    <button type="button" onclick="toggleRegInfo(this)" aria-expanded="false" aria-label="Role details" title="What each role does"
                        class="btn-anim w-8 h-8 rounded-full bg-[#E8F3EC] border border-[#BBD9C6] text-[#132A1F] text-sm font-extrabold flex items-center justify-center cursor-pointer shrink-0">
                        !
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-2.5 p-1.5 bg-gradient-to-r from-[#E4F2EA] to-[#EEF7F2] rounded-2xl">
                    <button type="button" onclick="setShopMode('owner')" id="btn-mode-owner"
                        class="btn-anim min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 cursor-pointer <?php echo $mode === 'owner' ? 'bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] text-white shadow-sm' : 'text-[#1B3B2B] hover:bg-white/75'; ?>">
                        <i class="fa-solid fa-store text-xs"></i>
                        <span>New Shop</span>
                    </button>
                    <button type="button" onclick="setShopMode('employee')" id="btn-mode-employee"
                        class="btn-anim min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 cursor-pointer <?php echo $mode === 'employee' ? 'bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] text-white shadow-sm' : 'text-[#1B3B2B] hover:bg-white/75'; ?>">
                        <i class="fa-solid fa-key text-xs"></i>
                        <span>Join Code</span>
                    </button>
                </div>

                <div id="reg-role-info" class="hidden p-4 rounded-2xl bg-gradient-to-br from-[#F1F8F4] to-[#E3F1E8] border border-[#BBD9C6] text-xs text-[#132A1F] space-y-2 leading-relaxed">
                    <div><span class="font-bold">New Shop (Owner · Admin):</span> Creates your own centralized store, generates an Employee Join Code, and unlocks Products &amp; Staff management.</div>
                    <div><span class="font-bold">Join Code (Employee):</span> Connects to an existing store for POS checkout, Dashboard &amp; Ledger—Products &amp; Staff stay locked.</div>
                </div>

                <?php if ($error !== ''): ?>
                    <div id="php-server-error" class="anim-shake p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium flex items-center gap-2.5">
                        <i class="fa-solid fa-circle-exclamation text-rose-600 shrink-0"></i>
                        <span><?php echo e($error); ?></span>
                    </div>
                <?php endif; ?>

                <div id="client-step-error" class="hidden anim-shake p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium flex items-center gap-2.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 shrink-0"></i>
                    <span id="client-step-error-text"></span>
                </div>

                <form method="POST" action="register.php" id="registerForm" class="space-y-4" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="account_type" id="account_type" value="<?php echo e($mode); ?>">
                    <input type="hidden" name="shop_theme" id="shop_theme" value="<?php echo e($themeValue); ?>">

                    <!-- 2-Step Owner Progress Indicator -->
                    <div id="owner-stepper" class="<?php echo $mode === 'owner' ? 'flex' : 'hidden'; ?> items-center gap-2 text-xs font-semibold">
                        <span id="pill-step-1" class="px-3 py-1 rounded-full transition <?php echo $initialOwnerStep === 1 ? 'bg-[#132A1F] text-white' : 'bg-[#E8F3EC] text-[#2E6F4D]'; ?>">1. Name Shop</span>
                        <span class="h-0.5 flex-1 bg-[#DCECE2] rounded-full"></span>
                        <span id="pill-step-2" class="px-3 py-1 rounded-full transition <?php echo $initialOwnerStep === 2 ? 'bg-[#132A1F] text-white' : 'bg-[#E8F3EC] text-[#5B8E71]'; ?>">2. Theme &amp; Create</span>
                    </div>

                    <!-- Owner Step 1: Shop Name First -->
                    <div id="owner-step-1" class="<?php echo ($mode === 'owner' && $initialOwnerStep === 1) ? 'space-y-4' : 'hidden space-y-4'; ?>">
                        <div class="flex items-center gap-3 px-4 min-h-[52px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                            <div class="w-8 h-8 rounded-xl bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-store text-xs"></i>
                            </div>
                            <input type="text" id="shop_name" name="shop_name" value="<?php echo e($shopNameValue); ?>" oninput="syncShopPreviewTitle()" placeholder="Name your shop or store" aria-label="Shop Name"
                                class="w-full min-w-0 bg-transparent text-[15px] font-medium text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                        </div>

                        <button type="button" id="btn-continue-themes" onclick="goToOwnerStep(2)" class="btn-anim w-full min-h-[52px] bg-gradient-to-r <?php echo $activeThemeCfg['btn']; ?> text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] flex items-center justify-center gap-2.5 shadow-md cursor-pointer">
                            <span>Continue to Shop Themes</span>
                            <i class="fa-solid fa-arrow-right text-xs arrow-shift"></i>
                        </button>
                    </div>

                    <!-- Owner Step 2 Summary + 4 Theme Picker -->
                    <div id="owner-step-2-header" class="<?php echo ($mode === 'owner' && $initialOwnerStep === 2) ? 'space-y-3' : 'hidden space-y-3'; ?>">
                        <div class="flex items-center justify-between gap-3 px-4 py-3 rounded-2xl bg-[#F4FAF6] border border-[#CFE2D6]">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <i class="fa-solid fa-store text-[#2E6F4D] text-xs shrink-0"></i>
                                <span id="selected-shop-label" class="font-header font-bold text-sm text-[#132A1F] truncate"><?php echo e($shopNameValue); ?></span>
                            </div>
                            <button type="button" onclick="goToOwnerStep(1)" class="text-xs font-semibold text-[#2E6F4D] hover:text-[#132A1F] cursor-pointer shrink-0">
                                Rename
                            </button>
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center gap-2 text-xs font-bold text-[#132A1F] px-0.5">
                                <i class="fa-solid fa-palette text-[#2E6F4D]"></i>
                                <span>Choose Your Shop Theme (4 Styles)</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <?php foreach ($shopThemes as $tid => $tcfg): ?>
                                    <?php $isThemeSel = ($tid === $themeValue); ?>
                                    <button type="button" data-theme-id="<?php echo e($tid); ?>" onclick="selectShopTheme('<?php echo e($tid); ?>')"
                                        class="theme-card btn-anim text-left p-3 rounded-2xl border cursor-pointer flex flex-col gap-2 <?php echo $isThemeSel ? 'border-[#132A1F] bg-[#F2F9F5] ring-2 ring-[#2E6F4D]/30 shadow-xs' : 'border-[#D4E6DA] bg-white hover:bg-[#F8FCF9]'; ?>">
                                        <div class="flex items-center justify-between gap-2 w-full">
                                            <div class="flex items-center gap-1.5">
                                                <span class="w-4 h-4 rounded-full border border-black/10" style="background: <?php echo e($tcfg['hexDark']); ?>"></span>
                                                <span class="w-4 h-4 rounded-full border border-black/10" style="background: <?php echo e($tcfg['hexPrimary']); ?>"></span>
                                                <span class="w-4 h-4 rounded-full border border-black/10" style="background: <?php echo e($tcfg['hexLight']); ?>"></span>
                                            </div>
                                            <span class="theme-check w-5 h-5 rounded-full bg-[#132A1F] text-white flex items-center justify-center <?php echo $isThemeSel ? '' : 'hidden'; ?>">
                                                <i class="fa-solid fa-check text-[10px]"></i>
                                            </span>
                                        </div>
                                        <div>
                                            <div class="font-header font-bold text-xs text-[#132A1F]"><?php echo e($tcfg['name']); ?></div>
                                            <div class="text-[11px] text-[#4A8B66] leading-tight"><?php echo e($tcfg['tagline']); ?></div>
                                        </div>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div id="employee-fields" class="<?php echo $mode === 'employee' ? 'flex' : 'hidden'; ?> items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-key text-xs"></i>
                        </div>
                        <input type="text" id="join_code" name="join_code" value="<?php echo e($joinCodeValue); ?>" placeholder="SHOP-XXXXXX" aria-label="Shop Join Code"
                            class="w-full min-w-0 bg-transparent text-[15px] font-mono uppercase text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                    </div>

                    <div id="account-credentials-fields" class="<?php echo ($mode === 'employee' || $initialOwnerStep === 2) ? 'space-y-4' : 'hidden space-y-4'; ?>">
                        <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                            <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                <i class="fa-regular fa-user text-xs"></i>
                            </div>
                            <input type="text" id="name" name="name" value="<?php echo e($nameValue); ?>" required placeholder="Full Name" aria-label="Full Name"
                                class="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                        </div>

                        <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                            <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-at text-xs"></i>
                            </div>
                            <input type="email" id="email" name="email" value="<?php echo e($emailValue); ?>" required placeholder="Email Address" aria-label="Email"
                                class="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                                <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                    <i class="fa-solid fa-lock text-xs"></i>
                                </div>
                                <input type="password" id="password" name="password" required minlength="8" oninput="updatePasswordStrength(this.value)" placeholder="Password" aria-label="Password"
                                    class="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                                <button type="button" onclick="togglePassword('password', this)" aria-label="Toggle password" class="btn-anim w-8 h-8 rounded-xl bg-[#E8F3EC] hover:bg-[#D5E9DC] text-[#1B3B2B] flex items-center justify-center shrink-0 cursor-pointer">
                                    <i class="fa-regular fa-eye text-sm"></i>
                                </button>
                            </div>
                            <div class="flex items-center gap-2.5 px-1">
                                <div class="flex-1 h-2 bg-[#E8F3EC] rounded-full overflow-hidden">
                                    <div id="strength-bar" class="h-full w-0 bg-[#DCECE2] transition-all duration-300"></div>
                                </div>
                                <span id="strength-text" class="text-xs font-semibold text-[#2E6F4D]">8+ chars</span>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                            <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-shield-halved text-xs"></i>
                            </div>
                            <input type="password" id="confirm_password" name="confirm_password" required placeholder="Confirm Password" aria-label="Confirm Password"
                                class="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                        </div>

                        <button type="submit" id="registerBtn" class="btn-anim w-full min-h-[50px] bg-gradient-to-r <?php echo $mode === 'owner' ? $activeThemeCfg['btn'] : 'from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D]'; ?> text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] flex items-center justify-center gap-2.5 shadow-md cursor-pointer">
                            <span id="registerLabel"><?php echo $mode === 'owner' ? 'Create Shop Environment' : 'Join Shop'; ?></span>
                            <i id="registerArrow" class="fa-solid fa-arrow-right text-xs arrow-shift"></i>
                            <i id="registerSpinner" class="fa-solid fa-spinner fa-spin hidden"></i>
                        </button>
                    </div>
                </form>

                <div class="pt-4 border-t border-[#E8F3EC] flex items-center justify-center">
                    <a href="login.php" class="btn-anim py-2.5 px-5 rounded-xl text-sm font-semibold text-[#1B3B2B] bg-[#E8F3EC] hover:bg-[#D5E9DC]">Back to Sign In</a>
                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleRegInfo(btn) {
            const panel = document.getElementById('reg-role-info');
            if (!panel) return;
            const isHidden = panel.classList.toggle('hidden');
            btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            if (!isHidden) {
                btn.classList.add('bg-[#1B3B2B]', 'border-[#1B3B2B]', 'text-white');
                btn.classList.remove('bg-[#E8F3EC]', 'border-[#BBD9C6]', 'text-[#132A1F]');
            } else {
                btn.classList.remove('bg-[#1B3B2B]', 'border-[#1B3B2B]', 'text-white');
                btn.classList.add('bg-[#E8F3EC]', 'border-[#BBD9C6]', 'text-[#132A1F]');
            }
        }
        function togglePassword(inputId, btn) {
            const input = document.getElementById(inputId);
            const icon = btn.querySelector('i');
            if (!input) return;
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'fa-regular fa-eye-slash text-sm';
            } else {
                input.type = 'password';
                icon.className = 'fa-regular fa-eye text-sm';
            }
        }

        const SHOP_THEMES = <?php echo json_encode($shopThemes); ?>;
        let currentThemeId = <?php echo json_encode($themeValue); ?>;
        let currentOwnerStep = <?php echo (int) $initialOwnerStep; ?>;

        function showStepError(msg) {
            const box = document.getElementById('client-step-error');
            const txt = document.getElementById('client-step-error-text');
            if (!box || !txt) return;
            if (!msg) {
                box.classList.add('hidden');
                txt.textContent = '';
            } else {
                txt.textContent = msg;
                box.classList.remove('hidden');
            }
        }

        function syncShopPreviewTitle() {
            const shopInput = document.getElementById('shop_name');
            const titleEl = document.getElementById('preview-strip-title');
            const selLabel = document.getElementById('selected-shop-label');
            const name = (shopInput?.value || '').trim();
            const themeCfg = SHOP_THEMES[currentThemeId] || SHOP_THEMES.sage;
            if (selLabel) selLabel.textContent = name || 'Your Shop';
            if (titleEl) titleEl.textContent = name ? `${name} · ${themeCfg.name}` : 'Live Shop Preview';
        }

        function applyPreviewTheme(themeId) {
            const cfg = SHOP_THEMES[themeId] || SHOP_THEMES.sage;
            const mode = document.getElementById('account_type')?.value || 'owner';
            const body = document.getElementById('reg-body');
            const aside = document.getElementById('reg-aside');
            const regBtn = document.getElementById('registerBtn');
            const contBtn = document.getElementById('btn-continue-themes');
            const themeTag = document.getElementById('preview-theme-name');

            const useCfg = mode === 'owner' ? cfg : SHOP_THEMES.sage;
            if (body) body.className = `min-h-screen bg-gradient-to-br ${useCfg.canvas} flex items-center justify-center p-4 sm:p-8 lg:p-12 transition-colors duration-300`;
            if (aside) aside.className = `order-2 lg:order-1 bg-gradient-to-br ${useCfg.aside} text-white p-8 sm:p-11 lg:p-12 flex flex-col justify-between gap-7 transition-colors duration-300`;
            if (regBtn) regBtn.className = `btn-anim w-full min-h-[50px] bg-gradient-to-r ${useCfg.btn} text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] flex items-center justify-center gap-2.5 shadow-md cursor-pointer`;
            if (contBtn) contBtn.className = `btn-anim w-full min-h-[52px] bg-gradient-to-r ${cfg.btn} text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] flex items-center justify-center gap-2.5 shadow-md cursor-pointer`;
            if (themeTag) themeTag.textContent = mode === 'owner' ? cfg.name : 'Ready';
            syncShopPreviewTitle();
        }

        function selectShopTheme(themeId) {
            currentThemeId = SHOP_THEMES[themeId] ? themeId : 'sage';
            document.getElementById('shop_theme').value = currentThemeId;
            document.querySelectorAll('.theme-card').forEach((card) => {
                const isSel = card.getAttribute('data-theme-id') === currentThemeId;
                const check = card.querySelector('.theme-check');
                if (isSel) {
                    card.className = 'theme-card btn-anim text-left p-3 rounded-2xl border cursor-pointer flex flex-col gap-2 border-[#132A1F] bg-[#F2F9F5] ring-2 ring-[#2E6F4D]/30 shadow-xs';
                    if (check) check.classList.remove('hidden');
                } else {
                    card.className = 'theme-card btn-anim text-left p-3 rounded-2xl border cursor-pointer flex flex-col gap-2 border-[#D4E6DA] bg-white hover:bg-[#F8FCF9]';
                    if (check) check.classList.add('hidden');
                }
            });
            applyPreviewTheme(currentThemeId);
        }

        function goToOwnerStep(step) {
            const shopName = (document.getElementById('shop_name')?.value || '').trim();
            if (step === 2 && shopName.length < 2) {
                showStepError('Please name your shop first (at least 2 characters).');
                return;
            }
            showStepError('');
            currentOwnerStep = step;
            const s1 = document.getElementById('owner-step-1');
            const s2h = document.getElementById('owner-step-2-header');
            const creds = document.getElementById('account-credentials-fields');
            const pill1 = document.getElementById('pill-step-1');
            const pill2 = document.getElementById('pill-step-2');

            if (step === 1) {
                s1?.classList.remove('hidden');
                s2h?.classList.add('hidden');
                creds?.classList.add('hidden');
                if (pill1) pill1.className = 'px-3 py-1 rounded-full transition bg-[#132A1F] text-white';
                if (pill2) pill2.className = 'px-3 py-1 rounded-full transition bg-[#E8F3EC] text-[#5B8E71]';
            } else {
                syncShopPreviewTitle();
                s1?.classList.add('hidden');
                s2h?.classList.remove('hidden');
                creds?.classList.remove('hidden');
                if (pill1) pill1.className = 'px-3 py-1 rounded-full transition bg-[#E8F3EC] text-[#2E6F4D]';
                if (pill2) pill2.className = 'px-3 py-1 rounded-full transition bg-[#132A1F] text-white';
            }
        }

        function setShopMode(mode) {
            document.getElementById('account_type').value = mode;
            showStepError('');
            const stepper = document.getElementById('owner-stepper');
            const s1 = document.getElementById('owner-step-1');
            const s2h = document.getElementById('owner-step-2-header');
            const creds = document.getElementById('account-credentials-fields');
            const empFields = document.getElementById('employee-fields');
            const btnOwner = document.getElementById('btn-mode-owner');
            const btnEmp = document.getElementById('btn-mode-employee');
            const submitLabel = document.getElementById('registerLabel');
            const asideTitle = document.getElementById('aside-title');
            const asideDesc = document.getElementById('aside-desc');

            if (mode === 'owner') {
                stepper?.classList.remove('hidden');
                stepper?.classList.add('flex');
                empFields.classList.add('hidden');
                empFields.classList.remove('flex');
                btnOwner.className = 'btn-anim min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 cursor-pointer bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] text-white shadow-sm';
                btnEmp.className = 'btn-anim min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 cursor-pointer text-[#1B3B2B] hover:bg-white/75';
                submitLabel.textContent = 'Create Shop Environment';
                asideTitle.textContent = 'Launch Your Shop POS';
                asideDesc.textContent = 'Name your shop, pick one of 4 corporate themes, and launch your centralized store environment.';
                goToOwnerStep(currentOwnerStep);
            } else {
                stepper?.classList.add('hidden');
                stepper?.classList.remove('flex');
                s1?.classList.add('hidden');
                s2h?.classList.add('hidden');
                creds?.classList.remove('hidden');
                empFields.classList.remove('hidden');
                empFields.classList.add('flex');
                btnEmp.className = 'btn-anim min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 cursor-pointer bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] text-white shadow-sm';
                btnOwner.className = 'btn-anim min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 cursor-pointer text-[#1B3B2B] hover:bg-white/75';
                submitLabel.textContent = 'Join Shop';
                asideTitle.textContent = 'Join Your Store Team';
                asideDesc.textContent = 'Connect straight to your shop counter with your owner’s join code—no setup required.';
            }
            applyPreviewTheme(currentThemeId);
        }

        function updatePasswordStrength(val) {
            const bar = document.getElementById('strength-bar');
            const txt = document.getElementById('strength-text');
            let score = 0;
            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
            if (/\d/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;
            const configs = [
                { w: '0%', cls: 'bg-[#DCECE2]', label: '8+ chars' },
                { w: '25%', cls: 'bg-rose-500', label: 'Weak' },
                { w: '50%', cls: 'bg-amber-500', label: 'Fair' },
                { w: '75%', cls: 'bg-[#4A8B66]', label: 'Good' },
                { w: '100%', cls: 'bg-gradient-to-r from-[#1B3B2B] to-[#2E6F4D]', label: 'Strong' }
            ];
            const cfg = val.length === 0 ? configs[0] : configs[score];
            bar.style.width = cfg.w;
            bar.className = `h-full transition-all duration-300 ${cfg.cls}`;
            txt.textContent = cfg.label;
        }

        document.getElementById('registerForm')?.addEventListener('submit', function() {
            document.getElementById('registerBtn').disabled = true;
            document.getElementById('registerArrow').classList.add('hidden');
            document.getElementById('registerSpinner').classList.remove('hidden');
        });
    </script>
</body>
</html>

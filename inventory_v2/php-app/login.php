<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (current_user() !== null) {
    redirect_to('pos');
}

$error = '';
$emailValue = '';
$registeredSuccess = isset($_GET['registered']) && $_GET['registered'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? 'login');

    if ($action === 'guest_login') {
        $guestRole = ($_POST['guest_role'] ?? '') === 'owner' ? 'owner' : (($_POST['guest_role'] ?? '') === 'employee' ? 'employee' : '');
        if (!verify_csrf($csrf)) {
            $error = 'Session expired. Please refresh.';
        } elseif ($guestRole === '') {
            $error = 'Select a guest role.';
        } else {
            try {
                $guest = login_as_guest($guestRole);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $guest['id'];
                $_SESSION['shop_id'] = (int) $guest['shop_id'];
                $_SESSION['user_role'] = $guest['role'];
                redirect_to('pos');
            } catch (Throwable $ex) {
                $error = 'Guest workspace unavailable.';
            }
        }
    } else {
        $emailValue = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $attempts = $_SESSION['login_attempts'] ?? 0;
        $lockedUntil = $_SESSION['login_locked_until'] ?? 0;

        if (!verify_csrf($csrf)) {
            $error = 'Session expired. Please refresh.';
        } elseif ($lockedUntil > time()) {
            $remaining = $lockedUntil - time();
            $error = "Too many attempts. Wait {$remaining}s.";
        } elseif ($emailValue === '' || $password === '') {
            $error = 'Enter email and password.';
        } else {
            $user = store_find_user_by_email($emailValue);

            if ($user && password_verify($password, $user['password_hash'])) {
                if ($user['status'] !== 'Active') {
                    $error = 'Account inactive. Contact Admin.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['shop_id'] = (int) $user['shop_id'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['login_attempts'] = 0;
                    unset($_SESSION['login_locked_until']);
                    redirect_to('pos');
                }
            } else {
                $attempts++;
                $_SESSION['login_attempts'] = $attempts;
                if ($attempts >= 5) {
                    $_SESSION['login_locked_until'] = time() + 60;
                    $_SESSION['login_attempts'] = 0;
                }
                $error = 'Invalid email or password.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — CLOUDSPACEPH POS</title>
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
<body class="min-h-screen bg-gradient-to-br from-[#CBE7D5] via-[#E5F3EA] to-[#F6FBF8] flex items-center justify-center p-4 sm:p-8 lg:p-12">

    <div class="anim-card w-full max-w-6xl grid grid-cols-1 lg:grid-cols-2 rounded-[28px] overflow-hidden border border-white/80 shadow-[0_28px_70px_-15px_rgba(14,34,24,0.28)] bg-white/95 backdrop-blur-xl items-stretch">
        <!-- Left Equal Panel: macOS Dark Green Gradient + Visual Aids -->
        <aside class="order-2 lg:order-1 bg-gradient-to-br from-[#0B1D14] via-[#173626] to-[#296346] text-white p-8 sm:p-11 lg:p-12 flex flex-col justify-between gap-7">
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
                    <h1 class="font-header text-3xl sm:text-4xl font-bold leading-tight text-white">
                        Centralized POS for Every Shop
                    </h1>
                    <p class="text-sm sm:text-[15px] text-[#D1ECDC] leading-relaxed">
                        Built for convenience—accessible for anyone, from small neighborhood stalls to growing local businesses.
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
                <div class="bg-[#0B1D14]/65 border border-white/15 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between text-xs text-[#B7DEC5]">
                        <span class="flex items-center gap-1.5 font-semibold text-white">
                            <i class="fa-solid fa-chart-column text-[#A7D7B8]"></i>
                            <span>Live Shop Preview</span>
                        </span>
                        <span class="flex items-center gap-1.5 font-mono text-[11px] text-[#A7D7B8]">
                            <i class="fa-solid fa-barcode"></i>
                            <span>Ready</span>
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
                <div>
                    <h2 class="font-header text-2xl sm:text-3xl font-bold text-[#132A1F]">Sign In</h2>
                </div>

                <?php if ($registeredSuccess): ?>
                    <div class="p-3.5 rounded-2xl bg-[#E8F3EC] border border-[#C5DFCE] text-[#132A1F] text-xs font-semibold flex items-center gap-2.5">
                        <i class="fa-solid fa-circle-check text-[#2E6F4D]"></i>
                        <span>Workspace ready. Sign in below.</span>
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="anim-shake p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium flex items-center gap-2.5">
                        <i class="fa-solid fa-circle-exclamation text-rose-600 shrink-0"></i>
                        <span><?php echo e($error); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" id="loginForm" class="space-y-4" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

                    <!-- Non-overlapping Flexbox Input -->
                    <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-at text-xs"></i>
                        </div>
                        <input type="email" id="email" name="email" value="<?php echo e($emailValue); ?>" required autocomplete="email" placeholder="Email Address" aria-label="Email"
                            class="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                    </div>

                    <div class="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div class="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-lock text-xs"></i>
                        </div>
                        <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Password" aria-label="Password"
                            class="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5">
                        <button type="button" onclick="togglePassword('password', this)" aria-label="Toggle password" class="btn-anim w-8 h-8 rounded-xl bg-[#E8F3EC] hover:bg-[#D5E9DC] text-[#1B3B2B] flex items-center justify-center shrink-0 cursor-pointer">
                            <i class="fa-regular fa-eye text-sm"></i>
                        </button>
                    </div>

                    <button type="submit" id="submitBtn" class="btn-anim w-full min-h-[50px] bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] hover:from-[#0E2017] hover:to-[#24593D] text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] flex items-center justify-center gap-2.5 shadow-md cursor-pointer">
                        <span id="submitLabel">Sign In</span>
                        <i id="submitArrow" class="fa-solid fa-arrow-right text-xs arrow-shift"></i>
                        <i id="submitSpinner" class="fa-solid fa-spinner fa-spin hidden"></i>
                    </button>
                </form>

                <!-- Guest Testing Role Picker + Hidden ! Info -->
                <div class="pt-4 border-t border-[#E8F3EC] space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-[#1B3B2B]">Guest Testing</span>
                        <button type="button" onclick="toggleInfo('guest-role-info', this)" aria-expanded="false" aria-label="Guest role info" title="What each guest role does"
                            class="btn-anim w-7 h-7 rounded-full bg-[#E8F3EC] border border-[#BBD9C6] text-[#132A1F] text-xs font-extrabold flex items-center justify-center cursor-pointer">
                            !
                        </button>
                    </div>
                    <div id="guest-role-info" class="hidden p-3.5 rounded-2xl bg-gradient-to-br from-[#F1F8F4] to-[#E3F1E8] border border-[#BBD9C6] text-xs leading-relaxed text-[#132A1F] space-y-1.5">
                        <div><span class="font-bold">Pick Owner (Admin):</span> Full test access—manage Products &amp; Staff, generate Join Codes, and run POS &amp; Ledger.</div>
                        <div><span class="font-bold">Pick Employee (Staff):</span> Cashier view—use POS checkout, Dashboard &amp; Ledger; Products &amp; Staff stay prohibited.</div>
                    </div>
                    <form method="POST" action="login.php" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="guest_login">
                        <button type="submit" name="guest_role" value="owner" class="btn-anim min-h-[60px] p-3.5 rounded-2xl border border-[#2E6F4D]/40 bg-gradient-to-r from-[#132A1F] to-[#24533B] text-white flex items-center justify-center gap-2.5 cursor-pointer shadow-sm">
                            <span class="w-8 h-8 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-store text-[#A7D7B8] text-xs"></i>
                            </span>
                            <span class="text-left">
                                <span class="block text-xs font-bold">Guest · Owner</span>
                                <span class="block text-[11px] text-[#C6E6D2]">Full Admin</span>
                            </span>
                        </button>
                        <button type="submit" name="guest_role" value="employee" class="btn-anim min-h-[60px] p-3.5 rounded-2xl border border-[#BBD9C6] bg-gradient-to-br from-[#F4FAF6] to-[#DFF0E5] text-[#132A1F] flex items-center justify-center gap-2.5 cursor-pointer shadow-xs">
                            <span class="w-8 h-8 rounded-xl bg-[#1B3B2B] text-[#A7D7B8] flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-user-check text-xs"></i>
                            </span>
                            <span class="text-left">
                                <span class="block text-xs font-bold">Guest · Staff</span>
                                <span class="block text-[11px] text-[#2E6F4D]">POS &amp; Ledger</span>
                            </span>
                        </button>
                    </form>
                </div>

                <!-- Do you have a shop? Onboarding Question + Hidden ! Info -->
                <div class="pt-4 border-t border-[#E8F3EC] space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-[#1B3B2B]">Do you have a shop?</span>
                        <button type="button" onclick="toggleInfo('shop-role-info', this)" aria-expanded="false" aria-label="Shop registration info" title="What choosing New Shop or Join Code does"
                            class="btn-anim w-7 h-7 rounded-full bg-[#E8F3EC] border border-[#BBD9C6] text-[#132A1F] text-xs font-extrabold flex items-center justify-center cursor-pointer">
                            !
                        </button>
                    </div>
                    <div id="shop-role-info" class="hidden p-3.5 rounded-2xl bg-gradient-to-br from-[#F1F8F4] to-[#E3F1E8] border border-[#BBD9C6] text-xs leading-relaxed text-[#132A1F] space-y-1.5">
                        <div><span class="font-bold">No · New Shop:</span> Opens a new shop workspace as Owner Admin with an invite code for staff.</div>
                        <div><span class="font-bold">Yes · Join Code:</span> Registers as an Employee inside an existing shop with POS access only.</div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <a href="register.php?mode=owner" class="btn-anim min-h-[58px] p-3.5 rounded-2xl bg-gradient-to-br from-[#F4FAF6] to-[#E3F1E8] border border-[#C5DFCE] hover:border-[#2E6F4D] flex items-center justify-center gap-2.5 shadow-xs">
                            <span class="w-8 h-8 rounded-xl bg-white border border-[#CFE2D6] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-store text-xs"></i>
                            </span>
                            <span class="text-xs font-bold text-[#132A1F]">No · New Shop</span>
                        </a>
                        <a href="register.php?mode=employee" class="btn-anim min-h-[58px] p-3.5 rounded-2xl bg-gradient-to-br from-[#F4FAF6] to-[#E3F1E8] border border-[#C5DFCE] hover:border-[#2E6F4D] flex items-center justify-center gap-2.5 shadow-xs">
                            <span class="w-8 h-8 rounded-xl bg-white border border-[#CFE2D6] text-[#1B3B2B] flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-key text-xs"></i>
                            </span>
                            <span class="text-xs font-bold text-[#132A1F]">Yes · Join Code</span>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleInfo(panelId, btn) {
            const panel = document.getElementById(panelId);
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
        document.getElementById('loginForm')?.addEventListener('submit', function() {
            document.getElementById('submitBtn').disabled = true;
            document.getElementById('submitLabel').textContent = 'Signing in...';
            document.getElementById('submitArrow').classList.add('hidden');
            document.getElementById('submitSpinner').classList.remove('hidden');
        });
    </script>
</body>
</html>

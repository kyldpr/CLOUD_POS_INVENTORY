import React, { useState } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  Eye,
  EyeOff,
  LockKeyhole,
  AtSign,
  UserRound,
  ShieldCheck,
  ArrowRight,
  Loader2,
  AlertTriangle,
  Store,
  KeyRound,
  Layers,
  Zap,
  UserCheck,
  Sparkles,
  BarChart3,
  ScanBarcode,
  ReceiptText,
  Palette,
  Check,
  ChevronLeft,
} from 'lucide-react';
import { AuthUser } from '../types';
import { SHOP_THEMES, SHOP_THEME_LIST, ShopThemeId } from '../themes';

export type ShopAccountType = 'owner' | 'employee';

interface AuthViewsProps {
  mode: 'login' | 'register';
  shopType: ShopAccountType;
  onSwitchMode: (mode: 'login' | 'register', shopType?: ShopAccountType) => void;
  onAuthenticated: (token: string, user: AuthUser) => void;
}

const springTap = { type: 'spring' as const, stiffness: 440, damping: 26 };

export const AuthViews: React.FC<AuthViewsProps> = ({
  mode,
  shopType,
  onSwitchMode,
  onAuthenticated,
}) => {
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [shopName, setShopName] = useState('');
  const [selectedTheme, setSelectedTheme] = useState<ShopThemeId>('sage');
  const [ownerStep, setOwnerStep] = useState<1 | 2>(1);
  const [joinCode, setJoinCode] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [guestLoading, setGuestLoading] = useState<ShopAccountType | null>(null);
  const [showGuestInfo, setShowGuestInfo] = useState(false);
  const [showRoleInfo, setShowRoleInfo] = useState(false);
  const [error, setError] = useState('');
  const [shakeKey, setShakeKey] = useState(0);

  const previewTheme = mode === 'register' && shopType === 'owner' ? SHOP_THEMES[selectedTheme] : SHOP_THEMES.sage;

  const passwordStrength = (() => {
    let score = 0;
    if (password.length >= 8) score++;
    if (/[A-Z]/.test(password) && /[a-z]/.test(password)) score++;
    if (/\d/.test(password)) score++;
    if (/[^A-Za-z0-9]/.test(password)) score++;
    const map = [
      { width: '0%', color: 'bg-[#DCECE2]', label: '8+ chars' },
      { width: '25%', color: 'bg-rose-500', label: 'Weak' },
      { width: '50%', color: 'bg-amber-500', label: 'Fair' },
      { width: '75%', color: 'bg-[#4A8B66]', label: 'Good' },
      { width: '100%', color: 'bg-gradient-to-r from-[#1B3B2B] to-[#2E6F4D]', label: 'Strong' },
    ];
    return password.length === 0 ? map[0] : map[score];
  })();

  const triggerError = (msg: string) => {
    setError(msg);
    setShakeKey((k) => k + 1);
  };

  const handleContinueOwnerStep = () => {
    setError('');
    if (shopName.trim().length < 2) {
      triggerError('Name your shop first (2+ characters) before choosing a theme.');
      return;
    }
    setOwnerStep(2);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');

    if (mode === 'register' && shopType === 'owner' && ownerStep === 1) {
      handleContinueOwnerStep();
      return;
    }

    if (mode === 'register') {
      if (shopType === 'owner' && shopName.trim().length < 2) {
        triggerError('Enter shop name (2+ chars).');
        setOwnerStep(1);
        return;
      }
      if (shopType === 'employee' && joinCode.trim().length < 4) {
        triggerError('Enter valid shop code.');
        return;
      }
      if (name.trim().length < 2) {
        triggerError('Enter full name.');
        return;
      }
      if (password.length < 8) {
        triggerError('Password needs 8+ characters.');
        return;
      }
      if (password !== confirmPassword) {
        triggerError('Passwords do not match.');
        return;
      }
    }

    setLoading(true);
    try {
      const endpoint = mode === 'login' ? '/api/auth/login' : '/api/auth/register';
      const body =
        mode === 'login'
          ? { email, password }
          : {
              accountType: shopType,
              shopName: shopType === 'owner' ? shopName : undefined,
              theme: shopType === 'owner' ? selectedTheme : undefined,
              joinCode: shopType === 'employee' ? joinCode : undefined,
              name,
              email,
              password,
            };

      const res = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
      });
      const data = await res.json();
      if (!res.ok) {
        triggerError(data.error || 'Authentication failed.');
        return;
      }
      onAuthenticated(data.token, data.user);
    } catch {
      triggerError('Network error.');
    } finally {
      setLoading(false);
    }
  };

  const handleGuestLogin = async (role: ShopAccountType) => {
    setError('');
    setGuestLoading(role);
    try {
      const res = await fetch('/api/auth/guest', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ role }),
      });
      const data = await res.json();
      if (!res.ok) {
        triggerError(data.error || 'Guest sign-in failed.');
        return;
      }
      onAuthenticated(data.token, data.user);
    } catch {
      triggerError('Network error.');
    } finally {
      setGuestLoading(null);
    }
  };

  const switchView = (nextMode: 'login' | 'register', nextType?: ShopAccountType) => {
    setError('');
    setPassword('');
    setConfirmPassword('');
    setOwnerStep(1);
    onSwitchMode(nextMode, nextType);
  };

  const isOwnerWizard = mode === 'register' && shopType === 'owner';

  return (
    <div className={`min-h-screen bg-gradient-to-br ${previewTheme.canvasGradient} flex items-center justify-center p-4 sm:p-8 lg:p-12 transition-colors duration-300`}>
      {/* macOS Floating Window */}
      <motion.div
        initial={{ opacity: 0, y: 18, scale: 0.98 }}
        animate={{ opacity: 1, y: 0, scale: 1 }}
        transition={{ duration: 0.35, ease: [0.16, 1, 0.3, 1] }}
        className="w-full max-w-6xl grid grid-cols-1 lg:grid-cols-2 rounded-[28px] overflow-hidden border border-white/80 shadow-[0_28px_70px_-15px_rgba(14,34,24,0.28)] bg-white/95 backdrop-blur-xl items-stretch"
      >
        {/* Left Equal Panel: macOS Dynamic Theme Gradient + Visual Aids */}
        <aside className={`order-2 lg:order-1 bg-gradient-to-br ${previewTheme.asideGradient} text-white p-8 sm:p-11 lg:p-12 flex flex-col justify-between gap-7 transition-colors duration-300`}>
          {/* macOS Window Titlebar */}
          <div className="flex items-center justify-between gap-4">
            <div className="flex items-center gap-2">
              <span className="w-3 h-3 rounded-full bg-[#FF5F56] shadow-xs" />
              <span className="w-3 h-3 rounded-full bg-[#FFBD2E] shadow-xs" />
              <span className="w-3 h-3 rounded-full bg-[#27C93F] shadow-xs" />
            </div>
            <div className="flex items-center gap-2.5">
              <motion.img
                src="/icon.svg"
                alt="CLOUDSPACEPH POS"
                referrerPolicy="no-referrer"
                animate={{ y: [0, -3, 0] }}
                transition={{ duration: 4.5, repeat: Infinity, ease: 'easeInOut' }}
                className="h-8 w-8 rounded-xl shrink-0 shadow-sm"
              />
              <span className="font-header font-bold text-sm tracking-wider">CLOUDSPACEPH POS</span>
            </div>
          </div>

          <AnimatePresence mode="wait">
            <motion.div
              key={`${mode}-${shopType}`}
              initial={{ opacity: 0, y: 8 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -8 }}
              transition={{ duration: 0.2 }}
              className="space-y-6 my-auto"
            >
              <div className="space-y-2.5">
                <h1 className="font-header text-3xl sm:text-4xl font-bold leading-tight text-white [text-wrap:balance]">
                  {mode === 'login'
                    ? 'Centralized POS for Every Shop'
                    : shopType === 'owner'
                      ? 'Launch Your Shop POS'
                      : 'Join Your Store Team'}
                </h1>
                <p className="text-sm sm:text-[15px] text-[#D1ECDC] leading-relaxed">
                  {mode === 'login'
                    ? 'Built for convenience—accessible for anyone, from small neighborhood stalls to growing local businesses.'
                    : shopType === 'owner'
                      ? 'One centralized workspace for products, sales, staff permissions, and instant team codes.'
                      : 'Connect straight to your shop counter with your owner’s join code—no setup required.'}
                </p>
              </div>

              {/* Colorful macOS Squircle Feature Cards */}
              <div className="grid grid-cols-1 gap-3.5">
                <div className="bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4 flex items-center gap-4">
                  <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#A7D7B8] to-[#52A879] text-[#0E2218] flex items-center justify-center shrink-0 shadow-sm">
                    <Zap className="w-5 h-5" />
                  </div>
                  <div className="min-w-0">
                    <div className="font-header font-semibold text-sm text-white">Built for Convenience</div>
                    <div className="text-xs text-[#C6E6D2]">Fast counter checkout, barcode scan, and instant receipts.</div>
                  </div>
                </div>

                <div className="bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4 flex items-center gap-4">
                  <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#D9F2E2] to-[#7CC49A] text-[#0E2218] flex items-center justify-center shrink-0 shadow-sm">
                    <Layers className="w-5 h-5" />
                  </div>
                  <div className="min-w-0">
                    <div className="font-header font-semibold text-sm text-white">Centralized Control</div>
                    <div className="text-xs text-[#C6E6D2]">Sales, inventory, profit charts, and staff roles in one hub.</div>
                  </div>
                </div>

                <div className="bg-white/10 backdrop-blur-md border border-white/15 rounded-2xl p-4 flex items-center gap-4">
                  <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#B8E6CA] to-[#3E9465] text-[#0E2218] flex items-center justify-center shrink-0 shadow-sm">
                    <Store className="w-5 h-5" />
                  </div>
                  <div className="min-w-0">
                    <div className="font-header font-semibold text-sm text-white">Small to Local Shops</div>
                    <div className="text-xs text-[#C6E6D2]">Easy for anyone—from solo stalls to multi-staff local stores.</div>
                  </div>
                </div>
              </div>

              {/* Visual Aid: Mini POS & Stock Preview Strip */}
              <div className="bg-black/30 border border-white/15 rounded-2xl p-4 space-y-3">
                <div className="flex items-center justify-between text-xs text-[#B7DEC5]">
                  <span className="flex items-center gap-1.5 font-semibold text-white truncate">
                    <BarChart3 className="w-4 h-4 shrink-0" style={{ color: previewTheme.hexLight }} />
                    <span className="truncate">
                      {isOwnerWizard && shopName.trim() ? `${shopName.trim()} · ${previewTheme.name}` : 'Live Shop Preview'}
                    </span>
                  </span>
                  <span className="flex items-center gap-1.5 font-mono text-[11px] shrink-0" style={{ color: previewTheme.hexLight }}>
                    <ScanBarcode className="w-3.5 h-3.5" />
                    <span>Ready</span>
                  </span>
                </div>
                <div className="grid grid-cols-3 gap-2.5">
                  <div className="bg-white/10 rounded-xl p-2.5 text-center space-y-1">
                    <ReceiptText className="w-4 h-4 text-[#A7D7B8] mx-auto" />
                    <div className="text-[11px] font-semibold text-white">POS Pay</div>
                  </div>
                  <div className="bg-white/10 rounded-xl p-2.5 text-center space-y-1">
                    <Sparkles className="w-4 h-4 text-[#A7D7B8] mx-auto" />
                    <div className="text-[11px] font-semibold text-white">Live Stock</div>
                  </div>
                  <div className="bg-white/10 rounded-xl p-2.5 text-center space-y-1">
                    <KeyRound className="w-4 h-4 text-[#A7D7B8] mx-auto" />
                    <div className="text-[11px] font-semibold text-white">Join Code</div>
                  </div>
                </div>
              </div>
            </motion.div>
          </AnimatePresence>

          <div className="text-xs text-[#A7D7B8]">
            &copy; {new Date().getFullYear()} CLOUDSPACEPH
          </div>
        </aside>

        {/* Right Equal Panel: White macOS Form Sheet */}
        <main className="order-1 lg:order-2 bg-white p-8 sm:p-11 lg:p-12 flex flex-col justify-center">
          <div className="flex lg:hidden items-center justify-between mb-6 pb-4 border-b border-[#E8F3EC]">
            <div className="flex items-center gap-2">
              <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
              <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
              <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
            </div>
            <div className="flex items-center gap-2">
              <img src="/icon.svg" alt="CLOUDSPACEPH POS" referrerPolicy="no-referrer" className="h-6 w-6 rounded-lg" />
              <span className="font-header font-bold text-xs tracking-wider text-[#132A1F]">CLOUDSPACEPH POS</span>
            </div>
          </div>
          <AnimatePresence mode="wait">
            <motion.div
              key={`${mode}-${shopType}`}
              initial={{ opacity: 0, y: 10 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -8 }}
              transition={{ duration: 0.2 }}
              className="w-full max-w-md mx-auto space-y-5"
            >
              <div className="flex items-center justify-between gap-3">
                <h2 className="font-header text-2xl sm:text-3xl font-bold text-[#132A1F]">
                  {mode === 'login' ? 'Sign In' : 'Do you have a shop?'}
                </h2>
                {mode === 'register' && (
                  <motion.button
                    type="button"
                    whileHover={{ scale: 1.12 }}
                    whileTap={{ scale: 0.9 }}
                    transition={springTap}
                    onClick={() => setShowRoleInfo((v) => !v)}
                    aria-expanded={showRoleInfo}
                    aria-label="Role details"
                    title="What each role does"
                    className={`w-8 h-8 rounded-full border text-sm font-extrabold flex items-center justify-center transition cursor-pointer shrink-0 ${
                      showRoleInfo
                        ? 'bg-[#1B3B2B] border-[#1B3B2B] text-white'
                        : 'bg-[#E8F3EC] border-[#BBD9C6] text-[#132A1F] hover:bg-[#D5E9DC]'
                    }`}
                  >
                    !
                  </motion.button>
                )}
              </div>

              {mode === 'register' && (
                <>
                  <div className="grid grid-cols-2 gap-2.5 p-1.5 bg-gradient-to-r from-[#E4F2EA] to-[#EEF7F2] rounded-2xl">
                    <motion.button
                      type="button"
                      whileHover={{ scale: 1.02 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      onClick={() => switchView('register', 'owner')}
                      className={`min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 transition cursor-pointer ${
                        shopType === 'owner'
                          ? 'bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] text-white shadow-sm'
                          : 'text-[#1B3B2B] hover:bg-white/75'
                      }`}
                    >
                      <Store className="w-4 h-4" />
                      <span>New Shop</span>
                    </motion.button>
                    <motion.button
                      type="button"
                      whileHover={{ scale: 1.02 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      onClick={() => switchView('register', 'employee')}
                      className={`min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold flex items-center justify-center gap-2 transition cursor-pointer ${
                        shopType === 'employee'
                          ? 'bg-gradient-to-r from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D] text-white shadow-sm'
                          : 'text-[#1B3B2B] hover:bg-white/75'
                      }`}
                    >
                      <KeyRound className="w-4 h-4" />
                      <span>Join Code</span>
                    </motion.button>
                  </div>

                  <AnimatePresence>
                    {showRoleInfo && (
                      <motion.div
                        initial={{ opacity: 0, y: -4 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -4 }}
                        transition={{ duration: 0.16 }}
                        className="p-4 rounded-2xl bg-gradient-to-br from-[#F1F8F4] to-[#E3F1E8] border border-[#BBD9C6] text-xs text-[#132A1F] space-y-2 leading-relaxed"
                      >
                        <div>
                          <span className="font-bold">New Shop (Owner · Admin):</span> Creates your own centralized store, generates an Employee Join Code, and unlocks Products &amp; Staff management.
                        </div>
                        <div>
                          <span className="font-bold">Join Code (Employee):</span> Connects to an existing store for POS checkout, Dashboard &amp; Ledger—Products &amp; Staff stay locked.
                        </div>
                      </motion.div>
                    )}
                  </AnimatePresence>
                </>
              )}

              {error && (
                <motion.div
                  key={shakeKey}
                  initial={{ x: 0 }}
                  animate={{ x: [0, -6, 6, -4, 4, 0] }}
                  transition={{ duration: 0.32 }}
                  className="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium flex items-center gap-2.5"
                >
                  <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
                  <span>{error}</span>
                </motion.div>
              )}

              <form onSubmit={handleSubmit} className="space-y-4">
                {isOwnerWizard && (
                  <div className="flex items-center gap-2 text-xs font-semibold">
                    <button
                      type="button"
                      onClick={() => setOwnerStep(1)}
                      className={`flex-1 py-2 px-3 rounded-xl border transition cursor-pointer ${
                        ownerStep === 1
                          ? 'border-[#1B3B2B] bg-[#E8F3EC] text-[#132A1F] font-bold'
                          : 'border-[#CFE2D6] bg-white text-[#4A8B66]'
                      }`}
                    >
                      1. Name Shop
                    </button>
                    <button
                      type="button"
                      onClick={handleContinueOwnerStep}
                      className={`flex-1 py-2 px-3 rounded-xl border transition cursor-pointer ${
                        ownerStep === 2
                          ? 'border-[#1B3B2B] bg-[#E8F3EC] text-[#132A1F] font-bold'
                          : 'border-[#CFE2D6] bg-white text-[#4A8B66]'
                      }`}
                    >
                      2. Theme &amp; Create
                    </button>
                  </div>
                )}

                {isOwnerWizard && ownerStep === 1 && (
                  <div className="space-y-4">
                    <div className="p-4 rounded-2xl bg-[#F5FAF7] border border-[#CFE2D6] space-y-3">
                      <div className="text-xs font-bold text-[#1B3B2B]">
                        What is your shop or store name?
                      </div>
                      <div className="flex items-center gap-3 px-4 min-h-[50px] bg-white border border-[#BBD9C6] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                          <Store className="w-4 h-4" />
                        </div>
                        <input
                          id="auth-shop-name"
                          type="text"
                          required
                          value={shopName}
                          onChange={(e) => setShopName(e.target.value)}
                          placeholder="e.g. Verde Local Mart"
                          aria-label="Shop Name"
                          className="w-full min-w-0 bg-transparent text-[15px] font-semibold text-[#132A1F] placeholder:font-normal placeholder:text-[#5B8E71] focus:outline-none py-2.5"
                        />
                      </div>
                    </div>

                    <motion.button
                      type="button"
                      onClick={handleContinueOwnerStep}
                      whileHover={{ scale: 1.02, y: -2 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      className={`group w-full min-h-[50px] bg-gradient-to-r ${previewTheme.primaryBtnGradient} text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] transition-all flex items-center justify-center gap-2.5 cursor-pointer shadow-md`}
                    >
                      <span>Continue to Shop Themes</span>
                      <ArrowRight className="w-4 h-4 transition-transform group-hover:translate-x-1" />
                    </motion.button>
                  </div>
                )}

                {isOwnerWizard && ownerStep === 2 && (
                  <div className="space-y-4">
                    <div className="flex items-center justify-between gap-2 px-4 py-2.5 rounded-2xl bg-[#F5FAF7] border border-[#CFE2D6]">
                      <div className="flex items-center gap-2 min-w-0">
                        <Store className="w-4 h-4 text-[#2E6F4D] shrink-0" />
                        <span className="text-xs font-bold text-[#132A1F] truncate">{shopName}</span>
                      </div>
                      <button
                        type="button"
                        onClick={() => setOwnerStep(1)}
                        className="text-xs font-semibold text-[#2E6F4D] hover:text-[#132A1F] flex items-center gap-1 cursor-pointer shrink-0"
                      >
                        <ChevronLeft className="w-3.5 h-3.5" />
                        <span>Rename</span>
                      </button>
                    </div>

                    <div className="space-y-2">
                      <div className="flex items-center gap-2 text-xs font-bold text-[#1B3B2B]">
                        <Palette className="w-4 h-4 text-[#2E6F4D]" />
                        <span>Choose Your Shop Theme</span>
                      </div>
                      <div className="grid grid-cols-2 gap-2.5">
                        {SHOP_THEME_LIST.map((t) => {
                          const isChosen = selectedTheme === t.id;
                          return (
                            <motion.button
                              key={t.id}
                              type="button"
                              whileHover={{ scale: 1.02 }}
                              whileTap={{ scale: 0.96 }}
                              transition={springTap}
                              onClick={() => setSelectedTheme(t.id)}
                              className={`text-left p-3 rounded-2xl border transition cursor-pointer relative ${
                                isChosen
                                  ? 'border-[#132A1F] bg-[#F1F8F4] ring-2 ring-[#2E6F4D]/30 shadow-xs'
                                  : 'border-[#CFE2D6] bg-white hover:bg-[#F8FCF9]'
                              }`}
                            >
                              <div className="flex items-center justify-between gap-2 mb-1.5">
                                <div className="flex items-center gap-1">
                                  {t.swatches.map((hex) => (
                                    <span
                                      key={hex}
                                      className="w-4 h-4 rounded-full border border-white shadow-xs"
                                      style={{ backgroundColor: hex }}
                                    />
                                  ))}
                                </div>
                                {isChosen && (
                                  <span className="w-5 h-5 rounded-full bg-[#132A1F] text-white flex items-center justify-center">
                                    <Check className="w-3 h-3" />
                                  </span>
                                )}
                              </div>
                              <div className="font-header font-bold text-xs text-[#132A1F]">{t.name}</div>
                              <div className="text-[11px] text-[#4A8B66] truncate">{t.tagline}</div>
                            </motion.button>
                          );
                        })}
                      </div>
                    </div>
                  </div>
                )}

                {mode === 'register' && shopType === 'employee' && (
                  <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                    <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                      <KeyRound className="w-4 h-4" />
                    </div>
                    <input
                      id="auth-join-code"
                      type="text"
                      required
                      value={joinCode}
                      onChange={(e) => setJoinCode(e.target.value.toUpperCase())}
                      placeholder="SHOP-XXXXXX"
                      aria-label="Shop Join Code"
                      className="w-full min-w-0 bg-transparent text-[15px] font-mono uppercase text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5"
                    />
                  </div>
                )}

                {(!isOwnerWizard || ownerStep === 2) && (
                  <>
                    {mode === 'register' && (
                      <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                          <UserRound className="w-4 h-4" />
                        </div>
                        <input
                          id="auth-name"
                          type="text"
                          required
                          value={name}
                          onChange={(e) => setName(e.target.value)}
                          placeholder="Full Name"
                          aria-label="Full Name"
                          className="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5"
                        />
                      </div>
                    )}

                    <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                      <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                        <AtSign className="w-4 h-4" />
                      </div>
                      <input
                        id="auth-email"
                        type="email"
                        required
                        autoComplete="email"
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        placeholder="Email Address"
                        aria-label="Email"
                        className="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5"
                      />
                    </div>

                    <div className="space-y-2">
                      <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                          <LockKeyhole className="w-4 h-4" />
                        </div>
                        <input
                          id="auth-password"
                          type={showPassword ? 'text' : 'password'}
                          required
                          autoComplete={mode === 'login' ? 'current-password' : 'new-password'}
                          value={password}
                          onChange={(e) => setPassword(e.target.value)}
                          placeholder="Password"
                          aria-label="Password"
                          className="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5"
                        />
                        <motion.button
                          type="button"
                          whileTap={{ scale: 0.88 }}
                          onClick={() => setShowPassword((v) => !v)}
                          aria-label="Toggle password visibility"
                          className="w-8 h-8 rounded-xl bg-[#E8F3EC] hover:bg-[#D5E9DC] text-[#1B3B2B] flex items-center justify-center shrink-0 cursor-pointer transition"
                        >
                          {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                        </motion.button>
                      </div>

                      {mode === 'register' && (
                        <div className="flex items-center gap-2.5 px-1">
                          <div className="flex-1 h-2 bg-[#E8F3EC] rounded-full overflow-hidden">
                            <div
                              className={`h-full transition-all duration-300 ${passwordStrength.color}`}
                              style={{ width: passwordStrength.width }}
                            />
                          </div>
                          <span className="text-xs font-semibold text-[#2E6F4D]">{passwordStrength.label}</span>
                        </div>
                      )}
                    </div>

                    {mode === 'register' && (
                      <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F8FCF9] border border-[#BBD9C6] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                        <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
                          <ShieldCheck className="w-4 h-4" />
                        </div>
                        <input
                          id="auth-confirm"
                          type={showPassword ? 'text' : 'password'}
                          required
                          value={confirmPassword}
                          onChange={(e) => setConfirmPassword(e.target.value)}
                          placeholder="Confirm Password"
                          aria-label="Confirm Password"
                          className="w-full min-w-0 bg-transparent text-[15px] text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2.5"
                        />
                      </div>
                    )}

                    <motion.button
                      type="submit"
                      disabled={loading}
                      whileHover={{ scale: 1.02, y: -2 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      className={`group w-full min-h-[50px] bg-gradient-to-r ${previewTheme.primaryBtnGradient} disabled:opacity-60 text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] transition-all flex items-center justify-center gap-2.5 cursor-pointer shadow-md`}
                    >
                      {loading ? (
                        <Loader2 className="w-5 h-5 animate-spin" />
                      ) : (
                        <>
                          <span>
                            {mode === 'login'
                              ? 'Sign In'
                              : shopType === 'owner'
                                ? 'Create Shop Environment'
                                : 'Join Shop'}
                          </span>
                          <ArrowRight className="w-4 h-4 transition-transform group-hover:translate-x-1" />
                        </>
                      )}
                    </motion.button>
                  </>
                )}
              </form>

              {mode === 'login' ? (
                <div className="space-y-4">
                  {/* Guest Testing Role Selector + Hidden ! Info */}
                  <div className="pt-4 border-t border-[#E8F3EC] space-y-3">
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold text-[#1B3B2B]">Guest Testing</span>
                      <motion.button
                        type="button"
                        whileHover={{ scale: 1.12 }}
                        whileTap={{ scale: 0.9 }}
                        transition={springTap}
                        onClick={() => setShowGuestInfo((v) => !v)}
                        aria-expanded={showGuestInfo}
                        aria-label="Guest role info"
                        title="What each guest role does"
                        className={`w-7 h-7 rounded-full border text-xs font-extrabold flex items-center justify-center transition cursor-pointer ${
                          showGuestInfo
                            ? 'bg-[#1B3B2B] border-[#1B3B2B] text-white'
                            : 'bg-[#E8F3EC] border-[#BBD9C6] text-[#132A1F] hover:bg-[#D5E9DC]'
                        }`}
                      >
                        !
                      </motion.button>
                    </div>

                    <AnimatePresence>
                      {showGuestInfo && (
                        <motion.div
                          initial={{ opacity: 0, y: -4 }}
                          animate={{ opacity: 1, y: 0 }}
                          exit={{ opacity: 0, y: -4 }}
                          transition={{ duration: 0.16 }}
                          className="p-3.5 rounded-2xl bg-gradient-to-br from-[#F1F8F4] to-[#E3F1E8] border border-[#BBD9C6] text-xs leading-relaxed text-[#132A1F] space-y-1.5"
                        >
                          <div>
                            <span className="font-bold">Pick Owner (Admin):</span> Full test access—manage Products &amp; Staff, generate Join Codes, and run POS &amp; Ledger.
                          </div>
                          <div>
                            <span className="font-bold">Pick Employee (Staff):</span> Cashier view—use POS checkout, Dashboard &amp; Ledger; Products &amp; Staff stay prohibited.
                          </div>
                        </motion.div>
                      )}
                    </AnimatePresence>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                      <motion.button
                        type="button"
                        disabled={guestLoading !== null}
                        whileHover={{ scale: 1.025, y: -2 }}
                        whileTap={{ scale: 0.96 }}
                        transition={springTap}
                        onClick={() => handleGuestLogin('owner')}
                        className="min-h-[60px] p-3.5 rounded-2xl border border-[#2E6F4D]/40 bg-gradient-to-r from-[#132A1F] to-[#24533B] hover:from-[#0E2017] hover:to-[#1B422E] text-white transition-all flex items-center justify-center gap-2.5 cursor-pointer disabled:opacity-60 shadow-sm"
                      >
                        {guestLoading === 'owner' ? (
                          <Loader2 className="w-5 h-5 animate-spin" />
                        ) : (
                          <>
                            <div className="w-8 h-8 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                              <Store className="w-4 h-4 text-[#A7D7B8]" />
                            </div>
                            <div className="text-left">
                              <div className="text-xs font-bold">Guest · Owner</div>
                              <div className="text-[11px] text-[#C6E6D2]">Full Admin</div>
                            </div>
                          </>
                        )}
                      </motion.button>

                      <motion.button
                        type="button"
                        disabled={guestLoading !== null}
                        whileHover={{ scale: 1.025, y: -2 }}
                        whileTap={{ scale: 0.96 }}
                        transition={springTap}
                        onClick={() => handleGuestLogin('employee')}
                        className="min-h-[60px] p-3.5 rounded-2xl border border-[#BBD9C6] bg-gradient-to-br from-[#F4FAF6] to-[#DFF0E5] hover:from-[#E8F3EC] hover:to-[#CFE7D8] text-[#132A1F] transition-all flex items-center justify-center gap-2.5 cursor-pointer disabled:opacity-60 shadow-xs"
                      >
                        {guestLoading === 'employee' ? (
                          <Loader2 className="w-5 h-5 animate-spin" />
                        ) : (
                          <>
                            <div className="w-8 h-8 rounded-xl bg-[#1B3B2B] text-[#A7D7B8] flex items-center justify-center shrink-0">
                              <UserCheck className="w-4 h-4" />
                            </div>
                            <div className="text-left">
                              <div className="text-xs font-bold">Guest · Staff</div>
                              <div className="text-[11px] text-[#2E6F4D]">POS &amp; Ledger</div>
                            </div>
                          </>
                        )}
                      </motion.button>
                    </div>
                  </div>

                  {/* Do you have a shop? */}
                  <div className="pt-4 border-t border-[#E8F3EC] space-y-3">
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold text-[#1B3B2B]">Do you have a shop?</span>
                      <motion.button
                        type="button"
                        whileHover={{ scale: 1.12 }}
                        whileTap={{ scale: 0.9 }}
                        transition={springTap}
                        onClick={() => setShowRoleInfo((v) => !v)}
                        aria-expanded={showRoleInfo}
                        aria-label="Shop registration info"
                        title="What choosing New Shop or Join Code does"
                        className={`w-7 h-7 rounded-full border text-xs font-extrabold flex items-center justify-center transition cursor-pointer ${
                          showRoleInfo
                            ? 'bg-[#1B3B2B] border-[#1B3B2B] text-white'
                            : 'bg-[#E8F3EC] border-[#BBD9C6] text-[#132A1F] hover:bg-[#D5E9DC]'
                        }`}
                      >
                        !
                      </motion.button>
                    </div>

                    <AnimatePresence>
                      {showRoleInfo && (
                        <motion.div
                          initial={{ opacity: 0, y: -4 }}
                          animate={{ opacity: 1, y: 0 }}
                          exit={{ opacity: 0, y: -4 }}
                          transition={{ duration: 0.16 }}
                          className="p-3.5 rounded-2xl bg-gradient-to-br from-[#F1F8F4] to-[#E3F1E8] border border-[#BBD9C6] text-xs leading-relaxed text-[#132A1F] space-y-1.5"
                        >
                          <div>
                            <span className="font-bold">No · New Shop:</span> Opens a new shop workspace as Owner Admin with an invite code for staff.
                          </div>
                          <div>
                            <span className="font-bold">Yes · Join Code:</span> Registers as an Employee inside an existing shop with POS access only.
                          </div>
                        </motion.div>
                      )}
                    </AnimatePresence>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                      <motion.button
                        type="button"
                        whileHover={{ scale: 1.025, y: -2 }}
                        whileTap={{ scale: 0.96 }}
                        transition={springTap}
                        onClick={() => switchView('register', 'owner')}
                        className="min-h-[58px] p-3.5 rounded-2xl border border-[#C5DFCE] bg-gradient-to-br from-[#F4FAF6] to-[#E3F1E8] hover:from-[#E8F3EC] hover:to-[#D5E9DC] transition-all flex items-center justify-center gap-2.5 cursor-pointer shadow-xs"
                      >
                        <div className="w-8 h-8 rounded-xl bg-white border border-[#CFE2D6] text-[#1B3B2B] flex items-center justify-center shrink-0">
                          <Store className="w-4 h-4" />
                        </div>
                        <span className="text-xs font-bold text-[#132A1F]">No · New Shop</span>
                      </motion.button>
                      <motion.button
                        type="button"
                        whileHover={{ scale: 1.025, y: -2 }}
                        whileTap={{ scale: 0.96 }}
                        transition={springTap}
                        onClick={() => switchView('register', 'employee')}
                        className="min-h-[58px] p-3.5 rounded-2xl border border-[#C5DFCE] bg-gradient-to-br from-[#F4FAF6] to-[#E3F1E8] hover:from-[#E8F3EC] hover:to-[#D5E9DC] transition-all flex items-center justify-center gap-2.5 cursor-pointer shadow-xs"
                      >
                        <div className="w-8 h-8 rounded-xl bg-white border border-[#CFE2D6] text-[#1B3B2B] flex items-center justify-center shrink-0">
                          <KeyRound className="w-4 h-4" />
                        </div>
                        <span className="text-xs font-bold text-[#132A1F]">Yes · Join Code</span>
                      </motion.button>
                    </div>
                  </div>
                </div>
              ) : (
                <div className="pt-4 border-t border-[#E8F3EC] flex items-center justify-center">
                  <motion.button
                    type="button"
                    whileHover={{ scale: 1.03 }}
                    whileTap={{ scale: 0.96 }}
                    transition={springTap}
                    onClick={() => switchView('login')}
                    className="py-2.5 px-5 rounded-xl text-sm font-semibold text-[#1B3B2B] bg-[#E8F3EC] hover:bg-[#D5E9DC] transition cursor-pointer"
                  >
                    Back to Sign In
                  </motion.button>
                </div>
              )}
            </motion.div>
          </AnimatePresence>
        </main>
      </motion.div>
    </div>
  );
};

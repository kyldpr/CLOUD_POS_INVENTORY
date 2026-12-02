import React, { useEffect, useState } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  ScanBarcode,
  Gauge,
  Boxes,
  UserCog,
  ScrollText,
  Power,
  CalendarRange,
  BadgeCheck,
  Store,
  Settings,
} from 'lucide-react';
import { AuthViews, ShopAccountType } from './components/AuthViews';
import { PosViews } from './components/PosViews';
import { AuthUser, PosPage, PosState } from './types';
import { getShopTheme } from './themes';

const springTap = { type: 'spring' as const, stiffness: 440, damping: 26 };

export default function App() {
  const [showSplash, setShowSplash] = useState(true);
  const [authMode, setAuthMode] = useState<'login' | 'register'>('login');
  const [shopType, setShopType] = useState<ShopAccountType>('owner');
  const [token, setToken] = useState<string | null>(null);
  const [authUser, setAuthUser] = useState<AuthUser | null>(null);
  const [activePage, setActivePage] = useState<PosPage>('pos');
  const [posState, setPosState] = useState<PosState>({
    shop: { id: 0, name: '' },
    products: [],
    transactions: [],
    users: [],
    calendarEvents: {},
  });

  useEffect(() => {
    const timer = setTimeout(() => setShowSplash(false), 950);
    return () => clearTimeout(timer);
  }, []);

  const loadPosState = async (authToken: string) => {
    const res = await fetch('/api/pos/state', {
      headers: { Authorization: `Bearer ${authToken}` },
    });
    if (res.ok) {
      const data = await res.json();
      setPosState(data);
    }
  };

  const handleAuthenticated = async (newToken: string, user: AuthUser) => {
    setToken(newToken);
    setAuthUser(user);
    setActivePage('pos');
    await loadPosState(newToken);
  };

  const handleLogout = async () => {
    if (token) {
      await fetch('/api/auth/logout', {
        method: 'POST',
        headers: { Authorization: `Bearer ${token}` },
      }).catch(() => {});
    }
    setToken(null);
    setAuthUser(null);
    setAuthMode('login');
  };

  const handleWorkspaceDeleted = () => {
    setToken(null);
    setAuthUser(null);
    setPosState({
      shop: { id: 0, name: '' },
      products: [],
      transactions: [],
      users: [],
      calendarEvents: {},
    });
    setActivePage('pos');
    setAuthMode('login');
  };

  const isAdmin = authUser?.role === 'Admin';

  // Employees are strictly prohibited from Products and Users Management
  const allNavItems: {
    id: PosPage;
    label: string;
    mobileLabel: string;
    icon: React.ReactNode;
    squircleClass: string;
    adminOnly?: boolean;
  }[] = [
    {
      id: 'pos',
      label: 'POS Counter',
      mobileLabel: 'POS',
      icon: <ScanBarcode className="w-4 h-4" />,
      squircleClass: 'from-[#A7D7B8] to-[#439A6A] text-[#0B1D14]',
    },
    {
      id: 'dashboard',
      label: 'Dashboard',
      mobileLabel: 'Dash',
      icon: <Gauge className="w-4 h-4" />,
      squircleClass: 'from-[#D7F0DF] to-[#6BBE8D] text-[#0B1D14]',
    },
    {
      id: 'products',
      label: 'Products',
      mobileLabel: 'Stock',
      icon: <Boxes className="w-4 h-4" />,
      squircleClass: 'from-[#C4EAD2] to-[#3B8D60] text-[#0B1D14]',
      adminOnly: true,
    },
    {
      id: 'users',
      label: 'Staff',
      mobileLabel: 'Staff',
      icon: <UserCog className="w-4 h-4" />,
      squircleClass: 'from-[#E2F5E9] to-[#7AC698] text-[#0B1D14]',
      adminOnly: true,
    },
    {
      id: 'transactions',
      label: 'Ledger',
      mobileLabel: 'Ledger',
      icon: <ScrollText className="w-4 h-4" />,
      squircleClass: 'from-[#B5E5C7] to-[#2E7D52] text-[#0B1D14]',
    },
    {
      id: 'settings',
      label: 'Settings',
      mobileLabel: 'Settings',
      icon: <Settings className="w-4 h-4" />,
      squircleClass: 'from-[#DDF2E5] to-[#4A9E6F] text-[#0B1D14]',
      adminOnly: true,
    },
  ];

  const navItems = allNavItems.filter((item) => !item.adminOnly || isAdmin);

  const todayFormatted = new Date().toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  });

  const activeTheme = getShopTheme(posState.shop.theme || authUser?.shop_theme);

  return (
    <div className="min-h-screen bg-[#E9F4ED] text-[#132A1F]">
      <AnimatePresence>
        {showSplash && (
          <motion.div
            key="splash"
            initial={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.4 }}
            className="fixed inset-0 z-[9999] flex flex-col items-center justify-center bg-gradient-to-br from-[#0B1D14] via-[#173626] to-[#2E6F4D]"
          >
            <img
              src="/icon.svg"
              alt="CLOUDSPACEPH POS"
              referrerPolicy="no-referrer"
              className="h-24 w-24 object-contain animate-zoom-in-out"
            />
            <div className="mt-5 text-white font-header font-bold text-lg tracking-wider">
              CLOUDSPACEPH POS
            </div>
            <div className="mt-3 w-12 h-1 bg-gradient-to-r from-[#A7D7B8] to-white rounded-full" />
          </motion.div>
        )}
      </AnimatePresence>

      {!authUser || !token ? (
        <AuthViews
          mode={authMode}
          shopType={shopType}
          onSwitchMode={(nextMode, nextType) => {
            setAuthMode(nextMode);
            if (nextType) setShopType(nextType);
          }}
          onAuthenticated={handleAuthenticated}
        />
      ) : (
        <div className={`flex h-screen overflow-hidden bg-gradient-to-br ${activeTheme.canvasGradient}`}>
          {/* macOS Theme-Synced Translucent Sidebar */}
          <aside className={`w-64 bg-gradient-to-b ${activeTheme.sidebarGradient} text-white flex flex-col justify-between hidden md:flex shrink-0 border-r border-white/10 shadow-xl transition-colors duration-300`}>
            <div>
              {/* macOS Window Traffic Lights + Shop Title */}
              <div className="px-5 pt-4 pb-3 bg-black/25 border-b border-white/15 space-y-3">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <span className="w-3 h-3 rounded-full bg-[#FF5F56] shadow-xs" />
                    <span className="w-3 h-3 rounded-full bg-[#FFBD2E] shadow-xs" />
                    <span className="w-3 h-3 rounded-full bg-[#27C93F] shadow-xs" />
                  </div>
                  <span className="text-[11px] font-mono text-white/75">v2 · POS</span>
                </div>
                <div className="flex items-center gap-3">
                  <img
                    src="/icon.svg"
                    alt="Logo"
                    referrerPolicy="no-referrer"
                    className="h-8 w-8 rounded-xl shrink-0 shadow-xs"
                  />
                  <span className="font-header font-bold text-sm tracking-wide truncate whitespace-nowrap">
                    {posState.shop.name || authUser.shop_name}
                  </span>
                </div>
              </div>

              <nav className="mt-5 px-3.5 space-y-2">
                {navItems.map((item) => {
                  const isActive = activePage === item.id;
                  return (
                    <motion.button
                      key={item.id}
                      type="button"
                      whileHover={{ scale: 1.02, x: 3 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      onClick={() => setActivePage(item.id)}
                      className={`w-full flex items-center gap-3 px-3.5 py-3 text-sm font-semibold rounded-2xl transition-all whitespace-nowrap cursor-pointer ${
                        isActive
                          ? 'bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] text-[#132A1F] shadow-md'
                          : 'text-white/80 hover:bg-white/10 hover:text-white'
                      }`}
                    >
                      <span
                        className={`w-8 h-8 rounded-xl flex items-center justify-center shrink-0 transition ${
                          isActive
                            ? `bg-gradient-to-br ${activeTheme.primaryBtnGradient} text-white`
                            : `bg-gradient-to-br ${item.squircleClass}`
                        }`}
                      >
                        {item.icon}
                      </span>
                      <span>{item.label}</span>
                    </motion.button>
                  );
                })}
              </nav>
            </div>

            <div className="p-4 border-t border-white/15">
              <motion.button
                type="button"
                whileHover={{ scale: 1.025, y: -1 }}
                whileTap={{ scale: 0.95 }}
                transition={springTap}
                onClick={handleLogout}
                className={`flex items-center justify-center gap-2.5 w-full min-h-[46px] bg-gradient-to-r ${activeTheme.primaryBtnGradient} hover:from-rose-700 hover:to-rose-600 text-white text-sm font-semibold py-3 px-4 rounded-2xl transition-all border border-white/20 cursor-pointer shadow-sm`}
              >
                <Power className="w-4 h-4" />
                <span>Sign Out</span>
              </motion.button>
            </div>
          </aside>

          {/* macOS Dock-Style Mobile Bottom Nav */}
          <div
            className="md:hidden fixed bottom-3 left-3 right-3 backdrop-blur-xl border border-white/15 z-40 shadow-2xl rounded-3xl overflow-hidden"
            style={{ backgroundColor: `${activeTheme.hexDark}EB` }}
          >
            <nav className="flex justify-around items-center h-[68px] px-2 gap-1">
              {navItems.map((item) => {
                const isActive = activePage === item.id;
                return (
                  <motion.button
                    key={item.id}
                    type="button"
                    whileHover={{ scale: 1.04 }}
                    whileTap={{ scale: 0.9 }}
                    transition={springTap}
                    onClick={() => setActivePage(item.id)}
                    className={`flex flex-col items-center justify-center flex-1 py-2 rounded-2xl transition cursor-pointer ${
                      isActive
                        ? 'text-[#132A1F] bg-gradient-to-r from-[#E8F3EC] to-[#FFFFFF] font-bold shadow-sm'
                        : 'text-white/80 hover:text-white'
                    }`}
                  >
                    {item.icon}
                    <span className="text-[11px] mt-1 font-semibold">{item.mobileLabel}</span>
                  </motion.button>
                );
              })}
            </nav>
          </div>

          {/* Main macOS Content Window */}
          <div className={`flex-1 flex flex-col overflow-hidden bg-gradient-to-br ${activeTheme.mainBgGradient} transition-colors duration-300`}>
            <header className="min-h-[70px] bg-white/85 backdrop-blur-xl border-b border-[#CFE2D6] flex items-center justify-between px-5 sm:px-8 shrink-0">
              <div className="flex items-center gap-3 min-w-0">
                <div className={`w-9 h-9 rounded-xl bg-gradient-to-br ${activeTheme.primaryBtnGradient} text-white flex items-center justify-center shrink-0 md:hidden shadow-xs`}>
                  <Store className="w-4 h-4" />
                </div>
                <span className="font-header font-bold text-base text-[#132A1F] truncate">
                  {posState.shop.name || authUser.shop_name}
                </span>
              </div>

              <div className="flex items-center gap-2.5 sm:gap-4 ml-auto min-w-0">
                <span className="text-xs bg-gradient-to-r from-[#E8F3EC] to-[#D8EDE0] text-[#1B3B2B] font-semibold px-3.5 py-2 rounded-xl hidden sm:inline-flex items-center gap-2 tabular-nums border border-[#CFE2D6] shrink-0">
                  <CalendarRange className="w-4 h-4 text-[#2E6F4D]" />
                  <span>{todayFormatted}</span>
                </span>
                <span className="text-xs sm:text-sm font-semibold text-[#132A1F] bg-[#F5FAF7] border border-[#CFE2D6] px-3 py-2 rounded-xl flex items-center gap-2 whitespace-nowrap min-w-0">
                  <BadgeCheck className="w-4 h-4 text-[#2E6F4D] shrink-0" />
                  <span className="truncate max-w-[140px] sm:max-w-none">
                    {authUser.name} · {authUser.role}
                  </span>
                </span>
                <motion.button
                  type="button"
                  whileTap={{ scale: 0.9 }}
                  transition={springTap}
                  onClick={handleLogout}
                  aria-label="Sign Out"
                  className="md:hidden w-10 h-10 rounded-xl bg-[#E8F3EC] text-[#1B3B2B] hover:text-rose-700 flex items-center justify-center cursor-pointer shrink-0"
                >
                  <Power className="w-4 h-4" />
                </motion.button>
              </div>
            </header>

            <PosViews
              page={activePage}
              authUser={authUser}
              state={posState}
              theme={activeTheme}
              token={token}
              onStateUpdated={(next) => setPosState((prev) => ({ ...prev, ...next }))}
              onWorkspaceDeleted={handleWorkspaceDeleted}
            />
          </div>
        </div>
      )}
    </div>
  );
}


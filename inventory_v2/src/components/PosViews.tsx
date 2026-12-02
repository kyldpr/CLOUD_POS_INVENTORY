import React, { useEffect, useMemo, useState } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  Search,
  ScanBarcode,
  ShoppingBag,
  Trash2,
  Plus,
  Minus,
  CheckCircle2,
  AlertCircle,
  Coins,
  Boxes,
  Banknote,
  TrendingUp,
  ScrollText,
  UserCog,
  ShieldCheck,
  UserRound,
  CalendarRange,
  ChevronLeft,
  ChevronRight,
  X,
  Barcode,
  Printer,
  Loader2,
  Copy,
  RefreshCw,
  Check,
  KeyRound,
  Pencil,
  Laptop,
  Cable,
  PackageCheck,
  Coffee,
  WalletCards,
  Sparkles,
  Store,
  Layers,
  Palette,
  Settings,
  AlertTriangle,
  Database,
  Clock,
  BarChart3,
  Eye,
} from 'lucide-react';
import { AuthUser, CartItem, PosPage, PosState, Product, Transaction, UserRole, UserStatus } from '../types';
import { ShopTheme, SHOP_THEME_LIST, ShopThemeId } from '../themes';
import { CurvedCombobox } from './CurvedCombobox';

interface PosViewsProps {
  page: PosPage;
  authUser: AuthUser;
  state: PosState;
  theme: ShopTheme;
  token: string;
  onStateUpdated: (next: Partial<PosState>) => void;
  onWorkspaceDeleted: () => void;
}

const springTap = { type: 'spring' as const, stiffness: 440, damping: 26 };

function getCategoryVisual(category: string): { icon: React.ReactNode; badgeClass: string } {
  const cat = category.toLowerCase();
  if (cat.includes('elec') || cat.includes('tech') || cat.includes('gadget')) {
    return {
      icon: <Laptop className="w-4 h-4" />,
      badgeClass: 'from-[#132A1F] to-[#2E6F4D] text-[#A7D7B8]',
    };
  }
  if (cat.includes('acc') || cat.includes('cable') || cat.includes('gear')) {
    return {
      icon: <Cable className="w-4 h-4" />,
      badgeClass: 'from-[#2B6548] to-[#52A879] text-white',
    };
  }
  if (cat.includes('drink') || cat.includes('coffee') || cat.includes('bev') || cat.includes('food')) {
    return {
      icon: <Coffee className="w-4 h-4" />,
      badgeClass: 'from-[#D7F0DF] to-[#87CCA3] text-[#132A1F]',
    };
  }
  return {
    icon: <PackageCheck className="w-4 h-4" />,
    badgeClass: 'from-[#E8F3EC] to-[#BEE2CB] text-[#1B3B2B]',
  };
}

export const PosViews: React.FC<PosViewsProps> = ({
  page,
  authUser,
  state,
  theme,
  token,
  onStateUpdated,
  onWorkspaceDeleted,
}) => {
  const { shop, products, transactions, users, calendarEvents } = state;
  const isAdmin = authUser.role === 'Admin';

  // ---- POS STATE ----
  const [posSearch, setPosSearch] = useState('');
  const [posCategoryFilter, setPosCategoryFilter] = useState('all');
  const [barcodeInput, setBarcodeInput] = useState('');
  const [cart, setCart] = useState<CartItem[]>([]);
  const [customerCash, setCustomerCash] = useState('');
  const [processingCheckout, setProcessingCheckout] = useState(false);
  const [receiptModalData, setReceiptModalData] = useState<{
    items: CartItem[];
    subtotal: number;
    tax: number;
    total: number;
    paid: number;
    date: string;
  } | null>(null);
  const [posFeedback, setPosFeedback] = useState('');

  // ---- DASHBOARD / SETTINGS STATE ----
  const [selectedChartDate, setSelectedChartDate] = useState<string>('');
  const [calendarFilterOpen, setCalendarFilterOpen] = useState(false);
  const [draftChartDate, setDraftChartDate] = useState(new Date().toISOString().split('T')[0]);
  const [copiedCode, setCopiedCode] = useState(false);
  const [regeneratingCode, setRegeneratingCode] = useState(false);
  const [updatingTheme, setUpdatingTheme] = useState(false);
  const [dangerAction, setDangerAction] = useState<'delete_pos' | 'delete_account' | null>(null);
  const [dangerConfirmText, setDangerConfirmText] = useState('');
  const [dangerLoading, setDangerLoading] = useState(false);
  const [dangerError, setDangerError] = useState('');

  // ---- PRODUCTS STATE ----
  const [productSearch, setProductSearch] = useState('');
  const [productCategoryFilter, setProductCategoryFilter] = useState('all');
  const [addProductOpen, setAddProductOpen] = useState(false);
  const [editingProduct, setEditingProduct] = useState<Product | null>(null);
  const [newProdForm, setNewProdForm] = useState({
    name: '',
    category: '',
    cost_price: '',
    selling_price: '',
    stock: '',
    low_stock_threshold: '10',
  });
  const [barcodeModalOpen, setBarcodeModalOpen] = useState(false);

  // ---- CALENDAR STATE ----
  const nowDate = new Date();
  const [calMonth, setCalMonth] = useState(nowDate.getMonth());
  const [calYear, setCalYear] = useState(nowDate.getFullYear());
  const [selectedCalDay, setSelectedCalDay] = useState<string | null>(null);
  const [newEventText, setNewEventText] = useState('');

  // ---- BROWSER CLOCK (DASHBOARD) ----
  const [browserNow, setBrowserNow] = useState<Date>(() => new Date());
  useEffect(() => {
    const timer = window.setInterval(() => {
      setBrowserNow(new Date());
    }, 1000);
    return () => window.clearInterval(timer);
  }, []);

  // ---- USERS / STAFF MONITORING STATE ----
  const [userSearch, setUserSearch] = useState('');
  const [userRoleFilter, setUserRoleFilter] = useState<string>('all');
  const [staffChartMetric, setStaffChartMetric] = useState<'financial' | 'transactions'>('financial');
  const [monitoredUserId, setMonitoredUserId] = useState<number | null>(null);
  const [addUserOpen, setAddUserOpen] = useState(false);
  const [editingUser, setEditingUser] = useState<AuthUser | null>(null);
  const [newUserForm, setNewUserForm] = useState({
    name: '',
    email: '',
    password: '',
    role: 'Employee' as UserRole,
    status: 'Active' as UserStatus,
  });
  const [userError, setUserError] = useState('');

  // ---- TRANSACTIONS STATE ----
  const [txnSearch, setTxnSearch] = useState('');
  const [txnStatusFilter, setTxnStatusFilter] = useState<'all' | 'owed' | 'settled'>('all');

  const authHeaders = {
    'Content-Type': 'application/json',
    Authorization: `Bearer ${token}`,
  };

  // ---- SHOP JOIN CODE ACTIONS ----
  const handleCopyCode = () => {
    if (!shop.join_code) return;
    navigator.clipboard?.writeText(shop.join_code);
    setCopiedCode(true);
    setTimeout(() => setCopiedCode(false), 1800);
  };

  const handleRegenerateCode = async () => {
    setRegeneratingCode(true);
    try {
      const res = await fetch('/api/shop/regenerate-code', {
        method: 'POST',
        headers: authHeaders,
      });
      const data = await res.json();
      if (res.ok && data.join_code) {
        onStateUpdated({ shop: { ...shop, join_code: data.join_code } });
      }
    } finally {
      setRegeneratingCode(false);
    }
  };

  const handleChangeShopTheme = async (nextThemeId: ShopThemeId) => {
    if (updatingTheme || nextThemeId === theme.id) return;
    setUpdatingTheme(true);
    try {
      const res = await fetch('/api/shop/theme', {
        method: 'POST',
        headers: authHeaders,
        body: JSON.stringify({ theme: nextThemeId }),
      });
      const data = await res.json();
      if (res.ok && data.theme) {
        onStateUpdated({ shop: { ...shop, theme: data.theme } });
      }
    } finally {
      setUpdatingTheme(false);
    }
  };

  const handleConfirmDangerAction = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!dangerAction) return;
    if (dangerConfirmText.trim().toUpperCase() !== 'DELETE') {
      setDangerError('Type DELETE to confirm.');
      return;
    }
    setDangerLoading(true);
    setDangerError('');
    try {
      const endpoint =
        dangerAction === 'delete_pos' ? '/api/shop/delete-pos' : '/api/account/delete';
      const res = await fetch(endpoint, {
        method: 'POST',
        headers: authHeaders,
        body: JSON.stringify({ confirm: 'DELETE' }),
      });
      const data = await res.json();
      if (!res.ok) {
        setDangerError(data.error || 'Action failed.');
        return;
      }
      setDangerAction(null);
      setDangerConfirmText('');
      onWorkspaceDeleted();
    } catch {
      setDangerError('Network error while deleting.');
    } finally {
      setDangerLoading(false);
    }
  };

  // ---- CART ACTIONS ----
  const addToCart = (prod: Product) => {
    setPosFeedback('');
    setCart((prev) => {
      const existing = prev.find((i) => i.sku === prod.sku);
      if (existing) {
        return prev.map((i) => (i.sku === prod.sku ? { ...i, qty: i.qty + 1 } : i));
      }
      return [
        ...prev,
        {
          sku: prod.sku,
          name: prod.name,
          cost_price: prod.cost_price,
          selling_price: prod.selling_price,
          qty: 1,
        },
      ];
    });
  };

  const updateCartQty = (sku: string, delta: number) => {
    setCart((prev) =>
      prev
        .map((i) => (i.sku === sku ? { ...i, qty: i.qty + delta } : i))
        .filter((i) => i.qty > 0)
    );
  };

  const handleBarcodeEnter = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key !== 'Enter') return;
    const sku = barcodeInput.trim().toLowerCase();
    if (!sku) return;
    const prod = products.find((p) => p.sku.toLowerCase() === sku);
    if (prod) {
      addToCart(prod);
      setBarcodeInput('');
    } else {
      setPosFeedback(`SKU "${barcodeInput.trim()}" not found.`);
    }
  };

  const cartSubtotal = useMemo(
    () => cart.reduce((sum, item) => sum + item.qty * item.selling_price, 0),
    [cart]
  );

  const cartProfit = useMemo(
    () => cart.reduce((sum, item) => sum + item.qty * (item.selling_price - item.cost_price), 0),
    [cart]
  );

  const paymentCoveragePct = useMemo(() => {
    if (cartSubtotal <= 0) return 0;
    const paid = customerCash === '' ? cartSubtotal : Math.max(0, parseFloat(customerCash) || 0);
    return Math.min(100, Math.round((paid / cartSubtotal) * 100));
  }, [cartSubtotal, customerCash]);

  const handleCheckout = async () => {
    if (cart.length === 0) {
      setPosFeedback('Cart is empty.');
      return;
    }
    setProcessingCheckout(true);
    setPosFeedback('');
    const paid = customerCash === '' ? cartSubtotal : Math.max(0, parseFloat(customerCash) || 0);
    try {
      const res = await fetch('/api/transactions/checkout', {
        method: 'POST',
        headers: authHeaders,
        body: JSON.stringify({
          items: cart.map((i) => ({ sku: i.sku, qty: i.qty })),
          amount_paid: paid,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setPosFeedback(data.error || 'Checkout failed.');
        return;
      }
      onStateUpdated({ products: data.products, transactions: data.transactions });
      const total = cartSubtotal;
      const vatable = total / 1.12;
      const tax = total - vatable;
      setReceiptModalData({
        items: [...cart],
        subtotal: vatable,
        tax,
        total,
        paid,
        date: new Date().toLocaleString(),
      });
      setCart([]);
      setCustomerCash('');
    } catch {
      setPosFeedback('Checkout error.');
    } finally {
      setProcessingCheckout(false);
    }
  };

  // ---- PRODUCT CRUD ----
  const nextGeneratedSku = useMemo(() => {
    let maxNum = 1000;
    products.forEach((p) => {
      const parts = p.sku.split('-');
      const n = parseInt(parts[1] || '', 10);
      if (!Number.isNaN(n) && n > maxNum) maxNum = n;
    });
    return `PROD-${String(maxNum + 1).padStart(4, '0')}`;
  }, [products]);

  const handleAddProduct = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await fetch('/api/products', {
      method: 'POST',
      headers: authHeaders,
      body: JSON.stringify({
        sku: nextGeneratedSku,
        name: newProdForm.name,
        category: newProdForm.category,
        cost_price: parseFloat(newProdForm.cost_price),
        selling_price: parseFloat(newProdForm.selling_price),
        stock: parseInt(newProdForm.stock, 10),
        low_stock_threshold: parseInt(newProdForm.low_stock_threshold, 10) || 10,
      }),
    });
    const data = await res.json();
    if (res.ok) {
      onStateUpdated({ products: data.products });
      setAddProductOpen(false);
      setNewProdForm({ name: '', category: '', cost_price: '', selling_price: '', stock: '', low_stock_threshold: '10' });
    }
  };

  const handleUpdateProduct = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingProduct) return;
    const res = await fetch(`/api/products/${encodeURIComponent(editingProduct.sku)}`, {
      method: 'PUT',
      headers: authHeaders,
      body: JSON.stringify(editingProduct),
    });
    const data = await res.json();
    if (res.ok) {
      onStateUpdated({ products: data.products });
      setEditingProduct(null);
    }
  };

  const handleDeleteProduct = async (sku: string) => {
    const res = await fetch(`/api/products/${encodeURIComponent(sku)}`, {
      method: 'DELETE',
      headers: authHeaders,
    });
    const data = await res.json();
    if (res.ok) onStateUpdated({ products: data.products });
  };

  // ---- TRANSACTION ACTIONS ----
  const handleMarkPaid = async (id: string) => {
    const res = await fetch(`/api/transactions/${encodeURIComponent(id)}/mark-paid`, {
      method: 'POST',
      headers: authHeaders,
    });
    const data = await res.json();
    if (res.ok) onStateUpdated({ transactions: data.transactions });
  };

  // ---- USER CRUD ----
  const handleAddUser = async (e: React.FormEvent) => {
    e.preventDefault();
    setUserError('');
    const res = await fetch('/api/users', {
      method: 'POST',
      headers: authHeaders,
      body: JSON.stringify(newUserForm),
    });
    const data = await res.json();
    if (!res.ok) {
      setUserError(data.error || 'Could not add staff.');
      return;
    }
    onStateUpdated({ users: data.users });
    setAddUserOpen(false);
    setNewUserForm({ name: '', email: '', password: '', role: 'Employee', status: 'Active' });
  };

  const handleUpdateUser = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingUser) return;
    setUserError('');
    const res = await fetch(`/api/users/${editingUser.id}`, {
      method: 'PUT',
      headers: authHeaders,
      body: JSON.stringify(editingUser),
    });
    const data = await res.json();
    if (!res.ok) {
      setUserError(data.error || 'Could not update staff.');
      return;
    }
    onStateUpdated({ users: data.users });
    setEditingUser(null);
  };

  const handleDeleteUser = async (id: number) => {
    const res = await fetch(`/api/users/${id}`, {
      method: 'DELETE',
      headers: authHeaders,
    });
    const data = await res.json();
    if (res.ok) onStateUpdated({ users: data.users });
  };

  // ---- CALENDAR ACTIONS ----
  const handleAddEvent = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedCalDay || !newEventText.trim()) return;
    const res = await fetch('/api/calendar', {
      method: 'POST',
      headers: authHeaders,
      body: JSON.stringify({ date: selectedCalDay, description: newEventText.trim() }),
    });
    const data = await res.json();
    if (res.ok) {
      onStateUpdated({ calendarEvents: data.calendarEvents });
      setNewEventText('');
    }
  };

  const handleDeleteEvent = async (date: string, description: string) => {
    const res = await fetch('/api/calendar', {
      method: 'DELETE',
      headers: authHeaders,
      body: JSON.stringify({ date, description }),
    });
    const data = await res.json();
    if (res.ok) onStateUpdated({ calendarEvents: data.calendarEvents });
  };

  // ---- AGGREGATES ----
  const chartDays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  const filteredTxnsForChart = selectedChartDate
    ? transactions.filter((t) => t.created_at === selectedChartDate)
    : transactions;

  const salesByDay = chartDays.map((day) =>
    filteredTxnsForChart
      .filter((t) => t.day === day)
      .reduce((s, t) => s + t.qty * t.selling_price, 0)
  );
  const profitByDay = chartDays.map((day) =>
    filteredTxnsForChart
      .filter((t) => t.day === day)
      .reduce((s, t) => s + t.qty * (t.selling_price - t.cost_price), 0)
  );
  const maxChartVal = Math.max(100, ...salesByDay, ...profitByDay);

  const totalGrossSales = transactions.reduce((s, t) => s + t.qty * t.selling_price, 0);
  const totalNetProfit = transactions.reduce((s, t) => s + t.qty * (t.selling_price - t.cost_price), 0);
  const totalCollectibles = transactions.reduce((s, t) => {
    const bill = t.qty * t.selling_price;
    return t.amount_paid < bill ? s + (bill - t.amount_paid) : s;
  }, 0);

  const profitMarginPct = totalGrossSales > 0 ? Math.min(100, Math.max(0, Math.round((totalNetProfit / totalGrossSales) * 100))) : 0;
  const healthyStockCount = products.filter((p) => p.stock > p.low_stock_threshold).length;
  const lowStockCount = products.length - healthyStockCount;
  const stockHealthPct = products.length > 0 ? Math.round((healthyStockCount / products.length) * 100) : 100;

  const categories = Array.from(new Set(products.map((p) => p.category)));
  const filteredPosProducts = products.filter((p) => {
    const matchesSearch =
      p.name.toLowerCase().includes(posSearch.toLowerCase()) ||
      p.sku.toLowerCase().includes(posSearch.toLowerCase());
    const matchesCategory = posCategoryFilter === 'all' || p.category === posCategoryFilter;
    return matchesSearch && matchesCategory;
  });
  const filteredProductsTable = products.filter((p) => {
    const matchesSearch =
      p.name.toLowerCase().includes(productSearch.toLowerCase()) ||
      p.sku.toLowerCase().includes(productSearch.toLowerCase()) ||
      p.category.toLowerCase().includes(productSearch.toLowerCase());
    const matchesCat = productCategoryFilter === 'all' || p.category === productCategoryFilter;
    return matchesSearch && matchesCat;
  });

  const filteredUsersTable = users.filter((u) => {
    const matchesSearch =
      u.name.toLowerCase().includes(userSearch.toLowerCase()) ||
      u.email.toLowerCase().includes(userSearch.toLowerCase());
    const matchesRole = userRoleFilter === 'all' || u.role === userRoleFilter;
    return matchesSearch && matchesRole;
  });

  const staffPerfMap = useMemo(() => {
    const map = new Map<
      number,
      {
        sales: number;
        profit: number;
        collected: number;
        owed: number;
        txnCount: number;
        itemsSold: number;
        txns: Transaction[];
      }
    >();
    for (const u of users) {
      map.set(u.id, {
        sales: 0,
        profit: 0,
        collected: 0,
        owed: 0,
        txnCount: 0,
        itemsSold: 0,
        txns: [],
      });
    }
    for (const t of transactions) {
      if (!t.user_id) continue;
      const entry = map.get(t.user_id);
      if (!entry) continue;
      const bill = t.qty * t.selling_price;
      const profit = t.qty * (t.selling_price - t.cost_price);
      entry.sales += bill;
      entry.profit += profit;
      entry.collected += t.amount_paid;
      if (t.amount_paid < bill) {
        entry.owed += bill - t.amount_paid;
      }
      entry.txnCount += 1;
      entry.itemsSold += t.qty;
      entry.txns.push(t);
    }
    return map;
  }, [users, transactions]);

  const monitoredUser =
    users.find((u) => u.id === monitoredUserId) ||
    filteredUsersTable.find((u) => u.role === 'Employee') ||
    filteredUsersTable[0] ||
    null;

  const monitoredPerf = monitoredUser ? staffPerfMap.get(monitoredUser.id) : undefined;

  const maxStaffFinancial = useMemo(() => {
    let maxVal = 100;
    for (const u of filteredUsersTable) {
      const p = staffPerfMap.get(u.id);
      if (p) {
        maxVal = Math.max(maxVal, p.sales, p.profit);
      }
    }
    return maxVal;
  }, [filteredUsersTable, staffPerfMap]);

  const maxStaffTxnCount = useMemo(() => {
    let maxVal = 1;
    for (const u of filteredUsersTable) {
      const p = staffPerfMap.get(u.id);
      if (p) {
        maxVal = Math.max(maxVal, p.txnCount);
      }
    }
    return maxVal;
  }, [filteredUsersTable, staffPerfMap]);

  const filteredTransactionsTable = transactions.filter((t) => {
    const bill = t.qty * t.selling_price;
    const isOwed = t.amount_paid < bill;
    const matchesSearch =
      t.item.toLowerCase().includes(txnSearch.toLowerCase()) ||
      t.id.toLowerCase().includes(txnSearch.toLowerCase());
    const matchesStatus =
      txnStatusFilter === 'all' ||
      (txnStatusFilter === 'owed' && isOwed) ||
      (txnStatusFilter === 'settled' && !isOwed);
    return matchesSearch && matchesStatus;
  });

  const browserTimeStr = browserNow.toLocaleTimeString([], {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  });
  const browserDateStr = browserNow.toLocaleDateString([], {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  });

  const daysInMonth = new Date(calYear, calMonth + 1, 0).getDate();
  const firstDayOfMonth = new Date(calYear, calMonth, 1).getDay();

  const effectivePage: PosPage =
    !isAdmin && (page === 'products' || page === 'users' || page === 'settings') ? 'pos' : page;

  return (
    <motion.div
      key={effectivePage}
      initial={{ opacity: 0, y: 10 }}
      animate={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.22, ease: [0.16, 1, 0.3, 1] }}
      className="flex-1 overflow-y-auto pb-28 md:pb-12"
    >
      <div className="max-w-7xl mx-auto p-5 sm:p-8 lg:p-10 space-y-6">
        {/* ==================== POS PAGE ==================== */}
        {effectivePage === 'pos' && (
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
            {/* Equal Left Panel: Catalog */}
            <div className="bg-white/95 backdrop-blur-md border border-[#CFE2D6] rounded-3xl p-6 sm:p-7 flex flex-col gap-5 shadow-sm">
              <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div className="flex items-center gap-3">
                    <div className={`w-11 h-11 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-xs shrink-0`}>
                      <Store className="w-5 h-5" />
                    </div>
                    <div>
                      <h1 className="font-header text-xl font-bold text-[#132A1F]">Catalog</h1>
                      <p className={`text-xs font-medium tabular-nums ${theme.accentText}`}>
                        {filteredPosProducts.length} available items
                      </p>
                    </div>
                  </div>
                  <CurvedCombobox
                    ariaLabel="Filter catalog category"
                    value={posCategoryFilter}
                    onChange={setPosCategoryFilter}
                    icon={<Layers className="w-3.5 h-3.5" />}
                    className="w-full sm:w-48"
                    options={[
                      { value: 'all', label: 'All Categories' },
                      ...categories.map((c) => ({ value: c, label: c })),
                    ]}
                  />
                </div>

                {/* Non-overlapping 2-column Flexbox Search + Scan Row */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                  <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F5FAF7] border border-[#C5DFCE] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                    <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                      <Search className="w-4 h-4" />
                    </div>
                    <input
                      type="text"
                      value={posSearch}
                      onChange={(e) => setPosSearch(e.target.value)}
                      placeholder="Search name or SKU"
                      aria-label="Search items"
                      className="w-full min-w-0 bg-transparent text-sm text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2"
                    />
                  </div>

                  <div className="flex items-center gap-3 px-4 min-h-[48px] bg-[#F5FAF7] border border-[#C5DFCE] rounded-2xl focus-within:bg-white focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                    <div className="w-7 h-7 rounded-lg bg-[#1B3B2B] text-[#A7D7B8] flex items-center justify-center shrink-0">
                      <ScanBarcode className="w-4 h-4" />
                    </div>
                    <input
                      type="text"
                      value={barcodeInput}
                      onChange={(e) => setBarcodeInput(e.target.value)}
                      onKeyDown={handleBarcodeEnter}
                      placeholder="Scan SKU & Enter"
                      aria-label="Scan SKU"
                      className="w-full min-w-0 bg-transparent text-sm font-mono text-[#132A1F] placeholder:text-[#5B8E71] focus:outline-none py-2"
                    />
                  </div>
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 flex-1 content-start">
                {filteredPosProducts.map((prod) => {
                  const visual = getCategoryVisual(prod.category);
                  const maxVisualStock = Math.max(prod.low_stock_threshold * 4, 40);
                  const stockPct = Math.min(100, Math.max(6, Math.round((prod.stock / maxVisualStock) * 100)));
                  const isLow = prod.stock <= prod.low_stock_threshold;
                  return (
                    <motion.button
                      key={prod.sku}
                      type="button"
                      whileHover={{ scale: 1.02, y: -2 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      onClick={() => addToCart(prod)}
                      disabled={prod.stock <= 0}
                      className="text-left bg-gradient-to-br from-[#F7FCF9] to-[#EAF5EE] hover:from-[#EAF5EE] hover:to-[#D5E9DC] p-5 rounded-2xl border border-[#CFE2D6] hover:border-[#2E6F4D] transition-all flex flex-col justify-between gap-3.5 cursor-pointer disabled:opacity-50 shadow-xs"
                    >
                      <div className="flex items-start justify-between gap-2.5">
                        <div className={`w-9 h-9 rounded-xl bg-gradient-to-br ${visual.badgeClass} flex items-center justify-center shrink-0 shadow-xs`}>
                          {visual.icon}
                        </div>
                        <span className="text-[11px] font-mono text-[#4A8B66] truncate">{prod.sku}</span>
                      </div>

                      <div>
                        <div className="text-[11px] font-semibold text-[#2E6F4D]">{prod.category}</div>
                        <h4 className="font-header font-bold text-sm text-[#132A1F] mt-0.5 line-clamp-1">
                          {prod.name}
                        </h4>
                      </div>

                      {/* Visual Stock Health Bar */}
                      <div className="space-y-1.5 w-full">
                        <div className="w-full h-1.5 bg-white rounded-full overflow-hidden border border-[#DCECE2]">
                          <div
                            className={`h-full rounded-full transition-all ${isLow ? 'bg-amber-500' : 'bg-gradient-to-r from-[#1B3B2B] to-[#3B9466]'}`}
                            style={{ width: `${stockPct}%` }}
                          />
                        </div>
                        <div className="flex items-center justify-between pt-1 w-full">
                          <span className="text-base font-bold text-[#132A1F] tabular-nums">
                            ₱{prod.selling_price.toFixed(2)}
                          </span>
                          <span className={`text-xs font-bold tabular-nums ${isLow ? 'text-amber-700' : 'text-[#1B3B2B]'}`}>
                            {prod.stock} left
                          </span>
                        </div>
                      </div>
                    </motion.button>
                  );
                })}
              </div>
            </div>

            {/* Equal Right Panel: Active Checkout */}
            <div className="bg-white/95 backdrop-blur-md border border-[#CFE2D6] rounded-3xl flex flex-col justify-between shadow-sm overflow-hidden">
              <div className={`p-6 bg-gradient-to-r ${theme.headerBg} text-white flex items-center justify-between transition-colors duration-300`}>
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                    <ShoppingBag className="w-5 h-5 text-white" />
                  </div>
                  <div>
                    <h3 className="font-header font-bold text-base">Checkout</h3>
                    <p className="text-[11px] text-white/80 tabular-nums">
                      {cart.reduce((s, i) => s + i.qty, 0)} items queued
                    </p>
                  </div>
                </div>
                <motion.button
                  type="button"
                  whileHover={{ scale: 1.06 }}
                  whileTap={{ scale: 0.92 }}
                  transition={springTap}
                  onClick={() => {
                    setCart([]);
                    setCustomerCash('');
                    setPosFeedback('');
                  }}
                  aria-label="Clear Cart"
                  className="text-xs font-semibold bg-white/10 hover:bg-rose-600/80 text-white px-3.5 py-2 rounded-xl flex items-center gap-1.5 cursor-pointer transition"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  <span>Clear</span>
                </motion.button>
              </div>

              <div className="p-6 space-y-3 flex-1 min-h-[220px] max-h-[360px] overflow-y-auto">
                {cart.length === 0 ? (
                  <div className="h-full flex flex-col items-center justify-center py-12 text-[#4A8B66] gap-3">
                    <div className="w-14 h-14 rounded-2xl bg-[#F1F8F4] border border-[#CFE2D6] flex items-center justify-center">
                      <ShoppingBag className="w-7 h-7 opacity-50" />
                    </div>
                    <span className="text-sm font-medium">Tap any catalog item to begin</span>
                  </div>
                ) : (
                  <AnimatePresence>
                    {cart.map((item) => (
                      <motion.div
                        key={item.sku}
                        initial={{ opacity: 0, x: -8 }}
                        animate={{ opacity: 1, x: 0 }}
                        exit={{ opacity: 0, x: 8 }}
                        className="flex items-center justify-between p-3.5 bg-[#F5FAF7] border border-[#DCECE2] rounded-2xl gap-3"
                      >
                        <div className="flex-1 min-w-0">
                          <div className="text-sm font-bold text-[#132A1F] truncate">{item.name}</div>
                          <div className="text-xs font-mono text-[#4A8B66] tabular-nums">
                            ₱{item.selling_price.toFixed(2)}
                          </div>
                        </div>
                        <div className="flex items-center gap-2">
                          <motion.button
                            type="button"
                            whileHover={{ scale: 1.08 }}
                            whileTap={{ scale: 0.88 }}
                            transition={springTap}
                            onClick={() => updateCartQty(item.sku, -1)}
                            aria-label="Decrease quantity"
                            className="w-9 h-9 rounded-xl bg-[#E8F3EC] hover:bg-[#CFE2D6] flex items-center justify-center text-[#132A1F] cursor-pointer"
                          >
                            <Minus className="w-4 h-4" />
                          </motion.button>
                          <span className="text-sm font-bold text-[#132A1F] w-7 text-center tabular-nums">
                            {item.qty}
                          </span>
                          <motion.button
                            type="button"
                            whileHover={{ scale: 1.08 }}
                            whileTap={{ scale: 0.88 }}
                            transition={springTap}
                            onClick={() => updateCartQty(item.sku, 1)}
                            aria-label="Increase quantity"
                            className="w-9 h-9 rounded-xl bg-[#E8F3EC] hover:bg-[#CFE2D6] flex items-center justify-center text-[#132A1F] cursor-pointer"
                          >
                            <Plus className="w-4 h-4" />
                          </motion.button>
                        </div>
                        <div className="text-right font-bold text-sm text-[#132A1F] w-24 tabular-nums">
                          ₱{(item.qty * item.selling_price).toFixed(2)}
                        </div>
                      </motion.div>
                    ))}
                  </AnimatePresence>
                )}
              </div>

              <div className="p-6 bg-[#E8F3EC]/65 border-t border-[#CFE2D6] space-y-4">
                <div className="space-y-2 text-sm text-[#1B3B2B]">
                  <div className="flex justify-between">
                    <span>Subtotal</span>
                    <span className="font-semibold tabular-nums">₱{cartSubtotal.toFixed(2)}</span>
                  </div>
                  {isAdmin && (
                    <div className="flex justify-between text-[#2E6F4D] text-xs font-semibold">
                      <span>Estimated Profit</span>
                      <span className="font-bold tabular-nums">₱{cartProfit.toFixed(2)}</span>
                    </div>
                  )}
                  <div className="flex justify-between text-lg font-bold text-[#132A1F] pt-2.5 border-t border-[#CFE2D6]">
                    <span>Total Due</span>
                    <span className="tabular-nums">₱{cartSubtotal.toFixed(2)}</span>
                  </div>
                </div>

                {/* Payment Coverage Visual Progress Aid */}
                {cart.length > 0 && (
                  <div className="space-y-1.5">
                    <div className="flex items-center justify-between text-[11px] font-semibold text-[#2E6F4D]">
                      <span>Payment Coverage</span>
                      <span className="tabular-nums">{paymentCoveragePct}%</span>
                    </div>
                    <div className="w-full h-2 bg-white rounded-full overflow-hidden border border-[#C5DFCE]">
                      <div
                        className="h-full bg-gradient-to-r from-[#132A1F] to-[#3B9466] transition-all duration-300"
                        style={{ width: `${paymentCoveragePct}%` }}
                      />
                    </div>
                  </div>
                )}

                {/* Non-overlapping Flexbox Currency Input */}
                <div className="flex items-center gap-3 px-4 min-h-[50px] bg-white border border-[#C5DFCE] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] focus-within:border-[#2E6F4D] transition">
                  <div className="w-7 h-7 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] text-sm font-bold flex items-center justify-center shrink-0">
                    ₱
                  </div>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={customerCash}
                    onChange={(e) => setCustomerCash(e.target.value)}
                    placeholder="Cash Paid (defaults to exact)"
                    aria-label="Cash Paid"
                    className="w-full min-w-0 bg-transparent text-[15px] font-bold text-[#132A1F] placeholder:font-normal placeholder:text-[#5B8E71] focus:outline-none py-2.5 tabular-nums"
                  />
                </div>

                {cart.length > 0 && customerCash !== '' && (
                  <div>
                    {(() => {
                      const paid = parseFloat(customerCash) || 0;
                      const diff = cartSubtotal - paid;
                      if (diff > 0) {
                        return (
                          <div className="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-semibold flex items-center gap-2.5">
                            <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
                            <span>Balance Owed: ₱{diff.toFixed(2)}</span>
                          </div>
                        );
                      }
                      if (diff < 0) {
                        return (
                          <div className="p-3 bg-white border border-[#C5DFCE] text-[#1B3B2B] rounded-2xl text-xs font-semibold flex items-center gap-2.5">
                            <Coins className="w-4 h-4 text-[#2E6F4D] shrink-0" />
                            <span>Change Due: ₱{Math.abs(diff).toFixed(2)}</span>
                          </div>
                        );
                      }
                      return (
                        <div className="p-3 bg-white border border-[#C5DFCE] text-[#1B3B2B] rounded-2xl text-xs font-semibold flex items-center gap-2.5">
                          <CheckCircle2 className="w-4 h-4 text-[#2E6F4D] shrink-0" />
                          <span>Exact Payment</span>
                        </div>
                      );
                    })()}
                  </div>
                )}

                {posFeedback && (
                  <div className="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-medium">
                    {posFeedback}
                  </div>
                )}

                <motion.button
                  type="button"
                  disabled={processingCheckout}
                  whileHover={{ scale: 1.02, y: -1 }}
                  whileTap={{ scale: 0.96 }}
                  transition={springTap}
                  onClick={handleCheckout}
                  className={`w-full min-h-[52px] bg-gradient-to-r ${theme.primaryBtnGradient} hover:opacity-95 disabled:opacity-60 text-white font-semibold py-3.5 px-5 rounded-2xl text-[15px] transition-all flex items-center justify-center gap-2.5 cursor-pointer shadow-md`}
                >
                  {processingCheckout ? (
                    <Loader2 className="w-5 h-5 animate-spin" />
                  ) : (
                    <>
                      <CheckCircle2 className="w-5 h-5 text-white/90" />
                      <span>Pay &amp; Print Receipt</span>
                    </>
                  )}
                </motion.button>
              </div>
            </div>
          </div>
        )}

        {/* ==================== DASHBOARD PAGE ==================== */}
        {effectivePage === 'dashboard' && (
          <div className="space-y-6">
            <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
              <div className="flex items-center gap-3.5">
                <div className={`w-12 h-12 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-sm shrink-0`}>
                  <TrendingUp className="w-6 h-6" />
                </div>
                <div>
                  <h1 className="font-header text-2xl font-bold text-[#132A1F]">Dashboard</h1>
                  <p className={`text-xs font-medium ${theme.accentText}`}>
                    Centralized POS workspace for convenient daily retail—from small stalls to local shops.
                  </p>
                </div>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <div
                  className="bg-white border border-[#CFE2D6] rounded-2xl px-4 py-2.5 flex items-center gap-3 shadow-xs"
                  aria-label="Live browser time"
                >
                  <div className={`w-9 h-9 rounded-xl bg-gradient-to-br ${theme.badgeBg} ${theme.accentText} flex items-center justify-center shrink-0`}>
                    <Clock className="w-4 h-4" />
                  </div>
                  <div className="min-w-0">
                    <div className="font-mono font-bold text-sm text-[#132A1F] tabular-nums leading-tight">
                      {browserTimeStr}
                    </div>
                    <div className="text-[11px] font-medium text-[#4A8B66] leading-tight mt-0.5">
                      {browserDateStr}
                    </div>
                  </div>
                </div>
                {isAdmin && (
                  <div className="bg-white/95 border border-[#CFE2D6] rounded-2xl px-4 py-2.5 inline-flex items-center gap-2.5 text-xs font-semibold text-[#132A1F] shadow-xs w-fit">
                    <Database className={`w-4 h-4 ${theme.accentText} shrink-0`} />
                    <span>Isolated Store: {shop.storage_key || `shop_${shop.id}.json`}</span>
                  </div>
                )}
              </div>
            </div>

            {/* Equal 4-Column KPI Grid with Varied Squircle Icons */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 items-stretch">
              <div className="bg-gradient-to-br from-white to-[#F4FAF6] p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-4">
                <div className="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#DDF2E5] to-[#9CD4B2] text-[#0E2218] flex items-center justify-center shrink-0">
                  <Boxes className="w-6 h-6" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Items</p>
                  <p className="text-2xl font-bold text-[#132A1F] tabular-nums">{products.length}</p>
                </div>
              </div>
              <div className="bg-gradient-to-br from-white to-[#F4FAF6] p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-4">
                <div className="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#E8F3EC] to-[#BEE2CB] text-[#1B3B2B] flex items-center justify-center shrink-0">
                  <Banknote className="w-6 h-6" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Sales</p>
                  <p className="text-2xl font-bold text-[#132A1F] tabular-nums">₱{totalGrossSales.toFixed(0)}</p>
                </div>
              </div>
              <div className="bg-gradient-to-br from-white to-[#EBF6EF] p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-4">
                <div className="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#132A1F] to-[#2E6F4D] text-[#A7D7B8] flex items-center justify-center shrink-0">
                  <TrendingUp className="w-6 h-6" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Profit</p>
                  <p className="text-2xl font-bold text-[#2E6F4D] tabular-nums">₱{totalNetProfit.toFixed(0)}</p>
                </div>
              </div>
              <div className="bg-gradient-to-br from-white to-[#F4FAF6] p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-4">
                <div className="w-12 h-12 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center shrink-0">
                  <WalletCards className="w-6 h-6" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Owed</p>
                  <p className="text-2xl font-bold text-amber-700 tabular-nums">₱{totalCollectibles.toFixed(0)}</p>
                </div>
              </div>
            </div>

            {/* Visual Aids Strip: Profit Margin Ring Gauge & Inventory Health */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6 items-stretch">
              <div className="bg-white p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center justify-between gap-5">
                <div className="space-y-1.5">
                  <div className="flex items-center gap-2 text-xs font-bold text-[#2E6F4D]">
                    <Sparkles className="w-4 h-4" />
                    <span>Profit Margin</span>
                  </div>
                  <div className="font-header text-2xl font-bold text-[#132A1F] tabular-nums">
                    {profitMarginPct}% Margin
                  </div>
                  <p className="text-xs text-[#4A8B66]">
                    Net return across {transactions.length} recorded sales
                  </p>
                </div>
                {/* SVG Ring Gauge */}
                <div className="relative w-20 h-20 shrink-0 flex items-center justify-center">
                  <svg className="w-20 h-20 -rotate-90" viewBox="0 0 80 80">
                    <circle
                      cx="40"
                      cy="40"
                      r="32"
                      fill="none"
                      stroke="#E8F3EC"
                      strokeWidth="8"
                    />
                    <circle
                      cx="40"
                      cy="40"
                      r="32"
                      fill="none"
                      stroke="#2E6F4D"
                      strokeWidth="8"
                      strokeLinecap="round"
                      strokeDasharray={2 * Math.PI * 32}
                      strokeDashoffset={2 * Math.PI * 32 * (1 - profitMarginPct / 100)}
                    />
                  </svg>
                  <span className="absolute text-sm font-bold text-[#132A1F] tabular-nums">
                    {profitMarginPct}%
                  </span>
                </div>
              </div>

              <div className="bg-white p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex flex-col justify-center gap-3">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2 text-xs font-bold text-[#2E6F4D]">
                    <PackageCheck className="w-4 h-4" />
                    <span>Stock Health</span>
                  </div>
                  <span className="text-xs font-bold text-[#132A1F] tabular-nums">
                    {healthyStockCount}/{products.length} healthy
                  </span>
                </div>
                <div className="w-full h-3 bg-[#E8F3EC] rounded-full overflow-hidden">
                  <div
                    className="h-full bg-gradient-to-r from-[#132A1F] via-[#2E6F4D] to-[#68BA8A] rounded-full transition-all duration-300"
                    style={{ width: `${stockHealthPct}%` }}
                  />
                </div>
                <div className="flex items-center justify-between text-xs text-[#4A8B66]">
                  <span>{stockHealthPct}% above alert level</span>
                  <span className={lowStockCount > 0 ? 'font-bold text-amber-700' : 'font-semibold text-[#2E6F4D]'}>
                    {lowStockCount} low stock
                  </span>
                </div>
              </div>
            </div>

            {/* Equal 2-Column Split: Chart + Recent Ledger */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
              <div className="bg-white p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex flex-col justify-between">
                <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                  <div className="flex flex-wrap items-center gap-3">
                    <h3 className="font-header text-base font-bold text-[#132A1F]">
                      Weekly {selectedChartDate ? `· ${selectedChartDate}` : ''}
                    </h3>
                    <div className="flex items-center gap-3 text-xs text-[#4A8B66]">
                      <span className="flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-[#1B3B2B] inline-block" /> Sales
                      </span>
                      <span className="flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-[#8AC4A1] inline-block" /> Profit
                      </span>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    {selectedChartDate && (
                      <motion.button
                        type="button"
                        whileTap={{ scale: 0.94 }}
                        transition={springTap}
                        onClick={() => setSelectedChartDate('')}
                        className="text-xs font-semibold text-[#1B3B2B] px-3 py-2 rounded-xl border border-[#CFE2D6] cursor-pointer"
                      >
                        All
                      </motion.button>
                    )}
                    <motion.button
                      type="button"
                      whileHover={{ scale: 1.04 }}
                      whileTap={{ scale: 0.95 }}
                      transition={springTap}
                      onClick={() => setCalendarFilterOpen(true)}
                      className="text-[#132A1F] bg-[#E8F3EC] hover:bg-[#DCECE2] text-xs font-semibold px-3.5 py-2 rounded-xl flex items-center gap-1.5 cursor-pointer"
                    >
                      <CalendarRange className="w-4 h-4" />
                      <span>Date</span>
                    </motion.button>
                  </div>
                </div>

                <div className="grid grid-cols-7 gap-2 items-end h-56 pt-4 border-b border-[#E8F3EC] pb-2">
                  {chartDays.map((day, idx) => {
                    const salesH = Math.round((salesByDay[idx] / maxChartVal) * 100);
                    const profitH = Math.round((profitByDay[idx] / maxChartVal) * 100);
                    return (
                      <div key={day} className="flex flex-col items-center h-full justify-end gap-2">
                        <div className="flex items-end gap-1 h-full w-full justify-center">
                          <motion.div
                            initial={{ height: 0 }}
                            animate={{ height: `${Math.max(salesH, salesByDay[idx] > 0 ? 4 : 0)}%` }}
                            transition={{ duration: 0.35, delay: idx * 0.03 }}
                            title={`Sales: ₱${salesByDay[idx].toFixed(2)}`}
                            className="w-3.5 sm:w-5 bg-gradient-to-t from-[#132A1F] to-[#2E6F4D] rounded-t-lg"
                          />
                          <motion.div
                            initial={{ height: 0 }}
                            animate={{ height: `${Math.max(profitH, profitByDay[idx] > 0 ? 4 : 0)}%` }}
                            transition={{ duration: 0.35, delay: idx * 0.03 + 0.04 }}
                            title={`Profit: ₱${profitByDay[idx].toFixed(2)}`}
                            className="w-3.5 sm:w-5 bg-gradient-to-t from-[#4A8B66] to-[#9CD4B2] rounded-t-lg"
                          />
                        </div>
                        <span className="text-[11px] font-medium text-[#4A8B66]">{day}</span>
                      </div>
                    );
                  })}
                </div>
              </div>

              <div className="bg-white rounded-3xl border border-[#CFE2D6] shadow-xs flex flex-col overflow-hidden">
                <div className="px-6 py-4 border-b border-[#E8F3EC] flex items-center gap-2.5">
                  <ScrollText className="w-4 h-4 text-[#2E6F4D]" />
                  <h3 className="font-header text-base font-bold text-[#132A1F]">Recent Sales</h3>
                </div>
                <div className="overflow-x-auto no-scrollbar flex-1">
                  <table className="w-full text-left border-collapse">
                    <thead className="bg-[#F5FAF7] text-[11px] font-semibold text-[#4A8B66] uppercase">
                      <tr>
                        <th className="px-5 py-3.5 border-b border-[#E8F3EC]">Item</th>
                        <th className="px-5 py-3.5 border-b border-[#E8F3EC]">Qty</th>
                        <th className="px-5 py-3.5 border-b border-[#E8F3EC]">Total</th>
                        <th className="px-5 py-3.5 border-b border-[#E8F3EC]">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-[#F0F6F2] text-sm text-[#132A1F]">
                      {transactions.slice(0, 6).map((txn) => {
                        const bill = txn.qty * txn.selling_price;
                        const owed = bill - txn.amount_paid;
                        return (
                          <tr key={txn.id} className="hover:bg-[#F5FAF7]">
                            <td className="px-5 py-3.5 font-medium truncate max-w-[160px]">{txn.item}</td>
                            <td className="px-5 py-3.5 font-mono tabular-nums">{txn.qty}</td>
                            <td className="px-5 py-3.5 font-semibold tabular-nums">₱{bill.toFixed(2)}</td>
                            <td className="px-5 py-3.5">
                              {owed > 0 ? (
                                <span className="text-xs font-semibold text-rose-700">Owed ₱{owed.toFixed(0)}</span>
                              ) : (
                                <span className="text-xs font-semibold text-[#2E6F4D]">Paid</span>
                              )}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* ==================== PRODUCTS PAGE (ADMIN ONLY) ==================== */}
        {effectivePage === 'products' && isAdmin && (
          <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div className="flex items-center gap-3.5">
                <div className={`w-12 h-12 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-sm shrink-0`}>
                  <Boxes className="w-6 h-6" />
                </div>
                <h1 className="font-header text-2xl font-bold text-[#132A1F]">Products</h1>
              </div>

              <div className="flex items-center gap-3">
                <motion.button
                  type="button"
                  whileHover={{ scale: 1.03, y: -1 }}
                  whileTap={{ scale: 0.96 }}
                  transition={springTap}
                  onClick={() => setAddProductOpen(true)}
                  className={`min-h-[44px] bg-gradient-to-r ${theme.primaryBtnGradient} hover:opacity-95 text-white text-sm font-semibold py-2.5 px-5 rounded-2xl transition flex items-center gap-2 cursor-pointer shadow-xs`}
                >
                  <Plus className="w-4 h-4" />
                  <span>Add Product</span>
                </motion.button>
                <motion.button
                  type="button"
                  whileHover={{ scale: 1.03, y: -1 }}
                  whileTap={{ scale: 0.96 }}
                  transition={springTap}
                  onClick={() => setBarcodeModalOpen(true)}
                  className="min-h-[44px] bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F] text-sm font-semibold py-2.5 px-5 rounded-2xl transition flex items-center gap-2 cursor-pointer border border-[#CFE2D6]"
                >
                  <Barcode className="w-4 h-4" />
                  <span>Barcodes</span>
                </motion.button>
              </div>
            </div>

            <div className="flex flex-col sm:flex-row gap-3.5 items-stretch sm:items-center justify-between">
              <div className="flex items-center gap-3 px-4 min-h-[48px] w-full sm:w-80 bg-white border border-[#CFE2D6] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] transition">
                <Search className="w-4 h-4 text-[#4A8B66] shrink-0" />
                <input
                  type="text"
                  value={productSearch}
                  onChange={(e) => setProductSearch(e.target.value)}
                  placeholder="Search products or SKU..."
                  aria-label="Search products"
                  className="w-full min-w-0 bg-transparent text-sm text-[#132A1F] focus:outline-none py-2"
                />
              </div>

              <div className="flex flex-wrap gap-2">
                <motion.button
                  type="button"
                  whileTap={{ scale: 0.95 }}
                  transition={springTap}
                  onClick={() => setProductCategoryFilter('all')}
                  className={`px-4 py-2 text-xs font-semibold rounded-xl border transition cursor-pointer ${
                    productCategoryFilter === 'all'
                      ? 'border-[#1B3B2B] bg-[#1B3B2B] text-white shadow-xs'
                      : 'border-[#CFE2D6] bg-white text-[#1B3B2B]'
                  }`}
                >
                  All
                </motion.button>
                {categories.map((cat) => (
                  <motion.button
                    key={cat}
                    type="button"
                    whileTap={{ scale: 0.95 }}
                    transition={springTap}
                    onClick={() => setProductCategoryFilter(cat)}
                    className={`px-4 py-2 text-xs font-semibold rounded-xl border transition cursor-pointer ${
                      productCategoryFilter === cat
                        ? 'border-[#1B3B2B] bg-[#1B3B2B] text-white shadow-xs'
                        : 'border-[#CFE2D6] bg-white text-[#1B3B2B]'
                    }`}
                  >
                    {cat}
                  </motion.button>
                ))}
              </div>
            </div>

            <div className="bg-white rounded-3xl border border-[#CFE2D6] shadow-xs overflow-hidden">
              <div className="overflow-x-auto no-scrollbar">
                <table className="w-full text-left border-collapse">
                  <thead className="bg-[#F5FAF7] text-[11px] font-semibold text-[#4A8B66] uppercase">
                    <tr>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">SKU</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Name</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Price</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Stock</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC] text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#F0F6F2] text-sm text-[#132A1F]">
                    {filteredProductsTable.map((prod) => (
                      <tr key={prod.sku} className="hover:bg-[#F5FAF7]">
                        <td className="px-6 py-4 font-mono text-xs text-[#4A8B66]">{prod.sku}</td>
                        <td className="px-6 py-4 font-semibold">{prod.name}</td>
                        <td className="px-6 py-4 tabular-nums font-bold">₱{prod.selling_price.toFixed(2)}</td>
                        <td className="px-6 py-4 tabular-nums">
                          <span className={prod.stock <= prod.low_stock_threshold ? 'text-amber-700 font-bold' : 'text-[#2E6F4D] font-bold'}>
                            {prod.stock}
                          </span>
                        </td>
                        <td className="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                          <motion.button
                            type="button"
                            whileHover={{ scale: 1.08 }}
                            whileTap={{ scale: 0.9 }}
                            transition={springTap}
                            onClick={() => setEditingProduct({ ...prod })}
                            aria-label="Edit Product"
                            className="p-2.5 bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F] rounded-xl cursor-pointer inline-flex"
                          >
                            <Pencil className="w-4 h-4" />
                          </motion.button>
                          <motion.button
                            type="button"
                            whileHover={{ scale: 1.08 }}
                            whileTap={{ scale: 0.9 }}
                            transition={springTap}
                            onClick={() => handleDeleteProduct(prod.sku)}
                            aria-label="Delete Product"
                            className="p-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-xl cursor-pointer inline-flex"
                          >
                            <Trash2 className="w-4 h-4" />
                          </motion.button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>

            {/* Separate Full-Width Schedule / Date Panel (Below Products Table) */}
            <div className="bg-white p-6 sm:p-8 rounded-3xl border border-[#CFE2D6] shadow-xs space-y-6">
              <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3.5">
                  <div className={`w-11 h-11 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-xs shrink-0`}>
                    <CalendarRange className="w-5 h-5" />
                  </div>
                  <div>
                    <h3 className="font-header text-lg font-bold text-[#132A1F]">Schedule</h3>
                    <p className="text-xs text-[#4A8B66]">Restock dates and store reminders</p>
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <motion.button
                    type="button"
                    whileHover={{ scale: 1.05 }}
                    whileTap={{ scale: 0.92 }}
                    transition={springTap}
                    onClick={() => {
                      if (calMonth === 0) {
                        setCalMonth(11);
                        setCalYear((y) => y - 1);
                      } else setCalMonth((m) => m - 1);
                    }}
                    aria-label="Previous month"
                    className="bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F] min-w-[42px] min-h-[42px] rounded-xl flex items-center justify-center cursor-pointer"
                  >
                    <ChevronLeft className="w-5 h-5" />
                  </motion.button>
                  <span className="font-header font-bold text-sm sm:text-base text-[#132A1F] min-w-[130px] text-center">
                    {new Date(calYear, calMonth).toLocaleString('en', { month: 'long', year: 'numeric' })}
                  </span>
                  <motion.button
                    type="button"
                    whileHover={{ scale: 1.05 }}
                    whileTap={{ scale: 0.92 }}
                    transition={springTap}
                    onClick={() => {
                      if (calMonth === 11) {
                        setCalMonth(0);
                        setCalYear((y) => y + 1);
                      } else setCalMonth((m) => m + 1);
                    }}
                    aria-label="Next month"
                    className="bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F] min-w-[42px] min-h-[42px] rounded-xl flex items-center justify-center cursor-pointer"
                  >
                    <ChevronRight className="w-5 h-5" />
                  </motion.button>
                </div>
              </div>

              <div className="grid grid-cols-7 gap-2 sm:gap-3 text-center">
                {['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((d) => (
                  <div key={d} className="font-bold text-xs text-[#4A8B66] py-1.5 uppercase tracking-wide">
                    <span className="hidden sm:inline">{d}</span>
                    <span className="sm:hidden">{d[0]}</span>
                  </div>
                ))}
                {Array.from({ length: firstDayOfMonth }).map((_, idx) => (
                  <div key={`empty-${idx}`} />
                ))}
                {Array.from({ length: daysInMonth }).map((_, idx) => {
                  const day = idx + 1;
                  const dateStr = `${calYear}-${String(calMonth + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                  const dayEvents = calendarEvents[dateStr] || [];
                  const isSelected = selectedCalDay === dateStr;
                  return (
                    <motion.button
                      key={dateStr}
                      type="button"
                      whileHover={{ scale: 1.03 }}
                      whileTap={{ scale: 0.94 }}
                      transition={springTap}
                      onClick={() => setSelectedCalDay(dateStr)}
                      className={`min-h-[52px] sm:min-h-[64px] px-2 py-2.5 rounded-2xl border text-sm sm:text-base font-semibold cursor-pointer flex flex-col items-center justify-center gap-1 transition tabular-nums ${
                        isSelected
                          ? `border-transparent bg-gradient-to-br ${theme.primaryBtnGradient} text-white shadow-sm`
                          : dayEvents.length > 0
                            ? 'border-[#4A8B66] bg-[#E8F3EC] text-[#132A1F] font-bold'
                            : 'border-[#E8F3EC] hover:bg-[#F5FAF7] hover:border-[#CFE2D6] text-[#132A1F]'
                      }`}
                    >
                      <span>{day}</span>
                      {dayEvents.length > 0 && (
                        <span
                          className={`text-[10px] font-bold px-1.5 py-0.5 rounded-md leading-none ${
                            isSelected ? 'bg-white/20 text-[#A7D7B8]' : 'bg-[#2E6F4D] text-white'
                          }`}
                        >
                          {dayEvents.length}
                        </span>
                      )}
                    </motion.button>
                  );
                })}
              </div>

              {selectedCalDay ? (
                <div className="pt-5 border-t border-[#E8F3EC] space-y-3">
                  <div className="flex items-center justify-between text-sm font-bold text-[#132A1F]">
                    <span>Reminders for {selectedCalDay}</span>
                    <button
                      type="button"
                      onClick={() => setSelectedCalDay(null)}
                      aria-label="Close reminders"
                      className="p-1.5 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] hover:bg-[#DCECE2] cursor-pointer"
                    >
                      <X className="w-4 h-4" />
                    </button>
                  </div>
                  {(calendarEvents[selectedCalDay] || []).length > 0 && (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                      {(calendarEvents[selectedCalDay] || []).map((ev, i) => (
                        <div key={i} className="flex items-center justify-between gap-2 text-sm bg-[#F5FAF7] border border-[#E8F3EC] px-4 py-2.5 rounded-2xl">
                          <span className="truncate font-medium text-[#132A1F]">{ev}</span>
                          <button
                            type="button"
                            onClick={() => handleDeleteEvent(selectedCalDay, ev)}
                            aria-label="Delete reminder"
                            className="text-rose-600 hover:bg-rose-50 p-1 rounded-lg cursor-pointer shrink-0"
                          >
                            <X className="w-4 h-4" />
                          </button>
                        </div>
                      ))}
                    </div>
                  )}
                  <form onSubmit={handleAddEvent} className="flex flex-col sm:flex-row gap-3">
                    <input
                      type="text"
                      value={newEventText}
                      onChange={(e) => setNewEventText(e.target.value)}
                      placeholder="Add restock or shop reminder..."
                      className="flex-1 min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#2E6F4D]"
                    />
                    <motion.button
                      type="submit"
                      whileHover={{ scale: 1.02 }}
                      whileTap={{ scale: 0.96 }}
                      transition={springTap}
                      className="min-h-[46px] bg-gradient-to-r from-[#132A1F] to-[#2E6F4D] text-white text-sm font-semibold px-6 py-2.5 rounded-2xl cursor-pointer flex items-center justify-center gap-2 shrink-0"
                    >
                      <Plus className="w-4 h-4" />
                      <span>Add Reminder</span>
                    </motion.button>
                  </form>
                </div>
              ) : (
                <div className="pt-4 border-t border-[#E8F3EC] text-xs text-[#4A8B66] text-center">
                  Tap any date above to view or add reminders.
                </div>
              )}
            </div>
          </div>
        )}

        {/* ==================== USERS / STAFF MONITORING PAGE (ADMIN ONLY) ==================== */}
        {effectivePage === 'users' && isAdmin && (
          <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div className="flex items-center gap-3.5">
                <div className={`w-12 h-12 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-sm shrink-0`}>
                  <UserCog className="w-6 h-6" />
                </div>
                <div>
                  <h1 className="font-header text-2xl font-bold text-[#132A1F]">Staff Monitoring</h1>
                  <p className={`text-xs font-medium ${theme.accentText}`}>
                    Track each employee&apos;s sales, profits, and transactions in one place.
                  </p>
                </div>
              </div>
              <motion.button
                type="button"
                whileHover={{ scale: 1.03, y: -1 }}
                whileTap={{ scale: 0.96 }}
                transition={springTap}
                onClick={() => {
                  setUserError('');
                  setAddUserOpen(true);
                }}
                className={`min-h-[44px] bg-gradient-to-r ${theme.primaryBtnGradient} hover:opacity-95 text-white text-sm font-semibold py-2.5 px-5 rounded-2xl transition flex items-center gap-2 cursor-pointer w-fit shadow-xs`}
              >
                <Plus className="w-4 h-4" />
                <span>Add Staff</span>
              </motion.button>
            </div>

            {/* 4-Column Staff Summary KPI Row */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 items-stretch">
              <div className="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                <div className="w-11 h-11 rounded-2xl bg-[#E8F3EC] text-[#2E6F4D] flex items-center justify-center shrink-0">
                  <UserRound className="w-5 h-5" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Team Members</p>
                  <p className="text-2xl font-bold text-[#132A1F] tabular-nums">
                    {users.length}
                  </p>
                </div>
              </div>
              <div className="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                <div className="w-11 h-11 rounded-2xl bg-[#DDF2E5] text-[#1B3B2B] flex items-center justify-center shrink-0">
                  <Banknote className="w-5 h-5" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Filtered Sales</p>
                  <p className="text-2xl font-bold text-[#132A1F] tabular-nums">
                    ₱{filteredUsersTable.reduce((sum, u) => sum + (staffPerfMap.get(u.id)?.sales ?? 0), 0).toFixed(0)}
                  </p>
                </div>
              </div>
              <div className="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                <div className={`w-11 h-11 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shrink-0`}>
                  <TrendingUp className="w-5 h-5" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Filtered Profit</p>
                  <p className="text-2xl font-bold text-[#2E6F4D] tabular-nums">
                    ₱{filteredUsersTable.reduce((sum, u) => sum + (staffPerfMap.get(u.id)?.profit ?? 0), 0).toFixed(0)}
                  </p>
                </div>
              </div>
              <div className="bg-white p-5 sm:p-6 rounded-3xl border border-[#CFE2D6] shadow-xs flex items-center gap-3.5">
                <div className="w-11 h-11 rounded-2xl bg-[#1B3B2B] text-[#A7D7B8] flex items-center justify-center shrink-0">
                  <ScrollText className="w-5 h-5" />
                </div>
                <div>
                  <p className="text-xs text-[#4A8B66] font-semibold">Staff Txns</p>
                  <p className="text-2xl font-bold text-[#132A1F] tabular-nums">
                    {filteredUsersTable.reduce((sum, u) => sum + (staffPerfMap.get(u.id)?.txnCount ?? 0), 0)}
                  </p>
                </div>
              </div>
            </div>

            {/* Search & Role Filter */}
            <div className="flex flex-col sm:flex-row gap-3.5 items-stretch sm:items-center justify-between">
              <div className="flex items-center gap-3 px-4 min-h-[48px] w-full sm:w-80 bg-white border border-[#CFE2D6] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] transition">
                <Search className="w-4 h-4 text-[#4A8B66] shrink-0" />
                <input
                  type="text"
                  value={userSearch}
                  onChange={(e) => setUserSearch(e.target.value)}
                  placeholder="Search staff..."
                  aria-label="Search staff"
                  className="w-full min-w-0 bg-transparent text-sm text-[#132A1F] focus:outline-none py-2"
                />
              </div>
              <div className="flex gap-2">
                {['all', 'Employee', 'Admin'].map((r) => (
                  <motion.button
                    key={r}
                    type="button"
                    whileTap={{ scale: 0.95 }}
                    transition={springTap}
                    onClick={() => setUserRoleFilter(r)}
                    className={`px-4 py-2 text-xs font-semibold rounded-xl border transition cursor-pointer whitespace-nowrap shrink-0 ${
                      userRoleFilter === r
                        ? 'border-[#1B3B2B] bg-[#1B3B2B] text-white'
                        : 'border-[#CFE2D6] bg-white text-[#1B3B2B]'
                    }`}
                  >
                    {r === 'all' ? 'All Staff' : r}
                  </motion.button>
                ))}
              </div>
            </div>

            {/* Employee Monitoring Bar Graph Panel */}
            <div className="bg-white rounded-3xl border border-[#CFE2D6] p-6 shadow-xs space-y-5">
              <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                  <div className={`w-10 h-10 rounded-xl bg-gradient-to-br ${theme.badgeBg} ${theme.accentText} flex items-center justify-center shrink-0`}>
                    <BarChart3 className="w-5 h-5" />
                  </div>
                  <div>
                    <h2 className="font-header text-base font-bold text-[#132A1F]">
                      Staff Performance Bar Graph
                    </h2>
                    <p className="text-xs text-[#4A8B66]">
                      Click any employee bar to inspect their transactions below
                    </p>
                  </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                  {staffChartMetric === 'financial' ? (
                    <div className="flex items-center gap-3 text-xs text-[#4A8B66]">
                      <span className="flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-[#1B3B2B] inline-block" /> Sales
                      </span>
                      <span className="flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-[#8AC4A1] inline-block" /> Profit
                      </span>
                    </div>
                  ) : (
                    <div className="flex items-center gap-3 text-xs text-[#4A8B66]">
                      <span className="flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-[#2E6F4D] inline-block" /> Transactions
                      </span>
                    </div>
                  )}

                  <div className="flex items-center gap-1 p-1 bg-[#F1F8F4] border border-[#CFE2D6] rounded-xl">
                    <button
                      type="button"
                      onClick={() => setStaffChartMetric('financial')}
                      className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer whitespace-nowrap shrink-0 ${
                        staffChartMetric === 'financial'
                          ? 'bg-[#1B3B2B] text-white shadow-xs'
                          : 'text-[#1B3B2B] hover:bg-white/70'
                      }`}
                    >
                      Sales &amp; Profit
                    </button>
                    <button
                      type="button"
                      onClick={() => setStaffChartMetric('transactions')}
                      className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer whitespace-nowrap shrink-0 ${
                        staffChartMetric === 'transactions'
                          ? 'bg-[#1B3B2B] text-white shadow-xs'
                          : 'text-[#1B3B2B] hover:bg-white/70'
                      }`}
                    >
                      Transactions
                    </button>
                  </div>
                </div>
              </div>

              {filteredUsersTable.length === 0 ? (
                <div className="py-10 text-center text-xs text-[#4A8B66]">
                  No staff members match this filter. Add staff or share your join code in Settings.
                </div>
              ) : (
                <div className="overflow-x-auto no-scrollbar pb-1">
                  <div className="flex items-end gap-4 min-w-max h-60 pt-6 border-b border-[#E8F3EC] pb-3 px-2">
                    {filteredUsersTable.map((u, idx) => {
                      const perf = staffPerfMap.get(u.id) || {
                        sales: 0,
                        profit: 0,
                        collected: 0,
                        owed: 0,
                        txnCount: 0,
                        itemsSold: 0,
                        txns: [],
                      };
                      const isMonitored = monitoredUser?.id === u.id;
                      const salesH = Math.round((perf.sales / maxStaffFinancial) * 100);
                      const profitH = Math.round((Math.max(0, perf.profit) / maxStaffFinancial) * 100);
                      const txnH = Math.round((perf.txnCount / maxStaffTxnCount) * 100);

                      return (
                        <button
                          key={u.id}
                          type="button"
                          onClick={() => setMonitoredUserId(u.id)}
                          className={`flex flex-col items-center h-full justify-end gap-2 min-w-[104px] px-2.5 py-2 rounded-2xl transition cursor-pointer ${
                            isMonitored ? 'bg-[#F2F9F5] ring-1 ring-[#2E6F4D]/35' : 'hover:bg-[#F8FCF9]'
                          }`}
                        >
                          <div className="text-[11px] font-mono font-bold text-[#132A1F] tabular-nums whitespace-nowrap">
                            {staffChartMetric === 'financial'
                              ? `₱${perf.sales.toFixed(0)}`
                              : `${perf.txnCount} txns`}
                          </div>
                          <div className="flex items-end gap-1.5 flex-1 w-full justify-center">
                            {staffChartMetric === 'financial' ? (
                              <>
                                <motion.div
                                  initial={{ height: 0 }}
                                  animate={{ height: `${Math.max(salesH, perf.sales > 0 ? 6 : 2)}%` }}
                                  transition={{ duration: 0.35, delay: idx * 0.03 }}
                                  title={`${u.name} Sales: ₱${perf.sales.toFixed(2)}`}
                                  className="w-5 sm:w-6 bg-gradient-to-t from-[#132A1F] to-[#2E6F4D] rounded-t-lg"
                                />
                                <motion.div
                                  initial={{ height: 0 }}
                                  animate={{ height: `${Math.max(profitH, perf.profit > 0 ? 6 : 2)}%` }}
                                  transition={{ duration: 0.35, delay: idx * 0.03 + 0.04 }}
                                  title={`${u.name} Profit: ₱${perf.profit.toFixed(2)}`}
                                  className="w-5 sm:w-6 bg-gradient-to-t from-[#4A8B66] to-[#9CD4B2] rounded-t-lg"
                                />
                              </>
                            ) : (
                              <motion.div
                                initial={{ height: 0 }}
                                animate={{ height: `${Math.max(txnH, perf.txnCount > 0 ? 8 : 2)}%` }}
                                transition={{ duration: 0.35, delay: idx * 0.03 }}
                                title={`${u.name}: ${perf.txnCount} transactions (${perf.itemsSold} items)`}
                                className="w-9 bg-gradient-to-t from-[#132A1F] via-[#2E6F4D] to-[#68BA8A] rounded-t-lg"
                              />
                            )}
                          </div>
                          <div className="text-center max-w-[96px]">
                            <div className="text-xs font-bold text-[#132A1F] truncate">{u.name}</div>
                            <div className="text-[11px] text-[#4A8B66] tabular-nums">
                              {staffChartMetric === 'financial'
                                ? `P: ₱${perf.profit.toFixed(0)}`
                                : `${perf.itemsSold} items`}
                            </div>
                          </div>
                        </button>
                      );
                    })}
                  </div>
                </div>
              )}
            </div>

            {/* All-In-One Staff Table: Role, Transactions, Sales, Profit & Management */}
            <div className="bg-white rounded-3xl border border-[#CFE2D6] shadow-xs overflow-hidden">
              <div className="overflow-x-auto no-scrollbar">
                <table className="w-full text-left border-collapse">
                  <thead className="bg-[#F5FAF7] text-[11px] font-semibold text-[#4A8B66] uppercase">
                    <tr>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Staff Member</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Role / Status</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC] text-right">Transactions</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC] text-right">Sales</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC] text-right">Profit</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC] text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#F0F6F2] text-sm text-[#132A1F]">
                    {filteredUsersTable.map((u) => {
                      const perf = staffPerfMap.get(u.id) || {
                        sales: 0,
                        profit: 0,
                        collected: 0,
                        owed: 0,
                        txnCount: 0,
                        itemsSold: 0,
                        txns: [],
                      };
                      const isMonitored = monitoredUser?.id === u.id;
                      return (
                        <tr
                          key={u.id}
                          className={isMonitored ? 'bg-[#F2F9F5]' : 'hover:bg-[#F5FAF7]'}
                        >
                          <td className="px-6 py-4">
                            <div className="font-semibold text-[#132A1F]">{u.name}</div>
                            <div className="font-mono text-xs text-[#4A8B66]">{u.email}</div>
                          </td>
                          <td className="px-6 py-4 text-xs font-semibold">
                            <span className="text-[#132A1F]">{u.role}</span>
                            <span className="mx-1.5 text-[#9DC4AE]">·</span>
                            <span className={u.status === 'Active' ? 'text-[#2E6F4D]' : 'text-rose-600'}>
                              {u.status}
                            </span>
                          </td>
                          <td className="px-6 py-4 text-right font-mono tabular-nums text-xs">
                            <span className="font-bold text-[#132A1F]">{perf.txnCount}</span>
                            <span className="text-[#4A8B66]"> · {perf.itemsSold} items</span>
                          </td>
                          <td className="px-6 py-4 text-right font-bold tabular-nums">
                            ₱{perf.sales.toFixed(2)}
                          </td>
                          <td className="px-6 py-4 text-right font-bold text-[#2E6F4D] tabular-nums">
                            ₱{perf.profit.toFixed(2)}
                          </td>
                          <td className="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                            <motion.button
                              type="button"
                              whileHover={{ scale: 1.06 }}
                              whileTap={{ scale: 0.92 }}
                              transition={springTap}
                              onClick={() => setMonitoredUserId(u.id)}
                              aria-label="Monitor employee transactions"
                              title="View Transactions"
                              className={`p-2.5 rounded-xl cursor-pointer inline-flex ${
                                isMonitored
                                  ? 'bg-[#1B3B2B] text-white'
                                  : 'bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F]'
                              }`}
                            >
                              <Eye className="w-4 h-4" />
                            </motion.button>
                            <motion.button
                              type="button"
                              whileHover={{ scale: 1.08 }}
                              whileTap={{ scale: 0.9 }}
                              transition={springTap}
                              onClick={() => {
                                setUserError('');
                                setEditingUser({ ...u });
                              }}
                              aria-label="Edit User"
                              className="p-2.5 bg-[#E8F3EC] hover:bg-[#DCECE2] text-[#132A1F] rounded-xl cursor-pointer inline-flex"
                            >
                              <Pencil className="w-4 h-4" />
                            </motion.button>
                            {u.id !== authUser.id && (
                              <motion.button
                                type="button"
                                whileHover={{ scale: 1.08 }}
                                whileTap={{ scale: 0.9 }}
                                transition={springTap}
                                onClick={() => handleDeleteUser(u.id)}
                                aria-label="Delete User"
                                className="p-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-xl cursor-pointer inline-flex"
                              >
                                <Trash2 className="w-4 h-4" />
                              </motion.button>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>

            {/* Selected Staff Member Transaction Breakdown */}
            {monitoredUser && monitoredPerf && (
              <div className="bg-white rounded-3xl border border-[#CFE2D6] shadow-xs overflow-hidden">
                <div className="px-6 py-4 border-b border-[#E8F3EC] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div>
                    <h3 className="font-header font-bold text-base text-[#132A1F]">
                      {monitoredUser.name} · Transactions &amp; Performance
                    </h3>
                    <p className="text-xs text-[#4A8B66] tabular-nums">
                      {monitoredUser.role} · {monitoredPerf.txnCount} transactions · Sales ₱{monitoredPerf.sales.toFixed(2)} · Profit ₱{monitoredPerf.profit.toFixed(2)}
                    </p>
                  </div>
                  {monitoredPerf.owed > 0 && (
                    <span className="text-xs font-bold text-amber-700 tabular-nums">
                      Uncollected: ₱{monitoredPerf.owed.toFixed(2)}
                    </span>
                  )}
                </div>

                {monitoredPerf.txns.length === 0 ? (
                  <div className="p-8 text-center text-xs text-[#4A8B66]">
                    No POS transactions recorded for {monitoredUser.name} yet.
                  </div>
                ) : (
                  <div className="overflow-x-auto no-scrollbar">
                    <table className="w-full text-left border-collapse">
                      <thead className="bg-[#F5FAF7] text-[11px] font-semibold text-[#4A8B66] uppercase">
                        <tr>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC]">Receipt ID</th>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC]">Item</th>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC] text-right">Qty</th>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC] text-right">Sales</th>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC] text-right">Profit</th>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC]">Date</th>
                          <th className="px-6 py-3.5 border-b border-[#E8F3EC]">Status</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-[#F0F6F2] text-sm text-[#132A1F]">
                        {monitoredPerf.txns.map((t) => {
                          const bill = t.qty * t.selling_price;
                          const profit = t.qty * (t.selling_price - t.cost_price);
                          const owed = bill - t.amount_paid;
                          return (
                            <tr key={t.id} className="hover:bg-[#F5FAF7]">
                              <td className="px-6 py-3.5 font-mono text-xs text-[#4A8B66]">{t.id}</td>
                              <td className="px-6 py-3.5 font-semibold">{t.item}</td>
                              <td className="px-6 py-3.5 text-right font-mono tabular-nums">{t.qty}</td>
                              <td className="px-6 py-3.5 text-right font-bold tabular-nums">₱{bill.toFixed(2)}</td>
                              <td className="px-6 py-3.5 text-right font-bold text-[#2E6F4D] tabular-nums">₱{profit.toFixed(2)}</td>
                              <td className="px-6 py-3.5 font-mono text-xs text-[#4A8B66] tabular-nums">
                                {t.created_at}{t.created_time ? ` · ${t.created_time}` : ''}
                              </td>
                              <td className="px-6 py-3.5">
                                {owed > 0 ? (
                                  <span className="text-xs font-semibold text-rose-700 tabular-nums">
                                    Owed ₱{owed.toFixed(2)}
                                  </span>
                                ) : (
                                  <span className="text-xs font-semibold text-[#2E6F4D]">Settled</span>
                                )}
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>
            )}
          </div>
        )}

        {/* ==================== TRANSACTIONS PAGE ==================== */}
        {effectivePage === 'transactions' && (
          <div className="space-y-6">
            <div className="flex items-center gap-3.5">
              <div className={`w-12 h-12 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-sm shrink-0`}>
                <ScrollText className="w-6 h-6" />
              </div>
              <h1 className="font-header text-2xl font-bold text-[#132A1F]">Ledger</h1>
            </div>

            <div className="flex flex-col sm:flex-row gap-3.5 items-stretch sm:items-center justify-between">
              <div className="flex items-center gap-3 px-4 min-h-[48px] w-full sm:w-80 bg-white border border-[#CFE2D6] rounded-2xl focus-within:ring-2 focus-within:ring-[#2E6F4D] transition">
                <Search className="w-4 h-4 text-[#4A8B66] shrink-0" />
                <input
                  type="text"
                  value={txnSearch}
                  onChange={(e) => setTxnSearch(e.target.value)}
                  placeholder="Search receipt ID or item..."
                  aria-label="Search ledger"
                  className="w-full min-w-0 bg-transparent text-sm text-[#132A1F] focus:outline-none py-2"
                />
              </div>
              <div className="flex gap-2">
                {(['all', 'owed', 'settled'] as const).map((status) => (
                  <motion.button
                    key={status}
                    type="button"
                    whileTap={{ scale: 0.95 }}
                    transition={springTap}
                    onClick={() => setTxnStatusFilter(status)}
                    className={`px-4 py-2 text-xs font-semibold rounded-xl border transition capitalize cursor-pointer ${
                      txnStatusFilter === status
                        ? 'border-[#1B3B2B] bg-[#1B3B2B] text-white'
                        : 'border-[#CFE2D6] bg-white text-[#1B3B2B]'
                    }`}
                  >
                    {status}
                  </motion.button>
                ))}
              </div>
            </div>

            <div className="bg-white rounded-3xl border border-[#CFE2D6] shadow-xs overflow-hidden">
              <div className="overflow-x-auto no-scrollbar">
                <table className="w-full text-left border-collapse">
                  <thead className="bg-[#F5FAF7] text-[11px] font-semibold text-[#4A8B66] uppercase">
                    <tr>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">ID</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Item</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Qty</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Total</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Paid</th>
                      <th className="px-6 py-4 border-b border-[#E8F3EC]">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#F0F6F2] text-sm text-[#132A1F]">
                    {filteredTransactionsTable.map((txn) => {
                      const bill = txn.qty * txn.selling_price;
                      const owed = bill - txn.amount_paid;
                      return (
                        <tr key={txn.id} className="hover:bg-[#F5FAF7]">
                          <td className="px-6 py-4 font-mono text-xs text-[#4A8B66]">{txn.id}</td>
                          <td className="px-6 py-4 font-semibold">{txn.item}</td>
                          <td className="px-6 py-4 font-mono tabular-nums">{txn.qty}</td>
                          <td className="px-6 py-4 font-bold tabular-nums">₱{bill.toFixed(2)}</td>
                          <td className="px-6 py-4 tabular-nums">₱{txn.amount_paid.toFixed(2)}</td>
                          <td className="px-6 py-4">
                            {owed > 0 ? (
                              <div className="flex items-center gap-2.5">
                                <span className="text-xs font-semibold text-rose-700">₱{owed.toFixed(2)}</span>
                                <motion.button
                                  type="button"
                                  whileHover={{ scale: 1.05 }}
                                  whileTap={{ scale: 0.94 }}
                                  transition={springTap}
                                  onClick={() => handleMarkPaid(txn.id)}
                                  className="bg-[#1B3B2B] hover:bg-[#132A1F] text-white text-xs font-semibold py-1.5 px-3.5 rounded-xl cursor-pointer"
                                >
                                  Pay
                                </motion.button>
                              </div>
                            ) : (
                              <span className="text-xs font-semibold text-[#2E6F4D]">Settled</span>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        )}

        {/* ==================== SETTINGS PAGE (ADMIN ONLY) ==================== */}
        {effectivePage === 'settings' && isAdmin && (
          <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div className="flex items-center gap-3.5">
                <div className={`w-12 h-12 rounded-2xl bg-gradient-to-br ${theme.primaryBtnGradient} text-white flex items-center justify-center shadow-sm shrink-0`}>
                  <Settings className="w-6 h-6" />
                </div>
                <div>
                  <h1 className="font-header text-2xl font-bold text-[#132A1F]">Settings</h1>
                  <p className={`text-xs font-medium ${theme.accentText}`}>
                    Manage shop theme, employee access codes, and isolated workspace data.
                  </p>
                </div>
              </div>
              <div className="bg-white border border-[#CFE2D6] rounded-2xl px-4 py-2.5 inline-flex items-center gap-2.5 text-xs font-semibold text-[#132A1F] shadow-xs w-fit">
                <Database className={`w-4 h-4 ${theme.accentText} shrink-0`} />
                <span>Isolated Store: {shop.storage_key || `shop_${shop.id}.json`}</span>
              </div>
            </div>

            {/* Equal 2-Column Top Grid: Theme + Employee Join Code */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
              {/* Shop Theme Card */}
              <div className="bg-white rounded-3xl border border-[#CFE2D6] p-6 sm:p-7 shadow-xs flex flex-col justify-between gap-5">
                <div className="flex items-center gap-3">
                  <div className={`w-10 h-10 rounded-xl bg-gradient-to-br ${theme.badgeBg} ${theme.accentText} flex items-center justify-center shrink-0`}>
                    <Palette className="w-5 h-5" />
                  </div>
                  <div>
                    <h2 className="font-header font-bold text-lg text-[#132A1F]">Shop Theme</h2>
                    <p className="text-xs text-[#4A8B66]">Active style: <span className="font-bold text-[#132A1F]">{theme.name}</span></p>
                  </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  {SHOP_THEME_LIST.map((item) => {
                    const isSel = item.id === theme.id;
                    return (
                      <motion.button
                        key={item.id}
                        type="button"
                        disabled={updatingTheme}
                        whileHover={{ scale: 1.02 }}
                        whileTap={{ scale: 0.97 }}
                        transition={springTap}
                        onClick={() => handleChangeShopTheme(item.id)}
                        className={`text-left p-4 rounded-2xl border transition cursor-pointer flex flex-col gap-2.5 ${
                          isSel
                            ? 'border-[#132A1F] bg-[#F2F9F5] ring-2 ring-[#2E6F4D]/30 shadow-xs'
                            : 'border-[#D4E6DA] bg-white hover:bg-[#F8FCF9]'
                        }`}
                      >
                        <div className="flex items-center justify-between gap-2 w-full">
                          <div className="flex items-center gap-1.5">
                            <span className="w-4 h-4 rounded-full border border-black/10" style={{ background: item.hexDark }} />
                            <span className="w-4 h-4 rounded-full border border-black/10" style={{ background: item.hexPrimary }} />
                            <span className="w-4 h-4 rounded-full border border-black/10" style={{ background: item.hexLight }} />
                          </div>
                          {isSel && (
                            <span className="w-5 h-5 rounded-full bg-[#132A1F] text-white flex items-center justify-center">
                              <Check className="w-3 h-3" />
                            </span>
                          )}
                        </div>
                        <div>
                          <div className="font-header font-bold text-sm text-[#132A1F]">{item.name}</div>
                          <div className="text-xs text-[#4A8B66]">{item.tagline}</div>
                        </div>
                      </motion.button>
                    );
                  })}
                </div>
              </div>

              {/* Employee Join Code Card */}
              <div className="bg-white rounded-3xl border border-[#CFE2D6] p-6 sm:p-7 shadow-xs flex flex-col justify-between gap-5">
                <div className="flex items-center gap-3">
                  <div className={`w-10 h-10 rounded-xl bg-gradient-to-br ${theme.badgeBg} ${theme.accentText} flex items-center justify-center shrink-0`}>
                    <KeyRound className="w-5 h-5" />
                  </div>
                  <div>
                    <h2 className="font-header font-bold text-lg text-[#132A1F]">Employee Join Code</h2>
                    <p className="text-xs text-[#4A8B66]">Share with cashiers so they can join your store only</p>
                  </div>
                </div>

                <div className="bg-gradient-to-br from-[#F4FAF6] to-[#E8F3EC] border border-[#CFE2D6] rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                  <div>
                    <div className="text-[11px] font-semibold text-[#4A8B66] uppercase tracking-wide">Active Code</div>
                    <div className="font-mono font-extrabold text-2xl text-[#132A1F] tracking-wider tabular-nums mt-0.5">
                      {shop.join_code || '—'}
                    </div>
                  </div>
                  <div className="flex items-center gap-2.5">
                    <motion.button
                      type="button"
                      whileHover={{ scale: 1.04 }}
                      whileTap={{ scale: 0.94 }}
                      transition={springTap}
                      onClick={handleCopyCode}
                      className="min-h-[42px] bg-white hover:bg-[#F5FAF7] border border-[#CFE2D6] text-[#132A1F] text-xs font-semibold px-4 py-2 rounded-xl transition flex items-center gap-2 cursor-pointer"
                    >
                      {copiedCode ? <Check className="w-4 h-4 text-[#2E6F4D]" /> : <Copy className="w-4 h-4" />}
                      <span>{copiedCode ? 'Copied' : 'Copy Code'}</span>
                    </motion.button>
                    <motion.button
                      type="button"
                      disabled={regeneratingCode}
                      whileHover={{ scale: 1.04 }}
                      whileTap={{ scale: 0.94 }}
                      transition={springTap}
                      onClick={handleRegenerateCode}
                      className={`min-h-[42px] bg-gradient-to-r ${theme.primaryBtnGradient} hover:opacity-95 disabled:opacity-60 text-white text-xs font-semibold px-4 py-2 rounded-xl transition flex items-center gap-2 cursor-pointer shadow-xs`}
                    >
                      <RefreshCw className={`w-4 h-4 ${regeneratingCode ? 'animate-spin' : ''}`} />
                      <span>Rotate</span>
                    </motion.button>
                  </div>
                </div>

                <div className="text-xs text-[#4A8B66] bg-[#F8FCF9] border border-[#E8F3EC] rounded-2xl p-4 leading-relaxed">
                  Employees joining with this code access POS Counter, Dashboard, and Ledger only. Products, Staff, and Settings stay restricted to Admins.
                </div>
              </div>
            </div>

            {/* Danger Zone: Delete This POS & Delete Account */}
            <div className="bg-white rounded-3xl border border-rose-200 p-6 sm:p-7 shadow-xs space-y-5">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                  <AlertTriangle className="w-5 h-5" />
                </div>
                <div>
                  <h2 className="font-header font-bold text-lg text-[#132A1F]">Danger Zone</h2>
                  <p className="text-xs text-rose-700">Permanent deletion removes isolated shop files and cannot be undone.</p>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="border border-rose-200 bg-rose-50/40 rounded-2xl p-5 flex flex-col justify-between gap-4">
                  <div className="space-y-1">
                    <h3 className="font-header font-bold text-sm text-[#132A1F]">Delete This POS</h3>
                    <p className="text-xs text-[#4A8B66] leading-relaxed">
                      Permanently erases <span className="font-semibold text-[#132A1F]">{shop.name}</span>, its isolated database store, products, ledger, schedule, and team access.
                    </p>
                  </div>
                  <motion.button
                    type="button"
                    whileHover={{ scale: 1.02 }}
                    whileTap={{ scale: 0.96 }}
                    transition={springTap}
                    onClick={() => {
                      setDangerError('');
                      setDangerConfirmText('');
                      setDangerAction('delete_pos');
                    }}
                    className="min-h-[44px] bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold px-4 py-2.5 rounded-xl flex items-center justify-center gap-2 cursor-pointer w-fit"
                  >
                    <Trash2 className="w-4 h-4" />
                    <span>Delete This POS</span>
                  </motion.button>
                </div>

                <div className="border border-rose-200 bg-rose-50/40 rounded-2xl p-5 flex flex-col justify-between gap-4">
                  <div className="space-y-1">
                    <h3 className="font-header font-bold text-sm text-[#132A1F]">Delete Account</h3>
                    <p className="text-xs text-[#4A8B66] leading-relaxed">
                      Removes your user account (<span className="font-mono">{authUser.email}</span>). If you are the sole Admin, your isolated shop store is deleted too.
                    </p>
                  </div>
                  <motion.button
                    type="button"
                    whileHover={{ scale: 1.02 }}
                    whileTap={{ scale: 0.96 }}
                    transition={springTap}
                    onClick={() => {
                      setDangerError('');
                      setDangerConfirmText('');
                      setDangerAction('delete_account');
                    }}
                    className="min-h-[44px] bg-white hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-300 text-xs font-bold px-4 py-2.5 rounded-xl flex items-center justify-center gap-2 cursor-pointer w-fit transition"
                  >
                    <Trash2 className="w-4 h-4" />
                    <span>Delete Account</span>
                  </motion.button>
                </div>
              </div>
            </div>
          </div>
        )}
      </div>

      {/* ==================== macOS MODAL SHEETS ==================== */}
      {dangerAction && (
        <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <form onSubmit={handleConfirmDangerAction} className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-rose-200">
            <div className="p-4 bg-rose-900 text-white flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">
                  {dangerAction === 'delete_pos' ? 'Delete This POS' : 'Delete Account'}
                </h3>
              </div>
              <button type="button" onClick={() => setDangerAction(null)} className="text-rose-200 hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-6 space-y-4">
              <p className="text-sm text-[#132A1F] leading-relaxed">
                {dangerAction === 'delete_pos'
                  ? `This will permanently delete ${shop.name} and its isolated shop store (${shop.storage_key || `shop_${shop.id}`}).`
                  : `This will permanently remove your account (${authUser.email}) and sign you out.`}
              </p>
              {dangerError && (
                <div className="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                  {dangerError}
                </div>
              )}
              <label className="block space-y-1.5">
                <span className="text-xs font-semibold text-[#4A8B66]">Type DELETE to confirm</span>
                <input
                  type="text"
                  required
                  value={dangerConfirmText}
                  onChange={(e) => setDangerConfirmText(e.target.value)}
                  placeholder="DELETE"
                  className="w-full min-h-[46px] border border-rose-200 rounded-2xl px-4 py-2.5 text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-rose-500"
                />
              </label>
            </div>
            <div className="bg-rose-50 px-6 py-4 flex justify-end gap-2.5">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setDangerAction(null)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Cancel
              </motion.button>
              <motion.button type="submit" disabled={dangerLoading} whileTap={{ scale: 0.95 }} className="bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer flex items-center gap-2">
                {dangerLoading && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                <span>Confirm Delete</span>
              </motion.button>
            </div>
          </form>
        </div>
      )}
      {receiptModalData && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Receipt</h3>
              </div>
              <button type="button" onClick={() => setReceiptModalData(null)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div id="printable-receipt" className="p-6 font-mono text-xs text-[#132A1F] space-y-3">
              <div className="text-center space-y-1">
                <div className="font-bold text-sm">{shop.name}</div>
                <div className="text-[#4A8B66]">{receiptModalData.date}</div>
              </div>
              <hr className="border-dashed border-[#CFE2D6]" />
              <div className="space-y-1.5">
                {receiptModalData.items.map((item) => (
                  <div key={item.sku} className="flex justify-between">
                    <span>
                      {item.name} x{item.qty}
                    </span>
                    <span className="tabular-nums">₱{(item.qty * item.selling_price).toFixed(2)}</span>
                  </div>
                ))}
              </div>
              <hr className="border-dashed border-[#CFE2D6]" />
              <div className="space-y-1">
                <div className="flex justify-between">
                  <span>Vatable Sales</span>
                  <span className="tabular-nums">₱{receiptModalData.subtotal.toFixed(2)}</span>
                </div>
                <div className="flex justify-between">
                  <span>VAT (12% incl.)</span>
                  <span className="tabular-nums">₱{receiptModalData.tax.toFixed(2)}</span>
                </div>
                <div className="flex justify-between font-bold text-sm pt-1 border-t border-[#CFE2D6]">
                  <span>TOTAL</span>
                  <span className="tabular-nums">₱{receiptModalData.total.toFixed(2)}</span>
                </div>
                <div className="flex justify-between text-[#4A8B66] pt-1">
                  <span>Paid</span>
                  <span className="tabular-nums">₱{receiptModalData.paid.toFixed(2)}</span>
                </div>
                {receiptModalData.paid >= receiptModalData.total ? (
                  <div className="flex justify-between text-[#2E6F4D] font-bold">
                    <span>Change</span>
                    <span className="tabular-nums">₱{(receiptModalData.paid - receiptModalData.total).toFixed(2)}</span>
                  </div>
                ) : (
                  <div className="flex justify-between text-amber-700 font-bold">
                    <span>Balance Owed</span>
                    <span className="tabular-nums">₱{(receiptModalData.total - receiptModalData.paid).toFixed(2)}</span>
                  </div>
                )}
              </div>
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5">
              <motion.button
                type="button"
                whileTap={{ scale: 0.95 }}
                transition={springTap}
                onClick={() => setReceiptModalData(null)}
                className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer"
              >
                Close
              </motion.button>
              <motion.button
                type="button"
                whileHover={{ scale: 1.03 }}
                whileTap={{ scale: 0.95 }}
                transition={springTap}
                onClick={() => window.print()}
                className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs flex items-center gap-1.5 cursor-pointer"
              >
                <Printer className="w-4 h-4" />
                <span>Print</span>
              </motion.button>
            </div>
          </div>
        </div>
      )}

      {calendarFilterOpen && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-sm overflow-hidden border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Filter Date</h3>
              </div>
              <button type="button" onClick={() => setCalendarFilterOpen(false)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-6">
              <input
                type="date"
                value={draftChartDate}
                onChange={(e) => setDraftChartDate(e.target.value)}
                className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm"
              />
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setCalendarFilterOpen(false)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Cancel
              </motion.button>
              <motion.button
                type="button"
                whileTap={{ scale: 0.95 }}
                onClick={() => {
                  setSelectedChartDate(draftChartDate);
                  setCalendarFilterOpen(false);
                }}
                className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer"
              >
                Apply
              </motion.button>
            </div>
          </div>
        </div>
      )}

      {addProductOpen && isAdmin && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <form onSubmit={handleAddProduct} className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Add Product</h3>
              </div>
              <button type="button" onClick={() => setAddProductOpen(false)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-6 space-y-3.5">
              <input type="text" readOnly value={nextGeneratedSku} className="w-full min-h-[46px] bg-[#F5FAF7] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-xs font-mono text-[#4A8B66]" />
              <input type="text" required placeholder="Product Name" value={newProdForm.name} onChange={(e) => setNewProdForm({ ...newProdForm, name: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <input type="text" required placeholder="Category" value={newProdForm.category} onChange={(e) => setNewProdForm({ ...newProdForm, category: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <div className="grid grid-cols-2 gap-3.5">
                <input type="number" step="0.01" required placeholder="Cost (₱)" value={newProdForm.cost_price} onChange={(e) => setNewProdForm({ ...newProdForm, cost_price: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
                <input type="number" step="0.01" required placeholder="Price (₱)" value={newProdForm.selling_price} onChange={(e) => setNewProdForm({ ...newProdForm, selling_price: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              </div>
              <div className="grid grid-cols-2 gap-3.5">
                <input type="number" required placeholder="Stock" value={newProdForm.stock} onChange={(e) => setNewProdForm({ ...newProdForm, stock: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
                <input type="number" required placeholder="Alert Qty" value={newProdForm.low_stock_threshold} onChange={(e) => setNewProdForm({ ...newProdForm, low_stock_threshold: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              </div>
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setAddProductOpen(false)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Cancel
              </motion.button>
              <motion.button type="submit" whileTap={{ scale: 0.95 }} className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Save
              </motion.button>
            </div>
          </form>
        </div>
      )}

      {editingProduct && isAdmin && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <form onSubmit={handleUpdateProduct} className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Edit Product</h3>
              </div>
              <button type="button" onClick={() => setEditingProduct(null)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-6 space-y-3.5">
              <input type="text" readOnly value={editingProduct.sku} className="w-full min-h-[46px] bg-[#F5FAF7] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-xs font-mono text-[#4A8B66]" />
              <input type="text" required value={editingProduct.name} onChange={(e) => setEditingProduct({ ...editingProduct, name: e.target.value })} aria-label="Product Name" className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <div className="grid grid-cols-2 gap-3.5">
                <label className="space-y-1">
                  <span className="block text-[11px] font-semibold text-[#4A8B66] px-1">Cost (₱)</span>
                  <input type="number" step="0.01" min="0" required value={editingProduct.cost_price} onChange={(e) => setEditingProduct({ ...editingProduct, cost_price: parseFloat(e.target.value) || 0 })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm tabular-nums" />
                </label>
                <label className="space-y-1">
                  <span className="block text-[11px] font-semibold text-[#4A8B66] px-1">Price (₱)</span>
                  <input type="number" step="0.01" min="0" required value={editingProduct.selling_price} onChange={(e) => setEditingProduct({ ...editingProduct, selling_price: parseFloat(e.target.value) || 0 })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm tabular-nums" />
                </label>
              </div>
              <div className="grid grid-cols-2 gap-3.5">
                <label className="space-y-1">
                  <span className="block text-[11px] font-semibold text-[#4A8B66] px-1">Stock Qty</span>
                  <input type="number" step="1" min="0" required value={editingProduct.stock} onChange={(e) => setEditingProduct({ ...editingProduct, stock: Math.max(0, parseInt(e.target.value, 10) || 0) })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm tabular-nums" />
                </label>
                <label className="space-y-1">
                  <span className="block text-[11px] font-semibold text-[#4A8B66] px-1">Low-Stock Alert</span>
                  <input type="number" step="1" min="0" required value={editingProduct.low_stock_threshold} onChange={(e) => setEditingProduct({ ...editingProduct, low_stock_threshold: Math.max(0, parseInt(e.target.value, 10) || 0) })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm tabular-nums" />
                </label>
              </div>
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setEditingProduct(null)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Cancel
              </motion.button>
              <motion.button type="submit" whileTap={{ scale: 0.95 }} className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Update
              </motion.button>
            </div>
          </form>
        </div>
      )}

      {barcodeModalOpen && isAdmin && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-2xl overflow-hidden border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Barcodes</h3>
              </div>
              <button type="button" onClick={() => setBarcodeModalOpen(false)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div id="printable-receipt" className="p-6 grid grid-cols-1 sm:grid-cols-3 gap-4 max-h-[65vh] overflow-y-auto">
              {products.map((p) => (
                <div key={p.sku} className="border border-[#CFE2D6] rounded-2xl p-4 text-center space-y-2 bg-[#F8FCF9]">
                  <div className="h-12 flex items-stretch justify-center gap-[2px] px-2">
                    {p.sku.split('').map((ch, idx) => {
                      const code = ch.charCodeAt(0);
                      return (
                        <React.Fragment key={idx}>
                          <span className="bg-[#132A1F] inline-block" style={{ width: `${(code % 3) + 1}px` }} />
                          <span className="bg-white inline-block" style={{ width: `${((code >> 2) % 2) + 1}px` }} />
                          <span className="bg-[#132A1F] inline-block" style={{ width: `${((code >> 4) % 2) + 1}px` }} />
                        </React.Fragment>
                      );
                    })}
                  </div>
                  <div className="font-mono font-bold text-xs text-[#132A1F]">{p.sku}</div>
                  <div className="text-xs text-[#4A8B66] truncate">{p.name}</div>
                </div>
              ))}
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setBarcodeModalOpen(false)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Close
              </motion.button>
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => window.print()} className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs flex items-center gap-1.5 cursor-pointer">
                <Printer className="w-4 h-4" />
                <span>Print</span>
              </motion.button>
            </div>
          </div>
        </div>
      )}

      {addUserOpen && isAdmin && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <form onSubmit={handleAddUser} className="bg-white rounded-3xl shadow-2xl w-full max-w-md border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between rounded-t-3xl">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Add Staff</h3>
              </div>
              <button type="button" onClick={() => setAddUserOpen(false)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-6 space-y-3.5">
              {userError && <div className="p-3 bg-rose-50 text-rose-700 text-xs rounded-2xl border border-rose-200">{userError}</div>}
              <input type="text" required placeholder="Full Name" value={newUserForm.name} onChange={(e) => setNewUserForm({ ...newUserForm, name: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <input type="email" required placeholder="Email" value={newUserForm.email} onChange={(e) => setNewUserForm({ ...newUserForm, email: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <input type="password" required minLength={8} placeholder="Password (8+ chars)" value={newUserForm.password} onChange={(e) => setNewUserForm({ ...newUserForm, password: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <CurvedCombobox
                  ariaLabel="Staff role"
                  value={newUserForm.role}
                  onChange={(val) => setNewUserForm({ ...newUserForm, role: val as UserRole })}
                  icon={<ShieldCheck className="w-3.5 h-3.5" />}
                  options={[
                    { value: 'Admin', label: 'Admin', hint: 'Full shop & stock access' },
                    { value: 'Employee', label: 'Employee', hint: 'POS & Ledger only' },
                  ]}
                />
                <CurvedCombobox
                  ariaLabel="Account status"
                  value={newUserForm.status}
                  onChange={(val) => setNewUserForm({ ...newUserForm, status: val as UserStatus })}
                  icon={<UserRound className="w-3.5 h-3.5" />}
                  options={[
                    { value: 'Active', label: 'Active', hint: 'Can sign in' },
                    { value: 'Inactive', label: 'Inactive', hint: 'Access paused' },
                  ]}
                />
              </div>
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5 rounded-b-3xl">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setAddUserOpen(false)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Cancel
              </motion.button>
              <motion.button type="submit" whileTap={{ scale: 0.95 }} className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Save
              </motion.button>
            </div>
          </form>
        </div>
      )}

      {editingUser && isAdmin && (
        <div className="fixed inset-0 bg-black/45 z-50 flex items-center justify-center p-5 backdrop-blur-md">
          <form onSubmit={handleUpdateUser} className="bg-white rounded-3xl shadow-2xl w-full max-w-md border border-[#CFE2D6]">
            <div className="p-4 bg-[#132A1F] text-white flex items-center justify-between rounded-t-3xl">
              <div className="flex items-center gap-2">
                <span className="w-3 h-3 rounded-full bg-[#FF5F56]" />
                <span className="w-3 h-3 rounded-full bg-[#FFBD2E]" />
                <span className="w-3 h-3 rounded-full bg-[#27C93F]" />
                <h3 className="font-header font-bold text-sm ml-2">Edit Staff</h3>
              </div>
              <button type="button" onClick={() => setEditingUser(null)} className="text-[#B7DEC5] hover:text-white cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-6 space-y-3.5">
              {userError && <div className="p-3 bg-rose-50 text-rose-700 text-xs rounded-2xl border border-rose-200">{userError}</div>}
              <input type="text" required value={editingUser.name} onChange={(e) => setEditingUser({ ...editingUser, name: e.target.value })} className="w-full min-h-[46px] border border-[#CFE2D6] rounded-2xl px-4 py-2.5 text-sm" />
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <CurvedCombobox
                  ariaLabel="Edit staff role"
                  value={editingUser.role}
                  onChange={(val) => setEditingUser({ ...editingUser, role: val as UserRole })}
                  icon={<ShieldCheck className="w-3.5 h-3.5" />}
                  options={[
                    { value: 'Admin', label: 'Admin', hint: 'Full shop & stock access' },
                    { value: 'Employee', label: 'Employee', hint: 'POS & Ledger only' },
                  ]}
                />
                <CurvedCombobox
                  ariaLabel="Edit account status"
                  value={editingUser.status}
                  onChange={(val) => setEditingUser({ ...editingUser, status: val as UserStatus })}
                  icon={<UserRound className="w-3.5 h-3.5" />}
                  options={[
                    { value: 'Active', label: 'Active', hint: 'Can sign in' },
                    { value: 'Inactive', label: 'Inactive', hint: 'Access paused' },
                  ]}
                />
              </div>
            </div>
            <div className="bg-[#E8F3EC] px-6 py-4 flex justify-end gap-2.5 rounded-b-3xl">
              <motion.button type="button" whileTap={{ scale: 0.95 }} onClick={() => setEditingUser(null)} className="bg-white border border-[#CFE2D6] text-[#132A1F] font-semibold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Cancel
              </motion.button>
              <motion.button type="submit" whileTap={{ scale: 0.95 }} className="bg-[#1B3B2B] text-white font-bold py-2.5 px-5 rounded-xl text-xs cursor-pointer">
                Update
              </motion.button>
            </div>
          </form>
        </div>
      )}
    </motion.div>
  );
};

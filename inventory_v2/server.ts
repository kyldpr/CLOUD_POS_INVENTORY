import 'dotenv/config';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import express, { Request, Response, NextFunction } from 'express';
import { createServer as createViteServer } from 'vite';

type ShopThemeId = 'sage' | 'emerald' | 'olive' | 'slate';
const VALID_THEMES = new Set<ShopThemeId>(['sage', 'emerald', 'olive', 'slate']);

interface StoredShop {
  id: number;
  name: string;
  join_code: string;
  theme?: ShopThemeId;
  created_at: string;
}

interface StoredUser {
  id: number;
  shop_id: number;
  name: string;
  email: string;
  passwordHash: string;
  role: 'Admin' | 'Employee';
  status: 'Active' | 'Inactive';
  created_at: string;
  updated_at: string;
}

interface StoredProduct {
  shop_id: number;
  sku: string;
  name: string;
  category: string;
  cost_price: number;
  selling_price: number;
  stock: number;
  low_stock_threshold: number;
}

interface StoredTransaction {
  shop_id: number;
  id: string;
  user_id?: number;
  cashier_name?: string;
  item: string;
  qty: number;
  cost_price: number;
  selling_price: number;
  amount_paid: number;
  day: string;
  created_at: string;
  created_time?: string;
}

interface ShopDatabase {
  shopId: number;
  users: StoredUser[];
  products: StoredProduct[];
  transactions: StoredTransaction[];
  calendarEvents: Record<string, string[]>;
}

interface RegistryData {
  nextShopId: number;
  nextUserId: number;
  shops: StoredShop[];
  emailRoutes: Record<string, { userId: number; shopId: number }>;
}

const SESSION_SECRET = process.env.SESSION_SECRET || crypto.randomBytes(32).toString('hex');
const revokedTokens = new Set<string>();
const loginFailures = new Map<string, { count: number; lockedUntil: number }>();

function hashPassword(password: string): string {
  const salt = crypto.randomBytes(16).toString('hex');
  const derived = crypto.scryptSync(password, salt, 64).toString('hex');
  return `${salt}:${derived}`;
}

function verifyPassword(password: string, stored: string): boolean {
  if (!stored || !stored.includes(':')) return false;
  const [salt, expectedHex] = stored.split(':');
  if (!salt || !expectedHex) return false;
  const derived = crypto.scryptSync(password, salt, 64);
  const expected = Buffer.from(expectedHex, 'hex');
  if (derived.length !== expected.length) return false;
  return crypto.timingSafeEqual(derived, expected);
}

function signToken(userId: number, shopId: number): string {
  const payload = Buffer.from(
    JSON.stringify({
      sub: userId,
      sid: shopId,
      jti: crypto.randomUUID(),
      exp: Date.now() + 1000 * 60 * 60 * 12,
    })
  ).toString('base64url');
  const sig = crypto.createHmac('sha256', SESSION_SECRET).update(payload).digest('base64url');
  return `${payload}.${sig}`;
}

function verifyToken(token: string): { sub: number; sid?: number; jti: string; exp: number } | null {
  const parts = token.split('.');
  if (parts.length !== 2) return null;
  const [payload, sig] = parts;
  const expectedSig = crypto.createHmac('sha256', SESSION_SECRET).update(payload).digest('base64url');
  const a = Buffer.from(sig);
  const b = Buffer.from(expectedSig);
  if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) return null;
  try {
    const parsed = JSON.parse(Buffer.from(payload, 'base64url').toString('utf8')) as {
      sub: number;
      sid?: number;
      jti: string;
      exp: number;
    };
    if (!parsed.exp || Date.now() > parsed.exp) return null;
    if (revokedTokens.has(parsed.jti)) return null;
    return parsed;
  } catch {
    return null;
  }
}

function generateJoinCode(): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  let suffix = '';
  for (let i = 0; i < 6; i++) {
    suffix += chars[crypto.randomInt(0, chars.length)];
  }
  return `SHOP-${suffix}`;
}

// ---- PER-OWNER ISOLATED STORAGE ENGINE ----
// Each registered shop gets its own dedicated database file: data/shops/shop_<id>.json
// data/registry.json stores only global shop routing & email->shop lookup.
const DATA_DIR = path.resolve(process.cwd(), 'data');
const REGISTRY_PATH = path.resolve(DATA_DIR, 'registry.json');
const SHOPS_DIR = path.resolve(DATA_DIR, 'shops');
const LEGACY_STORE_PATH = path.resolve(DATA_DIR, 'pos-store.json');

const registry: RegistryData = {
  nextShopId: 1,
  nextUserId: 1,
  shops: [],
  emailRoutes: {},
};

const shopDbCache = new Map<number, ShopDatabase>();

function getShopDbPath(shopId: number): string {
  const safeId = Math.max(1, Math.floor(shopId));
  return path.resolve(SHOPS_DIR, `shop_${safeId}.json`);
}

function saveRegistry() {
  try {
    fs.mkdirSync(DATA_DIR, { recursive: true });
    fs.writeFileSync(REGISTRY_PATH, JSON.stringify(registry, null, 2), 'utf8');
  } catch {
    // Continue serving in memory if filesystem is read-only
  }
}

function saveShopDb(shopId: number) {
  const db = shopDbCache.get(shopId);
  if (!db) return;
  try {
    fs.mkdirSync(SHOPS_DIR, { recursive: true });
    fs.writeFileSync(getShopDbPath(shopId), JSON.stringify(db, null, 2), 'utf8');
  } catch {
    // Continue serving in memory if filesystem is read-only
  }
}

function getShopDb(shopId: number): ShopDatabase {
  const cached = shopDbCache.get(shopId);
  if (cached) return cached;

  const filePath = getShopDbPath(shopId);
  if (fs.existsSync(filePath)) {
    try {
      const parsed = JSON.parse(fs.readFileSync(filePath, 'utf8')) as Partial<ShopDatabase>;
      const loaded: ShopDatabase = {
        shopId,
        users: Array.isArray(parsed.users) ? parsed.users : [],
        products: Array.isArray(parsed.products) ? parsed.products : [],
        transactions: Array.isArray(parsed.transactions) ? parsed.transactions : [],
        calendarEvents:
          parsed.calendarEvents && typeof parsed.calendarEvents === 'object'
            ? parsed.calendarEvents
            : {},
      };
      shopDbCache.set(shopId, loaded);
      return loaded;
    } catch {
      // Fall through to empty shop store if corrupted
    }
  }

  const fresh: ShopDatabase = {
    shopId,
    users: [],
    products: [],
    transactions: [],
    calendarEvents: {},
  };
  shopDbCache.set(shopId, fresh);
  return fresh;
}

function initStorage() {
  try {
    if (fs.existsSync(REGISTRY_PATH)) {
      const parsed = JSON.parse(fs.readFileSync(REGISTRY_PATH, 'utf8')) as Partial<RegistryData>;
      if (Array.isArray(parsed.shops)) registry.shops = parsed.shops;
      if (typeof parsed.nextShopId === 'number') registry.nextShopId = parsed.nextShopId;
      if (typeof parsed.nextUserId === 'number') registry.nextUserId = parsed.nextUserId;
      if (parsed.emailRoutes && typeof parsed.emailRoutes === 'object') {
        registry.emailRoutes = parsed.emailRoutes;
      }
      return;
    }

    // Migrate legacy single-file data/pos-store.json into per-owner isolated files
    if (fs.existsSync(LEGACY_STORE_PATH)) {
      const legacy = JSON.parse(fs.readFileSync(LEGACY_STORE_PATH, 'utf8')) as {
        shops?: StoredShop[];
        users?: StoredUser[];
        products?: StoredProduct[];
        transactions?: StoredTransaction[];
        calendarEventsByShop?: Record<string, Record<string, string[]>>;
      };
      const legacyShops = Array.isArray(legacy.shops) ? legacy.shops : [];
      const legacyUsers = Array.isArray(legacy.users) ? legacy.users : [];
      const legacyProducts = Array.isArray(legacy.products) ? legacy.products : [];
      const legacyTxns = Array.isArray(legacy.transactions) ? legacy.transactions : [];
      const legacyCal = legacy.calendarEventsByShop ?? {};

      for (const s of legacyShops) {
        registry.shops.push(s);
        registry.nextShopId = Math.max(registry.nextShopId, s.id + 1);
        const shopUsers = legacyUsers.filter((u) => u.shop_id === s.id);
        for (const u of shopUsers) {
          registry.nextUserId = Math.max(registry.nextUserId, u.id + 1);
          registry.emailRoutes[u.email.toLowerCase()] = { userId: u.id, shopId: s.id };
        }
        const shopDb: ShopDatabase = {
          shopId: s.id,
          users: shopUsers,
          products: legacyProducts.filter((p) => p.shop_id === s.id),
          transactions: legacyTxns.filter((t) => t.shop_id === s.id),
          calendarEvents: legacyCal[String(s.id)] ?? {},
        };
        shopDbCache.set(s.id, shopDb);
        saveShopDb(s.id);
      }
      saveRegistry();
    }
  } catch {
    // Start fresh if unreadable
  }
}

initStorage();

function seedShopWorkspace(shopId: number) {
  const db = getShopDb(shopId);
  const today = new Date().toISOString().split('T')[0];
  db.products.push(
    {
      shop_id: shopId,
      sku: 'PROD-1001',
      name: 'Wireless Mechanical Keyboard',
      category: 'Electronics',
      cost_price: 50.0,
      selling_price: 89.99,
      stock: 42,
      low_stock_threshold: 10,
    },
    {
      shop_id: shopId,
      sku: 'PROD-1002',
      name: 'Ergonomic Wireless Mouse',
      category: 'Electronics',
      cost_price: 20.0,
      selling_price: 45.0,
      stock: 5,
      low_stock_threshold: 10,
    },
    {
      shop_id: shopId,
      sku: 'PROD-1003',
      name: 'USB-C Charging Cable (2m)',
      category: 'Accessories',
      cost_price: 5.0,
      selling_price: 12.5,
      stock: 15,
      low_stock_threshold: 5,
    }
  );
  db.transactions.push(
    { shop_id: shopId, id: `TXN-${shopId}01`, item: 'Wireless Mechanical Keyboard', qty: 1, cost_price: 50.0, selling_price: 89.99, amount_paid: 89.99, day: 'Mon', created_at: today },
    { shop_id: shopId, id: `TXN-${shopId}02`, item: 'Ergonomic Wireless Mouse', qty: 2, cost_price: 20.0, selling_price: 45.0, amount_paid: 50.0, day: 'Tue', created_at: today }
  );
  db.calendarEvents = {
    [today]: ['Daily inventory verification'],
  };
  saveShopDb(shopId);
}

function deleteIsolatedShop(shopId: number) {
  const db = getShopDb(shopId);
  for (const u of db.users) {
    delete registry.emailRoutes[u.email.toLowerCase()];
  }
  for (const [emailKey, route] of Object.entries(registry.emailRoutes)) {
    if (route.shopId === shopId) {
      delete registry.emailRoutes[emailKey];
    }
  }
  registry.shops = registry.shops.filter((s) => s.id !== shopId);
  shopDbCache.delete(shopId);
  saveRegistry();

  try {
    const filePath = getShopDbPath(shopId);
    if (fs.existsSync(filePath)) {
      fs.unlinkSync(filePath);
    }
  } catch {
    // Ignore filesystem errors during cleanup
  }
}

function findUserById(userId: number, hintShopId?: number): StoredUser | undefined {
  if (hintShopId) {
    const shopDb = getShopDb(hintShopId);
    const match = shopDb.users.find((u) => u.id === userId);
    if (match) return match;
  }
  for (const s of registry.shops) {
    const shopDb = getShopDb(s.id);
    const found = shopDb.users.find((u) => u.id === userId);
    if (found) return found;
  }
  return undefined;
}

function findUserByEmail(email: string): StoredUser | undefined {
  const normalized = email.trim().toLowerCase();
  const route = registry.emailRoutes[normalized];
  if (route) {
    const shopDb = getShopDb(route.shopId);
    const match = shopDb.users.find((u) => u.email.toLowerCase() === normalized);
    if (match) return match;
  }
  for (const s of registry.shops) {
    const shopDb = getShopDb(s.id);
    const found = shopDb.users.find((u) => u.email.toLowerCase() === normalized);
    if (found) return found;
  }
  return undefined;
}

function sanitizeUser(u: StoredUser, includeJoinCode = false) {
  const shop = registry.shops.find((s) => s.id === u.shop_id);
  return {
    id: u.id,
    shop_id: u.shop_id,
    shop_name: shop?.name ?? 'Shop Workspace',
    shop_theme: shop?.theme ?? 'sage',
    ...(includeJoinCode && u.role === 'Admin' && shop ? { shop_join_code: shop.join_code } : {}),
    name: u.name,
    email: u.email,
    role: u.role,
    status: u.status,
    created_at: u.created_at,
    updated_at: u.updated_at,
  };
}

function getShopProducts(shopId: number) {
  return getShopDb(shopId).products.map(({ shop_id: _sid, ...rest }) => rest);
}

function getShopTransactions(shopId: number) {
  const db = getShopDb(shopId);
  const nameByUserId = new Map(db.users.map((u) => [u.id, u.name]));
  return db.transactions.map(({ shop_id: _sid, ...rest }) => ({
    ...rest,
    cashier_name:
      (rest.user_id ? nameByUserId.get(rest.user_id) : undefined) ||
      rest.cashier_name ||
      'Store Counter',
  }));
}

interface AuthedRequest extends Request {
  authUser?: StoredUser;
  tokenJti?: string;
}

function requireAuth(req: AuthedRequest, res: Response, next: NextFunction) {
  const header = req.headers.authorization || '';
  if (!header.startsWith('Bearer ')) {
    res.status(401).json({ error: 'Authentication required.' });
    return;
  }
  const token = header.slice('Bearer '.length).trim();
  const decoded = verifyToken(token);
  if (!decoded) {
    res.status(401).json({ error: 'Session expired or invalid.' });
    return;
  }
  const user = findUserById(decoded.sub, decoded.sid);
  if (!user || user.status !== 'Active') {
    res.status(401).json({ error: 'Account unavailable.' });
    return;
  }
  req.authUser = user;
  req.tokenJti = decoded.jti;
  next();
}

function requireAdmin(req: AuthedRequest, res: Response, next: NextFunction) {
  if (req.authUser?.role !== 'Admin') {
    res.status(403).json({ error: 'Employees are prohibited from accessing this area.' });
    return;
  }
  next();
}

async function startServer() {
  const app = express();
  app.use(express.json({ limit: '1mb' }));

  app.get('/api/auth/status', (req: AuthedRequest, res: Response) => {
    const header = req.headers.authorization || '';
    let currentUser = null;
    if (header.startsWith('Bearer ')) {
      const decoded = verifyToken(header.slice('Bearer '.length).trim());
      if (decoded) {
        const found = findUserById(decoded.sub, decoded.sid);
        if (found && found.status === 'Active') currentUser = sanitizeUser(found, true);
      }
    }
    res.json({
      hasShops: registry.shops.length > 0,
      user: currentUser,
    });
  });

  // Register either a Shop Owner (Admin + new Isolated Shop DB) or Employee (joining via Shop Join Code)
  app.post('/api/auth/register', (req: Request, res: Response) => {
    const accountType = req.body?.accountType === 'employee' ? 'employee' : 'owner';
    const name = String(req.body?.name ?? '').trim();
    const email = String(req.body?.email ?? '').trim().toLowerCase();
    const password = String(req.body?.password ?? '');
    const shopName = String(req.body?.shopName ?? '').trim();
    const joinCode = String(req.body?.joinCode ?? '').trim().toUpperCase();

    if (name.length < 2) {
      res.status(400).json({ error: 'Full name must be at least 2 characters.' });
      return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      res.status(400).json({ error: 'Enter a valid email address.' });
      return;
    }
    if (password.length < 8) {
      res.status(400).json({ error: 'Password must be at least 8 characters.' });
      return;
    }
    if (findUserByEmail(email)) {
      res.status(409).json({ error: 'An account with this email already exists.' });
      return;
    }

    const today = new Date().toISOString().split('T')[0];
    let targetShopId: number;
    let role: 'Admin' | 'Employee';

    if (accountType === 'owner') {
      if (shopName.length < 2) {
        res.status(400).json({ error: 'Enter your shop name (at least 2 characters).' });
        return;
      }
      const rawTheme = String(req.body?.theme ?? 'sage') as ShopThemeId;
      const chosenTheme: ShopThemeId = VALID_THEMES.has(rawTheme) ? rawTheme : 'sage';
      targetShopId = registry.nextShopId++;
      let newJoinCode = generateJoinCode();
      while (registry.shops.some((s) => s.join_code === newJoinCode)) {
        newJoinCode = generateJoinCode();
      }
      registry.shops.push({
        id: targetShopId,
        name: shopName,
        join_code: newJoinCode,
        theme: chosenTheme,
        created_at: today,
      });
      seedShopWorkspace(targetShopId);
      role = 'Admin';
    } else {
      const existingShop = registry.shops.find((s) => s.join_code === joinCode);
      if (!existingShop) {
        res.status(404).json({ error: 'Invalid shop join code. Ask your shop owner for the active code.' });
        return;
      }
      targetShopId = existingShop.id;
      role = 'Employee';
    }

    const newUserId = registry.nextUserId++;
    const newUser: StoredUser = {
      id: newUserId,
      shop_id: targetShopId,
      name,
      email,
      passwordHash: hashPassword(password),
      role,
      status: 'Active',
      created_at: today,
      updated_at: today,
    };

    const shopDb = getShopDb(targetShopId);
    shopDb.users.push(newUser);
    registry.emailRoutes[email] = { userId: newUserId, shopId: targetShopId };
    saveShopDb(targetShopId);
    saveRegistry();

    const token = signToken(newUser.id, targetShopId);
    res.status(201).json({ token, user: sanitizeUser(newUser, true) });
  });

  app.post('/api/auth/login', (req: Request, res: Response) => {
    const email = String(req.body?.email ?? '').trim().toLowerCase();
    const password = String(req.body?.password ?? '');
    const clientKey = `${req.ip || 'local'}:${email}`;
    const failureState = loginFailures.get(clientKey);

    if (failureState && failureState.lockedUntil > Date.now()) {
      const secs = Math.ceil((failureState.lockedUntil - Date.now()) / 1000);
      res.status(429).json({ error: `Too many failed attempts. Try again in ${secs}s.` });
      return;
    }

    if (!email || !password) {
      res.status(400).json({ error: 'Email and password are required.' });
      return;
    }

    const user = findUserByEmail(email);
    if (!user || !verifyPassword(password, user.passwordHash)) {
      const nextCount = (failureState?.count ?? 0) + 1;
      loginFailures.set(clientKey, {
        count: nextCount >= 5 ? 0 : nextCount,
        lockedUntil: nextCount >= 5 ? Date.now() + 60_000 : 0,
      });
      res.status(401).json({ error: 'Invalid email or password.' });
      return;
    }

    if (user.status !== 'Active') {
      res.status(403).json({ error: 'Your account is inactive. Contact your Shop Admin.' });
      return;
    }

    loginFailures.delete(clientKey);
    const token = signToken(user.id, user.shop_id);
    res.json({ token, user: sanitizeUser(user, true) });
  });

  app.post('/api/auth/guest', (req: Request, res: Response) => {
    const requested = req.body?.role;
    if (requested !== 'owner' && requested !== 'employee') {
      res.status(400).json({ error: 'Select guest role: owner or employee.' });
      return;
    }

    const today = new Date().toISOString().split('T')[0];
    let demoShop = registry.shops.find((s) => s.name === 'Demo Local Mart');
    if (!demoShop) {
      const nextShopId = registry.nextShopId++;
      let joinCode = generateJoinCode();
      while (registry.shops.some((s) => s.join_code === joinCode)) {
        joinCode = generateJoinCode();
      }
      demoShop = {
        id: nextShopId,
        name: 'Demo Local Mart',
        join_code: joinCode,
        theme: 'sage',
        created_at: today,
      };
      registry.shops.push(demoShop);
      seedShopWorkspace(demoShop.id);
    }

    const shopDb = getShopDb(demoShop.id);
    let guestOwner = shopDb.users.find((u) => u.email === 'guest.owner@demo.local');
    if (!guestOwner) {
      const ownerId = registry.nextUserId++;
      guestOwner = {
        id: ownerId,
        shop_id: demoShop.id,
        name: 'Guest Owner',
        email: 'guest.owner@demo.local',
        passwordHash: '',
        role: 'Admin',
        status: 'Active',
        created_at: today,
        updated_at: today,
      };
      shopDb.users.push(guestOwner);
      registry.emailRoutes['guest.owner@demo.local'] = { userId: ownerId, shopId: demoShop.id };
    }

    let guestStaff = shopDb.users.find((u) => u.email === 'guest.staff@demo.local');
    if (!guestStaff) {
      const staffId = registry.nextUserId++;
      guestStaff = {
        id: staffId,
        shop_id: demoShop.id,
        name: 'Guest Employee',
        email: 'guest.staff@demo.local',
        passwordHash: '',
        role: 'Employee',
        status: 'Active',
        created_at: today,
        updated_at: today,
      };
      shopDb.users.push(guestStaff);
      registry.emailRoutes['guest.staff@demo.local'] = { userId: staffId, shopId: demoShop.id };
    }

    // Ensure demo transactions are attributed so monitoring graphs show meaningful staff data
    if (shopDb.transactions.length >= 2 && !shopDb.transactions[0].user_id) {
      shopDb.transactions[0].user_id = guestStaff.id;
      shopDb.transactions[0].cashier_name = guestStaff.name;
      shopDb.transactions[1].user_id = guestOwner.id;
      shopDb.transactions[1].cashier_name = guestOwner.name;
    }

    const guestUser = requested === 'owner' ? guestOwner : guestStaff;
    saveShopDb(demoShop.id);
    saveRegistry();
    const token = signToken(guestUser.id, demoShop.id);
    res.json({ token, user: sanitizeUser(guestUser, true) });
  });

  app.post('/api/auth/logout', requireAuth, (req: AuthedRequest, res: Response) => {
    if (req.tokenJti) {
      revokedTokens.add(req.tokenJti);
    }
    res.json({ ok: true });
  });

  // Protected Shop State (Loaded strictly from caller's isolated shop store)
  app.get('/api/pos/state', requireAuth, (req: AuthedRequest, res: Response) => {
    const user = req.authUser!;
    const shop = registry.shops.find((s) => s.id === user.shop_id)!;
    const shopDb = getShopDb(user.shop_id);
    const isAdmin = user.role === 'Admin';

    res.json({
      shop: {
        id: shop.id,
        name: shop.name,
        theme: shop.theme ?? 'sage',
        ...(isAdmin
          ? { join_code: shop.join_code, storage_key: `shop_${shop.id}.json` }
          : {}),
      },
      products: getShopProducts(user.shop_id),
      transactions: getShopTransactions(user.shop_id),
      users: isAdmin ? shopDb.users.map((u) => sanitizeUser(u, false)) : [],
      calendarEvents: isAdmin ? shopDb.calendarEvents : {},
    });
  });

  // Update Shop Theme (Admin only)
  app.post('/api/shop/theme', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shop = registry.shops.find((s) => s.id === req.authUser!.shop_id);
    if (!shop) {
      res.status(404).json({ error: 'Shop not found.' });
      return;
    }
    const rawTheme = String(req.body?.theme ?? '') as ShopThemeId;
    if (!VALID_THEMES.has(rawTheme)) {
      res.status(400).json({ error: 'Invalid shop theme.' });
      return;
    }
    shop.theme = rawTheme;
    saveRegistry();
    res.json({ theme: shop.theme });
  });

  // Regenerate Shop Join Code (Admin only)
  app.post('/api/shop/regenerate-code', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shop = registry.shops.find((s) => s.id === req.authUser!.shop_id);
    if (!shop) {
      res.status(404).json({ error: 'Shop not found.' });
      return;
    }
    let nextCode = generateJoinCode();
    while (registry.shops.some((s) => s.join_code === nextCode)) {
      nextCode = generateJoinCode();
    }
    shop.join_code = nextCode;
    saveRegistry();
    res.json({ join_code: nextCode });
  });

  // Permanently Delete This POS Workspace & Its Isolated Shop Store (Admin only)
  app.post('/api/shop/delete-pos', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    if (String(req.body?.confirm ?? '').trim().toUpperCase() !== 'DELETE') {
      res.status(400).json({ error: 'Type DELETE to confirm deleting this POS workspace.' });
      return;
    }
    const shopId = req.authUser!.shop_id;
    deleteIsolatedShop(shopId);
    if (req.tokenJti) {
      revokedTokens.add(req.tokenJti);
    }
    res.json({ ok: true });
  });

  // Permanently Delete Current User Account (Deletes isolated shop too if no Admin remains)
  app.post('/api/account/delete', requireAuth, (req: AuthedRequest, res: Response) => {
    if (String(req.body?.confirm ?? '').trim().toUpperCase() !== 'DELETE') {
      res.status(400).json({ error: 'Type DELETE to confirm deleting your account.' });
      return;
    }
    const user = req.authUser!;
    const shopId = user.shop_id;
    const shopDb = getShopDb(shopId);

    shopDb.users = shopDb.users.filter((u) => u.id !== user.id);
    delete registry.emailRoutes[user.email.toLowerCase()];

    const hasRemainingAdmin = shopDb.users.some((u) => u.role === 'Admin' && u.status === 'Active');
    if (!hasRemainingAdmin || shopDb.users.length === 0) {
      deleteIsolatedShop(shopId);
    } else {
      saveShopDb(shopId);
      saveRegistry();
    }

    if (req.tokenJti) {
      revokedTokens.add(req.tokenJti);
    }
    res.json({ ok: true });
  });

  // Product Management (Admin only - isolated to shop_<id>.json)
  app.post('/api/products', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const sku = String(req.body?.sku ?? '').trim();
    const name = String(req.body?.name ?? '').trim();
    const category = String(req.body?.category ?? '').trim();
    const cost_price = Number(req.body?.cost_price);
    const selling_price = Number(req.body?.selling_price);
    const stock = Number(req.body?.stock);
    const low_stock_threshold = Number(req.body?.low_stock_threshold ?? 10);

    if (!sku || !name || !category || Number.isNaN(cost_price) || Number.isNaN(selling_price) || Number.isNaN(stock)) {
      res.status(400).json({ error: 'All product fields are required.' });
      return;
    }
    if (shopDb.products.some((p) => p.sku.toLowerCase() === sku.toLowerCase())) {
      res.status(409).json({ error: 'A product with this SKU already exists in your shop.' });
      return;
    }

    shopDb.products.push({ shop_id: shopId, sku, name, category, cost_price, selling_price, stock, low_stock_threshold });
    saveShopDb(shopId);
    res.status(201).json({ products: getShopProducts(shopId) });
  });

  app.put('/api/products/:sku', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const prod = shopDb.products.find((p) => p.sku === req.params.sku);
    if (!prod) {
      res.status(404).json({ error: 'Product not found.' });
      return;
    }
    const name = String(req.body?.name ?? prod.name).trim();
    const cost_price = Number(req.body?.cost_price ?? prod.cost_price);
    const selling_price = Number(req.body?.selling_price ?? prod.selling_price);
    const stock = Number(req.body?.stock ?? prod.stock);
    const low_stock_threshold = Number(req.body?.low_stock_threshold ?? prod.low_stock_threshold);
    if (
      !name ||
      Number.isNaN(cost_price) ||
      Number.isNaN(selling_price) ||
      Number.isNaN(stock) ||
      Number.isNaN(low_stock_threshold)
    ) {
      res.status(400).json({ error: 'Invalid product details.' });
      return;
    }
    prod.name = name;
    prod.cost_price = cost_price;
    prod.selling_price = selling_price;
    prod.stock = Math.max(0, Math.floor(stock));
    prod.low_stock_threshold = Math.max(0, Math.floor(low_stock_threshold));
    saveShopDb(shopId);
    res.json({ products: getShopProducts(shopId) });
  });

  app.delete('/api/products/:sku', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const idx = shopDb.products.findIndex((p) => p.sku === req.params.sku);
    if (idx === -1) {
      res.status(404).json({ error: 'Product not found.' });
      return;
    }
    shopDb.products.splice(idx, 1);
    saveShopDb(shopId);
    res.json({ products: getShopProducts(shopId) });
  });

  // POS Checkout (Both Admin and Employee within same isolated shop store)
  app.post('/api/transactions/checkout', requireAuth, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const items = Array.isArray(req.body?.items) ? req.body.items : [];
    const amountPaid = Math.max(0, Number(req.body?.amount_paid ?? 0));
    if (items.length === 0) {
      res.status(400).json({ error: 'Cart is empty.' });
      return;
    }

    for (const item of items) {
      const prod = shopDb.products.find((p) => p.sku === item.sku);
      const qty = Math.max(1, Number(item.qty ?? 1));
      if (!prod) {
        res.status(404).json({ error: `Product ${String(item.sku)} not found.` });
        return;
      }
      if (prod.stock < qty) {
        res.status(400).json({ error: `Insufficient stock for ${prod.name}.` });
        return;
      }
    }

    const now = new Date();
    const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    const day = dayNames[now.getDay()];
    const created_at = now.toISOString().split('T')[0];
    const created_time = now.toTimeString().slice(0, 8);
    let remainingPaid = amountPaid;

    for (const item of items) {
      const prod = shopDb.products.find((p) => p.sku === item.sku)!;
      const qty = Math.max(1, Number(item.qty ?? 1));
      prod.stock -= qty;
      const lineTotal = qty * prod.selling_price;
      const linePaid = Math.min(remainingPaid, lineTotal);
      remainingPaid -= linePaid;

      const txnNum = shopDb.transactions.length + 1;
      shopDb.transactions.unshift({
        shop_id: shopId,
        id: `TXN-${shopId}${String(txnNum).padStart(3, '0')}`,
        user_id: req.authUser!.id,
        cashier_name: req.authUser!.name,
        item: prod.name,
        qty,
        cost_price: prod.cost_price,
        selling_price: prod.selling_price,
        amount_paid: Number(linePaid.toFixed(2)),
        day,
        created_at,
        created_time,
      });
    }

    saveShopDb(shopId);
    res.status(201).json({
      products: getShopProducts(shopId),
      transactions: getShopTransactions(shopId),
    });
  });

  app.post('/api/transactions/:id/mark-paid', requireAuth, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const txn = shopDb.transactions.find((t) => t.id === req.params.id);
    if (!txn) {
      res.status(404).json({ error: 'Transaction not found.' });
      return;
    }
    txn.amount_paid = Number((txn.qty * txn.selling_price).toFixed(2));
    saveShopDb(shopId);
    res.json({ transactions: getShopTransactions(shopId) });
  });

  // Users Management (Admin only - isolated to shop_<id>.json)
  app.post('/api/users', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const name = String(req.body?.name ?? '').trim();
    const email = String(req.body?.email ?? '').trim().toLowerCase();
    const password = String(req.body?.password ?? '');
    const role = req.body?.role === 'Admin' ? 'Admin' : 'Employee';
    const status = req.body?.status === 'Inactive' ? 'Inactive' : 'Active';

    if (name.length < 2 || !email || password.length < 8) {
      res.status(400).json({ error: 'Name, valid email, and 8+ character password are required.' });
      return;
    }
    if (findUserByEmail(email)) {
      res.status(409).json({ error: 'Email already exists.' });
      return;
    }
    const today = new Date().toISOString().split('T')[0];
    const newUserId = registry.nextUserId++;
    shopDb.users.push({
      id: newUserId,
      shop_id: shopId,
      name,
      email,
      passwordHash: hashPassword(password),
      role,
      status,
      created_at: today,
      updated_at: today,
    });
    registry.emailRoutes[email] = { userId: newUserId, shopId };
    saveShopDb(shopId);
    saveRegistry();
    res.status(201).json({
      users: shopDb.users.map((u) => sanitizeUser(u, false)),
    });
  });

  app.put('/api/users/:id', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const target = shopDb.users.find((u) => u.id === Number(req.params.id));
    if (!target) {
      res.status(404).json({ error: 'User not found.' });
      return;
    }
    const name = String(req.body?.name ?? target.name).trim();
    if (name) target.name = name;
    if (req.body?.role === 'Admin' || req.body?.role === 'Employee') target.role = req.body.role;
    if (req.body?.status === 'Active' || req.body?.status === 'Inactive') target.status = req.body.status;
    target.updated_at = new Date().toISOString().split('T')[0];
    saveShopDb(shopId);
    res.json({
      users: shopDb.users.map((u) => sanitizeUser(u, false)),
    });
  });

  app.delete('/api/users/:id', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const targetId = Number(req.params.id);
    if (targetId === req.authUser!.id) {
      res.status(400).json({ error: 'Use Settings -> Delete Account to delete your active account.' });
      return;
    }
    const idx = shopDb.users.findIndex((u) => u.id === targetId);
    if (idx === -1) {
      res.status(404).json({ error: 'User not found.' });
      return;
    }
    const [removed] = shopDb.users.splice(idx, 1);
    delete registry.emailRoutes[removed.email.toLowerCase()];
    saveShopDb(shopId);
    saveRegistry();
    res.json({
      users: shopDb.users.map((u) => sanitizeUser(u, false)),
    });
  });

  // Calendar events (Admin only - isolated to shop_<id>.json)
  app.post('/api/calendar', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const date = String(req.body?.date ?? '').trim();
    const description = String(req.body?.description ?? '').trim();
    if (!date || !description) {
      res.status(400).json({ error: 'Date and description are required.' });
      return;
    }
    if (!shopDb.calendarEvents[date]) shopDb.calendarEvents[date] = [];
    shopDb.calendarEvents[date].push(description);
    saveShopDb(shopId);
    res.status(201).json({ calendarEvents: shopDb.calendarEvents });
  });

  app.delete('/api/calendar', requireAuth, requireAdmin, (req: AuthedRequest, res: Response) => {
    const shopId = req.authUser!.shop_id;
    const shopDb = getShopDb(shopId);
    const date = String(req.body?.date ?? '').trim();
    const description = String(req.body?.description ?? '').trim();
    if (shopDb.calendarEvents[date]) {
      shopDb.calendarEvents[date] = shopDb.calendarEvents[date].filter((e) => e !== description);
      if (shopDb.calendarEvents[date].length === 0) delete shopDb.calendarEvents[date];
    }
    saveShopDb(shopId);
    res.json({ calendarEvents: shopDb.calendarEvents });
  });

  const isProd = process.env.NODE_ENV === 'production';
  if (!isProd) {
    const vite = await createViteServer({
      server: { middlewareMode: true },
      appType: 'spa',
    });
    app.use(vite.middlewares);
  } else {
    const distDir = path.resolve(process.cwd(), 'dist');
    app.use(express.static(distDir));
    app.get('*', (_req, res) => {
      res.sendFile(path.join(distDir, 'index.html'));
    });
  }

  app.listen(3000, '0.0.0.0', () => {
    console.log('CLOUDSPACEPH Multi-Tenant POS running on http://0.0.0.0:3000');
  });
}

startServer();

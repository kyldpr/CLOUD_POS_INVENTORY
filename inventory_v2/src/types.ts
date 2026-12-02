import { ShopThemeId } from './themes';

export type UserRole = 'Admin' | 'Employee';
export type UserStatus = 'Active' | 'Inactive';
export type PosPage = 'pos' | 'dashboard' | 'products' | 'users' | 'transactions' | 'settings';

export interface ShopInfo {
  id: number;
  name: string;
  join_code: string;
  theme?: ShopThemeId;
  created_at: string;
}

export interface AuthUser {
  id: number;
  shop_id: number;
  shop_name: string;
  shop_theme?: ShopThemeId;
  shop_join_code?: string;
  name: string;
  email: string;
  role: UserRole;
  status: UserStatus;
  created_at: string;
  updated_at: string;
}

export interface Product {
  sku: string;
  name: string;
  category: string;
  cost_price: number;
  selling_price: number;
  stock: number;
  low_stock_threshold: number;
}

export interface Transaction {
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

export interface CartItem {
  sku: string;
  name: string;
  cost_price: number;
  selling_price: number;
  qty: number;
}

export interface PosState {
  shop: {
    id: number;
    name: string;
    theme?: ShopThemeId;
    join_code?: string;
    storage_key?: string;
  };
  products: Product[];
  transactions: Transaction[];
  users: AuthUser[];
  calendarEvents: Record<string, string[]>;
}

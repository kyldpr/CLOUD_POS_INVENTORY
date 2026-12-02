export type ShopThemeId = 'sage' | 'emerald' | 'olive' | 'slate';

export interface ShopTheme {
  id: ShopThemeId;
  name: string;
  tagline: string;
  sidebarGradient: string;
  asideGradient: string;
  canvasGradient: string;
  mainBgGradient: string;
  primaryBtnGradient: string;
  headerBg: string;
  accentText: string;
  badgeBg: string;
  swatches: [string, string, string];
  hexDark: string;
  hexPrimary: string;
  hexLight: string;
}

export const SHOP_THEMES: Record<ShopThemeId, ShopTheme> = {
  sage: {
    id: 'sage',
    name: 'Sage Forest',
    tagline: 'Balanced nature greens',
    sidebarGradient: 'from-[#0B1D14] via-[#153324] to-[#23533B]',
    asideGradient: 'from-[#0B1D14] via-[#173626] to-[#296346]',
    canvasGradient: 'from-[#CBE7D5] via-[#E5F3EA] to-[#F6FBF8]',
    mainBgGradient: 'from-[#F1F8F4] via-[#F9FCFA] to-[#E5F2EA]',
    primaryBtnGradient: 'from-[#132A1F] via-[#1B3B2B] to-[#2E6F4D]',
    headerBg: 'from-[#0B1D14] via-[#1B3B2B] to-[#2B6548]',
    accentText: 'text-[#2E6F4D]',
    badgeBg: 'from-[#E8F3EC] to-[#D8EDE0]',
    swatches: ['#0B1D14', '#2E6F4D', '#A7D7B8'],
    hexDark: '#0B1D14',
    hexPrimary: '#2E6F4D',
    hexLight: '#A7D7B8',
  },
  emerald: {
    id: 'emerald',
    name: 'Mint Emerald',
    tagline: 'Crisp teal & bright mint',
    sidebarGradient: 'from-[#072220] via-[#0E423C] to-[#146B60]',
    asideGradient: 'from-[#072220] via-[#0F4A43] to-[#167A6E]',
    canvasGradient: 'from-[#C7ECE6] via-[#E4F7F4] to-[#F5FCFB]',
    mainBgGradient: 'from-[#EDFBF8] via-[#F7FEFC] to-[#DEF4EF]',
    primaryBtnGradient: 'from-[#0A2E2A] via-[#0F524A] to-[#167D70]',
    headerBg: 'from-[#072220] via-[#0F4A43] to-[#167D70]',
    accentText: 'text-[#0F766E]',
    badgeBg: 'from-[#E2F7F3] to-[#CCEFE8]',
    swatches: ['#072220', '#0F766E', '#99E6DA'],
    hexDark: '#072220',
    hexPrimary: '#0F766E',
    hexLight: '#99E6DA',
  },
  olive: {
    id: 'olive',
    name: 'Olive Grove',
    tagline: 'Warm botanical moss',
    sidebarGradient: 'from-[#182111] via-[#2D3E1E] to-[#47602E]',
    asideGradient: 'from-[#182111] via-[#314521] to-[#4E6B34]',
    canvasGradient: 'from-[#DCE6CB] via-[#EEF3E4] to-[#F9FBF5]',
    mainBgGradient: 'from-[#F4F8ED] via-[#FAFDF5] to-[#E9F0DC]',
    primaryBtnGradient: 'from-[#1F2B16] via-[#344A23] to-[#4F6D35]',
    headerBg: 'from-[#182111] via-[#314521] to-[#4E6B34]',
    accentText: 'text-[#4F6D35]',
    badgeBg: 'from-[#ECF2E1] to-[#DCE8C8]',
    swatches: ['#182111', '#4F6D35', '#C9DF9F'],
    hexDark: '#182111',
    hexPrimary: '#4F6D35',
    hexLight: '#C9DF9F',
  },
  slate: {
    id: 'slate',
    name: 'Nordic Slate',
    tagline: 'Executive pine & mist',
    sidebarGradient: 'from-[#0F1D24] via-[#1C3540] to-[#2B5361]',
    asideGradient: 'from-[#0F1D24] via-[#1F3B47] to-[#2E5B6B]',
    canvasGradient: 'from-[#CFE2EA] via-[#E8F2F6] to-[#F6FAFC]',
    mainBgGradient: 'from-[#EFF6F8] via-[#F7FBFD] to-[#E1EEF2]',
    primaryBtnGradient: 'from-[#13262E] via-[#1F3F4C] to-[#2E5E70]',
    headerBg: 'from-[#0F1D24] via-[#1F3B47] to-[#2E5B6B]',
    accentText: 'text-[#2E5E70]',
    badgeBg: 'from-[#E4EFF4] to-[#D2E4EC]',
    swatches: ['#0F1D24', '#2E5E70', '#A4D3E0'],
    hexDark: '#0F1D24',
    hexPrimary: '#2E5E70',
    hexLight: '#A4D3E0',
  },
};

export const SHOP_THEME_LIST: ShopTheme[] = Object.values(SHOP_THEMES);

export function getShopTheme(themeId?: string | null): ShopTheme {
  if (themeId && themeId in SHOP_THEMES) {
    return SHOP_THEMES[themeId as ShopThemeId];
  }
  return SHOP_THEMES.sage;
}

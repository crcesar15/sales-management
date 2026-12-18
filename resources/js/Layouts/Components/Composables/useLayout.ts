import { ref, watch } from "vue";

// ========================================
// Dark Mode Management
// ========================================
const isDarkMode = ref<boolean>(document.documentElement.classList.contains("app-dark"));

const setDarkMode = (enabled: boolean): void => {
  if (enabled === isDarkMode.value) return;

  if (!document.startViewTransition) {
    applyDarkMode(enabled);
    return;
  }

  document.startViewTransition(() => applyDarkMode(enabled));
};

const applyDarkMode = (enabled: boolean): void => {
  isDarkMode.value = enabled;
  document.documentElement.classList.toggle("app-dark", enabled);
};

const toggleDarkMode = (): void => {
  setDarkMode(!isDarkMode.value);
};

// ========================================
// Sidebar Collapse State
// ========================================
const SIDEBAR_KEY = "app-sidebar-collapsed";

const isSidebarCollapsed = ref(localStorage.getItem(SIDEBAR_KEY) === "true");

// Persist changes
watch(isSidebarCollapsed, (newValue) => {
  localStorage.setItem(SIDEBAR_KEY, String(newValue));
});

const toggleSidebar = (): void => {
  isSidebarCollapsed.value = !isSidebarCollapsed.value;
};

// ========================================
// Administrative workspace modes (CSS uses the same boundaries)
export type NavigationMode = "mobile" | "rail" | "wide";

export function navigationMode(width: number): NavigationMode {
  if (width < 768) return "mobile";
  if (width < 1280) return "rail";
  return "wide";
}

// ========================================
// Export Single Composable
// ========================================
export function useLayout() {
  return {
    // Dark mode
    isDarkMode,
    toggleDarkMode,
    setDarkMode,
    // Sidebar collapse
    isSidebarCollapsed,
    toggleSidebar,
  };
}

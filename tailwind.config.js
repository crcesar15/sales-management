/** @type {import('tailwindcss').Config} */
export default {
  theme: {
    extend: {
      // Keep the v3 shades used by existing templates. PrimeVue tokens come from PrimeUI.
      colors: {
        amber: { 50: "#fffbeb", 300: "#fcd34d", 400: "#fbbf24", 600: "#d97706", 700: "#b45309", 950: "#451a03" },
        blue: { 500: "#3b82f6" },
        gray: { 500: "#6b7280" },
        green: { 50: "#f0fdf4", 100: "#dcfce7", 300: "#86efac", 400: "#4ade80", 500: "#22c55e", 600: "#16a34a", 700: "#15803d", 950: "#052e16" },
        orange: { 50: "#fff7ed", 100: "#ffedd5", 200: "#fed7aa", 300: "#fdba74", 400: "#fb923c", 500: "#f97316", 600: "#ea580c", 700: "#c2410c", 800: "#9a3412", 900: "#7c2d12", 950: "#431407" },
        red: { 100: "#fee2e2", 300: "#fca5a5", 400: "#f87171", 500: "#ef4444", 600: "#dc2626", 700: "#b91c1c", 800: "#991b1b", 900: "#7f1d1d" },
        slate: { 50: "#f8fafc", 100: "#f1f5f9", 200: "#e2e8f0", 300: "#cbd5e1", 400: "#94a3b8", 500: "#64748b", 600: "#475569", 700: "#334155", 800: "#1e293b", 900: "#0f172a" },
        yellow: { 500: "#eab308" },
      },
    },
  },
};

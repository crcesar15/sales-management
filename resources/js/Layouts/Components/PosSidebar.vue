<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { Menu } from "primevue";
import type { MenuItem } from "primevue/menuitem";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { usePosLayout } from "@composables/usePosLayout";
import { useLayout } from "@layouts/Components/Composables/useLayout";
import { useAuth } from "@/Composables/useAuth";
import { useUserPreferences } from "@composables/useUserPreferences";

interface PosNavigationItem {
  key: string;
  label: string;
  icon: string;
  enabled: boolean;
  href?: string;
  active?: boolean;
  command?: () => void;
}

const { t } = useI18n();
const page = usePage();
const {
  isSidebarCollapsed,
  isCompactViewport,
  isMobileNavigationOpen,
  closeMobileNavigation,
  openCashMovementDialog,
  closeCashMovementDialog,
  canRecordCashMovement,
} = usePosLayout();
const { isDarkMode } = useLayout();
const { locale, migrateLegacyThemePreference, updateLocale, updateTheme } = useUserPreferences();
const { can } = useAuth();
const userMenu = ref();
const currentRouteName = computed(() => (page.url ? (route().current() ?? "") : ""));

const itemClass =
  "flex min-h-12 w-full items-center gap-3 rounded-md px-3 text-left text-base font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-primary-500";

const navigationItems = computed<PosNavigationItem[]>(() => [
  {
    key: "pos",
    label: t("POS"),
    icon: "fa fa-cash-register",
    enabled: true,
    href: route("pos"),
    active: ["pos", "pos.sales.edit", "pos.sales.payment", "pos.sales.completed"].includes(currentRouteName.value),
  },
  {
    key: "sales",
    label: t("Sales"),
    icon: "fa fa-receipt",
    enabled: true,
    href: route("pos.sales.index"),
    active: ["pos.sales.index", "pos.sales.show"].includes(currentRouteName.value),
  },
  {
    key: "customers",
    label: t("Customers"),
    icon: "fa fa-users",
    enabled: can("customer.view"),
    href: route("pos.customers.index"),
    active: currentRouteName.value.startsWith("pos.customers."),
  },
  {
    key: "product-gallery",
    label: t("Product Gallery"),
    icon: "fa fa-images",
    enabled: can("pos.access"),
    href: route("pos.product-gallery.index"),
    active: currentRouteName.value === "pos.product-gallery.index",
  },
  {
    key: "cash-movements",
    label: t("Cash movements"),
    icon: "fa fa-money-bill-transfer",
    enabled: canRecordCashMovement.value,
    command: openCashMovementDialog,
  },
]);

const userName = computed(() => {
  const user = page.props.auth?.user as { name?: string } | undefined;
  return user?.name || t("User");
});

const userInitial = computed(() => userName.value.charAt(0).toUpperCase());

const userMenuItems = computed<MenuItem[]>(() => [
  {
    label: isDarkMode.value ? t("Light Mode") : t("Dark Mode"),
    icon: isDarkMode.value ? "fa fa-sun" : "fa fa-moon",
    command: () => updateTheme(isDarkMode.value ? "light" : "dark"),
  },
  {
    label: t("Language"),
    icon: "fa fa-language",
    items: [
      {
        label: "English",
        icon: locale.value === "en" ? "fa fa-check" : undefined,
        command: () => updateLocale("en"),
      },
      {
        label: "Español",
        icon: locale.value === "es" ? "fa fa-check" : undefined,
        command: () => updateLocale("es"),
      },
    ],
  },
  { separator: true },
  {
    label: t("Logout"),
    icon: "fa fa-sign-out-alt",
    command: () => router.post(route("logout")),
  },
]);

function toggleUserMenu(event: Event): void {
  userMenu.value.toggle(event);
}

function openCashMovement(): void {
  closeMobileNavigation();
  openCashMovementDialog();
}

watch(canRecordCashMovement, (allowed) => {
  if (!allowed) closeCashMovementDialog();
});

onMounted(migrateLegacyThemePreference);
</script>

<template>
  <aside
    id="pos-sidebar"
    class="fixed bottom-0 left-0 top-14 z-[1001] flex w-72 -translate-x-full flex-col overflow-y-auto border-r border-surface-200 bg-surface-0 transition-transform duration-200 dark:border-surface-700 dark:bg-surface-900 lg:static lg:z-auto lg:translate-x-0 lg:overflow-hidden"
    :class="[isMobileNavigationOpen ? 'translate-x-0' : '', isSidebarCollapsed ? 'lg:w-16' : 'lg:w-60']"
    :aria-hidden="isCompactViewport && !isMobileNavigationOpen"
    :inert="isCompactViewport && !isMobileNavigationOpen"
  >
    <nav class="flex flex-1 flex-col gap-1 p-2" :aria-label="t('POS navigation')">
      <template v-for="item in navigationItems" :key="item.key">
        <Link
          v-if="item.enabled && item.href"
          :href="item.href"
          :class="[
            itemClass,
            isSidebarCollapsed && !isCompactViewport ? 'justify-center px-2' : '',
            item.active
              ? 'bg-primary-50 text-primary-700 dark:bg-primary-950 dark:text-primary-300'
              : 'text-surface-700 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-800',
          ]"
          :aria-label="item.label"
          :aria-current="item.active ? 'page' : undefined"
          :title="isSidebarCollapsed ? item.label : undefined"
          @click="closeMobileNavigation"
        >
          <i :class="item.icon" class="w-5 shrink-0 text-center" aria-hidden="true" />
          <span v-if="!isSidebarCollapsed || isCompactViewport" class="truncate">{{ item.label }}</span>
        </Link>

        <button
          v-else-if="item.enabled"
          v-ripple
          type="button"
          :class="[
            itemClass,
            isSidebarCollapsed && !isCompactViewport ? 'justify-center px-2' : '',
            'text-surface-700 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-800',
          ]"
          :aria-label="item.label"
          :title="isSidebarCollapsed ? item.label : undefined"
          @click="item.key === 'cash-movements' ? openCashMovement() : item.command?.()"
        >
          <i :class="item.icon" class="w-5 shrink-0 text-center" aria-hidden="true" />
          <span v-if="!isSidebarCollapsed || isCompactViewport" class="truncate">{{ item.label }}</span>
        </button>

        <button
          v-else
          type="button"
          disabled
          :class="[
            itemClass,
            isSidebarCollapsed && !isCompactViewport ? 'justify-center px-2' : '',
            'cursor-not-allowed text-surface-400 dark:text-surface-500',
          ]"
          :aria-label="item.label"
          :title="isSidebarCollapsed ? item.label : undefined"
        >
          <i :class="item.icon" class="w-5 shrink-0 text-center" aria-hidden="true" />
          <span v-if="!isSidebarCollapsed || isCompactViewport" class="truncate">{{ item.label }}</span>
        </button>
      </template>

      <div class="mt-auto border-t border-surface-200 pt-2 dark:border-surface-700">
        <Link
          v-ripple
          :href="route('home')"
          :class="[
            itemClass,
            isSidebarCollapsed && !isCompactViewport ? 'justify-center px-2' : '',
            'text-surface-600 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-surface-0',
          ]"
          :aria-label="t('Return to Dashboard')"
          :title="isSidebarCollapsed ? t('Return to Dashboard') : undefined"
          @click="closeMobileNavigation"
        >
          <i class="fa fa-arrow-left w-5 shrink-0 text-center" aria-hidden="true" />
          <span v-if="!isSidebarCollapsed || isCompactViewport" class="truncate">{{ t("Dashboard") }}</span>
        </Link>
      </div>
    </nav>

    <div class="border-t border-surface-200 p-2 dark:border-surface-700">
      <button
        v-ripple
        type="button"
        :class="[
          itemClass,
          isSidebarCollapsed && !isCompactViewport ? 'justify-center px-2' : '',
          'text-surface-600 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-surface-0',
        ]"
        :aria-label="t('User settings')"
        aria-haspopup="menu"
        :title="isSidebarCollapsed ? t('User settings') : undefined"
        @click="toggleUserMenu"
      >
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-600 text-sm font-semibold text-white">
          {{ userInitial }}
        </span>
        <span v-if="!isSidebarCollapsed || isCompactViewport" class="min-w-0 flex-1 truncate">{{ userName }}</span>
        <i v-if="!isSidebarCollapsed || isCompactViewport" class="fa fa-ellipsis-vertical shrink-0" aria-hidden="true" />
      </button>
      <Menu ref="userMenu" :model="userMenuItems" popup />
    </div>
  </aside>
</template>

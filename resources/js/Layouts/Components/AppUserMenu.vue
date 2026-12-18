<script setup lang="ts">
import { computed, onMounted, useId, useTemplateRef } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import Menu from "primevue/menu";
import type { MenuItem } from "primevue/menuitem";
import { useLayout } from "./Composables/useLayout";
import { useUserPreferences } from "@composables/useUserPreferences";

const { inline } = defineProps<{ compact?: boolean; inline?: boolean; inlineExpanded?: boolean }>();
const emit = defineEmits<{
  select: [];
  toggleInline: [];
  showHint: [event: Event, label: string];
  hideHint: [];
}>();
const inlineId = useId();

const page = usePage();
const { t } = useI18n();
const { isDarkMode } = useLayout();
const { locale, migrateLegacyThemePreference, updateLocale, updateTheme } = useUserPreferences();
const userMenu = useTemplateRef<{ toggle: (event: Event) => void }>("userMenu");

const userName = computed(() => {
  const user = page.props.auth?.user as { name?: string } | undefined;
  return user?.name || t("User");
});

const userInitial = computed(() => userName.value.charAt(0).toUpperCase());

const userMenuItems = computed<MenuItem[]>(() => [
  {
    key: "profile",
    label: t("Profile"),
    icon: "fa fa-user",
    command: () => router.visit(route("profile")),
  },
  { separator: true },
  {
    key: "theme",
    label: isDarkMode.value ? t("Light Mode") : t("Dark Mode"),
    icon: isDarkMode.value ? "fa fa-sun" : "fa fa-moon",
    command: () => updateTheme(isDarkMode.value ? "light" : "dark"),
  },
  {
    key: "language",
    label: t("Language"),
    icon: "fa fa-language",
    items: [
      {
        key: "en",
        label: "English",
        icon: locale.value === "en" ? "fa fa-check" : undefined,
        command: () => updateLocale("en"),
      },
      {
        key: "es",
        label: "Español",
        icon: locale.value === "es" ? "fa fa-check" : undefined,
        command: () => updateLocale("es"),
      },
    ],
  },
  { separator: true },
  {
    key: "logout",
    label: t("Logout"),
    icon: "fa fa-sign-out-alt",
    command: () => router.post(route("logout")),
  },
]);

const accountActions = computed(() => userMenuItems.value.filter((item) => !item.separator));

function toggleUserMenu(event: Event): void {
  if (inline) {
    emit("toggleInline");
  } else {
    emit("hideHint");
    userMenu.value?.toggle(event);
  }
}

function stopPopupEscape(event: KeyboardEvent): void {
  // PrimeVue handles dismissal and restores focus on this list.
  if (event.key === "Escape") event.stopPropagation();
}

function selectAccountAction(event: MouseEvent, item: MenuItem): void {
  emit("select");
  item.command?.({ originalEvent: event, item });
}

onMounted(() => {
  if (!inline) migrateLegacyThemePreference();
});
</script>

<template>
  <div class="app-user-menu" :class="{ 'app-user-menu-compact': compact }">
    <button
      v-ripple
      type="button"
      class="user-button"
      :aria-label="userName"
      :aria-expanded="inline ? inlineExpanded : undefined"
      :aria-controls="inline ? inlineId : undefined"
      @pointerenter="compact && emit('showHint', $event, userName)"
      @pointerleave="compact && emit('hideHint')"
      @focus="compact && emit('showHint', $event, userName)"
      @blur="compact && emit('hideHint')"
      @click="toggleUserMenu"
    >
      <span class="user-avatar" aria-hidden="true">{{ userInitial }}</span>
      <span v-if="!compact" class="user-info">
        <span class="user-name">{{ userName }}</span>
      </span>
      <i v-if="inline" class="fa fa-chevron-down inline-chevron" aria-hidden="true" />
    </button>
    <Menu
      v-if="!inline"
      ref="userMenu"
      :model="userMenuItems"
      :pt="{ list: { onKeydown: stopPopupEscape } }"
      class="app-user-menu-popup"
      popup
    />
    <ul v-else v-show="inlineExpanded" :id="inlineId" class="inline-account">
      <li v-for="action in accountActions" :key="action.key">
        <template v-if="action.items">
          <span class="inline-language">{{ action.label }}</span>
          <ul class="inline-account">
            <li v-for="language in action.items" :key="language.key">
              <button
                type="button"
                class="inline-account-action"
                :aria-pressed="!!language.icon"
                @click="selectAccountAction($event, language)"
              >
                <i :class="language.icon" aria-hidden="true" />
                {{ language.label }}
              </button>
            </li>
          </ul>
        </template>
        <button
          v-else
          type="button"
          class="inline-account-action"
          @click="selectAccountAction($event, action)"
        >
          <i :class="action.icon" aria-hidden="true" />
          {{ action.label }}
        </button>
      </li>
    </ul>
  </div>
</template>

<style lang="scss" scoped>
.app-user-menu {
  .user-button {
    display: flex;
    align-items: center;
    width: 100%;
    padding: 0.5rem;
    border: none;
    background: transparent;
    border-radius: var(--p-content-border-radius);
    cursor: pointer;
    transition: background 150ms ease;
    text-align: left;

    &:hover {
      background: var(--surface-hover);
    }

    &:focus-visible {
      outline: 2px solid var(--primary-color);
      outline-offset: -2px;
    }
  }

  .user-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 50%;
    background: var(--primary-color);
    color: var(--primary-contrast-color);
    font-size: 1rem;
    font-weight: 600;
    flex-shrink: 0;
  }

  .user-info {
    flex: 1;
    margin-left: 0.75rem;
    overflow: hidden;
    transition: opacity 200ms ease;
  }

  .user-name {
    display: block;
    font-size: 0.875rem;
    font-weight: 500;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
}

.inline-account {
  margin: 0;
  padding: 0 0 0 .75rem;
  list-style: none;
}

.inline-account-action {
  display: flex;
  align-items: center;
  gap: .75rem;
  width: 100%;
  min-height: 44px;
  padding: .5rem;
  border: none;
  border-radius: var(--p-content-border-radius);
  background: transparent;
  color: var(--text-color);
  cursor: pointer;
  text-align: start;

  i { width: 1.25rem; text-align: center; }
  &:hover { background: var(--surface-hover); }
  &:focus-visible { outline: 2px solid var(--primary-color); outline-offset: -2px; }
}

.inline-language {
  display: block;
  padding: .5rem;
  font-weight: 600;
}

.inline-chevron {
  padding-inline: .5rem;
  font-size: .75rem;
}

[aria-expanded='true'] .inline-chevron { transform: rotate(180deg); }

.app-user-menu-compact {
  .user-button {
    justify-content: center;
    width: 44px;
    height: 44px;
    padding: 0;
  }
}
</style>

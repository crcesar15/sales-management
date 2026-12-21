/**
 * First we will load all of this project's JavaScript dependencies which
 * includes Vue and other libraries. It is a great starting point when
 * building robust, powerful web applications using Vue and Laravel.
 */

import { createApp, type DefineComponent, h, watch } from "vue";
import { createPinia } from "pinia";
import { createI18n } from "vue-i18n";
import { createInertiaApp, usePage } from "@inertiajs/vue3";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import Ripple from "primevue/ripple";
import Tooltip from "primevue/tooltip";
import StyleClass from "primevue/styleclass";
import PrimeVue from "primevue/config";
import ToastService from "primevue/toastservice";
import ConfirmationService from "primevue/confirmationservice";
import { ZiggyVue } from "ziggy-js";
import { definePreset, usePreset } from "@primeuix/themes";
import Aura from "@primeuix/themes/aura";
import Can from "./Directives/can";
import { configureYupLocale } from "./validations/yupLocale";

import en from "../lang/en.json";
import es from "../lang/es.json";

document.addEventListener("focusin", (event: Event) => {
  if (event.target instanceof HTMLInputElement && event.target.classList.contains("p-inputnumber-input")) {
    event.target.select();
  }
});

const messages = {
  en,
  es,
};

const locale = document.documentElement.lang === "en" || document.documentElement.lang === "es" ? document.documentElement.lang : import.meta.env.VITE_APP_LOCALE ?? "es";

const AuraPreset = definePreset(Aura, {
  semantic: {
    primary: {
      50: "#edf3fa",
      100: "#cddcee",
      200: "#92b8da",
      300: "#4f8dbc",
      400: "#156fa8",
      500: "#00539b",
      600: "#003d74",
      700: "#002d57",
      800: "#00213f",
      900: "#00162b",
      950: "#000c19",
    },
    colorScheme: {
      light: {
        primary: {
          color: "{primary.500}",
          contrastColor: "#ffffff",
          hoverColor: "{primary.600}",
          activeColor: "{primary.700}",
        },
        highlight: {
          background: "{primary.50}",
          focusBackground: "{primary.100}",
          color: "{primary.700}",
          focusColor: "{primary.800}",
        },
      },
      dark: {
        primary: {
          color: "{primary.400}",
          contrastColor: "#ffffff",
          hoverColor: "{primary.300}",
          activeColor: "{primary.200}",
        },
        highlight: {
          background: "color-mix(in srgb, {primary.400}, transparent 84%)",
          focusBackground: "color-mix(in srgb, {primary.400}, transparent 76%)",
          color: "rgba(255,255,255,.87)",
          focusColor: "rgba(255,255,255,.87)",
        },
      },
    },
  },
});

function buttonColors(background: string, hoverBackground: string, activeBackground: string) {
  return {
    background,
    hoverBackground,
    activeBackground,
    borderColor: background,
    hoverBorderColor: hoverBackground,
    activeBorderColor: activeBackground,
  };
}

function feedbackColors(background: string, color: string, borderColor: string) {
  return { background, color, borderColor, closeButton: { focusRing: { color } } };
}

// Message and Toast expose the same severity color tokens.
const feedbackColorScheme = {
  light: {
    info: feedbackColors("{blue.50}", "{blue.700}", "{blue.200}"),
    success: feedbackColors("{green.50}", "{green.700}", "{green.200}"),
    warn: feedbackColors("{amber.50}", "{amber.800}", "{amber.200}"),
    error: feedbackColors("{red.50}", "{red.700}", "{red.200}"),
  },
  dark: {
    info: feedbackColors("color-mix(in srgb, {blue.500} 16%, {content.background})", "{blue.300}", "{blue.700}"),
    success: feedbackColors("color-mix(in srgb, {green.500} 16%, {content.background})", "{green.300}", "{green.700}"),
    warn: feedbackColors("color-mix(in srgb, {amber.500} 16%, {content.background})", "{amber.300}", "{amber.700}"),
    error: feedbackColors("color-mix(in srgb, {red.500} 16%, {content.background})", "{red.300}", "{red.700}"),
  },
};

const OperationalAuraPreset = definePreset(AuraPreset, {
  semantic: {
    focusRing: { width: "2px" },
    formField: {
      focusRing: {
        width: "{focus.ring.width}",
        style: "{focus.ring.style}",
        color: "{focus.ring.color}",
        offset: "0px",
      },
    },
    colorScheme: {
      light: {
        surface: Aura.semantic?.colorScheme?.dark?.surface,
        text: { color: "{surface.900}", mutedColor: "{surface.600}" },
        content: { borderColor: "{surface.300}" },
        overlay: {
          select: { borderColor: "{content.border.color}" },
          popover: { borderColor: "{content.border.color}" },
          modal: { borderColor: "{content.border.color}" },
        },
        formField: {
          background: "transparent",
          filledBackground: "{form.field.background}",
          filledHoverBackground: "{form.field.background}",
          filledFocusBackground: "{form.field.background}",
          borderColor: "#8a8a93",
          hoverBorderColor: "{surface.600}",
          invalidBorderColor: "{red.600}",
          color: "{text.color}",
          placeholderColor: "{text.muted.color}",
          floatLabelColor: "{text.muted.color}",
          floatLabelActiveColor: "{text.muted.color}",
          iconColor: "{text.muted.color}",
        },
      },
      dark: {
        primary: {
          color: "{primary.200}",
          contrastColor: "{surface.900}",
          hoverColor: "{primary.100}",
          activeColor: "{primary.50}",
        },
        highlight: { color: "{text.color}", focusColor: "{text.color}" },
        text: { color: "{surface.50}", hoverColor: "{surface.50}" },
        formField: {
          background: "transparent",
          filledBackground: "{form.field.background}",
          filledHoverBackground: "{form.field.background}",
          filledFocusBackground: "{form.field.background}",
          borderColor: "{surface.500}",
          hoverBorderColor: "{surface.400}",
          color: "{text.color}",
        },
      },
    },
  },
  components: {
    button: {
      root: { label: { fontWeight: "600" } },
      colorScheme: {
        light: {
          root: {
            success: { ...buttonColors("{green.700}", "{green.800}", "{green.900}"), focusRing: { color: "{green.700}" } },
            danger: { ...buttonColors("{red.700}", "{red.800}", "{red.900}"), focusRing: { color: "{red.700}" } },
          },
          outlined: { danger: { color: "{red.700}", borderColor: "{red.600}" } },
          text: { danger: { color: "{red.700}" } },
        },
        dark: {
          root: { primary: buttonColors("{primary.300}", "{primary.200}", "{primary.100}") },
          outlined: { primary: { borderColor: "{primary.300}" } },
        },
      },
    },
    badge: {
      colorScheme: {
        light: {
          info: { color: "{text.color}" },
          success: { color: "{text.color}" },
          warn: { background: "{amber.500}", color: "{text.color}" },
          danger: { color: "{text.color}" },
        },
      },
    },
    card: {
      root: { borderRadius: "{border.radius.lg}", shadow: "none" },
      body: { padding: "1rem" },
      title: { fontWeight: "600" },
    },
    datatable: {
      header: {
        padding: "0.75rem 0",
        sm: { padding: "0.375rem 0" },
        lg: { padding: "1rem 0" },
      },
      colorScheme: { dark: { root: { borderColor: "{content.border.color}" } } },
    },
    message: { colorScheme: feedbackColorScheme },
    tag: {
      colorScheme: {
        light: { warn: { background: "{amber.100}", color: "{amber.800}" } },
        dark: { warn: { background: feedbackColorScheme.dark.warn.background, color: feedbackColorScheme.dark.warn.color } },
      },
    },
    toast: { colorScheme: feedbackColorScheme },
  },
});

const isOperationalPage = (component: string) => !component.startsWith("Auth/");

// Inertia can enter or leave Auth without requesting a new Blade document.
const authFont = document.createElement("link");
authFont.rel = "stylesheet";
authFont.href = "https://fonts.cdnfonts.com/css/lato";

function selectPreset(operational: boolean) {
  if (operational) authFont.remove();
  else document.head.append(authFont);
  document.documentElement.classList.toggle("app-operational", operational);
  return operational ? OperationalAuraPreset : AuraPreset;
}

const i18n = createI18n({
  locale,
  fallbackLocale: import.meta.env.VITE_APP_FALLBACK_LOCALE ?? "en",
  messages,
  legacy: false,
});

configureYupLocale(i18n.global.t);

// pages
const pages: Record<symbol, Promise<DefineComponent> | (() => Promise<DefineComponent>)> = import.meta.glob("./Pages/**/*.vue");

createInertiaApp({
  progress: {
    color: "#00539b",
  },
  resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, pages),
  setup({ el, App, props, plugin }) {
    const initialComponent = props.initialPage.component;
    const preset = selectPreset(isOperationalPage(initialComponent));

    createApp({
      setup() {
        const page = usePage();
        // Track component swaps, including history and replace visits, before the next page renders.
        watch(
          () => isOperationalPage(page.component ?? initialComponent),
          (operational) => usePreset(selectPreset(operational)),
          { flush: "sync" },
        );
        return () => h(App, props);
      },
    })
      .use(plugin)
      .use(createPinia())
      .use(i18n)
      .use(ZiggyVue)
      .use(PrimeVue, {
        ripple: true,
        inputStyle: "outlined",
        theme: {
          preset,
          options: {
            darkModeSelector: ".app-dark",
          },
        },
      })
      .use(ToastService)
      .use(ConfirmationService)
      .directive("ripple", Ripple)
      .directive("styleclass", StyleClass)
      .directive("tooltip", Tooltip)
      .directive("can", Can)
      .mount(el);
  },
});

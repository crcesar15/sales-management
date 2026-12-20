<script lang="ts">
let activeHelp: { close: () => void; isPinned: () => boolean } | undefined;
</script>

<script setup lang="ts">
import { Popover } from "primevue";
import { computed, onBeforeUnmount, ref, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";

const { id, label, message, missing, disabled } = defineProps<{
  id: string;
  label: string;
  message?: string;
  missing?: boolean;
  disabled?: boolean;
}>();

const { t } = useI18n();
const name = computed(() => `${t("Error")}: ${label}`);
const popover = useTemplateRef<InstanceType<typeof Popover>>("popover");
const trigger = useTemplateRef<HTMLButtonElement>("trigger");
const opened = ref(false);
let pinned = false;
let leaveTimer: ReturnType<typeof setTimeout> | undefined;
const help = { close, isPinned: () => pinned };

function cancelLeave() {
  clearTimeout(leaveTimer);
}

function reset() {
  cancelLeave();
  document.removeEventListener("keydown", dismissOnEscape, true);
  opened.value = false;
  pinned = false;
  if (activeHelp === help) activeHelp = undefined;
}

function close() {
  reset();
  popover.value?.hide();
}

function dismissOnEscape(event: KeyboardEvent) {
  if (event.key !== "Escape") return;
  // Let the enclosing product sheet know this Escape dismissed help, without stopping propagation.
  if (trigger.value?.closest(".reception-product-sheet")) event.preventDefault();
  close();
}

function open(event: Event, intent: "hover" | "focus" | "pin") {
  cancelLeave();
  if (disabled || !message || missing) return;
  if (activeHelp && activeHelp !== help) {
    if (activeHelp.isPinned() && intent === "hover") return;
    activeHelp.close();
  }
  activeHelp = help;
  if (!opened.value) {
    popover.value?.show(event, trigger.value);
    document.addEventListener("keydown", dismissOnEscape, true);
    opened.value = true;
  }
  pinned ||= intent === "pin";
}

function activate(event: MouseEvent) {
  if (pinned) close();
  else open(event, "pin");
}

function leave() {
  if (pinned || document.activeElement === trigger.value) return;
  cancelLeave();
  // Allow the pointer to cross PrimeVue's small gap between the trigger and its portalled content.
  leaveTimer = setTimeout(close, 120);
}

watch(() => [message, missing, disabled], close);
onBeforeUnmount(reset);
</script>

<template>
  <span v-if="message" :id="id" class="sr-only">{{ message }}</span>
  <button
    v-if="message && !missing" ref="trigger" type="button" class="error-help-trigger text-red-700 dark:text-red-300" :aria-label="name"
    aria-haspopup="dialog" :aria-expanded="opened" :aria-controls="opened ? `${id}-popover` : undefined" :disabled="disabled"
    @pointerenter="(event) => { if (event.pointerType !== 'touch') open(event, 'hover'); }" @pointerleave="leave"
    @focus="open($event, 'focus')" @blur="() => { if (!pinned) close(); }" @mousedown.prevent @click="activate" @keydown.tab="close"
  >
    <i class="fa fa-circle-exclamation" aria-hidden="true" />
  </button>
  <Popover
    v-if="message && !missing" ref="popover" append-to="body" :close-on-escape="false"
    :pt="{ root: { id: `${id}-popover`, 'aria-label': name, 'aria-modal': false, class: 'max-w-[min(24rem,calc(100vw-2rem))]' }, content: { onPointerenter: cancelLeave, onPointerleave: leave } }"
    @hide="reset"
  >
    <p class="whitespace-normal wrap-anywhere">{{ message }}</p>
  </Popover>
</template>

<style scoped>
.error-help-trigger {
  display: inline-grid;
  place-items: center;
  flex: none;
  width: 2.75rem;
  height: 2.75rem;
  min-width: 44px;
  min-height: 44px;
  border-radius: var(--p-form-field-border-radius);
}
.error-help-trigger:hover { background: var(--p-content-hover-background); }
.error-help-trigger:focus-visible { outline: 2px solid var(--p-focus-ring-color); outline-offset: 1px; }
</style>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, shallowRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { Button, Card, InputText, Toast, useToast } from "primevue";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, ref as yupRef, string } from "yup";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import en from "../../../lang/en.json";
import es from "../../../lang/es.json";

type PasswordField = "current_password" | "password" | "password_confirmation";
type ServerErrors = Partial<Record<PasswordField, string | string[]>>;
const props = defineProps<{ locale: "en" | "es"; errors?: ServerErrors }>();
const { t } = useI18n({
  useScope: "local",
  inheritLocale: false,
  locale: props.locale,
  messages: { en, es },
});
const toast = useToast();
const saving = shallowRef(false);
const signingOut = shallowRef(false);
const formElement = shallowRef<HTMLFormElement | null>(null);
const serverFieldErrors = shallowRef<Partial<Record<PasswordField, string>>>({});
const passwordFields: PasswordField[] = ["current_password", "password", "password_confirmation"];
function setServerFieldErrors(source: ServerErrors) {
  const normalized: Partial<Record<PasswordField, string>> = {};
  for (const field of passwordFields) {
    const value = source[field];
    const message = Array.isArray(value) ? value[0] : value;
    if (typeof message === "string" && message) normalized[field] = localizeServerError(message);
  }
  serverFieldErrors.value = normalized;
}
watch(() => props.errors, (value) => setServerFieldErrors(value ?? {}), { immediate: true });
let previousDocumentLanguage = "";
onMounted(() => {
  previousDocumentLanguage = document.documentElement.lang;
  document.documentElement.lang = props.locale;
  if (Object.keys(serverFieldErrors.value).length) focusInvalid();
});
const minimumPasswordLength = 8;
const { defineField, errors: clientErrors, handleSubmit, resetForm } = useForm({
  validationSchema: toTypedSchema(object({
    current_password: string().required(t("validations.required")),
    password: string().required(t("validations.required")).min(minimumPasswordLength, t("validations.minLength", { min: minimumPasswordLength })).test("different-password", t("Choose a password different from your current password."), function (value) {
      return !value || !this.parent.current_password || value !== this.parent.current_password;
    }),
    password_confirmation: string().required(t("validations.required")).oneOf([yupRef("password")], t("Passwords must match")),
  })),
  initialValues: { current_password: "", password: "", password_confirmation: "" },
});
const [currentPassword, currentAttrs] = defineField("current_password");
const [password, passwordAttrs] = defineField("password");
const [confirmation, confirmationAttrs] = defineField("password_confirmation");
const fieldErrors = computed(() => ({
  current_password: clientErrors.value.current_password || serverFieldErrors.value.current_password,
  password: clientErrors.value.password || serverFieldErrors.value.password,
  password_confirmation: clientErrors.value.password_confirmation || serverFieldErrors.value.password_confirmation,
}));
function clearServerError(field: PasswordField) {
  if (serverFieldErrors.value[field]) {
    const next = { ...serverFieldErrors.value };
    delete next[field];
    serverFieldErrors.value = next;
  }
}
watch(currentPassword, () => clearServerError("current_password"), { flush: "sync" });
watch(password, () => clearServerError("password"), { flush: "sync" });
watch(confirmation, () => clearServerError("password_confirmation"), { flush: "sync" });
function focusInvalid() {
  const count = passwordFields.filter(field => fieldErrors.value[field]).length;
  if (count) toast.add({ severity: "error", summary: t("{count} fields need attention", count), life: 3000 });
  void nextTick(() => {
    const first = formElement.value?.querySelector<HTMLInputElement>("input.p-invalid");
    first?.focus({ preventScroll: true });
    first?.scrollIntoView({ block: "center" });
  });
}

const validateAndSubmit = handleSubmit((values) => {
  if (saving.value || signingOut.value) return;
  saving.value = true;
  router.patch(route("password.change-required.update"), values, {
    onError: (serverErrors) => {
      setServerFieldErrors(serverErrors);
      focusInvalid();
    },
    onSuccess: () => { serverFieldErrors.value = {}; resetForm(); },
    onFinish: () => { saving.value = false; },
  });
}, focusInvalid);

function submit() {
  if (saving.value || signingOut.value) return;
  serverFieldErrors.value = {};
  void validateAndSubmit();
}

function logout() {
  if (saving.value || signingOut.value) return;
  signingOut.value = true;
  serverFieldErrors.value = {};
  resetForm();
  router.post(route("logout"), {}, { onFinish: () => { signingOut.value = false; } });
}

function localizeServerError(message: string): string {
  if (message === "The current password is incorrect." || message === "The new password must differ from the current password.") {
    return t(message);
  }
  return message;
}

onBeforeUnmount(() => {
  serverFieldErrors.value = {};
  resetForm();
  if (document.documentElement.lang === props.locale) document.documentElement.lang = previousDocumentLanguage;
});
</script>

<template>
  <main :lang="props.locale" class="required-password-page min-h-screen px-4 py-8">
    <Toast position="top-center" :pt="{ root: { class: 'max-w-[calc(100vw-2rem)] !top-[calc(1rem+env(safe-area-inset-top))]' } }" />
    <div class="mx-auto w-full max-w-xl">
      <h1 class="mb-3 text-2xl font-bold">{{ t("Change your password") }}</h1>
      <p class="required-password-muted mb-6">
        {{ t("Your password is temporary. Choose a new password before continuing.") }}
      </p>
      <Card class="required-password-card">
        <template #content>
          <form ref="formElement" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
            <p class="required-password-muted text-sm">{{ t("* Required fields") }}</p>
            <div class="flex flex-col gap-2">
              <label for="current-password" class="text-sm font-medium">{{ t("Current password") }} <span aria-hidden="true">*</span></label>
              <InputText class="required-password-input" id="current-password" v-model="currentPassword" v-bind="currentAttrs" name="current_password" type="password" autocomplete="current-password" required :invalid="!!fieldErrors.current_password" :aria-invalid="!!fieldErrors.current_password" :aria-describedby="fieldErrors.current_password ? 'current-password-error' : undefined" />
              <small v-if="fieldErrors.current_password" id="current-password-error" class="required-password-error text-sm">
                <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ fieldErrors.current_password }}
              </small>
            </div>
            <div class="flex flex-col gap-2">
              <label for="new-password" class="text-sm font-medium">{{ t("New Password") }} <span aria-hidden="true">*</span></label>
              <InputText class="required-password-input" id="new-password" v-model="password" v-bind="passwordAttrs" name="password" type="password" autocomplete="new-password" required :invalid="!!fieldErrors.password" :aria-invalid="!!fieldErrors.password" :aria-describedby="fieldErrors.password ? 'new-password-help new-password-error' : 'new-password-help'" />
              <small id="new-password-help" class="required-password-muted text-sm">{{ t("validations.minLength", { min: minimumPasswordLength }) }}. {{ t("Choose a password different from your current password.") }}</small>
              <small v-if="fieldErrors.password" id="new-password-error" class="required-password-error text-sm">
                <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ fieldErrors.password }}
              </small>
            </div>
            <div class="flex flex-col gap-2">
              <label for="confirm-password" class="text-sm font-medium">{{ t("Confirm Password") }} <span aria-hidden="true">*</span></label>
              <InputText class="required-password-input" id="confirm-password" v-model="confirmation" v-bind="confirmationAttrs" name="password_confirmation" type="password" autocomplete="new-password" required :invalid="!!fieldErrors.password_confirmation" :aria-invalid="!!fieldErrors.password_confirmation" :aria-describedby="fieldErrors.password_confirmation ? 'confirm-password-error' : undefined" />
              <small v-if="fieldErrors.password_confirmation" id="confirm-password-error" class="required-password-error text-sm">
                <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ fieldErrors.password_confirmation }}
              </small>
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-3">
              <Button class="required-password-action required-password-save" type="submit" :label="t(saving ? 'Saving…' : 'Save')" :loading="saving" :disabled="saving || signingOut" />
              <Button class="required-password-action required-password-sign-out" type="button" :label="t('Sign out')" severity="secondary" outlined :loading="signingOut" :disabled="saving || signingOut" @click="logout" />
            </div>
          </form>
        </template>
      </Card>
    </div>
  </main>
</template>

<style scoped>
/* Auth uses Aura's Slate surfaces in light mode. Apply the design roles only here. */
.required-password-page {
  --required-ground: var(--p-zinc-100);
  --required-card: var(--p-surface-0);
  --required-ink: var(--p-zinc-900);
  --required-muted: var(--p-zinc-600);
  --required-separator: var(--p-zinc-300);
  --required-control-border: #8a8a93;
  --required-error: var(--p-red-700);
  --required-focus: var(--p-primary-500);
  --required-primary: var(--p-primary-500);
  --required-primary-hover: var(--p-primary-600);
  --required-primary-active: var(--p-primary-700);
  --required-primary-ink: var(--p-surface-0);
  --required-secondary-hover: var(--p-zinc-100);
  --required-secondary-active: var(--p-zinc-200);
  --required-control-radius: 6px;
  background: var(--required-ground);
  color: var(--required-ink);
  font-family: "Atkinson Hyperlegible Next", system-ui, sans-serif;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.app-dark .required-password-page {
  --required-ground: var(--p-zinc-950);
  --required-card: var(--p-zinc-900);
  --required-ink: var(--p-zinc-50);
  --required-muted: var(--p-zinc-400);
  --required-separator: var(--p-zinc-700);
  --required-control-border: var(--p-zinc-500);
  --required-error: var(--p-red-400);
  --required-focus: var(--p-primary-300);
  --required-primary: var(--p-primary-300);
  --required-primary-hover: var(--p-primary-200);
  --required-primary-active: var(--p-primary-100);
  --required-primary-ink: var(--p-zinc-900);
  --required-secondary-hover: var(--p-zinc-800);
  --required-secondary-active: var(--p-zinc-700);
  color-scheme: dark;
}

.required-password-muted {
  color: var(--required-muted);
}

.required-password-error {
  color: var(--required-error);
}

.required-password-card {
  --p-card-background: var(--required-card);
  --p-card-color: var(--required-ink);
  --p-card-body-padding: 1rem;
  --p-card-border-radius: 8px;
  --p-card-shadow: none;
  border: 1px solid var(--required-separator);
}

.required-password-input,
.required-password-action {
  min-block-size: max(44px, 2.75rem);
}

.required-password-input {
  --p-inputtext-background: var(--required-ground);
  --p-inputtext-color: var(--required-ink);
  --p-inputtext-border-radius: var(--required-control-radius);
  --p-inputtext-border-color: var(--required-control-border);
  --p-inputtext-hover-border-color: var(--required-muted);
  --p-inputtext-invalid-border-color: var(--required-error);
  --p-inputtext-focus-border-color: var(--required-focus);
  --p-inputtext-focus-ring-width: 2px;
  --p-inputtext-focus-ring-style: solid;
  --p-inputtext-focus-ring-color: var(--required-focus);
  --p-inputtext-focus-ring-offset: 0px;
  width: 100%;
  min-width: 0;
}

.required-password-action {
  --p-button-border-radius: var(--required-control-radius);
  --p-button-label-font-weight: 600;
  --p-button-padding-x: 1.125rem;
  --p-button-padding-y: 0.625rem;
  --p-button-focus-ring-width: 2px;
  --p-button-focus-ring-style: solid;
  --p-button-focus-ring-offset: 2px;
  min-inline-size: 44px;
  max-inline-size: 100%;
}

.required-password-save {
  --p-button-primary-background: var(--required-primary);
  --p-button-primary-hover-background: var(--required-primary-hover);
  --p-button-primary-active-background: var(--required-primary-active);
  --p-button-primary-border-color: var(--required-primary);
  --p-button-primary-hover-border-color: var(--required-primary-hover);
  --p-button-primary-active-border-color: var(--required-primary-active);
  --p-button-primary-color: var(--required-primary-ink);
  --p-button-primary-hover-color: var(--required-primary-ink);
  --p-button-primary-active-color: var(--required-primary-ink);
  --p-button-primary-focus-ring-color: var(--required-focus);
}

.required-password-sign-out {
  --p-button-outlined-secondary-color: var(--required-ink);
  --p-button-outlined-secondary-border-color: var(--required-control-border);
  --p-button-outlined-secondary-hover-background: var(--required-secondary-hover);
  --p-button-outlined-secondary-active-background: var(--required-secondary-active);
  --p-button-secondary-focus-ring-color: var(--required-focus);
}

@media (prefers-reduced-motion: reduce) {
  .required-password-input {
    --p-inputtext-transition-duration: 0s;
  }

  .required-password-action {
    --p-button-transition-duration: 0s;
  }

  .required-password-action :deep(.p-ink) {
    display: none;
  }

  .required-password-action :deep(.p-button-loading-icon) {
    animation: none;
  }
}
</style>

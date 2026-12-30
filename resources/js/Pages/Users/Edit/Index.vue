<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, shallowRef, watch } from "vue";
import { Button, Checkbox, MultiSelect, Card, InputText, Select, DatePicker, Password, useToast } from "primevue";

import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string, array, number, date, ref as yupRef } from "yup";
import { route } from "ziggy-js";
import moment from "moment-timezone";
import type { RoleResponse } from "@/Types/role-types";
import type { UserResponse } from "@/Types/user-types";
import AppLayout from "@layouts/admin.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";

// Layout
defineOptions({ layout: AppLayout });
// Props from Inertia
const props = defineProps<{
  user: UserResponse;
  availableRoles: RoleResponse[];
}>();
// Set composables
const toast = useToast();
const { t } = useI18n();
const { parseDateOnly, toDateOnly, datePickerFormat } = useDatetimeFormatter();
const saving = shallowRef(false);
const requirePasswordChange = shallowRef(false);
const formElement = shallowRef<HTMLFormElement | null>(null);
const invalidDateText = shallowRef("");
const dateFormat = computed(() => datePickerFormat.value.toUpperCase().replace("YY", "YYYY"));

const passwordToggleSlots = ["unmaskicon", "maskicon"] as const;
function togglePassword(event: MouseEvent, toggle: () => void) {
  const field = (event.currentTarget as HTMLButtonElement).parentElement;
  toggle();
  // PrimeVue replaces the button when it switches slots.
  void nextTick(() => field?.querySelector<HTMLButtonElement>(".password-toggle")?.focus({ preventScroll: true }));
}

// Schema
const schema = toTypedSchema(
  object({
    first_name: string().required().max(50),
    last_name: string().required().max(50),
    email: string().required().email().max(100),
    username: string()
      .required()
      .min(6)
      .max(50)
      .matches(/^[a-zA-Z0-9_.-]*$/, t("Username can only contain letters, numbers, dots, dashes and underscores")),
    phone: string().nullable().optional(),
    status: string().required().oneOf(["active", "inactive"]),
    date_of_birth: date().nullable().optional(),
    roles: array().of(number().required()).required().min(1, t("At least one role is required")),
    password: string().transform((value) => value === "" ? null : value).nullable().optional().min(8),
    password_confirmation: string()
      .nullable()
      .optional()
      .when("password", {
        is: (val: string | null | undefined) => val != null && val.length >= 8,
        then: (s) =>
          s
            .required()
            .min(8)
            .oneOf([yupRef("password")], t("Passwords must match")),
        otherwise: (s) => s.nullable().optional(),
      }),
  }),
);

const { handleSubmit, errors, defineField, isSubmitting, setErrors, submitCount, meta, isFieldTouched } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: {
    first_name: props.user.first_name,
    last_name: props.user.last_name,
    email: props.user.email,
    username: props.user.username,
    phone: props.user.phone ?? "",
    status: props.user.status,
    date_of_birth: parseDateOnly(props.user.date_of_birth),
    roles: (props.user.roles as RoleResponse[]).map((role) => role.id),
  },
});

let saved = false;
let stopBefore: (() => void) | undefined;
const isDirty = () => !saved && (meta.value.dirty || !!invalidDateText.value);
const mayLeave = () => saved || (!saving.value && !isSubmitting.value &&
  (!isDirty() || window.confirm(t("You have unsaved changes. Leave this page without saving?"))));

// Inertia's before event does not cover browser history traversal.
const navigation = (window as Window & { navigation?: EventTarget }).navigation;
function guardHistory(event: Event) {
  if (event.cancelable && "navigationType" in event && event.navigationType === "traverse" && !mayLeave()) {
    event.preventDefault();
  }
}

function beforeUnload(event: BeforeUnloadEvent) {
  if (!isDirty()) return;
  event.preventDefault();
  event.returnValue = true;
}

onMounted(() => {
  stopBefore = router.on("before", ({ detail: { visit } }) => {
    if (visit.method === "get" && !visit.async) return mayLeave();
  });
  navigation?.addEventListener("navigate", guardHistory);
  window.addEventListener("beforeunload", beforeUnload);
});
onUnmounted(() => {
  stopBefore?.();
  navigation?.removeEventListener("navigate", guardHistory);
  window.removeEventListener("beforeunload", beforeUnload);
});

const dateError = computed(() => {
  if (invalidDateText.value && (isFieldTouched("date_of_birth") || submitCount.value > 0)) {
    return t("Enter a valid date in {format} format.", { format: dateFormat.value });
  }
  return errors.value.date_of_birth;
});
const isIndexedRole = (key: string) => /^roles(?:\.\d+|\[\d+\])$/.test(key);
const rolesError = computed(() => errors.value.roles ??
  Object.entries(errors.value).find(([key]) => isIndexedRole(key))?.[1]);

// Control order is shared by the stacked and side-by-side layouts.
const invalidFields = computed(() => [
  ["first-name", errors.value.first_name],
  ["last-name", errors.value.last_name],
  ["email", errors.value.email],
  ["phone", errors.value.phone],
  ["date-of-birth", dateError.value],
  ["status", errors.value.status],
  ["roles", rolesError.value],
  ["username", errors.value.username],
  ["password", errors.value.password],
  ["password-confirmation", errors.value.password_confirmation],
].filter(([, error]) => !!error));

function notifyInvalidSubmit() {
  return nextTick(() => {
    const count = invalidFields.value.length;
    toast.add({
      severity: "warn",
      summary: count ? t("{count} fields need attention", count) : Object.values(errors.value).find(Boolean) ?? t("Please review the errors in the form"),
      life: 3000,
    });

    const firstId = invalidFields.value[0]?.[0];
    if (!firstId) return;
    const element = formElement.value?.querySelector<HTMLElement>(`#${firstId}`);
    element?.focus({ preventScroll: true });
    element?.scrollIntoView({ block: "center" });
  });
}

const [firstName, firstNameAttrs] = defineField("first_name");
const [lastName, lastNameAttrs] = defineField("last_name");
const [email, emailAttrs] = defineField("email");
const [username, usernameAttrs] = defineField("username");
const [phone, phoneAttrs] = defineField("phone");
const [status, statusAttrs] = defineField("status");
const [dateOfBirth, dateOfBirthAttrs] = defineField("date_of_birth");
const [roles, rolesAttrs] = defineField("roles");
const [password, passwordAttrs] = defineField("password");
const [passwordConfirmation, passwordConfirmationAttrs] = defineField("password_confirmation");

function onDateInput(event: Event) {
  const { value } = event.target as HTMLInputElement;
  invalidDateText.value = value && !moment(value, dateFormat.value, true).isValid() ? value : "";
}

function retainInvalidDate(event: Event) {
  const input = event.target as HTMLInputElement;
  if (invalidDateText.value) void nextTick(() => {
    // DatePicker restores the last parsed value on blur; keep the text to let users correct it.
    if (invalidDateText.value) input.value = invalidDateText.value;
  });
}

watch(password, (value) => {
  if (!value) requirePasswordChange.value = false;
}, { flush: "sync" });

// Submit
const submit = handleSubmit((values) => {
  if (saving.value) return;
  if (invalidDateText.value) return notifyInvalidSubmit();
  saving.value = true;
  const dateValue = values.date_of_birth instanceof Date ? toDateOnly(values.date_of_birth) : (values.date_of_birth ?? null);

  const { password: replacement, password_confirmation: confirmation, ...otherValues } = values;
  const payload = {
    ...otherValues,
    date_of_birth: dateValue,
    ...(replacement ? { password: replacement, password_confirmation: confirmation, require_password_change: requirePasswordChange.value } : {}),
  };

  router.put(route("users.update", props.user.id), payload, {
    onSuccess: () => {
      saved = true;
      router.visit(route("users"));
    },
    onError: (errs) => {
      const fieldErrors = { ...errs };
      for (const [key, message] of Object.entries(errs)) {
        if (!isIndexedRole(key)) continue;
        fieldErrors.roles ??= message;
        delete fieldErrors[key];
      }
      setErrors(fieldErrors);
      void notifyInvalidSubmit();
    },
    onFinish: () => { saving.value = false; },
  });
}, notifyInvalidSubmit);
</script>

<template>
  <div class="admin-form-page flex min-w-0 flex-1 flex-col">
    <AdminPageHeader
      :compact-title="`${t('Edit user')} #${props.user.id}`"
      :title="`${t('Edit User')} #${props.user.id}`"
      :may-leave="navigation ? undefined : mayLeave"
      :navigation-disabled="saving || isSubmitting"
      class="users-page-header mb-3"
    />
    <form id="user-edit-form" ref="formElement" class="@container grid min-w-0 grid-cols-2 items-start gap-x-4 wrap-anywhere" novalidate @submit.prevent="submit">
      <p class="col-span-full mb-3 text-sm text-surface-600 dark:text-surface-300">{{ t("* Required fields") }}</p>
      <Card class="col-span-full mb-4 border border-surface-200 dark:border-surface-700 !shadow-none">
        <template #title><h2>{{ t("Personal information") }}</h2></template>
        <template #content>
          <div class="grid grid-cols-1 gap-x-4 @xl:grid-cols-2">
            <div class="min-w-0">
              <div class="flex min-w-0 flex-col gap-2 mb-3">
                <label for="first-name" class="text-sm font-medium">{{ t("First Name") }} <span aria-hidden="true">*</span></label>
                <InputText
                  id="first-name"
                  v-model="firstName"
                  v-bind="firstNameAttrs"
                  class="w-full min-w-0"
                  autocomplete="off"
                  required :aria-invalid="!!errors.first_name" :aria-describedby="errors.first_name ? 'first-name-error' : undefined"
                  :class="{ 'p-invalid': submitCount > 0 && !!errors.first_name }"
                />
                <small v-if="submitCount > 0 && errors.first_name" id="first-name-error" class="text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.first_name }}
                </small>
              </div>
            </div>
            <div class="min-w-0">
              <div class="flex min-w-0 flex-col gap-2 mb-3">
                <label for="last-name" class="text-sm font-medium">{{ t("Last Name") }} <span aria-hidden="true">*</span></label>
                <InputText
                  id="last-name"
                  v-model="lastName"
                  v-bind="lastNameAttrs"
                  class="w-full min-w-0"
                  autocomplete="off"
                  required :aria-invalid="!!errors.last_name" :aria-describedby="errors.last_name ? 'last-name-error' : undefined"
                  :class="{ 'p-invalid': submitCount > 0 && !!errors.last_name }"
                />
                <small v-if="submitCount > 0 && errors.last_name" id="last-name-error" class="text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.last_name }}
                </small>
              </div>
            </div>
          </div>
          <div class="flex min-w-0 flex-col gap-2 mb-3">
            <label for="email" class="text-sm font-medium">{{ t("Email") }} <span aria-hidden="true">*</span></label>
            <InputText
              id="email"
              v-model="email"
              v-bind="emailAttrs"
              inputmode="email"
              class="w-full min-w-0"
              autocomplete="off"
              required :aria-invalid="!!errors.email" :aria-describedby="errors.email ? 'email-error' : undefined"
              :class="{ 'p-invalid': submitCount > 0 && !!errors.email }"
            />
            <small v-if="submitCount > 0 && errors.email" id="email-error" class="text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.email }}
            </small>
          </div>
        </template>
      </Card>
      <Card class="col-span-full mb-4 border border-surface-200 dark:border-surface-700 !shadow-none">
        <template #title>
          <h2>{{ t("Additional Information") }}</h2>
        </template>
        <template #content>
          <div class="grid grid-cols-1 gap-x-4 @xl:grid-cols-2">
            <div class="min-w-0">
              <div class="flex min-w-0 flex-col gap-2 mb-3">
                <label for="phone" class="text-sm font-medium">{{ t("Phone Number") }}</label>
                <InputText id="phone" v-model="phone" v-bind="phoneAttrs" inputmode="tel" class="w-full min-w-0" autocomplete="off" :invalid="!!errors.phone" :aria-invalid="!!errors.phone" :aria-describedby="errors.phone ? 'phone-error' : undefined" />
                <small v-if="errors.phone" id="phone-error" class="text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.phone }}
                </small>
              </div>
            </div>
            <div class="min-w-0">
              <div class="flex min-w-0 flex-col gap-2 mb-3">
                <label for="date-of-birth" class="text-sm font-medium">{{ t("Date of Birth") }}</label>
                <DatePicker
                  input-id="date-of-birth"
                  v-model="dateOfBirth"
                  v-bind="dateOfBirthAttrs"
                  class="w-full min-w-0"
                  :date-format="datePickerFormat"
                  :show-on-focus="false"
                  :invalid="!!dateError"
                  :pt="{
                    pcInputText: { root: { class: 'min-w-0', inputmode: 'text', ...(invalidDateText ? { value: invalidDateText } : {}), 'aria-invalid': !!dateError, 'aria-describedby': dateError ? 'date-of-birth-format date-of-birth-error' : 'date-of-birth-format' } },
                    dropdown: { class: 'min-w-[44px] shrink-0' },
                    panel: { class: 'max-w-[calc(100vw-1.5rem)] overflow-auto' },
                  }"
                  show-icon
                  fluid
                  @input="onDateInput"
                  @blur="retainInvalidDate($event.originalEvent)"
                  @date-select="invalidDateText = ''"
                />
                <small id="date-of-birth-format" class="text-surface-600 dark:text-surface-300">{{ t("Date format: {format}", { format: dateFormat }) }}</small>
                <small v-if="dateError" id="date-of-birth-error" class="text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ dateError }}
                </small>
              </div>
            </div>
          </div>
        </template>
      </Card>
      <Card class="col-span-full mb-4 min-w-0 @4xl:col-span-1 @4xl:mb-0 border border-surface-200 dark:border-surface-700 !shadow-none">
        <template #title><h2>{{ t("Status and roles") }}</h2></template>
        <template #content>
          <div class="flex min-w-0 flex-col gap-2 mb-3">
            <label id="status-label" for="status" class="text-sm font-medium">{{ t("Status") }} <span aria-hidden="true">*</span></label>
            <Select
              input-id="status"
              aria-labelledby="status-label"
              v-model="status"
              v-bind="statusAttrs"
              class="w-full min-w-0"
              :options="[
                { name: t('Active'), value: 'active' },
                { name: t('Inactive'), value: 'inactive' },
              ]"
              option-label="name"
              option-value="value"
              :invalid="!!errors.status"
              :pt="{ label: { 'aria-required': true, 'aria-describedby': errors.status ? 'status-error' : undefined } }"
            />
            <small v-if="errors.status" id="status-error" class="text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.status }}
            </small>
          </div>
          <div class="flex min-w-0 flex-col gap-2 mb-3">
            <label for="roles" class="text-sm font-medium">{{ t("Roles") }} <span aria-hidden="true">*</span></label>
            <MultiSelect
              input-id="roles"
              v-model="roles"
              v-bind="rolesAttrs"
              class="w-full min-w-0"
              display="chip"
              :options="props.availableRoles"
              option-label="name"
              option-value="id"
              :invalid="submitCount > 0 && !!rolesError"
              :pt="{
                hiddenInput: { 'aria-required': true, 'aria-describedby': rolesError ? 'roles-error' : undefined },
                label: { class: 'flex-wrap !whitespace-normal' },
                pcChip: { root: { class: 'max-w-full' }, label: { class: 'wrap-anywhere' } },
              }"
              :class="{ 'p-invalid': submitCount > 0 && !!rolesError }"
            />
            <small v-if="submitCount > 0 && rolesError" id="roles-error" class="text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ rolesError }}
            </small>
          </div>
        </template>
      </Card>
      <Card class="col-span-full min-w-0 @4xl:col-span-1 border border-surface-200 dark:border-surface-700 !shadow-none">
        <template #title>
          <h2>{{ t("Credentials") }}</h2>
        </template>
        <template #content>
          <div class="flex min-w-0 flex-col gap-2 mb-3">
            <label for="username" class="text-sm font-medium">{{ t("Username") }} <span aria-hidden="true">*</span></label>
            <InputText
              id="username"
              v-model="username"
              v-bind="usernameAttrs"
              class="w-full min-w-0"
              autocomplete="off"
              required :aria-invalid="!!errors.username" :aria-describedby="errors.username ? 'username-error' : undefined"
              :class="{ 'p-invalid': submitCount > 0 && !!errors.username }"
            />
            <small v-if="submitCount > 0 && errors.username" id="username-error" class="text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.username }}
            </small>
          </div>
          <div class="flex min-w-0 flex-col gap-2 mb-3">
            <label for="password" class="text-sm font-medium">{{ t("New Password") }}</label>
            <Password
              input-id="password"
              v-model="password"
              v-bind="passwordAttrs"
              :input-props="{ 'aria-expanded': undefined }"
              :invalid="submitCount > 0 && !!errors.password"
              :pt="{ pcInputText: { root: { class: '!pe-[48px] min-w-0', autocomplete: 'new-password', 'aria-invalid': submitCount > 0 && !!errors.password, 'aria-describedby': errors.password ? 'password-error' : undefined } } }"
              :class="{ 'p-invalid': submitCount > 0 && !!errors.password }"
              :prompt-label="t('Choose a password')"
              :weak-label="t('Weak')"
              :medium-label="t('Medium')"
              :strong-label="t('Strong')"
              class="min-w-0"
              toggle-mask
              fluid
            >
              <template v-for="slot in passwordToggleSlots" :key="slot" #[slot]="{ toggleCallback }">
                <button
                  type="button"
                  class="password-toggle absolute end-0 top-1/2 grid size-[44px] -translate-y-1/2 place-items-center rounded-border text-surface-600 hover:text-surface-900 dark:text-surface-300 dark:hover:text-surface-0"
                  :aria-label="t(slot === 'maskicon' ? 'Hide password' : 'Show password')"
                  aria-controls="password"
                  @click="togglePassword($event, toggleCallback)"
                >
                  <i class="fa text-base" :class="slot === 'maskicon' ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true" />
                </button>
              </template>
            </Password>
            <small v-if="submitCount > 0 && errors.password" id="password-error" class="text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.password }}
            </small>
          </div>
          <div class="flex min-w-0 flex-col gap-2 mb-3">
            <label for="password-confirmation" class="text-sm font-medium">{{ t("Confirm Password") }} <span v-if="password" aria-hidden="true">*</span></label>
            <Password
              input-id="password-confirmation"
              v-model="passwordConfirmation"
              v-bind="passwordConfirmationAttrs"
              :input-props="{ 'aria-expanded': undefined }"
              :required="!!password" :invalid="submitCount > 0 && !!errors.password_confirmation"
              :pt="{ pcInputText: { root: { class: '!pe-[48px] min-w-0', autocomplete: 'new-password', 'aria-invalid': submitCount > 0 && !!errors.password_confirmation, 'aria-describedby': errors.password_confirmation ? 'password-confirmation-error' : undefined } } }"
              :class="{ 'p-invalid': submitCount > 0 && !!errors.password_confirmation }"
              :prompt-label="t('Re-enter password')"
              :weak-label="t('Weak')"
              :medium-label="t('Medium')"
              :strong-label="t('Strong')"
              class="min-w-0"
              toggle-mask
              :feedback="false"
              fluid
            >
              <template v-for="slot in passwordToggleSlots" :key="slot" #[slot]="{ toggleCallback }">
                <button
                  type="button"
                  class="password-toggle absolute end-0 top-1/2 grid size-[44px] -translate-y-1/2 place-items-center rounded-border text-surface-600 hover:text-surface-900 dark:text-surface-300 dark:hover:text-surface-0"
                  :aria-label="t(slot === 'maskicon' ? 'Hide password' : 'Show password')"
                  aria-controls="password-confirmation"
                  @click="togglePassword($event, toggleCallback)"
                >
                  <i class="fa text-base" :class="slot === 'maskicon' ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true" />
                </button>
              </template>
            </Password>
            <small v-if="submitCount > 0 && errors.password_confirmation" id="password-confirmation-error" class="text-red-700 dark:text-red-300">
              <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.password_confirmation }}
            </small>
          </div>
          <div class="flex items-start gap-2">
            <Checkbox class="shrink-0" v-model="requirePasswordChange" input-id="require-password-change" binary :disabled="!password" :pt="{ root: { class: '!size-[44px] !grid place-items-center' }, input: { 'aria-describedby': 'require-password-change-help' } }" />
            <div class="flex flex-col gap-1">
              <label for="require-password-change" class="text-sm font-medium">{{ t("Require password change at next login") }}</label>
              <small id="require-password-change-help" class="text-surface-600 dark:text-surface-300">{{ t("Enable this when the replacement password is temporary.") }}</small>
            </div>
          </div>
        </template>
      </Card>
    </form>
    <div class="@container mt-auto">
      <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button type="submit" form="user-edit-form" icon="fa fa-save" :label="t(saving ? 'Saving…' : 'Save')" :disabled="saving || isSubmitting" :loading="saving" class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3" />
      </div>
    </div>
  </div>
</template>

<style scoped>
html:not(.app-dark) .users-page-header {
  --p-button-outlined-secondary-color: var(--p-surface-600);
  --p-button-text-secondary-color: var(--p-surface-600);
}

.password-toggle:focus-visible {
  outline: 2px solid var(--p-form-field-focus-ring-color);
  outline-offset: -4px;
}

@media (width < 768px) {
  form :deep(:is(input, button, a, [tabindex])) {
    scroll-margin-block-start: 6rem;
  }
}
</style>

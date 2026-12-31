<script setup lang="ts">
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { AutoComplete, Avatar, Badge, Button, Card, ConfirmDialog, useConfirm, useToast } from "primevue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import StoreEditorField from "./StoreEditorField.vue";
import { storeFieldIds, storeFieldNames, storeUsersId, type EditableStore, type StoreEditorUser, type StoreFieldName } from "./storeEditorFields";
import { useStoreDraftGuard } from "./useStoreDraftGuard";

const props = defineProps<{ store?: EditableStore; availableUsers?: StoreEditorUser[] }>();
const { t } = useI18n();
const { can } = useAuth();
const toast = useToast();
const confirm = useConfirm();
const formElement = useTemplateRef<HTMLFormElement>("formElement");
const title = computed(() => props.store ? `${t("Edit Store")} #${props.store.id}` : t("Add Store"));
const formId = computed(() => props.store ? "store-edit-form" : "store-create-form");
const schema = toTypedSchema(object({
  name: string().required().max(100),
  code: string().required().max(20),
  address: string().nullable().optional().max(255),
  city: string().nullable().optional().max(100),
  state: string().nullable().optional().max(100),
  zip_code: string().nullable().optional().max(20),
  phone: string().nullable().optional().max(30),
  email: string().nullable().optional().email().max(150),
  status: string().required().oneOf(["active", "inactive"]),
}));
const initial = props.store;
const { handleSubmit, meta, setErrors, isSubmitting, submitCount } = useForm({
  validationSchema: schema,
  validateOnMount: false,
  initialValues: initial ? {
    name: initial.name,
    code: initial.code,
    address: initial.address ?? "",
    city: initial.city ?? "",
    state: initial.state ?? "",
    zip_code: initial.zip_code ?? "",
    phone: initial.phone ?? "",
    email: initial.email ?? "",
    status: initial.status,
  } : { status: "active" },
});

const assigned = shallowRef([...(initial?.users ?? [])]);
const originalIds = new Set(assigned.value.map(user => user.id));
const assignedChanged = computed(() => assigned.value.length !== originalIds.size || assigned.value.some(user => !originalIds.has(user.id)));
const userSearch = shallowRef<StoreEditorUser | string | null>(null);
const suggestions = shallowRef<StoreEditorUser[]>([]);
const membershipError = shallowRef<string>();
const formError = shallowRef<string>();
const inventoryError = shallowRef<string>();
const invalidControl = shallowRef<string>();
const operation = shallowRef<"save" | "finalize">();
const busy = computed(() => !!operation.value || isSubmitting.value);
const openingInventoryFinalized = computed(() => !!props.store?.opening_inventory_finalized_at);
const mayFinalize = computed(() => props.store?.status === "active" && !props.store.deleted_at && !openingInventoryFinalized.value && can("stock.adjust"));
let saved = false;
const { fallbackMayLeave } = useStoreDraftGuard(() => !saved && (meta.value.dirty || assignedChanged.value), () => !saved && busy.value);

function searchUsers(value: string) {
  const query = value.toLowerCase();
  const ids = new Set(assigned.value.map(user => user.id));
  suggestions.value = (props.availableUsers ?? []).filter(user => !ids.has(user.id) &&
    (user.full_name.toLowerCase().includes(query) || user.email.toLowerCase().includes(query)));
}

function addUser(user: StoreEditorUser) {
  if (busy.value || assigned.value.some(existing => existing.id === user.id)) return;
  assigned.value = [...assigned.value, user];
  membershipError.value = undefined;
  void nextTick(() => { userSearch.value = null; });
}

function removeUser(id: number) {
  if (busy.value) return;
  assigned.value = assigned.value.filter(user => user.id !== id);
  membershipError.value = undefined;
}

function showFailure(errors: Record<string, string | undefined>, fromServer: boolean) {
  const fields: Partial<Record<StoreFieldName, string>> = {};
  let users: string | undefined;
  let general: string | undefined;
  for (const [key, text] of Object.entries(errors)) {
    if (!text) continue;
    if (Object.hasOwn(storeFieldIds, key)) fields[key as StoreFieldName] = text;
    else if (props.store && /^users(?:\.\d+|\[\d+\])?$/.test(key)) users ??= text;
    else general ??= text;
  }
  if (fromServer) setErrors(fields);
  membershipError.value = users;
  formError.value = general;
  const ids: string[] = storeFieldNames.filter(key => !!fields[key]).map(key => storeFieldIds[key]);
  if (users) ids.push(storeUsersId);
  if (!ids.length) formError.value ??= t("Please review the errors in the form");
  else toast.add({ severity: "warn", summary: t("{count} fields need attention", ids.length), life: 3500 });

  invalidControl.value = ids[0];
}

watch([busy, invalidControl], ([pending, id]) => {
  if (pending || !id) return;
  void nextTick(() => {
    if (busy.value || invalidControl.value !== id) return;
    const element = formElement.value?.querySelector<HTMLElement>(`#${id}`);
    element?.scrollIntoView({ block: "center" });
    element?.focus({ preventScroll: true });
    invalidControl.value = undefined;
  });
}, { flush: "post" });

const validateAndSubmit = handleSubmit(values => {
  if (operation.value) return;
  operation.value = "save";
  const unknownError = () => {
    formError.value = t("Could not save store. Your changes are still here.");
    return false;
  };
  const options = {
    preserveScroll: "errors" as const,
    onSuccess: () => { saved = true; },
    onError: (errors: Record<string, string>) => showFailure(errors, true),
    onHttpException: unknownError,
    onNetworkError: unknownError,
    onFinish: () => { operation.value = undefined; },
  };
  if (props.store) router.put(route("stores.update", props.store.id), { ...values, users: assigned.value.map(user => user.id) }, options);
  else router.post(route("stores.store"), values, options);
}, ({ errors }) => showFailure(errors, false));

function submit() {
  if (busy.value) return;
  membershipError.value = undefined;
  formError.value = undefined;
  invalidControl.value = undefined;
  void validateAndSubmit();
}

function finalizeOpeningInventory() {
  const store = props.store;
  if (!store || !mayFinalize.value || busy.value) return;
  confirm.require({
    message: t("Once finalized, initial stock can no longer be recorded for this store."),
    header: t("Finalize Opening Inventory"),
    icon: "fa fa-triangle-exclamation",
    rejectProps: { label: t("Cancel"), severity: "contrast", outlined: true },
    acceptProps: { label: t("Finalize"), severity: "danger" },
    accept: () => {
      if (!mayFinalize.value || busy.value) return;
      operation.value = "finalize";
      inventoryError.value = undefined;
      const unknownError = () => {
        inventoryError.value = t("An error occurred");
        return false;
      };
      router.patch(route("stock-adjustments.finalize-opening-inventory", store.id), {}, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => { toast.add({ severity: "success", summary: t("Opening inventory finalized successfully."), life: 3000 }); },
        onError: (errors) => { inventoryError.value = t(errors.store_id ?? Object.values(errors)[0] ?? "An error occurred"); },
        onNetworkError: unknownError,
        onHttpException: unknownError,
        onFinish: () => { operation.value = undefined; },
      });
    },
  });
}
const addressFields = [
  { name: "address", label: "Address", span: "col-span-full" },
  { name: "city", label: "City", span: "md:col-span-4" },
  { name: "state", label: "State", span: "md:col-span-4" },
  { name: "zip_code", label: "Zip Code", span: "md:col-span-4" },
  { name: "phone", label: "Phone", span: "md:col-span-6", type: "tel" },
  { name: "email", label: "Email", span: "md:col-span-6", type: "email" },
] as const;
const attempted = computed(() => submitCount.value > 0);
</script>

<template>
  <main class="admin-form-page flex min-w-0 flex-1 flex-col">
    <AdminPageHeader :title="title" :compact-title="title" :may-leave="fallbackMayLeave" :navigation-disabled="busy" stronger-list-contrast class="mb-4" />
    <form :id="formId" ref="formElement" class="@container grid min-w-0 gap-4" novalidate :aria-busy="busy" @submit.prevent="submit">
      <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('Fields marked with * are required.') }}</p>
      <div class="grid min-w-0 items-start gap-4" :class="{ '@5xl:grid-cols-12': store }">
        <div class="grid min-w-0 gap-4" :class="{ '@5xl:col-span-8': store }">
          <Card>
            <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Store Information') }}</h2></template>
            <template #content>
              <div class="grid min-w-0 gap-4 md:grid-cols-2">
                <StoreEditorField name="name" label="Store Name" required :disabled="!!operation" :show-errors="attempted" />
                <StoreEditorField name="code" label="Code" hint="Short identifier used in reports and receipts (e.g., HQ, BRANCH1)" required :disabled="!!operation" :show-errors="attempted" />
              </div>
            </template>
          </Card>
          <Card>
            <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Address') }}</h2></template>
            <template #content>
              <div class="grid min-w-0 gap-4 md:grid-cols-12">
                <StoreEditorField
                  v-for="field in addressFields" :key="field.name" :name="field.name" :label="field.label" :class="field.span"
                  :type="'type' in field ? field.type : undefined" :disabled="!!operation" :show-errors="attempted"
                />
              </div>
            </template>
          </Card>
          <Card>
            <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Status') }}</h2></template>
            <template #content><StoreEditorField name="status" label="Status" required :disabled="!!operation" :show-errors="attempted" /></template>
          </Card>
        </div>
        <div v-if="store" class="grid min-w-0 gap-4 @5xl:col-span-4">
          <Card>
            <template #title><h2 class="m-0 text-xl font-semibold">{{ t('Opening Inventory') }}</h2></template>
            <template #content>
              <div class="grid gap-3">
                <p class="m-0 text-sm text-surface-600 dark:text-surface-300">
                  {{ t(openingInventoryFinalized ? 'Opening inventory is finalized for this store.' : 'Initial stock can be recorded in multiple batches until it is finalized.') }}
                </p>
                <Button
                  v-if="mayFinalize" v-can="'stock.adjust'" type="button" :label="t('Finalize Opening Inventory')" icon="fa fa-lock"
                  severity="contrast" outlined :disabled="busy" :loading="operation === 'finalize'" class="w-full"
                  @click="finalizeOpeningInventory"
                />
                <p v-if="inventoryError" role="alert" class="m-0 text-red-700 dark:text-red-300">{{ inventoryError }}</p>
              </div>
            </template>
          </Card>
          <Card v-if="!store.deleted_at">
            <template #title>
              <div class="flex items-center justify-between gap-2">
                <h2 class="m-0 text-xl font-semibold">{{ t('Assigned Users') }}</h2>
                <Badge :value="assigned.length" severity="secondary" />
              </div>
            </template>
            <template #content>
              <div class="grid gap-2">
                <label :id="`${storeUsersId}-label`" :for="storeUsersId" class="font-medium">{{ t('Search users...') }}</label>
                <AutoComplete
                  v-model="userSearch" :input-id="storeUsersId" :aria-labelledby="`${storeUsersId}-label`" :suggestions="suggestions"
                  option-label="full_name" force-selection fluid :invalid="!!membershipError" :disabled="busy"
                  :pt="{ pcInputText: { root: { 'aria-describedby': membershipError ? `${storeUsersId}-error` : undefined } } }"
                  @complete="searchUsers($event.query)" @option-select="addUser($event.value)"
                />
                <small v-if="membershipError" :id="`${storeUsersId}-error`" class="flex items-baseline gap-2 text-red-700 dark:text-red-300">
                  <i class="fa fa-circle-exclamation" aria-hidden="true" />{{ t(membershipError) }}
                </small>
                <p v-if="!assigned.length" class="m-0 py-3 text-center text-sm text-surface-600 dark:text-surface-300">{{ t('No users assigned yet') }}</p>
                <ul v-else class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
                  <li v-for="user in assigned" :key="user.id" class="flex min-w-0 items-center gap-3 py-2">
                    <Avatar :label="user.full_name.charAt(0).toUpperCase()" aria-hidden="true" shape="circle" />
                    <span class="min-w-0 flex-1 wrap-anywhere">{{ user.full_name }}</span>
                    <Button
                      type="button" icon="fa fa-trash" :aria-label="`${t('Remove')}: ${user.full_name}`" :disabled="busy"
                      text rounded severity="danger" class="min-h-11 min-w-11" @click="removeUser(user.id)"
                    />
                  </li>
                </ul>
              </div>
            </template>
          </Card>
        </div>
      </div>
      <p v-if="formError" role="alert" class="m-0 text-red-700 dark:text-red-300">{{ t(formError) }}</p>
    </form>
    <div class="@container mt-auto">
      <hr class="my-4 border-t border-surface-200 dark:border-surface-700" />
      <div class="flex justify-end">
        <Button
          type="submit" :form="formId" icon="fa fa-save" :label="t(operation === 'save' ? 'Saving…' : 'Save')"
          :disabled="busy" :loading="operation === 'save'" class="[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3"
        />
      </div>
    </div>
    <ConfirmDialog v-if="store" :draggable="false" :style="{ width: 'min(30rem, calc(100% - 2rem))' }" />
  </main>
</template>

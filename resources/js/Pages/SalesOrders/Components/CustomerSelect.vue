<script setup lang="ts">
import { Button, Dialog, InputText, Message, Popover, useToast } from "primevue";
import { useI18n } from "vue-i18n";
import { ref, shallowRef, computed, nextTick, onBeforeUnmount, useId, watch } from "vue";
import { isAxiosError } from "axios";
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";
import { route } from "ziggy-js";
import { router } from "@inertiajs/vue3";
import { useAuth } from "@composables/useAuth";
import { useCustomerClient } from "@composables/useCustomerClient";
import type { CustomerOption } from "@/Types/sales-order-types";

const props = defineProps<{
  modelValue: number | null;
  initialCustomer?: CustomerOption | null;
  isWalkIn?: boolean;
  toastGroup?: string;
  compactPos?: boolean;
  quickCreateEmail?: boolean;
  editUrl?: string;
}>();

const emit = defineEmits<{
  (e: "update:modelValue", value: number | null): void;
  (e: "select", customer: CustomerOption): void;
  (e: "walkIn"): void;
  (e: "clear"): void;
}>();

const { t } = useI18n();
const toast = useToast();
const { canAll } = useAuth();
const { findByTaxIdApi, checkQuickCreateAvailability, storeCustomerApi } = useCustomerClient();
const canQuickCreate = computed(() => canAll(["customer.view", "customer.create"]));

const taxIdInput = ref("");
const selectedCustomer = ref<CustomerOption | null>(null);
const walkInSelected = ref(false);
const searchError = ref("");
const pendingSearch = shallowRef<AbortController | null>(null);
const loading = computed(() => pendingSearch.value !== null);
const quickCreate = shallowRef<{ taxId: string } | null>(null);
const customerCreateVisible = computed({
  get: () => quickCreate.value !== null,
  set: (visible) => { if (!visible) cancelCreate(); },
});
const taxIdNameInput = ref("");
const creating = ref(false);
const emailInputId = `customer-quick-email-${useId()}`;
const emailErrorId = `${emailInputId}-error`;
const customerInfoPopover = ref();

const { defineField, errors, resetForm, setFieldError, validateField } = useForm({
  validationSchema: toTypedSchema(object({
    email: string().trim()
      .email(() => t("Enter a valid email address."))
      .max(255, () => t("Use at most 255 characters for the email address.")),
  })),
  initialValues: { email: "" },
});
const [email, emailAttrs] = defineField("email", { validateOnModelUpdate: false });

function buildLabel(c: CustomerOption): string {
  return `${c.tax_id} — ${c.tax_id_name}`;
}

const displayLabel = computed(() => (selectedCustomer.value ? buildLabel(selectedCustomer.value) : ""));

function syncSelection(): void {
  if (props.initialCustomer && props.initialCustomer.id === props.modelValue) {
    selectedCustomer.value = props.initialCustomer;
    taxIdInput.value = props.initialCustomer.tax_id;
    walkInSelected.value = false;
    return;
  }

  if (props.isWalkIn) {
    selectedCustomer.value = null;
    taxIdInput.value = "";
    walkInSelected.value = true;
    return;
  }

  if (props.modelValue === null) {
    selectedCustomer.value = null;
    taxIdInput.value = "";
    walkInSelected.value = false;
  }
}

function invalidateSearch() {
  pendingSearch.value?.abort();
  pendingSearch.value = null;
  searchError.value = "";
  cancelCreate();
}

watch(taxIdInput, invalidateSearch, { flush: "sync" });
watch([() => props.initialCustomer, () => props.modelValue, () => props.isWalkIn], () => {
  invalidateSearch();
  syncSelection();
}, { immediate: true });
onBeforeUnmount(invalidateSearch);

async function searchCustomer() {
  const taxId = taxIdInput.value.trim();
  if (!taxId || loading.value || quickCreate.value || selectedCustomer.value || walkInSelected.value) return;

  searchError.value = "";
  const search = new AbortController();
  pendingSearch.value = search;

  try {
    const response = await findByTaxIdApi<CustomerOption>(taxId, search.signal);
    if (search.signal.aborted) return;

    selectedCustomer.value = response.data;
    emit("update:modelValue", response.data.id);
    emit("select", response.data);
  } catch (err: unknown) {
    if (search.signal.aborted) return;

    if (isAxiosError(err) && err.response?.status === 404) {
      const available = canQuickCreate.value && (await checkQuickCreateAvailability(taxId, search.signal));
      if (search.signal.aborted) return;

      if (available && canQuickCreate.value) {
        quickCreate.value = { taxId };
      } else {
        searchError.value = t("Quick create is unavailable for this Tax ID. Check the ID or try searching again.");
      }
    } else {
      toast.add({
        severity: "error",
        summary: t("Error"),
        detail: t("An error occurred while searching for the customer."),
        life: 3000,
        group: props.toastGroup,
      });
    }
  } finally {
    if (pendingSearch.value === search) pendingSearch.value = null;
  }
}

function showEmailError() {
  toast.add({ severity: "warn", summary: t("{count} fields need attention", 1), life: 3000, group: props.toastGroup });
  void nextTick(() => document.getElementById(emailInputId)?.focus());
}

async function createCustomer() {
  const checked = quickCreate.value;
  if (creating.value || !checked || !canQuickCreate.value || !taxIdNameInput.value.trim()) return;

  creating.value = true;

  try {
    if (props.quickCreateEmail) {
      const { valid } = await validateField("email");
      if (quickCreate.value !== checked || !canQuickCreate.value) return;
      if (!valid) {
        showEmailError();
        return;
      }
    }

    const response = await storeCustomerApi({
      tax_id: checked.taxId,
      tax_id_name: taxIdNameInput.value.trim(),
      status: "active",
      ...(props.quickCreateEmail ? { email: email.value?.trim() || null } : {}),
    });
    // The request can finish after the cashier changed the sale or dismissed the dialog.
    if (quickCreate.value !== checked) return;

    cancelCreate();
    selectedCustomer.value = response.data;
    emit("update:modelValue", response.data.id);
    emit("select", response.data);

    toast.add({
      severity: "success",
      summary: t("Success"),
      detail: t("Customer created and assigned to this order."),
      life: 3000,
      group: props.toastGroup,
    });
  } catch (error: unknown) {
    if (quickCreate.value !== checked) return;
    if (props.quickCreateEmail && isAxiosError<{ errors?: { email?: string[] } }>(error) && error.response?.status === 422) {
      const emailError = error.response.data.errors?.email?.[0];
      if (emailError) {
        setFieldError("email", emailError);
        showEmailError();
        return;
      }
    }

    toast.add({
      severity: "error",
      summary: t("Error"),
      detail: t("Could not create the customer."),
      life: 3000,
      group: props.toastGroup,
    });
  } finally {
    creating.value = false;
  }
}

function cancelCreate() {
  if (!quickCreate.value) return;
  quickCreate.value = null;
  taxIdNameInput.value = "";
  if (props.quickCreateEmail) resetForm();
}

function returnToSearch() {
  if (!quickCreate.value && document.activeElement === document.body) {
    document.getElementById("customer-tax-id")?.focus();
  }
}

function selectWalkIn() {
  invalidateSearch();
  selectedCustomer.value = null;
  taxIdInput.value = "";
  walkInSelected.value = true;
  emit("update:modelValue", null);
  emit("walkIn");
}

function clearCustomer() {
  invalidateSearch();
  selectedCustomer.value = null;
  taxIdInput.value = "";
  walkInSelected.value = false;
  emit("update:modelValue", null);
  emit("clear");
}

function toggleCustomerInfo(event: Event) {
  customerInfoPopover.value.toggle(event);
}

function goToCustomerEdit() {
  if (selectedCustomer.value) {
    if (props.editUrl) {
      router.visit(props.editUrl);
      return;
    }

    window.open(route("customers.edit", { customer: selectedCustomer.value.id }), "_blank");
  }
}
</script>

<template>
  <div class="flex flex-col gap-2">
    <label for="customer-tax-id">{{ t("Customer Tax ID") }}</label>

    <div
      v-if="selectedCustomer || walkInSelected"
      class="flex min-w-0 items-center gap-2 rounded border border-surface-200 bg-surface-50 px-3 py-1 dark:border-surface-700 dark:bg-surface-950"
    >
      <i :class="selectedCustomer ? 'fa fa-user-check' : 'fa fa-person-walking'" class="text-surface-500 dark:text-surface-400" />
      <span class="min-w-0 flex-1 truncate font-bold">
        <template v-if="selectedCustomer">{{ displayLabel }}</template>
        <template v-else-if="walkInSelected">{{ t("Walk-in") }}</template>
        <template v-else>{{ t("No customer selected") }}</template>
      </span>
      <template v-if="selectedCustomer">
        <Button
          v-tooltip.top="t('Customer Information')"
          icon="fa fa-eye"
          text
          size="small"
          :aria-label="t('Customer Information')"
          @click="toggleCustomerInfo"
        />
        <Button
          v-tooltip.top="t('Edit customer details')"
          icon="fa fa-pen"
          text
          size="small"
          :aria-label="t('Edit customer details')"
          @click="goToCustomerEdit"
        />
      </template>
      <Button
        icon="fa fa-delete-left"
        v-tooltip.top="t('Clear customer')"
        text
        size="small"
        :aria-label="t('Clear customer')"
        @click="clearCustomer"
      />
    </div>

    <div v-else class="flex gap-2">
      <InputText
        id="customer-tax-id"
        size="large"
        v-model="taxIdInput"
        :placeholder="t('Enter tax ID')"
        :disabled="loading"
        autocomplete="off"
        class="min-w-0 flex-1"
        @keydown.enter.prevent="searchCustomer"
      />
      <Button
        icon="fa fa-search"
        :loading="loading"
        :disabled="loading || !taxIdInput.trim()"
        :aria-label="t('Search')"
        raised
        @click="searchCustomer"
      />
      <Button
        v-tooltip.top="t('Sell to a walk-in customer')"
        icon="fa fa-person-walking"
        severity="secondary"
        outlined
        raised
        :class="{ 'min-h-11': props.compactPos }"
        :aria-label="t('Sell to a walk-in customer')"
        @click="selectWalkIn"
      />
    </div>

    <Message v-if="searchError" severity="warn" icon="fa fa-triangle-exclamation" :closable="false">
      {{ searchError }}
    </Message>

    <Dialog v-model:visible="customerCreateVisible" modal :header="t('Create and assign customer')" class="w-full max-w-xl" @after-hide="returnToSearch">
      <div class="flex flex-col gap-4">
        <Message severity="warn" icon="fa fa-triangle-exclamation" :closable="false">
          {{ t("No customer found for this Tax ID. Create one to assign it to this order.") }}
        </Message>

        <div class="flex flex-col gap-1">
          <label for="customer-tax-id-inherited" class="text-sm font-medium">{{ t("Customer Tax ID") }}</label>
          <InputText id="customer-tax-id-inherited" :model-value="quickCreate?.taxId ?? ''" disabled class="w-full" />
        </div>

        <div class="flex flex-col gap-1">
          <label for="customer-tax-id-name" class="text-sm font-medium">{{ t("Tax ID Name") }}</label>
          <InputText
            id="customer-tax-id-name"
            autofocus
            autocomplete="off"
            v-model="taxIdNameInput"
            :placeholder="t('Enter tax ID name')"
            :disabled="creating"
            class="w-full"
            @keydown.enter.prevent="createCustomer"
          />
        </div>
        <div v-if="props.quickCreateEmail" class="flex flex-col gap-1">
          <label :for="emailInputId" class="text-sm font-medium">{{ t("Email (optional)") }}</label>
          <InputText
            :id="emailInputId"
            v-model="email"
            v-bind="emailAttrs"
            type="email"
            autocomplete="email"
            :disabled="creating"
            :invalid="!!errors.email"
            :aria-invalid="!!errors.email"
            :aria-describedby="errors.email ? emailErrorId : undefined"
            class="w-full"
            @keydown.enter.prevent="createCustomer"
          />
          <small v-if="errors.email" :id="emailErrorId" class="text-red-700 dark:text-red-300">
            <i class="fa fa-circle-exclamation" aria-hidden="true" /> {{ errors.email }}
          </small>
        </div>
        <small class="flex items-center gap-1 text-surface-500 dark:text-surface-400">
          <i class="fa fa-circle-info" />
          {{ t("The new customer will be assigned to this order. You can complete their details later from the Customers page.") }}
        </small>
      </div>
      <template #footer>
        <Button :label="t('Cancel')" severity="secondary" @click="cancelCreate" />
        <Button
          :label="t('Create and assign')"
          :loading="creating"
          :disabled="creating || !canQuickCreate || !taxIdNameInput.trim()"
          raised
          class="uppercase"
          @click="createCustomer"
        />
      </template>
    </Dialog>

    <!-- Customer info popover -->
    <Popover ref="customerInfoPopover">
      <div v-if="selectedCustomer" class="p-4 w-72">
        <h4 class="text-lg font-semibold mb-3">{{ displayLabel }}</h4>
        <div class="flex flex-col gap-2 text-sm">
          <div v-if="selectedCustomer.email" class="flex items-center gap-2">
            <i class="fa fa-envelope text-surface-500 dark:text-surface-400 w-4 text-center" />
            <span>{{ selectedCustomer.email }}</span>
          </div>
          <div v-if="selectedCustomer.phone" class="flex items-center gap-2">
            <i class="fa fa-phone text-surface-500 dark:text-surface-400 w-4 text-center" />
            <span>{{ selectedCustomer.phone }}</span>
          </div>
          <div class="flex items-center gap-2">
            <i class="fa fa-id-card text-surface-500 dark:text-surface-400 w-4 text-center" />
            <span>{{ selectedCustomer.tax_id }}</span>
          </div>
        </div>
      </div>
    </Popover>
  </div>
</template>

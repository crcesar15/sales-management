<script setup lang="ts">
import { Button, Card, Tag } from "primevue";
import { computed, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import Decimal from "decimal.js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import MovementForm from "@pages/CashRegisterShifts/Show/Components/MovementForm.vue";
import CloseShiftDialog from "@pages/CashRegisterShifts/Show/Components/CloseShiftDialog.vue";
import MovementList from "@pages/CashRegisterShifts/Show/Components/MovementList.vue";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import type { CashRegisterShiftResponse, ShiftReconciliation } from "@app-types/cash-register-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  shift: CashRegisterShiftResponse;
  reconciliation: ShiftReconciliation;
}>();

const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();
const page = usePage();
const listUrl = route("shifts");
// Restore a query only on the two pages that link to a shift.
function shiftOrigin(source: string) {
  const base = window.location.origin;
  try {
    const origin = new URL(source, base).searchParams.get("return");
    if (!origin) return undefined;
    const candidate = new URL(origin, base);
    if (candidate.origin !== base || candidate.username || candidate.password) return undefined;
    if (candidate.pathname === new URL(listUrl, base).pathname || candidate.pathname === new URL(route("home"), base).pathname) {
      return candidate.pathname + candidate.search;
    }
  } catch {
    return undefined;
  }
}
const returnUrl = shiftOrigin(page.url);
const returnLabel = computed(() => t(returnUrl ? "Go back" : "View list"));

const showMovementDialog = ref(false);
const showCloseDialog = ref(false);
const isForceClose = ref(false);
const { user, can, canAll } = useAuth();
const isOwnShift = computed(() => user.value?.id === props.shift.user_id);
const canManagePeerShift = computed(() => canAll(["shift.view", "shift.view_all", "shift.manage"]));
const isOpen = computed(() => props.shift.status === "open");
const canClose = computed(() => isOpen.value && isOwnShift.value && can("shift.close"));
const canForceClose = computed(() => isOpen.value && (isOwnShift.value ? can("shift.manage") : canManagePeerShift.value));
const canAddMovement = computed(() => isOpen.value && can("cash_movement.create") && (isOwnShift.value || canManagePeerShift.value));

watch(canAddMovement, (allowed) => {
  if (!allowed) showMovementDialog.value = false;
});
watch(() => (isForceClose.value ? canForceClose.value : canClose.value), (allowed) => {
  if (!allowed) showCloseDialog.value = false;
});

const statuses = {
  open: { label: "Open", severity: "success" },
  closed: { label: "Closed", severity: "info" },
  forced_close: { label: "Forced Close", severity: "danger" },
} as const;
const status = computed(() => statuses[props.shift.status]);
const information = computed(() => [
  { label: "Cash Register", value: props.shift.cash_register?.name ?? "---" },
  { label: "Cashier", value: props.shift.user?.full_name ?? "---" },
  { label: "Opening Time", value: formatDatetime(props.shift.opened_at) },
  { label: "Closing Time", value: props.shift.closed_at && formatDatetime(props.shift.closed_at) },
  { label: "Opening Notes", value: props.shift.opening_notes },
  { label: "Closing Notes", value: props.shift.closing_notes },
  { label: "Discrepancy Reason", value: props.shift.discrepancy_reason },
].filter(field => field.value));
const amounts = computed(() => [
  { label: "Opening Balance", value: props.shift.exact.opening_balance },
  { label: "Cash Receipts", value: props.reconciliation.exact.cash_sales },
  { label: "Cash In", value: props.reconciliation.exact.cash_in },
  { label: "Cash Out", value: props.reconciliation.exact.cash_out, outgoing: true },
  { label: "Closing Balance", value: props.shift.exact.closing_balance },
  { label: "Expected Closing", value: props.shift.exact.expected_closing },
].filter(amount => amount.value !== null));
const differenceSeverity = computed(() => {
  if (props.shift.exact.difference === null) return "secondary";
  const diff = new Decimal(props.shift.exact.difference);
  return diff.isZero() ? "success" : diff.isNegative() ? "danger" : "warn";
});

function refreshDetail() {
  router.visit(route("shifts.show", { shift: props.shift.id, _query: { return: returnUrl } }), { preserveState: false });
}

const onShiftClosed = () => {
  showCloseDialog.value = false;
  refreshDetail();
};

const onMovementAdded = () => {
  showMovementDialog.value = false;
  refreshDetail();
};

const openCloseDialog = (force: boolean) => {
  if (!(force ? canForceClose.value : canClose.value)) return;
  isForceClose.value = force;
  showCloseDialog.value = true;
};
</script>

<template>
  <main class="grid min-w-0 gap-4">
    <AdminPageHeader :title="t('Shift Details')" :compact-title="`${t('Shift Details')} #${shift.id}`">
      <template #actions>
        <Button
          v-if="can('shift.view')" :label="returnLabel" :aria-label="returnLabel"
          :icon="returnUrl ? 'fa fa-arrow-left' : 'fa fa-list'" severity="secondary" :text="!!returnUrl" :outlined="!returnUrl"
          :class="returnUrl ? 'shift-return' : 'shift-list'"
          :pt="{ label: { class: 'hidden text-surface-600 md:inline dark:text-inherit' } }"
          @click="router.visit(returnUrl ?? listUrl)"
        />
      </template>
    </AdminPageHeader>

    <Card class="min-w-0">
      <template #content>
        <div class="@container min-w-0">
          <div class="grid min-w-0 gap-4 @min-[720px]:grid-cols-2 @min-[720px]:gap-6">
            <section aria-labelledby="shift-info-title" class="min-w-0">
              <div class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                <h2 id="shift-info-title" class="m-0 text-xl font-semibold">{{ t("Shift Info") }}</h2>
                <span class="text-sm tabular-nums text-surface-600 dark:text-surface-300">#{{ shift.id }}</span>
                <Tag :severity="status.severity" :value="t(status.label)" />
              </div>
              <dl class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-x-3 gap-y-2 wrap-anywhere">
                <template v-for="field in information" :key="field.label">
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(field.label) }}</dt>
                  <dd class="m-0 whitespace-pre-line font-medium max-md:text-end">{{ field.value }}</dd>
                </template>
              </dl>
            </section>
            <section
              aria-labelledby="shift-summary-title"
              class="min-w-0 border-t border-surface-300 pt-4 dark:border-surface-700 @min-[720px]:border-s @min-[720px]:border-t-0 @min-[720px]:ps-6 @min-[720px]:pt-0"
            >
              <h2 id="shift-summary-title" class="mb-3 mt-0 text-xl font-semibold">{{ t("Financial Summary") }}</h2>
              <dl class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-x-3 gap-y-2 wrap-anywhere tabular-nums">
                <template v-for="amount in amounts" :key="amount.label">
                  <dt class="text-surface-600 dark:text-surface-300">{{ t(amount.label) }}</dt>
                  <dd class="m-0 text-end font-medium">
                    {{ amount.outgoing ? '−' : '' }}<ShiftAmount :amount="amount.value" />
                  </dd>
                </template>
                <div v-if="shift.exact.difference !== null" class="col-span-2 flex flex-wrap items-center justify-between gap-2 border-t border-surface-300 pt-2 dark:border-surface-700">
                  <dt class="font-semibold">{{ t("Difference") }}</dt>
                  <dd class="m-0 min-w-0 text-end"><Tag :severity="differenceSeverity"><ShiftAmount :amount="shift.exact.difference" /></Tag></dd>
                </div>
              </dl>
              <p v-if="reconciliation.has_missing_receipt_evidence" class="mb-0 mt-3 text-sm text-surface-600 dark:text-surface-300">
                {{ t("Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.") }}
              </p>
            </section>
          </div>
        </div>
      </template>
    </Card>

    <Card class="min-w-0">
      <template #content>
        <section aria-labelledby="shift-movements-title" class="@container min-w-0">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="shift-movements-title" class="m-0 text-xl font-semibold">{{ t("Movements") }}</h2>
            <Button v-if="canAddMovement" :label="t('Add Movement')" icon="fa fa-plus" @click="showMovementDialog = true" />
          </div>
          <MovementList :movements="shift.movements ?? []" />
        </section>
      </template>
    </Card>

    <div v-if="canClose || canForceClose">
      <hr class="m-0 mb-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex flex-col gap-2 md:flex-row-reverse md:flex-wrap">
        <Button
          v-if="canClose" :label="t('Close Shift')" icon="fa fa-lock"
          class="[--admin-control-min:3rem] w-full md:w-auto" @click="openCloseDialog(false)"
        />
        <Button
          v-if="canForceClose" :label="t('Force Close Shift')" icon="fa fa-exclamation-triangle" severity="danger" outlined
          class="[--admin-control-min:3rem] w-full md:w-auto" @click="openCloseDialog(true)"
        />
      </div>
    </div>

    <MovementForm v-model:visible="showMovementDialog" :shift-id="shift.id" @movement-added="onMovementAdded" />
    <CloseShiftDialog
      v-model:visible="showCloseDialog"
      :shift="shift"
      :reconciliation="reconciliation"
      :force-close="isForceClose"
      @shift-closed="onShiftClosed"
    />
  </main>
</template>

<style scoped>
@media (width < 768px) {
  .shift-return, .shift-list {
    flex: none;
    width: 44px;
    height: 44px;
    padding: 0;
  }
  .shift-return {
    order: -1;
    margin-inline-start: -.75rem;
  }
  .shift-list { margin-inline-start: auto; }
}
</style>

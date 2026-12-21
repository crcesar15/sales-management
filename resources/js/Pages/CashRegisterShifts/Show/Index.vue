<script setup lang="ts">
import { goBack } from "@composables/goBack";
import { Card, Button, Tag, DataTable, Column } from "primevue";
import AppLayout from "@layouts/admin.vue";
import MovementForm from "@/Pages/CashRegisterShifts/Show/Components/MovementForm.vue";
import CloseShiftDialog from "@/Pages/CashRegisterShifts/Show/Components/CloseShiftDialog.vue";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import Decimal from "decimal.js";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { computed, ref, watch } from "vue";
import { useAuth } from "@composables/useAuth";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import type { CashRegisterShiftResponse, CashRegisterMovementResponse, ShiftReconciliation } from "@/Types/cash-register-types";
import { useI18n } from "vue-i18n";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  shift: CashRegisterShiftResponse;
  reconciliation: ShiftReconciliation;
}>();

const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();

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

function shiftStatusSeverity(status: string) {
  switch (status) {
    case "open":
      return "success";
    case "closed":
      return "info";
    case "forced_close":
      return "danger";
    default:
      return "secondary";
  }
}

function shiftStatusLabel(status: string) {
  switch (status) {
    case "open":
      return t("Open");
    case "closed":
      return t("Closed");
    case "forced_close":
      return t("Forced Close");
    default:
      return status;
  }
}

function movementTypeSeverity(type: string) {
  return type === "cash_in" ? "success" : "danger";
}

function movementTypeLabel(type: string) {
  return type === "cash_in" ? t("Cash In") : t("Cash Out");
}

const differenceClass = computed(() => {
  if (props.shift.exact.difference === null) return "";
  const diff = new Decimal(props.shift.exact.difference);
  if (diff.isZero()) return "text-green-600 dark:text-green-400 font-bold";
  if (diff.isPositive()) return "text-amber-600 dark:text-amber-400 font-bold";
  return "text-red-600 dark:text-red-400 font-bold";
});

const onShiftClosed = () => {
  showCloseDialog.value = false;
  router.visit(route("shifts.show", props.shift.id), { preserveState: false });
};

const onMovementAdded = () => {
  showMovementDialog.value = false;
  router.visit(route("shifts.show", props.shift.id), { preserveState: false });
};

const openCloseDialog = (force: boolean) => {
  if (!(force ? canForceClose.value : canClose.value)) return;
  isForceClose.value = force;
  showCloseDialog.value = true;
};
</script>

<template>
  <div>
    <div class="flex justify-between items-center mb-3">
      <div class="flex items-center gap-3">
        <Button icon="fa fa-arrow-left" text rounded severity="secondary" :aria-label="t('Back')" @click="goBack" />
        <h2 class="text-2xl font-bold m-0">{{ t("Shift Details") }}</h2>
        <Tag :severity="shiftStatusSeverity(shift.status)" :value="shiftStatusLabel(shift.status)" />
      </div>
      <Button
        v-if="canClose"
        :label="t('Close Shift')"
        icon="fa fa-lock"
        raised
        @click="openCloseDialog(false)"
      />
    </div>


    <div class="grid grid-cols-12 gap-4">
      <!-- Main column: Movements -->
      <div class="col-span-12 lg:col-span-8">
        <Card>
          <template #title>
            <div class="flex justify-between items-center">
              <span>{{ t("Movements") }}</span>
              <Button
                v-if="canAddMovement"
                :label="t('Add Movement')"
                icon="fa fa-plus"
                size="small"
                @click="showMovementDialog = true"
              />
            </div>
          </template>
          <template #content>
            <DataTable
              v-if="shift.movements && shift.movements.length > 0"
              :value="shift.movements"
              resizable-columns
              class="border-t-2 border-surface-200 dark:border-surface-700"
            >
              <Column field="type" :header="t('Movement Type')">
                <template #body="{ data }: { data: CashRegisterMovementResponse }">
                  <Tag :severity="movementTypeSeverity(data.type)" :value="movementTypeLabel(data.type)" />
                </template>
              </Column>
              <Column field="amount" :header="t('Amount')">
                <template #body="{ data }: { data: CashRegisterMovementResponse }">
                  <span
                    :class="
                      data.type === 'cash_in'
                        ? 'text-green-600 dark:text-green-400 font-medium'
                        : 'text-red-600 dark:text-red-400 font-medium'
                    "
                  >
                    {{ data.type === "cash_in" ? "+" : "-" }}<ShiftAmount :amount="data.amount" />
                  </span>
                </template>
              </Column>
              <Column field="reason" :header="t('Reason')" />
              <Column field="user" :header="t('Cashier')">
                <template #body="{ data }: { data: CashRegisterMovementResponse }">
                  {{ data.user?.full_name ?? "---" }}
                </template>
              </Column>
              <Column field="created_at" :header="t('Created At')">
                <template #body="{ data }: { data: CashRegisterMovementResponse }">
                  {{ formatDatetime(data.created_at) }}
                </template>
              </Column>
            </DataTable>
            <div v-else class="flex flex-col items-center py-8 text-surface-400">
              <i class="fa fa-receipt text-4xl mb-3"></i>
              <span>{{ t("No movements recorded") }}</span>
            </div>
          </template>
        </Card>
      </div>

      <!-- Sidebar: Info + Financial Summary -->
      <div class="col-span-12 lg:col-span-4">
        <Card class="mb-4">
          <template #title>{{ t("Shift Info") }}</template>
          <template #content>
            <div class="flex flex-col gap-3">
              <div>
                <span class="text-sm text-surface-500 block">{{ t("Cash Register") }}</span>
                <span class="font-medium">{{ shift.cash_register?.name ?? "---" }}</span>
              </div>
              <div>
                <span class="text-sm text-surface-500 block">{{ t("Cashier") }}</span>
                <span class="font-medium">{{ shift.user?.full_name ?? "---" }}</span>
              </div>
              <div>
                <span class="text-sm text-surface-500 block">{{ t("Opening Time") }}</span>
                <span class="font-medium">{{ formatDatetime(shift.opened_at) }}</span>
              </div>
              <div v-if="shift.closed_at">
                <span class="text-sm text-surface-500 block">{{ t("Closing Time") }}</span>
                <span class="font-medium">{{ formatDatetime(shift.closed_at) }}</span>
              </div>
              <div v-if="shift.opening_notes">
                <span class="text-sm text-surface-500 block">{{ t("Opening Notes") }}</span>
                <span class="font-medium">{{ shift.opening_notes }}</span>
              </div>
              <div v-if="shift.closing_notes">
                <span class="text-sm text-surface-500 block">{{ t("Closing Notes") }}</span>
                <span class="font-medium">{{ shift.closing_notes }}</span>
              </div>
              <div v-if="shift.discrepancy_reason">
                <span class="text-sm text-surface-500 block">{{ t("Discrepancy Reason") }}</span>
                <span class="font-medium">{{ shift.discrepancy_reason }}</span>
              </div>
            </div>
          </template>
        </Card>

        <Card class="mb-4">
          <template #title>{{ t("Financial Summary") }}</template>
          <template #content>
            <div class="flex flex-col gap-3">
              <div class="flex justify-between">
                <span class="text-surface-500">{{ t("Opening Balance") }}</span>
                <span class="font-bold"><ShiftAmount :amount="shift.exact.opening_balance" /></span>
              </div>
              <div class="flex justify-between">
                <span class="text-surface-500">{{ t("Cash Receipts") }}</span>
                <ShiftAmount :amount="reconciliation.exact.cash_sales" class="font-bold" />
              </div>
              <p v-if="reconciliation.has_missing_receipt_evidence" class="m-0 text-sm text-surface-600 dark:text-surface-300">
                {{ t("Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.") }}
              </p>
              <div class="flex justify-between">
                <span class="text-surface-500">{{ t("Cash In") }}</span>
                <span class="font-bold"><ShiftAmount :amount="reconciliation.exact.cash_in" /></span>
              </div>
              <div class="flex justify-between">
                <span class="text-surface-500">{{ t("Cash Out") }}</span>
                <span class="font-bold">-<ShiftAmount :amount="reconciliation.exact.cash_out" /></span>
              </div>
              <div v-if="shift.closing_balance !== null" class="flex justify-between">
                <span class="text-surface-500">{{ t("Closing Balance") }}</span>
                <span class="font-bold"><ShiftAmount :amount="shift.exact.closing_balance" /></span>
              </div>
              <div v-if="shift.expected_closing !== null" class="flex justify-between">
                <span class="text-surface-500">{{ t("Expected Closing") }}</span>
                <span class="font-bold"><ShiftAmount :amount="shift.exact.expected_closing" /></span>
              </div>
              <div v-if="shift.difference !== null" class="flex justify-between pt-2 border-t border-surface-200 dark:border-surface-700">
                <span class="text-surface-500">{{ t("Difference") }}</span>
                <span :class="differenceClass"><ShiftAmount :amount="shift.exact.difference" /></span>
              </div>
            </div>
          </template>
        </Card>

        <div v-if="canForceClose">
          <Button
            :label="t('Force Close Shift')"
            icon="fa fa-exclamation-triangle"
            severity="danger"
            class="w-full"
            @click="openCloseDialog(true)"
          />
        </div>
      </div>
    </div>

    <!-- Dialogs -->
    <MovementForm v-model:visible="showMovementDialog" :shift-id="shift.id" @movement-added="onMovementAdded" />
    <CloseShiftDialog
      v-model:visible="showCloseDialog"
      :shift="shift"
      :reconciliation="reconciliation"
      :force-close="isForceClose"
      @shift-closed="onShiftClosed"
    />
  </div>
</template>

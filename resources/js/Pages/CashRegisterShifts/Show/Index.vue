<script setup lang="ts">
import { Button, Card, Tag } from "primevue";
import { computed, nextTick, ref, shallowRef, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import Decimal from "decimal.js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import MovementForm from "@pages/CashRegisterShifts/Show/Components/MovementForm.vue";
import CloseShiftPage from "@pages/CashRegisterShifts/Components/CloseShiftPage.vue";
import MovementList from "@pages/CashRegisterShifts/Show/Components/MovementList.vue";
import CorrectionDialog from "@pages/CashRegisterShifts/Show/Components/CorrectionDialog.vue";
import CorrectionHistory from "@pages/CashRegisterShifts/Show/Components/CorrectionHistory.vue";
import ReceiptCorrectionHistory from "@pages/SalesOrders/Components/ReceiptCorrectionHistory.vue";
import PaymentCorrectionDisclosure from "@pages/CashRegisterShifts/Show/Components/PaymentCorrectionDisclosure.vue";
import QrClosureEvidence from "@pages/CashRegisterShifts/Components/QrClosureEvidence.vue";
import ShiftAmount from "@pages/CashRegisterShifts/Components/ShiftAmount.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import type { PaymentAnnulmentHistory, PaymentReplacementHistory as PaymentReplacementEntry, ReceiptCorrection } from "@app-types/sales-order-types";
import type { CashRegisterShiftResponse, ShiftCancellationCashOutflow, ShiftComparison, ShiftCorrection, ShiftReconciliation } from "@app-types/cash-register-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  shift: CashRegisterShiftResponse;
  reconciliation: ShiftReconciliation;
  cancellationCashOutflows?: ShiftCancellationCashOutflow[];
  corrections?: ShiftCorrection[];
  // eslint-disable-next-line vue/prop-name-casing -- Matches the Inertia response key.
  receipt_corrections?: (ReceiptCorrection | PaymentAnnulmentHistory | PaymentReplacementEntry)[];
  comparison?: ShiftComparison | null;
  canCorrectOpening?: boolean;
  canCorrectMovements?: boolean;
}>();

const { t } = useI18n();
// Vue removes line breaks between elements; keep adjacent text from running together.
const textSeparator = " ";
const { formatZonedDatetime, formatDateOnly, formatDatetimeWithOffset } = useDatetimeFormatter();
const receiptCorrections = computed(() => props.receipt_corrections ?? []);
const paymentAnnulments = computed(() => receiptCorrections.value.filter((entry) => entry.kind === "annulment"));
const receiptReassignments = computed(() => receiptCorrections.value.filter((entry) => entry.kind === undefined));
const paymentReplacements = computed(() => receiptCorrections.value.filter((entry) => entry.kind === "replacement"));
const correctionsBeforeClose = computed(() => paymentReplacements.value.filter(entry => entry.mode === "open"));
const correctionsAfterClose = computed(() => paymentReplacements.value.filter(entry => entry.mode === "historical"));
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
const showClosePage = ref(false);
const isForceClose = ref(false);
const { user, can, canAll } = useAuth();
const isOwnShift = computed(() => user.value?.id === props.shift.user_id);
const canManagePeerShift = computed(() => canAll(["shift.view", "shift.view_all", "shift.manage"]));
const isOpen = computed(() => props.shift.status === "open");
const corrections = computed(() => props.corrections ?? []);
const latest = computed(() => new Map(corrections.value.map(item => [item.movement_id, item])));
const correctionTarget = shallowRef<{ movementId: number | null }>();
const hasHistoricalCorrections = computed(() => corrections.value.some(item => item.mode === "historical"));
let correctionOpener: HTMLElement | null = null;

function openCorrection(movementId: number | null, event: MouseEvent) {
  if (!(movementId === null ? props.canCorrectOpening : props.canCorrectMovements)) return;
  correctionOpener = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
  correctionTarget.value = { movementId };
}

function closeCorrection() {
  const movementId = correctionTarget.value?.movementId;
  const opener = correctionOpener;
  correctionTarget.value = undefined;
  correctionOpener = null;
  void nextTick(() => {
    if (opener?.isConnected && opener.getClientRects().length) {
      opener.focus();
      return;
    }

    if (movementId != null) {
      const equivalent = Array.from(document.querySelectorAll<HTMLButtonElement>(`button[data-correct-movement="${movementId}"]`))
        .find(button => !button.disabled && button.getClientRects().length > 0);
      if (equivalent) {
        equivalent.focus();
        return;
      }
    }

    document.getElementById(movementId === null ? "shift-summary-title" : "shift-movements-title")?.focus();
  });
}
const canClose = computed(() => isOpen.value && isOwnShift.value && can("shift.close"));
const canForceClose = computed(() => isOpen.value && (isOwnShift.value ? can("shift.manage") : canManagePeerShift.value));
const canAddMovement = computed(() => isOpen.value && can("cash_movement.create") && (isOwnShift.value || canManagePeerShift.value));

watch(canAddMovement, (allowed) => {
  if (!allowed) showMovementDialog.value = false;
});
watch([() => isForceClose.value ? canForceClose.value : canClose.value, () => props.shift.id], ([allowed, shiftId], [, previousShiftId]) => {
  if (!allowed || shiftId !== previousShiftId) showClosePage.value = false;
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
  { label: "Opening Time", value: props.shift.opened_at && formatZonedDatetime(props.shift.opened_at, props.shift.business_timezone) },
  { label: "Business day", value: props.shift.business_date ? formatDateOnly(props.shift.business_date) : t("Unknown") },
  { label: "Closing Time", value: props.shift.closed_at && formatZonedDatetime(props.shift.closed_at, props.shift.business_timezone) },
  { label: "Closed by", value: !isOpen.value && (props.shift.closed_by?.full_name ?? t("Unknown")) },
  { label: "Opening Notes", value: props.shift.opening_notes },
  { label: "Closing Notes", value: props.shift.closing_notes },
  { label: "Discrepancy Reason", value: props.shift.discrepancy_reason },
].filter(field => field.value));
const amounts = computed(() => {
  const { exact, has_frozen_breakdown: frozen } = props.reconciliation;
  const original = props.shift.exact;
  const showsBreakdown = isOpen.value || frozen === true;
  const opening = latest.value.get(null);
  const rows: { id?: string; label: string; value: string | null; outgoing?: boolean }[] = [
    { id: "shift-original-opening", label: "Original opening balance", value: original.opening_balance },
    ...(showsBreakdown && (isOpen.value ? opening : !new Decimal(exact.opening_balance).eq(original.opening_balance))
      ? [{ label: isOpen.value ? "Corrected opening balance" : "Opening balance used at close", value: exact.opening_balance }]
      : []),
    ...(showsBreakdown ? [
      { label: "Cash Receipts", value: exact.cash_sales },
      { label: "Cash In", value: exact.cash_in },
      { label: "Cash Out", value: exact.cash_out, outgoing: true },
    ] : []),
    { label: "Closing Balance", value: original.closing_balance },
    { label: "Expected Closing", value: isOpen.value ? null : original.expected_closing },
  ];
  return rows.filter(amount => amount.value !== null);
});
const differenceSeverity = computed(() => {
  if (props.shift.exact.difference === null) return "secondary";
  const diff = new Decimal(props.shift.exact.difference);
  return diff.isZero() ? "success" : diff.isNegative() ? "danger" : "warn";
});

function refreshDetail() {
  router.visit(route("shifts.show", { shift: props.shift.id, _query: { return: returnUrl } }), { preserveState: false });
}

const onMovementAdded = () => {
  showMovementDialog.value = false;
  refreshDetail();
};

const openClosePage = (force: boolean) => {
  if (!(force ? canForceClose.value : canClose.value)) return;
  isForceClose.value = force;
  showClosePage.value = true;
};

function cancelClose(): void {
  showClosePage.value = false;
  void nextTick(() => document.getElementById(isForceClose.value ? "shift-force-close-trigger" : "shift-close-trigger")?.focus());
}
</script>

<template>
  <main v-if="showClosePage" class="admin-form-page flex min-w-0 flex-1 flex-col">
    <CloseShiftPage :key="shift.id" :shift="shift" :force-close="isForceClose" :can-force-close="canForceClose" @cancel="cancelClose" />
  </main>
  <main v-else class="min-w-0 gap-4" :class="canClose || canForceClose ? 'admin-form-page flex flex-1 flex-col' : 'grid'">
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
              <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 id="shift-summary-title" tabindex="-1" class="m-0 text-xl font-semibold">{{ t("Financial Summary") }}</h2>
                <Button v-if="canCorrectOpening" :label="t('Correct opening')" icon="fa fa-pen" severity="secondary" outlined class="min-h-11" @click="openCorrection(null, $event)" />
              </div>
              <dl class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-x-3 gap-y-2 wrap-anywhere tabular-nums">
                <template v-for="amount in amounts" :key="amount.label">
                  <dt :id="amount.id" class="scroll-mt-20 text-surface-600 dark:text-surface-300">{{ t(amount.label) }}</dt>{{ textSeparator }}
                  <dd class="m-0 text-end font-medium">
                    {{ amount.outgoing ? '−' : '' }}<ShiftAmount :amount="amount.value" />
                  </dd>{{ textSeparator }}
                  <template v-if="amount.label === 'Cash Receipts' && correctionsBeforeClose.length">
                    <dt class="sr-only">{{ t('Payment amount corrections') }}</dt>
                    <dd class="col-span-2 m-0">
                      <PaymentCorrectionDisclosure :entries="correctionsBeforeClose" />
                    </dd>
                  </template>
                </template>
                <div v-if="shift.exact.difference !== null" class="col-span-2 flex flex-wrap items-center justify-between gap-2 border-t border-surface-300 pt-2 dark:border-surface-700">
                  <dt class="font-semibold">{{ t("Difference") }}</dt>{{ textSeparator }}
                  <dd class="m-0 min-w-0 text-end"><Tag :severity="differenceSeverity"><ShiftAmount :amount="shift.exact.difference" /></Tag></dd>{{ textSeparator }}
                </div>
              </dl>
              <template v-if="!isOpen && reconciliation.has_frozen_breakdown !== true">
                <p class="mb-0 mt-3 text-sm text-surface-600 dark:text-surface-300">
                  {{ t('The original cash breakdown was not retained. Only the recorded closing figures are shown.') }}
                </p>
                <PaymentCorrectionDisclosure :entries="correctionsBeforeClose" />
              </template>
              <p v-if="reconciliation.has_missing_receipt_evidence" class="mb-0 mt-3 text-sm text-surface-600 dark:text-surface-300">
                {{ t(!isOpen && reconciliation.has_frozen_breakdown !== true
                  ? 'Some historical cash payments have no receipt evidence.'
                  : 'Some historical cash payments have no receipt evidence. Their applied amounts are included in the cash calculation.') }}
              </p>
            </section>
          </div>
        </div>
      </template>
    </Card>

    <Card v-if="!isOpen && correctionsAfterClose.length" class="min-w-0">
      <template #content>
        <PaymentCorrectionDisclosure :entries="correctionsAfterClose" after-close />
      </template>
    </Card>

    <QrClosureEvidence v-if="!isOpen && reconciliation.qr_review" :review="reconciliation.qr_review" />

    <Card v-if="!isOpen && (comparison || hasHistoricalCorrections)" class="min-w-0">
      <template #content>
        <section aria-labelledby="shift-comparison-title">
          <h2 id="shift-comparison-title" class="mb-3 mt-0 text-xl font-semibold">{{ t('Explanatory comparison') }}</h2>
          <template v-if="comparison">
            <p class="mb-3 text-sm text-surface-600 dark:text-surface-300">{{ t('The recorded close is unchanged. This comparison uses the original count.') }}</p>
            <dl class="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 wrap-anywhere tabular-nums [&>dd]:m-0 [&>dd]:text-end [&>dd]:font-medium">
              <dt>{{ t('Corrected expected cash') }}</dt>{{ textSeparator }}<dd><ShiftAmount :amount="comparison.expected_closing" /></dd>{{ textSeparator }}
              <dt>{{ t('Residual difference') }}</dt>{{ textSeparator }}<dd><ShiftAmount :amount="comparison.difference" /></dd>{{ textSeparator }}
            </dl>
          </template>
          <p v-else class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('There is not enough original evidence to compare the clarification with the recorded close.') }}</p>
        </section>
      </template>
    </Card>

    <Card class="min-w-0">
      <template #content>
        <section aria-labelledby="shift-movements-title" class="@container min-w-0">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="shift-movements-title" tabindex="-1" class="m-0 scroll-mt-20 text-xl font-semibold">{{ t("Movements") }}</h2>
            <Button v-if="canAddMovement" :label="t('Add Movement')" icon="fa fa-plus" @click="showMovementDialog = true" />
          </div>
          <MovementList
            :movements="shift.movements ?? []" :cancellation-cash-outflows="cancellationCashOutflows ?? []"
            :latest="latest" :can-correct="!!canCorrectMovements" @correct="openCorrection"
          />
        </section>
      </template>
    </Card>

    <CorrectionHistory :corrections="corrections" />
    <ReceiptCorrectionHistory :corrections="receiptReassignments" />
    <section v-if="paymentAnnulments.length" aria-labelledby="shift-payment-annulments" class="border-t border-surface-300 pt-4 dark:border-surface-700">
      <h3 id="shift-payment-annulments" class="mb-2 text-xl font-semibold">{{ t("Payment annulments") }}</h3>
      <ul role="list" class="m-0 list-none divide-y divide-surface-300 p-0 dark:divide-surface-700">
        <li v-for="entry in paymentAnnulments" :key="entry.operation_id" class="py-3 wrap-anywhere">
          <p class="m-0 font-semibold">{{ t("Payment #{id}", { id: entry.payment_id }) }} · {{ t("Payment annulled") }}</p>
          <p class="m-0 whitespace-pre-wrap">{{ t("Reason") }}: {{ entry.reason }}</p>
          <p class="m-0 text-sm text-surface-600 dark:text-surface-300">
            {{ t("Corrected by") }}: {{ t("User #{id}", { id: entry.actor_id }) }} ·
            <time :datetime="entry.registered_at">{{ formatDatetimeWithOffset(entry.registered_at) }}</time>
          </p>
        </li>
      </ul>
    </section>

    <div v-if="canClose || canForceClose" class="mt-auto">
      <hr class="m-0 mb-4 border-0 border-t border-surface-300 dark:border-surface-700" />
      <div class="flex flex-col gap-2 md:flex-row-reverse md:flex-wrap">
        <Button
          v-if="canClose" id="shift-close-trigger" :label="t('Close Shift')" icon="fa fa-lock"
          class="[--admin-control-min:3rem] w-full md:w-auto" @click="openClosePage(false)"
        />
        <Button
          v-if="canForceClose" id="shift-force-close-trigger" :label="t('Force Close Shift')" icon="fa fa-exclamation-triangle" severity="danger" outlined
          class="[--admin-control-min:3rem] w-full md:w-auto" @click="openClosePage(true)"
        />
      </div>
    </div>

    <CorrectionDialog
      v-if="correctionTarget && (correctionTarget.movementId === null ? canCorrectOpening : canCorrectMovements)"
      :shift="shift" :reconciliation="reconciliation" :movement-id="correctionTarget.movementId"
      :latest="latest.get(correctionTarget.movementId)" @hide="closeCorrection"
    />
    <MovementForm v-model:visible="showMovementDialog" :shift-id="shift.id" @movement-added="onMovementAdded" />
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
